<?php
// ══════════════════════════════════════════════════════════════
//  instructor/lectures.php  –  All Assigned Lectures Management
//  - Tracks lectures linked to active units taught by the instructor
//  - Secure publish toggling and cascade deletion
//  - Fully protected against cross-user directory access (IDOR)
// ══════════════════════════════════════════════════════════════

$pageTitle = "All Lectures - TSMHS LMS";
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
        $lectureId = isset($_POST['lecture_id']) ? (int)$_POST['lecture_id'] : 0;

        // Security lookup: Ensure this lecture belongs to a course owned by this instructor
        $check = $db->prepare("
            SELECT l.id, l.title, l.is_published 
            FROM lectures l
            JOIN courses c ON c.id = l.course_id
            WHERE l.id = ? AND c.instructor_id = ?
            LIMIT 1
        ");
        $check->execute([$lectureId, $instructorId]);
        $lecture = $check->fetch(PDO::FETCH_ASSOC);

        if (!$lecture) {
            throw new Exception("Access Denied: Lecture not found or unauthorized access.");
        }

        // Action: TOGGLE PUBLISHED STATUS
        if ($action === 'toggle_publish') {
            $newStatus = ((int)$lecture['is_published'] === 1) ? 0 : 1;
            $update = $db->prepare("UPDATE lectures SET is_published = ? WHERE id = ? LIMIT 1");
            $update->execute([$newStatus, $lectureId]);

            $_SESSION['flash_msg'] = "Publish status for '" . $lecture['title'] . "' updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: lectures.php");
            exit();
        }

        // Action: CASCADE DELETE LECTURE
        elseif ($action === 'delete_lecture') {
            $delete = $db->prepare("DELETE FROM lectures WHERE id = ? LIMIT 1");
            $delete->execute([$lectureId]);

            $_SESSION['flash_msg'] = "Lecture '" . $lecture['title'] . "' has been deleted.";
            $_SESSION['flash_type'] = "success";
            header("Location: lectures.php");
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
//  DATA RESOLUTION: FETCH ALL LECTURES MANAGED BY INSTRUCTOR
// ══════════════════════════════════════════════════════════════
$sql = "
    SELECT 
      l.id AS lecture_id,
      l.title AS lecture_title,
      l.content_type,
      l.duration,
      l.is_published,
      l.created_at,
      u.code AS unit_code,
      u.title AS unit_title,
      p.code AS programme_code,
      cm.title AS module_title
    FROM lectures l
    JOIN courses c ON c.id = l.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    JOIN programmes p ON p.id = uo.programme_id
    LEFT JOIN course_modules cm ON cm.id = l.module_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC, l.sort_order ASC, l.created_at DESC
";
$stmt = $db->prepare($sql);
$stmt->execute([$instructorId]);
$lectures = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-video me-2"></i>My Lectures Catalog</h5>
                <p class="text-muted small mb-0">Review, publish, and manage learning content across all your assigned classroom units</p>
            </div>
            <a href="add_lecture.php" class="btn btn-primary btn-sm">
                <i class="fas fa-plus me-1"></i> Add New Lecture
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
                            <th>Lecture Title</th>
                            <th>Content Type</th>
                            <th>Duration</th>
                            <th>Date Added</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lectures as $l): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($l['unit_code']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($l['unit_title']); ?></small>
                                    <?php if ($l['module_title']): ?>
                                        <div class="text-primary small" style="font-weight:600;"><i class="fas fa-layer-group me-1"></i><?php echo htmlspecialchars($l['module_title']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?php echo htmlspecialchars($l['lecture_title']); ?></strong></td>
                                <td>
                                    <?php if ($l['content_type'] === 'video'): ?>
                                        <span class="badge bg-primary"><i class="fas fa-play-circle me-1"></i>Video Lesson</span>
                                    <?php elseif ($l['content_type'] === 'document'): ?>
                                        <span class="badge bg-info text-dark"><i class="fas fa-file-pdf me-1"></i>PDF / Document</span>
                                    <?php elseif ($l['content_type'] === 'embed'): ?>
                                        <span class="badge bg-warning text-dark"><i class="fas fa-code me-1"></i>Embed Frame</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><i class="fas fa-align-left me-1"></i>Rich Text</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($l['duration']): ?>
                                        <?php echo round($l['duration'] / 60); ?> mins
                                    <?php else: ?>
                                        <span class="text-muted small">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($l['created_at'])); ?></td>
                                <td>
                                    <?php if ($l['is_published']): ?>
                                        <span class="badge bg-success">Published</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Draft</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <!-- Go to Classroom view link -->
                                        <a href="unit_detail.php?id=<?php echo $l['lecture_id']; ?>" class="btn btn-sm btn-outline-dark" title="View Classroom">
                                            <i class="fas fa-eye"></i>
                                        </a>

                                        <!-- Toggle Publish Button -->
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="toggle_publish">
                                            <input type="hidden" name="lecture_id" value="<?php echo $l['lecture_id']; ?>">
                                            <?php if ($l['is_published']): ?>
                                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Retract to Drafts">
                                                    <i class="fas fa-eye-slash"></i>
                                                </button>
                                            <?php else: ?>
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Publish Lecture">
                                                    <i class="fas fa-globe"></i>
                                                </button>
                                            <?php endif; ?>
                                        </form>

                                        <!-- Delete Lecture Button -->
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this lecture? This action cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="delete_lecture">
                                            <input type="hidden" name="lecture_id" value="<?php echo $l['lecture_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Lecture">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($lectures)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No lectures found inside your catalog. Click "Add New Lecture" to get started.</td>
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