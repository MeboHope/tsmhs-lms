<?php
// ══════════════════════════════════════════════════════════════
//  instructor/quizzes.php  –  All Assigned Quizzes Directory
//  - Displays quizzes linked to units taught by the instructor
//  - Features a central "Manage" hub button linking to the editor
//  - Features a direct "Results" link to evaluate student attempts
//  - Safe publish toggling and secure deletion protection
// ══════════════════════════════════════════════════════════════

$pageTitle = "All Quizzes - TSMHS LMS";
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
//  POST CONTROLLER: PUBLISH TOGGLES & DELETION
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF Token
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');
        $quizId = isset($_POST['quiz_id']) ? (int)$_POST['quiz_id'] : 0;

        // Security lookup: Ensure this quiz belongs to a course owned by this instructor (Anti-IDOR)
        $check = $db->prepare("
            SELECT q.id, q.title, q.is_published 
            FROM quizzes q
            JOIN courses c ON c.id = q.course_id
            WHERE q.id = ? AND c.instructor_id = ?
            LIMIT 1
        ");
        $check->execute([$quizId, $instructorId]);
        $quiz = $check->fetch(PDO::FETCH_ASSOC);

        if (!$quiz) {
            throw new Exception("Access Denied: Quiz not found or unauthorized access.");
        }

        // Action: TOGGLE PUBLISHED STATUS
        if ($action === 'toggle_publish') {
            $newStatus = ((int)$quiz['is_published'] === 1) ? 0 : 1;
            $update = $db->prepare("UPDATE quizzes SET is_published = ? WHERE id = ? LIMIT 1");
            $update->execute([$newStatus, $quizId]);

            $_SESSION['flash_msg'] = "Publish status for '" . $quiz['title'] . "' updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: quizzes.php");
            exit();
        }

        // Action: CASCADE DELETE QUIZ
        elseif ($action === 'delete_quiz') {
            $delete = $db->prepare("DELETE FROM quizzes WHERE id = ? LIMIT 1");
            $delete->execute([$quizId]);

            $_SESSION['flash_msg'] = "Quiz '" . $quiz['title'] . "' has been deleted.";
            $_SESSION['flash_type'] = "success";
            header("Location: quizzes.php");
            exit();
        }
    } catch (Exception $e) {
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
//  DATA RESOLUTION: FETCH ALL QUIZZES MANAGED BY INSTRUCTOR
// ══════════════════════════════════════════════════════════════
$sql = "
    SELECT 
      q.id AS quiz_id,
      q.title AS quiz_title,
      q.description AS quiz_desc,
      q.total_marks,
      q.passing_marks,
      q.duration,
      q.is_published,
      q.created_at,
      u.code AS unit_code,
      u.title AS unit_title,
      p.code AS programme_code,
      cm.title AS module_title,
      (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) AS question_count
    FROM quizzes q
    JOIN courses c ON c.id = q.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    JOIN programmes p ON p.id = uo.programme_id
    LEFT JOIN course_modules cm ON cm.id = q.module_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC, q.created_at DESC
";
$stmt = $db->prepare($sql);
$stmt->execute([$instructorId]);
$quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-question-circle me-2"></i>My Quizzes Directory</h5>
                <p class="text-muted small mb-0">Review, publish, and manage learning evaluations across your assigned units</p>
            </div>
            <a href="create_quiz.php" class="btn btn-primary btn-sm">
                <i class="fas fa-plus me-1"></i> Create New Quiz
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

            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Unit / Module</th>
                            <th>Quiz Title</th>
                            <th>Questions</th>
                            <th>Marks Threshold</th>
                            <th>Time Limit</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($quizzes as $q): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($q['unit_code']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($q['unit_title']); ?></small>
                                    <?php if ($q['module_title']): ?>
                                        <div class="text-primary small" style="font-weight:600;"><i class="fas fa-layer-group me-1"></i><?php echo htmlspecialchars($q['module_title']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($q['quiz_title']); ?></strong>
                                    <?php if ($q['quiz_desc']): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($q['quiz_desc']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-primary font-weight-bold" style="border:1px solid #e2e8f0;">
                                        <?php echo (int)$q['question_count']; ?> questions
                                    </span>
                                </td>
                                <td>
                                    <strong><?php echo (int)$q['total_marks']; ?> Marks</strong>
                                    <br><small class="text-muted">Pass: <?php echo (int)$q['passing_marks']; ?> marks</small>
                                </td>
                                <td>
                                    <?php if ($q['duration']): ?>
                                        <span class="badge bg-light text-dark" style="border:1px solid #e2e8f0;"><i class="far fa-clock me-1"></i><?php echo (int)$q['duration']; ?> mins</span>
                                    <?php else: ?>
                                        <span class="text-muted small">No limit</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($q['is_published']): ?>
                                        <span class="badge bg-success">Published</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Draft</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <!-- Central Management Hub -->
                                        <a href="manage_quiz.php?quiz_id=<?php echo $q['quiz_id']; ?>" class="btn btn-sm btn-outline-primary" title="Manage Quiz Settings and Questions">
                                            <i class="fas fa-cog me-1"></i> Manage
                                        </a>

                                        <!-- FIXED: Added Results tracking shortcut directly to directory roster -->
                                        <a href="quiz_results.php?quiz_id=<?php echo $q['quiz_id']; ?>" class="btn btn-sm btn-outline-success" title="View Student Attempt Sheets">
                                            <i class="fas fa-poll me-1"></i> Results
                                        </a>

                                        <!-- Toggle Publish Button -->
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="toggle_publish">
                                            <input type="hidden" name="quiz_id" value="<?php echo $q['quiz_id']; ?>">
                                            <?php if ($q['is_published']): ?>
                                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Retract to Drafts">
                                                    <i class="fas fa-eye-slash"></i>
                                                </button>
                                            <?php else: ?>
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Publish Quiz">
                                                    <i class="fas fa-globe"></i>
                                                </button>
                                            <?php endif; ?>
                                        </form>

                                        <!-- Delete Quiz Button -->
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this quiz? All nested questions, options, and student submission sheets will be purged. This action cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="delete_quiz">
                                            <input type="hidden" name="quiz_id" value="<?php echo $q['quiz_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Quiz">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($quizzes)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No quizzes found inside your catalog. Click "Create New Quiz" to get started.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>