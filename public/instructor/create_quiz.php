<?php
// ══════════════════════════════════════════════════════════════
//  instructor/create_quiz.php  –  Create New Quiz (FINAL)
//  - Dynamic AJAX cascading dropdowns for module catalog select
//  - Fully secured file processing, routes, and CSRF token bounds
//  - Restricts operations strictly to instructor's allocated units
// ══════════════════════════════════════════════════════════════

$pageTitle = "Create Quiz - TSMHS LMS";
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

// ══════════════════════════════════════════════════════════════
//  DYNAMIC AJAX LISTENER: FETCH MODULES ON UNIT SELECT
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] === 'get_modules') {
    header('Content-Type: application/json');
    try {
        $courseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

        // Security check: Verify that this course actually belongs to this instructor
        $chk = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $chk->execute([$courseId, $instructorId]);
        if ((int)$chk->fetchColumn() === 0) {
            throw new Exception("Unauthorized access.");
        }

        $stmt = $db->prepare("SELECT id, title FROM course_modules WHERE course_id = ? AND is_published = 1 ORDER BY sort_order ASC");
        $stmt->execute([$courseId]);
        $modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'modules' => $modules
        ]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS QUIZ INSERTION
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;
        $moduleId = isset($_POST['module_id']) && (int)$_POST['module_id'] > 0 ? (int)$_POST['module_id'] : null;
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
        $isPublished = isset($_POST['is_published']) ? 1 : 0;

        $startDate = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
        $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : null;

        // Validation checks
        if ($courseId <= 0) {
            throw new Exception("Please select an assigned class unit.");
        }
        if ($title === '') {
            throw new Exception("Quiz title is required.");
        }
        if ($totalMarks <= 0) {
            throw new Exception("Total marks must be greater than 0.");
        }
        if ($passingMarks < 0 || $passingMarks > $totalMarks) {
            throw new Exception("Passing marks must be between 0 and $totalMarks.");
        }

        // Security check: Verify that this course belongs to this instructor (Anti-IDOR)
        $checkCourse = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $checkCourse->execute([$courseId, $instructorId]);
        if ((int)$checkCourse->fetchColumn() === 0) {
            throw new Exception("Unauthorized unit selection.");
        }

        // Verify module ownership if selected
        if ($moduleId !== null) {
            $checkMod = $db->prepare("SELECT COUNT(*) FROM course_modules WHERE id = ? AND course_id = ?");
            $checkMod->execute([$moduleId, $courseId]);
            if ((int)$checkMod->fetchColumn() === 0) {
                throw new Exception("Invalid module selected.");
            }
        }

        // Date sanity checks
        if ($startDate && $endDate && strtotime($startDate) > strtotime($endDate)) {
            throw new Exception("Closing date cannot be set before the opening date.");
        }

        // Execute Database Insertion
        $sql = "
            INSERT INTO quizzes (
                user_id, course_id, module_id, title, description, instructions, 
                total_marks, passing_marks, pass_mark, duration, max_attempts, max_violations,
                shuffle_questions, shuffle_options, show_correct_answers, show_score_immediately, 
                is_published, start_date, end_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $instructorId, $courseId, $moduleId, $title, $description, $instructions,
            $totalMarks, $passingMarks, $passingMarks, $duration, $maxAttempts, $maxViolations,
            $shuffleQuestions, $shuffleOptions, $showCorrectAnswers, $showScoreImmediately,
            $isPublished, $startDate, $endDate
        ]);

        $newQuizId = $db->lastInsertId();

        $_SESSION['flash_msg'] = "Quiz '$title' created successfully! You can now append questions.";
        $_SESSION['flash_type'] = "success";
        
        // Redirect directly to question builder interface for seamless UX
        header("Location: create_questions.php?quiz_id=" . $newQuizId);
        exit();

    } catch (Exception $e) {
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: ASSIGNED CLASSES
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT c.id AS course_id, c.title AS course_title, u.code AS unit_code
    FROM courses c
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC
");
$stmt->execute([$instructorId]);
$myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-plus-circle me-2"></i>Create New Quiz</h5>
                <p class="text-muted small mb-0">Establish a new test sheet, customize evaluation parameters, constraints, and release timelines</p>
            </div>
            <a href="quizzes.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to Quizzes
            </a>
        </div>
        <div class="card-body">
            
            <!-- Alert Banner System -->
            <?php if ($msg !== ''): ?>
                <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($msg); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Form Frame (Form bounds structurally unified) -->
            <form id="createQuizForm" method="POST" action="create_quiz.php">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div class="row g-3">
                    <!-- Course/Unit Selection -->
                    <div class="col-md-6">
                        <label class="form-label font-weight-bold">Assigned Unit Class *</label>
                        <select class="form-select" name="course_id" id="courseSelect" required>
                            <option value="">-- Choose Unit --</option>
                            <?php foreach ($myCourses as $mc): ?>
                                <option value="<?php echo $mc['course_id']; ?>">[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Dynamic Module Selection -->
                    <div class="col-md-6">
                        <label class="form-label">Course Module (Optional)</label>
                        <select class="form-select" name="module_id" id="moduleSelect" disabled>
                            <option value="">-- Select a unit first --</option>
                        </select>
                    </div>

                    <!-- Quiz Title -->
                    <div class="col-12">
                        <label class="form-label">Quiz Title *</label>
                        <input class="form-control" name="title" maxlength="255" required placeholder="e.g., Mid-Term Assessment: Gastrointestinal Physiology">
                    </div>

                    <!-- Description -->
                    <div class="col-md-6">
                        <label class="form-label">Description / Summary</label>
                        <textarea class="form-control" name="description" rows="3" placeholder="Brief outline of test objectives..."></textarea>
                    </div>

                    <!-- Instructions -->
                    <div class="col-md-6">
                        <label class="form-label">Student Instructions</label>
                        <textarea class="form-control" name="instructions" rows="3" placeholder="e.g., Do not refresh your browser. All questions must be completed in order."></textarea>
                    </div>

                    <!-- Total Marks -->
                    <div class="col-md-3">
                        <label class="form-label">Total Marks *</label>
                        <input type="number" class="form-control" name="total_marks" id="totalMarks" min="1" value="100" required>
                    </div>

                    <!-- Passing Marks -->
                    <div class="col-md-3">
                        <label class="form-label">Passing Marks *</label>
                        <input type="number" class="form-control" name="passing_marks" id="passingMarks" min="0" value="50" required>
                    </div>

                    <!-- Duration -->
                    <div class="col-md-3">
                        <label class="form-label">Duration Limit (Minutes)</label>
                        <input type="number" class="form-control" name="duration_mins" min="1" placeholder="e.g., 60 (Empty for no limit)">
                    </div>

                    <!-- Max Attempts -->
                    <div class="col-md-3">
                        <label class="form-label">Maximum Attempts *</label>
                        <input type="number" class="form-control" name="max_attempts" min="1" value="1" required>
                    </div>

                    <!-- Opening Window -->
                    <div class="col-md-4">
                        <label class="form-label">Window Opening (Optional)</label>
                        <input type="datetime-local" class="form-control" name="start_date">
                    </div>

                    <!-- Closing Window -->
                    <div class="col-md-4">
                        <label class="form-label">Window Closing (Optional)</label>
                        <input type="datetime-local" class="form-control" name="end_date">
                    </div>

                    <!-- Proctoring Violations Threshold -->
                    <div class="col-md-4">
                        <label class="form-label">Max Browser Violations (Proctoring) *</label>
                        <input type="number" class="form-control" name="max_violations" min="1" value="3" required title="Maximum times a student is allowed to switch browser tabs before auto-submission triggers.">
                    </div>

                    <!-- Functional Parameter Toggles -->
                    <div class="col-12 py-3 border-top">
                        <h6 style="font-weight: 700; color: #4a5568;" class="mb-3"><i class="fas fa-sliders-h me-2"></i>Evaluation Controls & Proctoring Parameters</h6>
                        <div class="row g-3">
                            <div class="col-md-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="shuffle_questions" id="shuffle_questions">
                                    <label class="form-check-label font-weight-bold" for="shuffle_questions">Shuffle Questions</label>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="shuffle_options" id="shuffle_options">
                                    <label class="form-check-label font-weight-bold" for="shuffle_options">Shuffle Options</label>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_correct_answers" id="show_correct_answers" checked>
                                    <label class="form-check-label font-weight-bold" for="show_correct_answers">Reveal Answers Post-Test</label>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_score_immediately" id="show_score_immediately" checked>
                                    <label class="form-check-label font-weight-bold" for="show_score_immediately">Instant Grade Display</label>
                                </div>
                            </div>
                            <div class="col-md-3 mt-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_published" id="is_published">
                                    <label class="form-check-label font-weight-bold text-success" for="is_published">Publish Now (Draft if off)</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Submission buttons -->
                    <div class="col-12 pt-3 border-top text-end">
                        <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> Save and Add Questions</button>
                    </div>

                </div>
            </form>

        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CLIENT-SIDE INTERACTIVE DYNAMIC UNIT RELATIONSHIP LOADER
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const courseSelect = document.getElementById("courseSelect");
    const moduleSelect = document.getElementById("moduleSelect");
    const totalMarksInput = document.getElementById("totalMarks");
    const passingMarksInput = document.getElementById("passingMarks");
    
    // --- 1. DYNAMIC AJAX MODULE LOADER ---
    courseSelect.addEventListener("change", function () {
        const courseId = this.value;
        if (!courseId) {
            moduleSelect.innerHTML = '<option value="">-- Select a unit first --</option>';
            moduleSelect.disabled = true;
            return;
        }

        moduleSelect.innerHTML = '<option value="">Loading Modules...</option>';
        moduleSelect.disabled = true;

        fetch(`create_quiz.php?action=get_modules&course_id=${courseId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    let html = '<option value="">-- Optional Module --</option>';
                    data.modules.forEach(m => {
                        html += `<option value="${m.id}">${escapeHtml(m.title)}</option>`;
                    });
                    moduleSelect.innerHTML = html;
                    moduleSelect.disabled = false;
                } else {
                    moduleSelect.innerHTML = '<option value="">Could not load modules</option>';
                }
            })
            .catch(() => {
                moduleSelect.innerHTML = '<option value="">Network error</option>';
            });
    });

    // --- 2. DYNAMIC SLIDER VALUE SANITY NET ---
    totalMarksInput.addEventListener("change", function() {
        const total = parseInt(this.value) || 100;
        const passing = parseInt(passingMarksInput.value) || 0;
        
        // Ensures total marks is always positive
        if (total <= 0) {
            this.value = 100;
        }
        
        // Enforce boundary that passing marks cannot exceed the total marks threshold
        if (passing > total) {
            passingMarksInput.value = total;
        }
    });

    passingMarksInput.addEventListener("change", function() {
        const total = parseInt(totalMarksInput.value) || 100;
        const passing = parseInt(this.value) || 0;

        if (passing < 0) {
            this.value = 0;
        }
        if (passing > total) {
            this.value = total;
        }
    });

    // Helper to sanitize AJAX string outputs
    function escapeHtml(str) {
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>