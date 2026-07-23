<?php
// ══════════════════════════════════════════════════════════════
//  student/take_quiz.php  –  Proctored SaaS Examination Workspace (PREMIUM THEME)
//  - Locked full-screen examination workspace (Omitted sidebars & topbars)
//  - Live tab-switching proctoring monitors & Countdown Timer
//  - Auto-submits exam on timer expiry or proctoring threshold violations
//  - Atomic auto-grading of objective questions with instant Gradebook sync
//  - FIXED: Implemented robust UPSERT (Update/Insert) logic to prevent 1062 Duplicate Errors
// ══════════════════════════════════════════════════════════════

$pageTitle = "Examination - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: ../unauthorized.php");
        exit();
    }
}

function getCurrentUser() {
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? null,
        'email' => $_SESSION['email'] ?? null,
        'first_name' => $_SESSION['first_name'] ?? null,
        'last_name' => $_SESSION['last_name'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'department' => $_SESSION['department'] ?? null
    ];
}

if (!function_exists('cleanStr')) {
    function cleanStr($v): string { return trim((string)$v); }
}

// Enforce Access Control
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// Generate and define CSRF Protection Token early
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Retrieve and validate Quiz ID
$quizId = isset($_GET['quiz_id']) ? (int)$_GET['quiz_id'] : (isset($_POST['quiz_id']) ? (int)$_POST['quiz_id'] : 0);
if ($quizId <= 0) {
    header("Location: quizzes.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  IDOR & ATTEMPT VALIDATION SAFETY CHECKS
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT q.*, u.code AS unit_code, u.title AS unit_title
    FROM quizzes q
    JOIN courses c ON c.id = q.course_id
    JOIN enrollments e ON e.course_id = c.id AND e.student_id = ? AND e.status = 'active'
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE q.id = ? AND q.is_published = 1 AND uo.is_active = 1
    LIMIT 1
");
$stmt->execute([$studentId, $quizId]);
$quiz = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    header("Location: ../unauthorized.php");
    exit();
}

// Count student's existing completed attempts (submitted or graded)
$stmt = $db->prepare("SELECT COUNT(*) FROM quiz_submissions WHERE quiz_id = ? AND student_id = ? AND status != 'in_progress'");
$stmt->execute([$quizId, $studentId]);
$completedAttempts = (int)$stmt->fetchColumn();

// Check if an "in_progress" record already exists for this attempt
$stmt = $db->prepare("SELECT id, attempt_number FROM quiz_submissions WHERE quiz_id = ? AND student_id = ? AND status = 'in_progress' LIMIT 1");
$stmt->execute([$quizId, $studentId]);
$inProgressAttempt = $stmt->fetch(PDO::FETCH_ASSOC);

if ($inProgressAttempt) {
    $currentAttemptIndex = (int)$inProgressAttempt['attempt_number'];
} else {
    $currentAttemptIndex = $completedAttempts + 1;
}

if ($completedAttempts >= (int)$quiz['max_attempts'] && !$inProgressAttempt) {
    $_SESSION['flash_msg'] = "Access Denied: You have already exhausted your allowed attempts for this quiz.";
    $_SESSION['flash_type'] = "danger";
    header("Location: quizzes.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS ATTEMPT EVALUATION & SUBMISSIONS
// ══════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_exam') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed.");
        }

        $timeTaken = isset($_POST['time_taken']) ? (int)$_POST['time_taken'] : 0;
        $violations = isset($_POST['violations_count']) ? (int)$_POST['violations_count'] : 0;

        // Fetch all questions for this quiz to evaluate
        $stmt = $db->prepare("SELECT * FROM questions WHERE quiz_id = ? ORDER BY id ASC");
        $stmt->execute([$quizId]);
        $questions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalScoredMarks = 0.00;
        $totalQuizWeight = 0;
        $requiresManualGrading = false; // Flagged true if short text or essays exist
        
        $answersToInsert = [];

        foreach ($questions as $q) {
            $qId = (int)$q['id'];
            $qType = $q['question_type'];
            $qMarks = (float)$q['marks'];
            $qPenalty = (float)$q['negative_marks'];
            
            $totalQuizWeight += $qMarks;

            $earnedMarks = 0.00;
            $isCorrect = 0;
            $selectedOptionId = null;
            $selectedOptionsJson = null;
            $textAnswer = null;

            // --- 1. Evaluate Multiple Choice / True False ---
            if ($qType === 'multiple_choice' || $qType === 'true_false') {
                $selectedOptionId = isset($_POST['answers'][$qId]) ? (int)$_POST['answers'][$qId] : null;
                
                if ($selectedOptionId) {
                    $chk = $db->prepare("SELECT is_correct FROM options WHERE id = ? AND question_id = ? LIMIT 1");
                    $chk->execute([$selectedOptionId, $qId]);
                    $isCorrect = (int)$chk->fetchColumn();

                    if ($isCorrect === 1) {
                        $earnedMarks = $qMarks;
                    } else {
                        $earnedMarks = -abs($qPenalty);
                    }
                }
            }

            // --- 2. Evaluate Multiple Select ---
            elseif ($qType === 'multiple_select') {
                $selectedArray = isset($_POST['answers'][$qId]) ? array_map('intval', (array)$_POST['answers'][$qId]) : [];
                
                if (!empty($selectedArray)) {
                    $selectedOptionsJson = json_encode($selectedArray);

                    $chk = $db->prepare("SELECT id FROM options WHERE question_id = ? AND is_correct = 1");
                    $chk->execute([$qId]);
                    $correctArray = $chk->fetchAll(PDO::FETCH_COLUMN);

                    sort($selectedArray);
                    sort($correctArray);

                    if ($selectedArray === $correctArray) {
                        $isCorrect = 1;
                        $earnedMarks = $qMarks;
                    } else {
                        $earnedMarks = -abs($qPenalty);
                    }
                }
            }

            // --- 3. Save Text Answers (Short Answer / Essay) ---
            elseif ($qType === 'short_answer' || $qType === 'essay') {
                $textAnswer = isset($_POST['answers'][$qId]) ? cleanStr($_POST['answers'][$qId]) : '';
                $requiresManualGrading = true;
                $isCorrect = 0;
                $earnedMarks = 0.00;
            }

            $totalScoredMarks += $earnedMarks;

            $answersToInsert[] = [
                'question_id' => $qId,
                'selected_option_id' => $selectedOptionId,
                'selected_options' => $selectedOptionsJson,
                'text_answer' => $textAnswer,
                'is_correct' => $isCorrect,
                'marks_awarded' => $earnedMarks
            ];
        }

        if ($totalScoredMarks < 0) {
            $totalScoredMarks = 0.00;
        }

        $finalPercentage = ($totalScoredMarks / $quiz['total_marks']) * 100;
        $isPassed = ($totalScoredMarks >= (float)$quiz['passing_marks']) ? 1 : 0;
        $finalStatus = $requiresManualGrading ? 'submitted' : 'graded';

        $db->beginTransaction();

        // ══════════════════════════════════════════════════════════
        //  FIXED: UPSERT SUBMISSION WRITER
        // ══════════════════════════════════════════════════════════
        if ($inProgressAttempt) {
            // A. Update the existing 'in_progress' record
            $submissionId = (int)$inProgressAttempt['id'];
            $upSub = $db->prepare("
                UPDATE quiz_submissions 
                SET score = ?, total_marks = ?, percentage = ?, passed = ?, time_taken = ?, status = ?, submitted_at = CURRENT_TIMESTAMP
                WHERE id = ? LIMIT 1
            ");
            $upSub->execute([
                $totalScoredMarks, $quiz['total_marks'], $finalPercentage, $isPassed, $timeTaken, $finalStatus, $submissionId
            ]);

            // Clear any partial saved answers from the answers table to prevent duplicate key errors
            $db->prepare("DELETE FROM quiz_answers WHERE submission_id = ?")->execute([$submissionId]);
        } else {
            // B. Insert a fresh attempt record
            $insSub = $db->prepare("
                INSERT INTO quiz_submissions (quiz_id, student_id, attempt_number, score, total_marks, percentage, passed, time_taken, status, started_at, submitted_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ");
            $insSub->execute([
                $quizId, $studentId, $currentAttemptIndex, $totalScoredMarks, $quiz['total_marks'], 
                $finalPercentage, $isPassed, $timeTaken, $finalStatus
            ]);
            $submissionId = $db->lastInsertId();
        }

        // Write individual answers
        $insAns = $db->prepare("
            INSERT INTO quiz_answers (submission_id, question_id, selected_option_id, selected_options, text_answer, is_correct, marks_awarded)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($answersToInsert as $ans) {
            $insAns->execute([
                $submissionId, $ans['question_id'], $ans['selected_option_id'], 
                $ans['selected_options'], $ans['text_answer'], $ans['is_correct'], $ans['marks_awarded']
            ]);
        }

        // AUTO-SYNC TO MASTER GRADEBOOK (Only if the quiz is fully auto-graded)
        if ($finalStatus === 'graded') {
            $itemQuery = $db->prepare("SELECT id FROM grade_items WHERE item_type = 'quiz' AND item_id = ? LIMIT 1");
            $itemQuery->execute([$quizId]);
            $gradeItemId = $itemQuery->fetchColumn();

            if ($gradeItemId) {
                $letterGrade = 'F';
                if ($finalPercentage >= 90) $letterGrade = 'A';
                elseif ($finalPercentage >= 80) $letterGrade = 'B';
                elseif ($finalPercentage >= 70) $letterGrade = 'C';
                elseif ($finalPercentage >= 60) $letterGrade = 'D';

                $syncGrade = $db->prepare("
                    INSERT INTO grades (grade_item_id, student_id, score, percentage, letter_grade, graded_by, graded_at)
                    VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE 
                      score = VALUES(score), 
                      percentage = VALUES(percentage), 
                      letter_grade = VALUES(letter_grade), 
                      graded_by = VALUES(graded_by), 
                      graded_at = CURRENT_TIMESTAMP,
                      is_overridden = 0
                ");
                $syncGrade->execute([$gradeItemId, $studentId, $totalScoredMarks, $finalPercentage, $letterGrade, $studentId]);
            }
        }

        $db->commit();

        $_SESSION['flash_msg'] = "Examination submitted successfully! Status: " . ($requiresManualGrading ? "Pending instructor grading." : "Graded (" . number_format($finalPercentage, 1) . "%)");
        $_SESSION['flash_type'] = "success";
        header("Location: quizzes.php");
        exit();

    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        die("<div style='padding:20px; background:#ffe4e6; color:#991b1b; border:1px solid #fca5a5; margin:30px; border-radius:10px;'><strong>Fatal Submission Error:</strong> " . htmlspecialchars($e->getMessage()) . "</div>");
    }
}

// ══════════════════════════════════════════════════════════════
//  RESOLVE QUESTIONS & OPTIONS DATASETS FOR RUNTIME VIEW
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("SELECT * FROM questions WHERE quiz_id = ? ORDER BY sort_order ASC, id ASC");
$stmt->execute([$quizId]);
$questionsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($questionsList)) {
    die("<div style='padding:20px; background:#fef3c7; color:#d97706; border:1px solid #fcd34d; margin:30px; border-radius:10px;'><strong>Error:</strong> This exam has no active questions loaded yet. Please contact your course trainer.</div>");
}

$displayName = htmlspecialchars($user['first_name'] . ' ' . $user['last_name']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proctored Exam: <?php echo htmlspecialchars($quiz['title']); ?></title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- ══════════════════════════════════════════════════════════════
       PREMIUM ELITE EXAM WRAPPER STYLES (No sidebars/topbars)
    ══════════════════════════════════════════════════════════════ -->
    <style>
    body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #1e293b; min-height: 100vh; padding-bottom: 80px; }
    
    /* Sticky Proctored Header HUD */
    .proctor-header {
        position: sticky;
        top: 0;
        background: #ffffff;
        border-bottom: 2px solid #e2e8f0;
        z-index: 1000;
        box-shadow: 0 4px 20px rgba(0,0,0,0.03);
        padding: 15px 30px;
    }
    
    .timer-badge {
        font-size: 1.3rem;
        font-weight: 800;
        background: #f8fafc;
        color: #1e293b;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 8px 16px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.3s ease;
    }
    .timer-badge.warning-red {
        background: #ffe4e6;
        color: #e11d48;
        border-color: #f43f5e;
        animation: pulse 1s infinite alternate;
    }
    
    /* SaaS Option Cards */
    .question-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 30px;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);
        margin-bottom: 24px;
        transition: border-color 0.2s;
    }
    .question-card:hover {
        border-color: #cbd5e1;
    }

    .premium-option-card {
        background: #f8fafc;
        border: 2px solid #e2e8f0;
        border-radius: 12px;
        padding: 16px 20px;
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 15px;
        cursor: pointer;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .premium-option-card:hover {
        background: #f1f5f9;
        border-color: #cbd5e1;
    }
    .premium-option-card.selected-option {
        background: #fafbff;
        border-color: #4f46e5;
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.05);
    }

    .form-check-input {
        width: 1.25rem;
        height: 1.25rem;
        margin: 0;
        cursor: pointer;
    }
    .form-check-input:checked {
        background-color: #4f46e5;
        border-color: #4f46e5;
    }

    /* Floating Warning Proctor Modal overlay */
    .proctor-alert-banner {
        background: #ffe4e6;
        border: 1px solid #fca5a5;
        color: #991b1b;
        border-radius: 10px;
        padding: 12px 18px;
        margin-bottom: 20px;
        font-weight: 600;
        font-size: 0.88rem;
    }

    @keyframes pulse {
        0% { transform: scale(1); }
        100% { transform: scale(1.03); }
    }
    </style>
</head>
<body>

<!-- PROCTORED TOP STICKY HEADER -->
<header class="proctor-header">
    <div class="container-fluid max-width-xl">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div>
                <span class="badge bg-primary mb-1.5"><?php echo htmlspecialchars($quiz['unit_code']); ?> Class Exam</span>
                <h5 class="mb-0" style="font-weight:800; color:#0f172a;"><?php echo htmlspecialchars($quiz['title']); ?></h5>
                <small class="text-muted"><i class="far fa-user me-1"></i> Candidate: <?php echo $displayName; ?> &bull; Attempt #<?php echo $currentAttemptIndex; ?></small>
            </div>

            <!-- PROCTORING STATUS HUD -->
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <!-- Tab Violation badge -->
                <?php if ((int)$quiz['max_violations'] > 0): ?>
                    <span class="badge bg-danger d-flex align-items-center gap-1 py-2 px-3" style="font-size:0.85rem;" id="violationBadge" title="Do not switch tabs. Tab switching triggers proctoring locks.">
                        <i class="fas fa-user-shield"></i> Tab Violations: <strong id="lblViolations">0</strong> / <?php echo (int)$quiz['max_violations']; ?>
                    </span>
                <?php endif; ?>

                <!-- Countdown Timer -->
                <div class="timer-badge" id="examTimer">
                    <i class="far fa-clock"></i>
                    <span id="lblCountdown">--:--</span>
                </div>
            </div>
        </div>
    </div>
</header>

<!-- EXAM MAIN FORM -->
<main class="container mt-4" style="max-width:850px;">
    
    <!-- Proctoring General Rules Notice -->
    <div class="proctor-alert-banner" id="generalProctorBanner" style="display:none;">
        <i class="fas fa-shield-alt me-2"></i><strong>Security Monitor Enabled:</strong> Do not navigate away, minimize, or switch browser tabs. Tab violations will be registered automatically, and exceeding <?php echo (int)$quiz['max_violations']; ?> violations will auto-submit your exam immediately.
    </div>

    <form id="examForm" method="POST" action="take_quiz.php">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
        <input type="hidden" name="action" value="submit_exam">
        <input type="hidden" name="quiz_id" value="<?php echo $quizId; ?>">
        <input type="hidden" name="time_taken" id="time_taken_input" value="0">
        <input type="hidden" name="violations_count" id="violations_input" value="0">

        <!-- Loop Questions -->
        <?php foreach ($questionsList as $index => $q): 
            $qId = (int)$q['id'];
            $type = $q['question_type'];
        ?>
            <div class="question-card" id="q_card_<?php echo $qId; ?>">
                <!-- Question Title Header -->
                <div class="d-flex justify-content-between align-items-baseline mb-3">
                    <span class="badge bg-light text-secondary border font-weight-bold" style="font-size: 0.72rem;">Q<?php echo $index + 1; ?> &bull; <?php echo (int)$q['marks']; ?> Marks</span>
                    <?php if ($q['hint']): ?>
                        <button type="button" class="btn btn-xs btn-outline-warning py-0.5 px-2" style="font-size: 0.65rem; font-weight:700;" onclick="alert('Hint: <?php echo htmlspecialchars($q['hint']); ?>')"><i class="far fa-lightbulb me-1"></i> Hint</button>
                    <?php endif; ?>
                </div>

                <h5 class="mb-4" style="font-weight: 700; color: #1e293b; line-height: 1.4;"><?php echo htmlspecialchars($q['question_text']); ?></h5>

                <!-- Render inputs based on Type -->
                <?php if ($type === 'multiple_choice' || $type === 'true_false' || $type === 'multiple_select'): 
                    // Fetch options
                    $optStmt = $db->prepare("SELECT id, option_text FROM options WHERE question_id = ? ORDER BY sort_order ASC");
                    $optStmt->execute([$qId]);
                    $opts = $optStmt->fetchAll(PDO::FETCH_ASSOC);
                ?>
                    <div class="options-group">
                        <?php foreach ($opts as $oIdx => $o): 
                            $optId = (int)$o['id'];
                            $inputType = ($type === 'multiple_select') ? 'checkbox' : 'radio';
                            $inputName = ($type === 'multiple_select') ? "answers[{$qId}][]" : "answers[{$qId}]";
                            $inputId = "opt_{$qId}_{$optId}";
                        ?>
                            <label class="premium-option-card" for="<?php echo $inputId; ?>">
                                <input type="<?php echo $inputType; ?>" 
                                       class="form-check-input q-input" 
                                       name="<?php echo $inputName; ?>" 
                                       id="<?php echo $inputId; ?>" 
                                       value="<?php echo $optId; ?>"
                                       onchange="toggleOptionClass(this)">
                                <div style="font-weight: 600; color:#334155; font-size: 0.92rem;"><?php echo htmlspecialchars($o['option_text']); ?></div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($type === 'short_answer'): ?>
                    <div class="mb-2">
                        <label class="form-label text-muted small font-weight-bold">Type short answer below *</label>
                        <input class="form-control q-input-text" name="answers[<?php echo $qId; ?>]" placeholder="Type brief keyword answer here..." required maxlength="255">
                    </div>

                <?php elseif ($type === 'essay'): ?>
                    <div class="mb-2">
                        <label class="form-label text-muted small font-weight-bold">Type essay answer details below *</label>
                        <textarea class="form-control q-input-text" name="answers[<?php echo $qId; ?>]" rows="6" placeholder="Type structural paragraphs details..." required></textarea>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <!-- Submit Exam Button -->
        <div class="text-end pt-3">
            <button type="button" class="btn btn-primary btn-lg px-5 rounded-pill font-weight-bold" id="btnSubmitExam"><i class="fas fa-check-double me-1"></i> Submit Examination</button>
        </div>
    </form>
</main>

<!-- ══════════════════════════════════════════════════════════════
  EXAMINATION TIMER & PROCTORING EVENT ENGINE (JS)
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const examForm = document.getElementById("examForm");
    const submitBtn = document.getElementById("btnSubmitExam");
    const timerText = document.getElementById("lblCountdown");
    const timerBadge = document.getElementById("examTimer");
    const timeTakenInput = document.getElementById("time_taken_input");
    
    // Global state parameter to prevent re-entrant submissions during clicks
    let isSubmitting = false;

    // --- 1. COUNTDOWN TIMER ENGINE ---
    const rawDurationMins = <?php echo $quiz['duration'] ? (int)$quiz['duration'] : 0; ?>;
    let secondsLeft = rawDurationMins * 60;
    let timeElapsed = 0;

    if (rawDurationMins <= 0) {
        timerText.textContent = "Untimed";
    } else {
        const interval = setInterval(function () {
            if (isSubmitting) {
                clearInterval(interval);
                return;
            }
            secondsLeft--;
            timeElapsed++;
            timeTakenInput.value = timeElapsed;

            let mins = Math.floor(secondsLeft / 60);
            let secs = secondsLeft % 60;

            mins = mins < 10 ? '0' + mins : mins;
            secs = secs < 10 ? '0' + secs : secs;

            timerText.textContent = `${mins}:${secs}`;

            if (secondsLeft <= 300) {
                timerBadge.classList.add("warning-red");
            }

            if (secondsLeft <= 0) {
                clearInterval(interval);
                isSubmitting = true;
                alert("Time has expired! Your exam will be submitted automatically now.");
                submitExamFormDirect();
            }
        }, 1000);
    }

    // --- 2. ACTIVE TAB-SWITCH PROCTORING ENGINE ---
    const maxViolations = <?php echo (int)$quiz['max_violations']; ?>;
    const violationBadge = document.getElementById("violationBadge");
    const lblViolations = document.getElementById("lblViolations");
    const violationsInput = document.getElementById("violations_input");
    const proctorBanner = document.getElementById("generalProctorBanner");

    let violationsCount = 0;

    if (maxViolations > 0) {
        proctorBanner.style.display = "block";

        document.addEventListener("visibilitychange", function () {
            if (isSubmitting) return; 
            
            if (document.visibilityState === "hidden") {
                registerProctorViolation();
            }
        });

        window.addEventListener("blur", function () {
            if (isSubmitting) return; 
            
            registerProctorViolation();
        });
    }

    function registerProctorViolation() {
        if (isSubmitting) return; // Fail-safe check

        violationsCount++;
        violationsInput.value = violationsCount;
        
        if (lblViolations) {
            lblViolations.textContent = violationsCount;
        }

        if (violationsCount >= maxViolations) {
            isSubmitting = true; // Freeze proctor
            alert("SECURITY VIOLATION LIMIT EXCEEDED!\n\nYou have swapped tabs/windows too many times. Your examination has been locked and submitted automatically.");
            submitExamFormDirect();
        } else {
            alert(`PROCTORING WARNING!\n\nDo not switch tabs. Tab switching recorded. Violation: ${violationsCount} / ${maxViolations}.`);
        }
    }

    // --- 3. SUBMIT FORM ACTIONS (With double-click defenses) ---
    
    submitBtn.addEventListener("mousedown", function() {
        isSubmitting = true; 
    });

    submitBtn.addEventListener("click", function() {
        if (confirm("Are you sure you want to finalize and submit your examination? This action cannot be undone.")) {
            submitExamFormDirect();
        } else {
            isSubmitting = false; 
        }
    });

    function submitExamFormDirect() {
        isSubmitting = true; // Lock State
        
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Submitting...';
        
        examForm.submit();
    }
});

// Interactive Card Highlight Binder
function toggleOptionClass(checkbox) {
    const parentLabel = checkbox.closest('.premium-option-card');
    const groupName = checkbox.name;

    if (checkbox.type === 'radio') {
        document.querySelectorAll(`input[name='${groupName}']`).forEach(input => {
            input.closest('.premium-option-card').classList.remove('selected-option');
        });
        if (checkbox.checked) {
            parentLabel.classList.add('selected-option');
        }
    } else {
        if (checkbox.checked) {
            parentLabel.classList.add('selected-option');
        } else {
            parentLabel.classList.remove('selected-option');
        }
    }
}
</script>

</body>
</html>