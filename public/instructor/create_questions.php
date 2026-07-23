<?php
// ══════════════════════════════════════════════════════════════
//  instructor/create_questions.php  –  Quiz Question Builder
//  - Interactive, dynamic options interface for multiple assessment types
//  - Secure transactions, automatic cleanup, and anti-IDOR checks
//  - Tracks question weights against defined quiz marks limits
// ══════════════════════════════════════════════════════════════

$pageTitle = "Manage Questions - TSMHS LMS";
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
//  POST CONTROLLER: WRITE QUESTIONS & AUTOMATE OPTIONS INSERTS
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
        // Action: ADD NEW QUESTION (With transactional safety)
        // ──────────────────────────────────────────────────
        if ($action === 'add_question') {
            $questionText = cleanStr($_POST['question_text'] ?? '');
            $questionType = cleanStr($_POST['question_type'] ?? 'multiple_choice');
            $marks = isset($_POST['marks']) ? (int)$_POST['marks'] : 1;
            $negativeMarks = isset($_POST['negative_marks']) ? (float)$_POST['negative_marks'] : 0.00;
            $explanation = cleanStr($_POST['explanation'] ?? '');
            $hint = cleanStr($_POST['hint'] ?? '');

            if ($questionText === '') {
                throw new Exception("Question description text is required.");
            }
            if ($marks <= 0) {
                throw new Exception("Marks must be a positive integer.");
            }

            // Start safe transaction block
            $db->beginTransaction();

            // 1. Insert base question details
            $insQuest = $db->prepare("
                INSERT INTO questions (quiz_id, question_text, question_type, marks, negative_marks, explanation, hint)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $insQuest->execute([$quizId, $questionText, $questionType, $marks, $negativeMarks, $explanation, $hint]);
            $questionId = $db->lastInsertId();

            // 2. Process option inserts based on Question Type
            if ($questionType === 'multiple_choice' || $questionType === 'multiple_select') {
                $optionsText = $_POST['option_text'] ?? [];
                $correctMarker = $_POST['is_correct'] ?? []; // Array of markers
                
                $hasCorrect = false;
                $insertedCount = 0;

                foreach ($optionsText as $idx => $optText) {
                    $optText = cleanStr($optText);
                    if ($optText === '') continue; // Skip blank inputs

                    // Determine correct state
                    $isCorrect = 0;
                    if ($questionType === 'multiple_choice') {
                        // Radio index check
                        $isCorrect = ((int)($correctMarker[0] ?? -1) === $idx) ? 1 : 0;
                    } else {
                        // Checkbox key-value check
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
            
            elseif ($questionType === 'true_false') {
                $correctVal = cleanStr($_POST['tf_correct'] ?? 'true');
                
                // Insert 'True' option
                $insOpt = $db->prepare("INSERT INTO options (question_id, option_text, is_correct, sort_order) VALUES (?, 'True', ?, 0)");
                $insOpt->execute([$questionId, ($correctVal === 'true' ? 1 : 0)]);

                // Insert 'False' option
                $insOpt = $db->prepare("INSERT INTO options (question_id, option_text, is_correct, sort_order) VALUES (?, 'False', ?, 1)");
                $insOpt->execute([$questionId, ($correctVal === 'false' ? 1 : 0)]);
            }

            // Commit changes
            $db->commit();

            $_SESSION['flash_msg'] = "Question added successfully!";
            $_SESSION['flash_type'] = "success";
            header("Location: create_questions.php?quiz_id=" . $quizId);
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action: CASCADE DELETE QUESTION
        // ──────────────────────────────────────────────────
        elseif ($action === 'delete_question') {
            $questionId = isset($_POST['question_id']) ? (int)$_POST['question_id'] : 0;

            // Security check: Verify question belongs to this quiz
            $checkQ = $db->prepare("SELECT COUNT(*) FROM questions WHERE id = ? AND quiz_id = ?");
            $checkQ->execute([$questionId, $quizId]);
            if ((int)$checkQ->fetchColumn() === 0) {
                throw new Exception("Unauthorized delete request.");
            }

            // Delete record (Options are linked via CASCADE constraints and delete automatically)
            $delete = $db->prepare("DELETE FROM questions WHERE id = ? LIMIT 1");
            $delete->execute([$questionId]);

            $_SESSION['flash_msg'] = "Question deleted successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: create_questions.php?quiz_id=" . $quizId);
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
//  DATA RESOLUTION: RETRIEVE EXISTING QUESTIONS & COMPUTE SUMS
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("SELECT * FROM questions WHERE quiz_id = ? ORDER BY sort_order ASC, id ASC");
$stmt->execute([$quizId]);
$questionsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate current total accumulated marks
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
            <h4 class="mb-1" style="font-weight: 700; color: #1a202c;">Manage Quiz Questions</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.85rem;">
                    <li class="breadcrumb-item"><a href="quizzes.php" class="text-decoration-none">My Quizzes</a></li>
                    <li class="breadcrumb-item active" aria-current="page"><?php echo htmlspecialchars($quiz['title']); ?></li>
                </ol>
            </nav>
        </div>
        <div class="text-end d-flex gap-2">
            <span class="badge bg-light text-dark d-flex align-items-center" style="font-size:0.85rem; border:1px solid #cbd5e1;">
                Quiz Weight: <?php echo $accumulatedMarks; ?> / <?php echo (int)$quiz['total_marks']; ?> Marks
            </span>
            <a href="quizzes.php" class="btn btn-outline-secondary">
                <i class="fas fa-check-double me-1"></i> Finish and Exit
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
    <?php if ($accumulatedMarks > (int)$quiz['total_marks']): ?>
        <div class="alert alert-warning mb-4">
            <i class="fas fa-exclamation-triangle me-2"></i><strong>Accumulated weight warning:</strong> The combined weight of your questions (<strong><?php echo $accumulatedMarks; ?> marks</strong>) exceeds the quiz's defined maximum limit (<strong><?php echo (int)$quiz['total_marks']; ?> marks</strong>). Students will be graded out of a maximum of <?php echo (int)$quiz['total_marks']; ?>.
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- LEFT: QUESTION BUILDER FORM -->
        <div class="col-lg-6">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5><i class="fas fa-plus-circle me-2"></i>Create Question</h5>
                </div>
                <div class="card-body">
                    <form id="addQuestionForm" method="POST" action="create_questions.php">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="action" value="add_question">
                        <input type="hidden" name="quiz_id" value="<?php echo $quizId; ?>">

                        <div class="row g-3">
                            <!-- Question Type Selector -->
                            <div class="col-md-6">
                                <label class="form-label font-weight-bold">Question Type *</label>
                                <select class="form-select" name="question_type" id="typeSelect" required>
                                    <option value="multiple_choice" selected>Multiple Choice (Single Answer)</option>
                                    <option value="multiple_select">Multiple Select (Checkboxes)</option>
                                    <option value="true_false">True / False</option>
                                    <option value="short_answer">Short Answer (Manual Grade)</option>
                                    <option value="essay">Essay / Free Text</option>
                                </select>
                            </div>

                            <!-- Question Marks Weight -->
                            <div class="col-md-3">
                                <label class="form-label font-weight-bold">Marks *</label>
                                <input type="number" class="form-control" name="marks" min="1" value="2" required>
                            </div>

                            <!-- Negative Marks -->
                            <div class="col-md-3">
                                <label class="form-label">Penalty Marks</label>
                                <input type="number" class="form-control" name="negative_marks" min="0" step="0.25" value="0.00" placeholder="0.00">
                            </div>

                            <!-- Question Text -->
                            <div class="col-12">
                                <label class="form-label font-weight-bold">Question Description Text *</label>
                                <textarea class="form-control" name="question_text" rows="3" required placeholder="Type the question details..."></textarea>
                            </div>

                            <!-- ── DYNAMIC OPTIONS INPUTS ── -->
                            <div class="col-12" id="optionsContainer">
                                <h6 class="mb-3 font-weight-bold text-secondary border-bottom pb-2">Choices / Options</h6>
                                
                                <!-- Multiple Choice Structure (Default) -->
                                <div id="optionsMultiple">
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-auto">
                                            <input type="radio" class="form-check-input" name="is_correct[]" value="0" checked id="correctRadio0">
                                        </div>
                                        <div class="col">
                                            <input class="form-control option-input-text" name="option_text[0]" placeholder="Option A" required>
                                        </div>
                                    </div>
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-auto">
                                            <input type="radio" class="form-check-input" name="is_correct[]" value="1" id="correctRadio1">
                                        </div>
                                        <div class="col">
                                            <input class="form-control option-input-text" name="option_text[1]" placeholder="Option B" required>
                                        </div>
                                    </div>
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-auto">
                                            <input type="radio" class="form-check-input" name="is_correct[]" value="2" id="correctRadio2">
                                        </div>
                                        <div class="col">
                                            <input class="form-control option-input-text" name="option_text[2]" placeholder="Option C (Optional)">
                                        </div>
                                    </div>
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-auto">
                                            <input type="radio" class="form-check-input" name="is_correct[]" value="3" id="correctRadio3">
                                        </div>
                                        <div class="col">
                                            <input class="form-control option-input-text" name="option_text[3]" placeholder="Option D (Optional)">
                                        </div>
                                    </div>
                                </div>

                                <!-- True / False Structure (Hidden by default) -->
                                <div id="optionsTF" style="display:none;">
                                    <div class="d-flex gap-4">
                                        <div class="form-check">
                                            <input type="radio" class="form-check-input" name="tf_correct" value="true" checked id="tfTrue">
                                            <label class="form-check-label font-weight-bold text-success" for="tfTrue">True is correct</label>
                                        </div>
                                        <div class="form-check">
                                            <input type="radio" class="form-check-input" name="tf_correct" value="false" id="tfFalse">
                                            <label class="form-check-label font-weight-bold text-danger" for="tfFalse">False is correct</label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Explanation -->
                            <div class="col-md-6">
                                <label class="form-label">Explanation (Revealed Post-Test)</label>
                                <textarea class="form-control" name="explanation" rows="2" placeholder="e.g. Correct because Gastrointestinal tracts..."></textarea>
                            </div>

                            <!-- Hint -->
                            <div class="col-md-6">
                                <label class="form-label">Student Hint</label>
                                <textarea class="form-control" name="hint" rows="2" placeholder="Brief visual hint..."></textarea>
                            </div>

                            <!-- Submission buttons -->
                            <div class="col-12 pt-3 border-top text-end">
                                <button type="submit" class="btn btn-primary"><i class="fas fa-plus me-1"></i> Save and Add Next</button>
                            </div>

                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- RIGHT: EXISTING QUESTIONS DIRECTORY -->
        <div class="col-lg-6">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5><i class="fas fa-list-ol me-2"></i>Added Questions (<?php echo count($questionsList); ?>)</h5>
                </div>
                <div class="card-body" style="max-height: 520px; overflow-y: auto;">
                    <?php if (empty($questionsList)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="far fa-question-circle fa-2x mb-2" style="color: #cbd5e1;"></i>
                            <h6>No Questions Added Yet</h6>
                            <p class="small">Use the left form to append your first evaluation question.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($questionsList as $index => $q): ?>
                            <div class="p-3 mb-3 border rounded bg-light position-relative">
                                <!-- Delete Button -->
                                <form method="POST" action="" style="position: absolute; top: 12px; right: 12px;" onsubmit="return confirm('Are you sure you want to delete this question?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                    <input type="hidden" name="action" value="delete_question">
                                    <input type="hidden" name="question_id" value="<?php echo $q['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Question">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>

                                <div class="pe-4">
                                    <div class="badge bg-secondary mb-1" style="font-size:0.7rem;"><?php echo ucfirst(str_replace('_', ' ', $q['question_type'])); ?></div>
                                    <span class="badge bg-light text-dark font-weight-bold border" style="font-size:0.7rem;"><?php echo (int)$q['marks']; ?> Marks</span>
                                    
                                    <div class="mt-2" style="font-weight: 700; color: #2d3748;">
                                        Q<?php echo $index + 1; ?>. <?php echo htmlspecialchars($q['question_text']); ?>
                                    </div>

                                    <!-- Render option previews if multiple choice -->
                                    <?php if ($q['question_type'] === 'multiple_choice' || $q['question_type'] === 'multiple_select' || $q['question_type'] === 'true_false'): 
                                        $optStmt = $db->prepare("SELECT * FROM options WHERE question_id = ? ORDER BY sort_order ASC");
                                        $optStmt->execute([$q['id']]);
                                        $opts = $optStmt->fetchAll(PDO::FETCH_ASSOC);
                                    ?>
                                        <div class="mt-2 ms-3 border-start ps-2" style="font-size: 0.85rem;">
                                            <?php foreach ($opts as $o): ?>
                                                <div class="py-1">
                                                    <?php if ($o['is_correct']): ?>
                                                        <i class="fas fa-check-circle text-success me-1"></i> <strong class="text-success"><?php echo htmlspecialchars($o['option_text']); ?></strong>
                                                    <?php else: ?>
                                                        <i class="far fa-circle text-muted me-1"></i> <?php echo htmlspecialchars($o['option_text']); ?>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CLIENT-SIDE INTERACTIVE DYNAMIC TYPE-SWITCH CONTROLLER
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const typeSelect = document.getElementById("typeSelect");
    const optionsContainer = document.getElementById("optionsContainer");
    const optionsMultiple = document.getElementById("optionsMultiple");
    const optionsTF = document.getElementById("optionsTF");

    // Dynamic Option Form Switcher
    typeSelect.addEventListener("change", function () {
        const type = this.value;

        if (type === "multiple_choice") {
            optionsContainer.style.display = "block";
            optionsMultiple.style.display = "block";
            optionsTF.style.display = "none";
            
            // Re-enforce single choice (Radio Inputs)
            document.querySelectorAll("#optionsMultiple input[type='checkbox']").forEach(el => {
                el.type = "radio";
                el.name = "is_correct[]";
            });
            
            // Re-enforce required states
            document.querySelectorAll(".option-input-text").forEach((el, index) => {
                if (index < 2) el.required = true;
            });
        } 
        
        else if (type === "multiple_select") {
            optionsContainer.style.display = "block";
            optionsMultiple.style.display = "block";
            optionsTF.style.display = "none";
            
            // Convert choices selectors to Checkboxes for multiple-select compatibility
            document.querySelectorAll("#optionsMultiple input[type='radio']").forEach((el, index) => {
                el.type = "checkbox";
                el.name = `is_correct[${index}]`;
            });

            document.querySelectorAll(".option-input-text").forEach((el, index) => {
                if (index < 2) el.required = true;
            });
        } 
        
        else if (type === "true_false") {
            optionsContainer.style.display = "block";
            optionsMultiple.style.display = "none";
            optionsTF.style.display = "block";
            
            // Remove text required states
            document.querySelectorAll(".option-input-text").forEach(el => {
                el.required = false;
            });
        } 
        
        else {
            // Free text types (short answer/essay) have no predetermined choices
            optionsContainer.style.display = "none";
            document.querySelectorAll(".option-input-text").forEach(el => {
                el.required = false;
            });
        }
    });
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>