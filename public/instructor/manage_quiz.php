<?php
// ══════════════════════════════════════════════════════════════
//  instructor/manage_quiz.php  –  Quiz & Question Management Hub
//  - Manage Quiz configuration parameters & instruction rules
//  - Dynamic AJAX question detail loaders with modal-based editors
//  - Fully protected against cross-user directory access (IDOR)
//  - Handles atomic transactions to prevent database state corruption
//  - Added: Direct link shortcut to view student submissions
// ══════════════════════════════════════════════════════════════

$pageTitle = "Manage Quiz - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested /instructor/ folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested /instructor/ folder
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
requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$instructorId = (int)$user['id'];

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Retrieve Quiz ID safely from URL or POST
$quizId = isset($_GET['quiz_id']) ? (int)$_GET['quiz_id'] : (isset($_POST['quiz_id']) ? (int)$_POST['quiz_id'] : 0);
if ($quizId <= 0) {
    header("Location: quizzes.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  IDOR PROTECTION: VERIFY QUIZ OWNERSHIP
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT q.*, u.code AS unit_code, u.title AS unit_title
    FROM quizzes q
    JOIN courses c ON c.id = q.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE q.id = ? AND c.instructor_id = ? AND uo.is_active = 1
    LIMIT 1
");
$stmt->execute([$quizId, $instructorId]);
$quiz = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    header("Location: ../unauthorized.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  DYNAMIC AJAX LISTENER: FETCH QUESTION & OPTIONS FOR EDIT MODAL
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] === 'get_question_details') {
    header('Content-Type: application/json');
    try {
        $questionId = isset($_GET['question_id']) ? (int)$_GET['question_id'] : 0;

        // Security check: Verify question belongs to this quiz
        $chk = $db->prepare("SELECT COUNT(*) FROM questions WHERE id = ? AND quiz_id = ?");
        $chk->execute([$questionId, $quizId]);
        if ((int)$chk->fetchColumn() === 0) {
            throw new Exception("Unauthorized access.");
        }

        // Fetch question details
        $qStmt = $db->prepare("SELECT * FROM questions WHERE id = ? LIMIT 1");
        $qStmt->execute([$questionId]);
        $question = $qStmt->fetch(PDO::FETCH_ASSOC);

        // Fetch associated options
        $optStmt = $db->prepare("SELECT id, option_text, is_correct FROM options WHERE question_id = ? ORDER BY sort_order ASC");
        $optStmt->execute([$questionId]);
        $options = $optStmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'question' => $question,
            'options' => $options
        ]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: WRITE PROCESSORS
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');

        // ──────────────────────────────────────────────────
        // Action: UPDATE QUIZ METADATA
        // ──────────────────────────────────────────────────
        if ($action === 'update_quiz_meta') {
            $title = cleanStr($_POST['title'] ?? '');
            $description = cleanStr($_POST['description'] ?? '');
            $instructions = cleanStr($_POST['instructions'] ?? '');
            $totalMarks = isset($_POST['total_marks']) ? (int)$_POST['total_marks'] : 100;
            $passingMarks = isset($_POST['passing_marks']) ? (int)$_POST['passing_marks'] : 50;
            $duration = isset($_POST['duration_mins']) && (int)$_POST['duration_mins'] > 0 ? (int)$_POST['duration_mins'] : null;
            $maxAttempts = isset($_POST['max_attempts']) ? (int)$_POST['max_attempts'] : 1;
            $maxViolations = isset($_POST['max_violations']) ? (int)$_POST['max_violations'] : 3;

            $shuffleQuestions = isset($_POST['shuffle_questions']) ? 1 : 0;
            $shuffleOptions = isset($_POST['shuffle_options']) ? 1 : 0;
            $showCorrectAnswers = isset($_POST['show_correct_answers']) ? 1 : 0;
            $showScoreImmediately = isset($_POST['show_score_immediately']) ? 1 : 0;

            $startDate = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
            $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : null;

            if ($title === '') {
                throw new Exception("Quiz title cannot be empty.");
            }
            if ($totalMarks <= 0) {
                throw new Exception("Total marks must be positive.");
            }
            if ($passingMarks < 0 || $passingMarks > $totalMarks) {
                throw new Exception("Passing marks must be between 0 and $totalMarks.");
            }

            $update = $db->prepare("
                UPDATE quizzes 
                SET title = ?, description = ?, instructions = ?, total_marks = ?, passing_marks = ?, pass_mark = ?,
                    duration = ?, max_attempts = ?, max_violations = ?, shuffle_questions = ?, shuffle_options = ?,
                    show_correct_answers = ?, show_score_immediately = ?, start_date = ?, end_date = ?
                WHERE id = ? LIMIT 1
            ");
            $update->execute([
                $title, $description, $instructions, $totalMarks, $passingMarks, $passingMarks,
                $duration, $maxAttempts, $maxViolations, $shuffleQuestions, $shuffleOptions,
                $showCorrectAnswers, $showScoreImmediately, $startDate, $endDate, $quizId
            ]);

            $_SESSION['flash_msg'] = "Quiz configurations modified successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: manage_quiz.php?quiz_id=" . $quizId);
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action: UPDATE QUESTION & OPTION SCHEMAS (Atomic Transaction)
        // ──────────────────────────────────────────────────
        elseif ($action === 'update_question') {
            $questionId = isset($_POST['question_id']) ? (int)$_POST['question_id'] : 0;
            $questionText = cleanStr($_POST['question_text'] ?? '');
            $marks = isset($_POST['marks']) ? (int)$_POST['marks'] : 1;
            $negativeMarks = isset($_POST['negative_marks']) ? (float)$_POST['negative_marks'] : 0.00;
            $explanation = cleanStr($_POST['explanation'] ?? '');
            $hint = cleanStr($_POST['hint'] ?? '');

            // Verify question ownership
            $checkQ = $db->prepare("SELECT question_type FROM questions WHERE id = ? AND quiz_id = ? LIMIT 1");
            $checkQ->execute([$questionId, $quizId]);
            $qType = $checkQ->fetchColumn();
            if (!$qType) {
                throw new Exception("Question not found or access denied.");
            }

            if ($questionText === '') {
                throw new Exception("Question text cannot be empty.");
            }
            if ($marks <= 0) {
                throw new Exception("Question marks must be a positive integer.");
            }

            $db->beginTransaction();

            // 1. Update base question details
            $updateQ = $db->prepare("
                UPDATE questions 
                SET question_text = ?, marks = ?, negative_marks = ?, explanation = ?, hint = ?
                WHERE id = ? LIMIT 1
            ");
            $updateQ->execute([$questionText, $marks, $negativeMarks, $explanation, $hint, $questionId]);

            // 2. Perform Options rewrite if type has option dependencies
            if ($qType === 'multiple_choice' || $qType === 'multiple_select') {
                $optionsText = $_POST['option_text'] ?? [];
                $correctMarker = $_POST['is_correct'] ?? [];
                
                $hasCorrect = false;
                $insertedCount = 0;

                // Wipe existing options records (clean slate rewrite to prevent duplicates)
                $db->prepare("DELETE FROM options WHERE question_id = ?")->execute([$questionId]);

                foreach ($optionsText as $idx => $optText) {
                    $optText = cleanStr($optText);
                    if ($optText === '') continue;

                    // Determine correctness
                    $isCorrect = 0;
                    if ($qType === 'multiple_choice') {
                        $isCorrect = ((int)($correctMarker[0] ?? -1) === $idx) ? 1 : 0;
                    } else {
                        $isCorrect = isset($correctMarker[$idx]) ? 1 : 0;
                    }

                    if ($isCorrect) $hasCorrect = true;

                    $insOpt = $db->prepare("
                        INSERT INTO options (question_id, option_text, is_correct, sort_order)
                        VALUES (?, ?, ?, ?)
                    ");
                    $insOpt->execute([$questionId, $optText, $isCorrect, $insertedCount]);
                    $insertedCount++;
                }

                if ($insertedCount < 2) {
                    throw new Exception("A multiple-choice or select question must have at least 2 options.");
                }
                if (!$hasCorrect) {
                    throw new Exception("You must mark at least one correct option answer.");
                }
            } 
            
            elseif ($qType === 'true_false') {
                $correctVal = cleanStr($_POST['tf_correct'] ?? 'true');
                
                // Wipe old options
                $db->prepare("DELETE FROM options WHERE question_id = ?")->execute([$questionId]);

                // Insert 'True' option
                $insOpt = $db->prepare("INSERT INTO options (question_id, option_text, is_correct, sort_order) VALUES (?, 'True', ?, 0)");
                $insOpt->execute([$questionId, ($correctVal === 'true' ? 1 : 0)]);

                // Insert 'False' option
                $insOpt = $db->prepare("INSERT INTO options (question_id, option_text, is_correct, sort_order) VALUES (?, 'False', ?, 1)");
                $insOpt->execute([$questionId, ($correctVal === 'false' ? 1 : 0)]);
            }

            $db->commit();

            $_SESSION['flash_msg'] = "Question and choices updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: manage_quiz.php?quiz_id=" . $quizId);
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action: CASCADE DELETE QUESTION
        // ──────────────────────────────────────────────────
        elseif ($action === 'delete_question') {
            $questionId = isset($_POST['question_id']) ? (int)$_POST['question_id'] : 0;

            $checkQ = $db->prepare("SELECT COUNT(*) FROM questions WHERE id = ? AND quiz_id = ?");
            $checkQ->execute([$questionId, $quizId]);
            if ((int)$checkQ->fetchColumn() === 0) {
                throw new Exception("Unauthorized delete request.");
            }

            $delete = $db->prepare("DELETE FROM questions WHERE id = ? LIMIT 1");
            $delete->execute([$questionId]);

            $_SESSION['flash_msg'] = "Question deleted successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: manage_quiz.php?quiz_id=" . $quizId);
            exit();
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// Pull Session Flash Messages
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH ALL QUESTIONS & ACCUMULATED SCORING
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("SELECT * FROM questions WHERE quiz_id = ? ORDER BY sort_order ASC, id ASC");
$stmt->execute([$quizId]);
$questionsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$accumulatedMarks = 0;
foreach ($questionsList as $ql) {
    $accumulatedMarks += (int)$ql['marks'];
}

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- ROADMAP BREADCRUMB -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #1a202c;">Manage Quiz Catalog</h4>
            <p class="text-muted small mb-0">Unit: <strong><?php echo htmlspecialchars($quiz['unit_code'] . ' - ' . $quiz['unit_title']); ?></strong></p>
        </div>
        <div class="text-end d-flex gap-2">
            <span class="badge bg-light text-dark d-flex align-items-center" style="font-size:0.85rem; border:1px solid #cbd5e1;">
                Quiz Weight: <?php echo $accumulatedMarks; ?> / <?php echo (int)$quiz['total_marks']; ?> Marks
            </span>
            
            <!-- FIXED: Added shortcut to view dynamic student submissions feed -->
            <a href="quiz_results.php?quiz_id=<?php echo $quizId; ?>" class="btn btn-outline-success">
                <i class="fas fa-poll me-1"></i> View Submissions
            </a>

            <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editQuizModal">
                <i class="fas fa-cog me-1"></i> Quiz Settings
            </button>
            <a href="create_questions.php?quiz_id=<?php echo $quizId; ?>" class="btn btn-primary">
                <i class="fas fa-plus me-1"></i> Add Question
            </a>
        </div>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Weight warning indicator -->
    <?php if ($accumulatedMarks !== (int)$quiz['total_marks']): ?>
        <div class="alert alert-warning mb-4">
            <i class="fas fa-exclamation-triangle me-2"></i><strong>Scoring weight mismatch:</strong> The combined weight of your questions (<strong><?php echo $accumulatedMarks; ?> marks</strong>) does not equal the quiz's defined maximum limit (<strong><?php echo (int)$quiz['total_marks']; ?> marks</strong>). Please adjust your question marks or quiz settings to ensure grading consistency.
        </div>
    <?php endif; ?>

    <!-- QUESTIONS LIST PANEL -->
    <div class="content-card">
        <div class="card-header">
            <h5><i class="fas fa-list-ol me-2"></i>Active Questions Pool (<?php echo count($questionsList); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (empty($questionsList)): ?>
                <div class="text-center text-muted py-5">
                    <i class="far fa-question-circle fa-3x mb-2" style="color: #cbd5e1;"></i>
                    <h6>No Questions Inside This Test Sheet</h6>
                    <p class="small mb-3">Click "Add Question" to begin adding questions.</p>
                    <a href="create_questions.php?quiz_id=<?php echo $quizId; ?>" class="btn btn-primary btn-sm">Add First Question</a>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($questionsList as $index => $q): ?>
                        <div class="col-12">
                            <div class="p-3 border rounded bg-white position-relative" style="box-shadow: 0 1px 8px rgba(0,0,0,0.02);">
                                <!-- Floating Actions -->
                                <div style="position: absolute; top: 12px; right: 12px;" class="d-flex gap-2">
                                    <button class="btn btn-sm btn-outline-primary btn-edit-question" data-id="<?php echo $q['id']; ?>" title="Edit Question">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this question?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="action" value="delete_question">
                                        <input type="hidden" name="question_id" value="<?php echo $q['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Question">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>

                                <div class="pe-5">
                                    <span class="badge bg-secondary mb-1" style="font-size:0.7rem;"><?php echo ucfirst(str_replace('_', ' ', $q['question_type'])); ?></span>
                                    <span class="badge bg-light text-dark font-weight-bold border" style="font-size:0.7rem;"><?php echo (int)$q['marks']; ?> Marks</span>
                                    
                                    <div class="mt-2 mb-2" style="font-weight: 700; color: #2d3748; font-size: 1rem;">
                                        Q<?php echo $index + 1; ?>. <?php echo htmlspecialchars($q['question_text']); ?>
                                    </div>

                                    <!-- Render option previews -->
                                    <?php if ($q['question_type'] === 'multiple_choice' || $q['question_type'] === 'multiple_select' || $q['question_type'] === 'true_false'): 
                                        $optStmt = $db->prepare("SELECT * FROM options WHERE question_id = ? ORDER BY sort_order ASC");
                                        $optStmt->execute([$q['id']]);
                                        $opts = $optStmt->fetchAll(PDO::FETCH_ASSOC);
                                    ?>
                                        <div class="mt-2 ms-3 border-start ps-3" style="font-size: 0.88rem;">
                                            <?php foreach ($opts as $o): ?>
                                                <div class="py-1">
                                                    <?php if ($o['is_correct']): ?>
                                                        <i class="fas fa-check-circle text-success me-1"></i> <strong class="text-success"><?php echo htmlspecialchars($o['option_text']); ?></strong>
                                                    <?php else: ?>
                                                        <i class="far fa-circle text-muted me-1"></i> <span class="text-muted"><?php echo htmlspecialchars($o['option_text']); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Explanations and Hints -->
                                    <?php if ($q['explanation'] || $q['hint']): ?>
                                        <div class="mt-3 pt-2 border-top d-flex gap-4 text-muted" style="font-size: 0.78rem;">
                                            <?php if ($q['explanation']): ?>
                                                <div><i class="fas fa-info-circle me-1 text-primary"></i><strong>Explanation:</strong> <?php echo htmlspecialchars($q['explanation']); ?></div>
                                            <?php endif; ?>
                                            <?php if ($q['hint']): ?>
                                                <div><i class="far fa-lightbulb me-1 text-warning"></i><strong>Hint:</strong> <?php echo htmlspecialchars($q['hint']); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL 1: EDIT QUIZ METADATA SETTINGS
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editQuizModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Quiz Settings</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="editQuizForm" method="POST" action="manage_quiz.php?quiz_id=<?php echo $quizId; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="update_quiz_meta">

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Quiz Title *</label>
                            <input class="form-control" name="title" value="<?php echo htmlspecialchars($quiz['title']); ?>" required maxlength="255">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="2"><?php echo htmlspecialchars($quiz['description'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Student Instructions</label>
                            <textarea class="form-control" name="instructions" rows="2"><?php echo htmlspecialchars($quiz['instructions'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Total Marks *</label>
                            <input type="number" class="form-control" name="total_marks" id="metaTotal" value="<?php echo (int)$quiz['total_marks']; ?>" min="1" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Passing Marks *</label>
                            <input type="number" class="form-control" name="passing_marks" id="metaPassing" value="<?php echo (int)$quiz['passing_marks']; ?>" min="0" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Duration Limit (Mins)</label>
                            <input type="number" class="form-control" name="duration_mins" value="<?php echo (int)$quiz['duration'] ?: ''; ?>" placeholder="No limit">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Max Attempts *</label>
                            <input type="number" class="form-control" name="max_attempts" value="<?php echo (int)$quiz['max_attempts']; ?>" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Window Opening</label>
                            <input type="datetime-local" class="form-control" name="start_date" value="<?php echo $quiz['start_date'] ? date('Y-m-d\TH:i', strtotime($quiz['start_date'])) : ''; ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Window Closing</label>
                            <input type="datetime-local" class="form-control" name="end_date" value="<?php echo $quiz['end_date'] ? date('Y-m-d\TH:i', strtotime($quiz['end_date'])) : ''; ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Proctoring Tab Violations *</label>
                            <input type="number" class="form-control" name="max_violations" value="<?php echo (int)$quiz['max_violations']; ?>" min="1" required>
                        </div>

                        <!-- Option Controls Switches -->
                        <div class="col-12 py-3 border-top">
                            <h6 style="font-weight: 700; color: #4a5568;" class="mb-3">Evaluation Controls</h6>
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="shuffle_questions" id="sh_q" <?php echo $quiz['shuffle_questions'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label font-weight-bold" for="sh_q">Shuffle Questions</label>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="shuffle_options" id="sh_o" <?php echo $quiz['shuffle_options'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label font-weight-bold" for="sh_o">Shuffle Options</label>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="show_correct_answers" id="sh_a" <?php echo $quiz['show_correct_answers'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label font-weight-bold" for="sh_a">Reveal Answers Post-Test</label>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="show_score_immediately" id="sh_s" <?php echo $quiz['show_score_immediately'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label font-weight-bold" for="sh_s">Instant Grade Display</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="editQuizForm" class="btn btn-primary">Save Settings</button>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL 2: INTERACTIVE QUESTIONS & OPTIONS EDITOR (Strict Dynamic JSON)
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editQuestionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Question</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="modalAlertPlaceholder" class="small text-danger"></div>
                <form id="editQuestionForm" method="POST" action="manage_quiz.php?quiz_id=<?php echo $quizId; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="update_question">
                    <input type="hidden" name="question_id" id="edit_question_id">

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Question Type</label>
                            <input class="form-control font-weight-bold" id="edit_type_display" readonly style="background-color: #f1f5f9; text-transform: capitalize;">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label font-weight-bold">Marks *</label>
                            <input type="number" class="form-control" name="marks" id="edit_marks" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Penalty Marks</label>
                            <input type="number" class="form-control" name="negative_marks" id="edit_negative" min="0" step="0.25">
                        </div>
                        <div class="col-12">
                            <label class="form-label font-weight-bold">Question Description Text *</label>
                            <textarea class="form-control" name="question_text" id="edit_text" rows="3" required></textarea>
                        </div>

                        <!-- Interactive Options Shell (Dynamically populated by JS) -->
                        <div class="col-12" id="editOptionsContainer" style="display:none;">
                            <h6 class="mb-3 font-weight-bold text-secondary border-bottom pb-2">Choices / Options</h6>
                            <div id="editOptionsShell"></div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Explanation</label>
                            <textarea class="form-control" name="explanation" id="edit_explanation" rows="2"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Hint</label>
                            <textarea class="form-control" name="hint" id="edit_hint" rows="2"></textarea>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="editQuestionForm" class="btn btn-primary">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CLIENT-SIDE MODAL COMPILER SCRIPTS (With Dynamic Node Rendering)
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const metaTotal = document.getElementById("metaTotal");
    const metaPassing = document.getElementById("metaPassing");

    // Dynamic Slider limits checking for Metadata settings modal
    metaTotal.addEventListener("change", function() {
        const total = parseInt(this.value) || 100;
        if (total <= 0) this.value = 100;
        if (parseInt(metaPassing.value) > total) metaPassing.value = total;
    });
    metaPassing.addEventListener("change", function() {
        const total = parseInt(metaTotal.value) || 100;
        const passing = parseInt(this.value) || 0;
        if (passing < 0) this.value = 0;
        if (passing > total) this.value = total;
    });

    // ──────────────────────────────────────────────────────────
    // AJAX ASSISTANT: FETCH QUESTION METRICS & LOAD INTERACTIVE FORMS
    // ──────────────────────────────────────────────────────────
    document.querySelectorAll(".btn-edit-question").forEach(btn => {
        btn.addEventListener("click", function() {
            const questionId = this.getAttribute("data-id");
            const alertPlaceholder = document.getElementById("modalAlertPlaceholder");
            alertPlaceholder.textContent = ""; // Clear errors

            fetch(`manage_quiz.php?quiz_id=<?php echo $quizId; ?>&action=get_question_details&question_id=${questionId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const q = data.question;
                        const opts = data.options;

                        // 1. Populate base fields
                        document.getElementById("edit_question_id").value = q.id;
                        document.getElementById("edit_type_display").value = q.question_type.replace(/_/g, ' ');
                        document.getElementById("edit_marks").value = q.marks;
                        document.getElementById("edit_negative").value = q.negative_marks;
                        document.getElementById("edit_text").value = q.question_text;
                        document.getElementById("edit_explanation").value = q.explanation || "";
                        document.getElementById("edit_hint").value = q.hint || "";

                        // 2. Build options dynamically inside the shell
                        const container = document.getElementById("editOptionsContainer");
                        const shell = document.getElementById("editOptionsShell");
                        shell.innerHTML = ""; // Clear old fields

                        if (q.question_type === 'multiple_choice' || q.question_type === 'multiple_select') {
                            container.style.display = "block";
                            
                            opts.forEach((o, index) => {
                                const inputType = (q.question_type === 'multiple_choice') ? 'radio' : 'checkbox';
                                const inputName = (q.question_type === 'multiple_choice') ? 'is_correct[]' : `is_correct[${index}]`;
                                const isChecked = (parseInt(o.is_correct) === 1) ? 'checked' : '';

                                const optRow = `
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-auto">
                                            <input type="${inputType}" class="form-check-input" name="${inputName}" value="${index}" ${isChecked} id="editCorrect_${index}">
                                        </div>
                                        <div class="col">
                                            <input class="form-control option-input-text" name="option_text[${index}]" value="${escapeHtml(o.option_text)}" required maxlength="255">
                                        </div>
                                    </div>
                                `;
                                shell.innerHTML += optRow;
                            });
                        } 
                        
                        else if (q.question_type === 'true_false') {
                            container.style.display = "block";
                            
                            // Find which boolean state is flagged as correct
                            const isTrueCorrect = opts.some(o => o.option_text === 'True' && parseInt(o.is_correct) === 1);
                            
                            const optRow = `
                                <div class="d-flex gap-4">
                                    <div class="form-check">
                                        <input type="radio" class="form-check-input" name="tf_correct" value="true" ${isTrueCorrect ? 'checked' : ''} id="editTfTrue">
                                        <label class="form-check-label font-weight-bold text-success" for="editTfTrue">True is correct</label>
                                    </div>
                                    <div class="form-check">
                                        <input type="radio" class="form-check-input" name="tf_correct" value="false" ${!isTrueCorrect ? 'checked' : ''} id="editTfFalse">
                                        <label class="form-check-label font-weight-bold text-danger" for="editTfFalse">False is correct</label>
                                    </div>
                                </div>
                            `;
                            shell.innerHTML += optRow;
                        } 
                        
                        else {
                            // Free text (short answer/essay) has no predetermined choices
                            container.style.display = "none";
                        }

                        // Open the Edit Question Modal
                        const editModalEl = document.getElementById("editQuestionModal");
                        const modal = bootstrap.Modal.getOrCreateInstance(editModalEl);
                        modal.show();

                    } else {
                        alert("Could not load details: " + data.message);
                    }
                })
                .catch(() => {
                    alert("Network error while loading question details.");
                });
        });
    });

    function escapeHtml(str) {
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>