<?php
// ══════════════════════════════════════════════════════════════
//  instructor/quiz_results.php  –  Quiz Attempts & Evaluation Desk
//  - Displays student attempts, completion times, and status indexes
//  - Interactive grading modal allows manual score entry & feedback
//  - Automatically synchronizes evaluated scores with the master Gradebook
//  - Strictly secured against cross-instructor IDOR modifications
// ══════════════════════════════════════════════════════════════

$pageTitle = "Quiz Results - TSMHS LMS";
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

// Retrieve and validate Quiz ID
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
//  POST CONTROLLER: PROCESS MANUAL GRADING & GRADEBOOK SYNC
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
        $submissionId = isset($_POST['submission_id']) ? (int)$_POST['submission_id'] : 0;

        // Action: MANUAL EVALUATION SAVE
        if ($action === 'grade_submission') {
            $score = isset($_POST['score']) ? (float)$_POST['score'] : 0.00;
            $feedback = cleanStr($_POST['feedback'] ?? '');

            // Verify submission belongs to this quiz
            $checkSub = $db->prepare("SELECT * FROM quiz_submissions WHERE id = ? AND quiz_id = ? LIMIT 1");
            $checkSub->execute([$submissionId, $quizId]);
            $sub = $checkSub->fetch(PDO::FETCH_ASSOC);

            if (!$sub) {
                throw new Exception("Access Denied: Submission record not found.");
            }

            if ($score < 0 || $score > (float)$quiz['total_marks']) {
                throw new Exception("Score must be between 0.00 and " . $quiz['total_marks'] . " marks.");
            }

            // Calculate percentage and passed state
            $percentage = ($score / (float)$quiz['total_marks']) * 100;
            $passed = ($score >= (float)$quiz['passing_marks']) ? 1 : 0;

            // Start atomic transaction
            $db->beginTransaction();

            // 1. Update the quiz_submissions record
            $upSub = $db->prepare("
                UPDATE quiz_submissions 
                SET score = ?, percentage = ?, passed = ?, status = 'graded', feedback = ?, graded_by = ?, graded_at = CURRENT_TIMESTAMP
                WHERE id = ? LIMIT 1
            ");
            $upSub->execute([$score, $percentage, $passed, ($feedback === '' ? null : $feedback), $instructorId, $submissionId]);

            // 2. AUTO-SYNC WITH GRADEBOOK
            // Find if this quiz is mapped inside grade_items
            $itemQuery = $db->prepare("SELECT id FROM grade_items WHERE item_type = 'quiz' AND item_id = ? LIMIT 1");
            $itemQuery->execute([$quizId]);
            $gradeItemId = $itemQuery->fetchColumn();

            if ($gradeItemId) {
                // Compile letter grade
                $letterGrade = 'F';
                if ($percentage >= 90) $letterGrade = 'A';
                elseif ($percentage >= 80) $letterGrade = 'B';
                elseif ($percentage >= 70) $letterGrade = 'C';
                elseif ($percentage >= 60) $letterGrade = 'D';

                // Insert or update the synchronized grade record
                $syncGrade = $db->prepare("
                    INSERT INTO grades (grade_item_id, student_id, score, percentage, letter_grade, graded_by, graded_at)
                    VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE 
                      score = VALUES(score), 
                      percentage = VALUES(percentage), 
                      letter_grade = VALUES(letter_grade), 
                      graded_by = VALUES(graded_by), 
                      graded_at = CURRENT_TIMESTAMP,
                      is_overridden = 0 -- Clears overrides to honor newly graded attempt
                ");
                $syncGrade->execute([$gradeItemId, $sub['student_id'], $score, $percentage, $letterGrade, $instructorId]);
            }

            $db->commit();

            $_SESSION['flash_msg'] = "Student submission graded and gradebook ledger synchronized successfully!";
            $_SESSION['flash_type'] = "success";
            header("Location: quiz_results.php?quiz_id=" . $quizId);
            exit();
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// Fetch dynamic Session Flash Messages
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH ALL ATTEMPTS & SUBMISSIONS
// ══════════════════════════════════════════════════════════════
$sql = "
    SELECT 
      qs.id AS submission_id,
      qs.attempt_number,
      qs.score,
      qs.percentage,
      qs.passed,
      qs.time_taken,
      qs.status,
      qs.submitted_at,
      qs.feedback,
      stud.first_name, 
      stud.last_name, 
      s.admission_no
    FROM quiz_submissions qs
    JOIN users stud ON stud.id = qs.student_id
    LEFT JOIN students s ON s.user_id = stud.id
    WHERE qs.quiz_id = ?
    ORDER BY qs.submitted_at DESC, stud.first_name ASC
";
$stmt = $db->prepare($sql);
$stmt->execute([$quizId]);
$submissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- ROADMAP BREADCRUMB -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #1a202c;">Quiz Submission Desk</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.85rem;">
                    <li class="breadcrumb-item"><a href="quizzes.php" class="text-decoration-none">My Quizzes</a></li>
                    <li class="breadcrumb-item"><a href="manage_quiz.php?quiz_id=<?php echo $quizId; ?>" class="text-decoration-none"><?php echo htmlspecialchars($quiz['title']); ?></a></li>
                    <li class="breadcrumb-item active" aria-current="page">Results</li>
                </ol>
            </nav>
        </div>
        <a href="manage_quiz.php?quiz_id=<?php echo $quizId; ?>" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Quiz Manager
        </a>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ATTEMPTS ROSTER CARD -->
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-user-check me-2"></i>Student Attempt Sheets</h5>
                <p class="text-muted small mb-0">Roster of student attempts, score logs, and grading status metrics for <strong><?php echo htmlspecialchars($quiz['title']); ?></strong></p>
            </div>
            <span class="badge bg-primary rounded-pill px-3 py-2" style="font-weight:700;"><?php echo (int)count($submissions); ?> Total Attempts</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Student Details</th>
                            <th class="text-center">Attempt Index</th>
                            <th class="text-center">Score Recorded</th>
                            <th class="text-center">Completion Time</th>
                            <th>Date Submitted</th>
                            <th>Grading Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($submissions as $s): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <!-- Fixed: Safe string index extraction for PHP 8.x compatibility -->
                                        <div class="avatar" style="width: 32px; height: 32px; font-size: 0.8rem;">
                                            <?php echo strtoupper(substr($s['first_name'] ?? 'S', 0, 1)); ?>
                                        </div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></strong>
                                            <br><small class="text-muted font-monospace" style="font-size:0.7rem;"><?php echo htmlspecialchars($s['admission_no'] ?? 'N/A'); ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center"><span class="badge bg-light text-dark font-weight-bold border">Attempt #<?php echo (int)$s['attempt_number']; ?></span></td>
                                <td class="text-center">
                                    <?php if ($s['status'] === 'submitted' || $s['status'] === 'graded'): ?>
                                        <strong><?php echo number_format($s['score'], 2); ?></strong> / <?php echo (int)$quiz['total_marks']; ?>
                                        <small class="text-muted d-block" style="font-size:0.7rem;"><?php echo number_format($s['percentage'], 1); ?>%</small>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($s['time_taken']): ?>
                                        <span class="small text-muted"><i class="far fa-clock me-1"></i><?php echo round($s['time_taken'] / 60); ?> mins</span>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($s['submitted_at']): ?>
                                        <?php echo date('M d, Y', strtotime($s['submitted_at'])); ?>
                                        <small class="text-muted d-block" style="font-size: 0.7rem;"><?php echo date('H:i A', strtotime($s['submitted_at'])); ?></small>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($s['status'] === 'graded'): ?>
                                        <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Graded</span>
                                        <?php if ($s['passed']): ?>
                                            <span class="badge bg-success-light text-success" style="font-size: 0.65rem;">Pass</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-light text-danger" style="font-size: 0.65rem;">Fail</span>
                                        <?php endif; ?>
                                    <?php elseif ($s['status'] === 'submitted'): ?>
                                        <span class="badge bg-warning text-dark"><i class="fas fa-exclamation-circle me-1"></i>Submitted</span>
                                    <?php elseif ($s['status'] === 'in_progress'): ?>
                                        <span class="badge bg-info"><i class="fas fa-spinner fa-spin me-1"></i>In Progress</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?php echo ucfirst(htmlspecialchars($s['status'])); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($s['status'] === 'submitted' || $s['status'] === 'graded'): ?>
                                        <button class="btn btn-sm btn-primary" 
                                                onclick="triggerGrading(<?php echo $s['submission_id']; ?>, '<?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?>', '<?php echo htmlspecialchars($s['admission_no'] ?? 'N/A'); ?>', <?php echo (float)$s['score']; ?>, '<?php echo htmlspecialchars($s['feedback'] ?? ''); ?>');">
                                            <i class="fas fa-edit me-1"></i> Review/Grade
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-secondary" disabled>Review/Grade</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- ══════════════════════════════════════════════════════════════
  EVALUATION AND MANUAL GRADING MODAL
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="gradingModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Evaluate Attempt</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="gradingForm" method="POST" action="quiz_results.php?quiz_id=<?php echo $quizId; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="grade_submission">
                    <input type="hidden" name="submission_id" id="modal_submission_id">

                    <div class="mb-3">
                        <label class="form-label">Student Name</label>
                        <input class="form-control font-weight-bold" id="modal_student_name" readonly style="background-color: #f1f5f9;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Admission Number</label>
                        <input class="form-control font-monospace" id="modal_student_adm" readonly style="background-color: #f1f5f9;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Evaluated Score / Marks *</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="score" id="modal_score" min="0" step="0.01" required>
                            <span class="input-group-text">/ <?php echo (int)$quiz['total_marks']; ?> Marks</span>
                        </div>
                        <div class="form-text text-muted">Passing threshold is <?php echo (int)$quiz['passing_marks']; ?> marks (<?php echo number_format(((int)$quiz['passing_marks'] / (int)$quiz['total_marks']) * 100, 1); ?>%).</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Instructor Evaluator Feedback</label>
                        <textarea class="form-control" name="feedback" id="modal_feedback" rows="3" placeholder="Type constructive feedback for the student..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="gradingForm" class="btn btn-primary">Save Evaluation</button>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL BINDING TRIGGERS
══════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function triggerGrading(subId, name, adm, score, feedback) {
    document.getElementById("modal_submission_id").value = subId;
    document.getElementById("modal_student_name").value = name;
    document.getElementById("modal_student_adm").value = adm;
    document.getElementById("modal_score").value = score;
    document.getElementById("modal_feedback").value = feedback;

    // Set high-end limit boundary constraints dynamically
    document.getElementById("modal_score").max = <?php echo (float)$quiz['total_marks']; ?>;

    // Load and launch modal
    const gradingModalEl = document.getElementById("gradingModal");
    const modal = bootstrap.Modal.getOrCreateInstance(gradingModalEl);
    modal.show();
}
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>