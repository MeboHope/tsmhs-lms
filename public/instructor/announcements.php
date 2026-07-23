<?php
// ══════════════════════════════════════════════════════════════
//  instructor/announcements.php  –  Assigned Units Announcements
//  - Displays, edits, and creates announcements for active units
//  - Secure modal-based editors with complete CSRF protection
//  - Strictly limits selections to instructor's assigned units
// ══════════════════════════════════════════════════════════════

$pageTitle = "Announcements - TSMHS LMS";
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
//  POST CONTROLLER: CREATE, UPDATE & DELETE ACTIONS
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
        // Action 1: CREATE ANNOUNCEMENT
        // ──────────────────────────────────────────────────
        if ($action === 'create_announcement') {
            $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;
            $title = cleanStr($_POST['title'] ?? '');
            $content = cleanStr($_POST['content'] ?? '');
            $priority = cleanStr($_POST['priority'] ?? 'normal');
            $isPinned = isset($_POST['is_pinned']) ? 1 : 0;
            $isPublished = isset($_POST['is_published']) ? 1 : 0;

            if ($courseId <= 0) {
                throw new Exception("Please select a target unit class.");
            }
            if ($title === '') {
                throw new Exception("Announcement title is required.");
            }
            if ($content === '') {
                throw new Exception("Announcement content cannot be empty.");
            }

            // Security check: Verify that this course belongs to the instructor (Anti-IDOR)
            $check = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
            $check->execute([$courseId, $instructorId]);
            if ((int)$check->fetchColumn() === 0) {
                throw new Exception("Access Denied: Unauthorized course selection.");
            }

            $stmt = $db->prepare("
                INSERT INTO announcements (course_id, instructor_id, title, content, priority, is_pinned, is_published, send_email, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 0, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([$courseId, $instructorId, $title, $content, $priority, $isPinned, $isPublished]);

            $_SESSION['flash_msg'] = "Announcement '$title' posted successfully!";
            $_SESSION['flash_type'] = "success";
            header("Location: announcements.php");
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action 2: UPDATE ANNOUNCEMENT
        // ──────────────────────────────────────────────────
        elseif ($action === 'update_announcement') {
            $id = isset($_POST['announcement_id']) ? (int)$_POST['announcement_id'] : 0;
            $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;
            $title = cleanStr($_POST['title'] ?? '');
            $content = cleanStr($_POST['content'] ?? '');
            $priority = cleanStr($_POST['priority'] ?? 'normal');
            $isPinned = isset($_POST['is_pinned']) ? 1 : 0;
            $isPublished = isset($_POST['is_published']) ? 1 : 0;

            if ($id <= 0 || $courseId <= 0) {
                throw new Exception("Invalid parameters selected.");
            }
            if ($title === '') {
                throw new Exception("Announcement title cannot be empty.");
            }
            if ($content === '') {
                throw new Exception("Announcement content cannot be empty.");
            }

            // Security check: Verify announcement belongs to this instructor
            $checkAnn = $db->prepare("SELECT COUNT(*) FROM announcements WHERE id = ? AND instructor_id = ?");
            $checkAnn->execute([$id, $instructorId]);
            if ((int)$checkAnn->fetchColumn() === 0) {
                throw new Exception("Access Denied: Announcement not found or unauthorized access.");
            }

            // Security check: Verify course ownership
            $checkCourse = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
            $checkCourse->execute([$courseId, $instructorId]);
            if ((int)$checkCourse->fetchColumn() === 0) {
                throw new Exception("Access Denied: Unauthorized course selection.");
            }

            $stmt = $db->prepare("
                UPDATE announcements 
                SET course_id = ?, title = ?, content = ?, priority = ?, is_pinned = ?, is_published = ?
                WHERE id = ? AND instructor_id = ?
                LIMIT 1
            ");
            $stmt->execute([$courseId, $title, $content, $priority, $isPinned, $isPublished, $id, $instructorId]);

            $_SESSION['flash_msg'] = "Announcement '$title' updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: announcements.php");
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action 3: DELETE ANNOUNCEMENT
        // ──────────────────────────────────────────────────
        elseif ($action === 'delete_announcement') {
            $id = isset($_POST['announcement_id']) ? (int)$_POST['announcement_id'] : 0;

            $checkAnn = $db->prepare("SELECT COUNT(*) FROM announcements WHERE id = ? AND instructor_id = ?");
            $checkAnn->execute([$id, $instructorId]);
            if ((int)$checkAnn->fetchColumn() === 0) {
                throw new Exception("Access Denied: Announcement not found or unauthorized access.");
            }

            $stmt = $db->prepare("DELETE FROM announcements WHERE id = ? AND instructor_id = ? LIMIT 1");
            $stmt->execute([$id, $instructorId]);

            $_SESSION['flash_msg'] = "Announcement deleted successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: announcements.php");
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
//  DATA RESOLUTION: FETCH ALL ANNOUNCEMENTS & ASSIGNED CLASSES
// ══════════════════════════════════════════════════════════════

// 1. Fetch assigned units classes for selection dropdowns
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

// 2. Fetch announcements made by this instructor
$sql = "
    SELECT 
      a.id AS announcement_id,
      a.title,
      a.content,
      a.priority,
      a.is_pinned,
      a.is_published,
      a.created_at,
      a.course_id,
      u.code AS unit_code,
      u.title AS unit_title
    FROM announcements a
    LEFT JOIN courses c ON c.id = a.course_id
    LEFT JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    LEFT JOIN units u ON u.id = uo.unit_id
    WHERE a.instructor_id = ?
    ORDER BY a.is_pinned DESC, a.created_at DESC
";
$stmt = $db->prepare($sql);
$stmt->execute([$instructorId]);
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-bullhorn me-2"></i>My Class Announcements</h5>
                <p class="text-muted small mb-0">Broadcast messages, notifications, or urgent clinical guidelines directly to students enrolled in your units</p>
            </div>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createModal">
                <i class="fas fa-plus me-1"></i> Make Announcement
            </button>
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
                            <th>Unit Target</th>
                            <th>Title / Content</th>
                            <th>Priority</th>
                            <th>Pinned</th>
                            <th>Status</th>
                            <th>Date Posted</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($announcements as $a): ?>
                            <tr>
                                <td>
                                    <?php if ($a['course_id']): ?>
                                        <strong><?php echo htmlspecialchars($a['unit_code']); ?></strong>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($a['unit_title']); ?></small>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border">System-Wide</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($a['title']); ?></strong>
                                    <br><small class="text-muted d-block" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 320px;" title="<?php echo htmlspecialchars($a['content']); ?>">
                                        <?php echo htmlspecialchars($a['content']); ?>
                                    </small>
                                </td>
                                <td>
                                    <?php if ($a['priority'] === 'urgent'): ?>
                                        <span class="badge bg-danger">Urgent</span>
                                    <?php elseif ($a['priority'] === 'high'): ?>
                                        <span class="badge bg-warning text-dark">High</span>
                                    <?php elseif ($a['priority'] === 'normal'): ?>
                                        <span class="badge bg-primary">Normal</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Low</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($a['is_pinned']): ?>
                                        <span class="text-warning" title="Pinned to top"><i class="fas fa-thumbtack"></i> Pinned</span>
                                    <?php else: ?>
                                        <span class="text-muted small">No</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($a['is_published']): ?>
                                        <span class="badge bg-success">Published</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Draft</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($a['created_at'])); ?></td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <!-- Edit Trigger Button (Passes data attributes cleanly to JS) -->
                                        <button class="btn btn-sm btn-outline-primary edit-btn"
                                                data-id="<?php echo $a['announcement_id']; ?>"
                                                data-course-id="<?php echo (int)$a['course_id']; ?>"
                                                data-title="<?php echo htmlspecialchars($a['title']); ?>"
                                                data-content="<?php echo htmlspecialchars($a['content']); ?>"
                                                data-priority="<?php echo htmlspecialchars($a['priority']); ?>"
                                                data-pinned="<?php echo $a['is_pinned']; ?>"
                                                data-published="<?php echo $a['is_published']; ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <!-- Delete Announcement Button -->
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this announcement? This will remove alerts from student dashboards.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="delete_announcement">
                                            <input type="hidden" name="announcement_id" value="<?php echo $a['announcement_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Announcement">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($announcements)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No active announcements found inside your catalog. Click "Make Announcement" to broadcast your first message.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CREATE MODAL (Form bounds structurally unified)
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="createModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Create Announcement</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="createForm" method="POST" action="announcements.php">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="action" value="create_announcement">

          <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label font-weight-bold">Target Unit Class *</label>
                <select class="form-select" name="course_id" required>
                    <option value="">-- Choose Unit --</option>
                    <?php foreach ($myCourses as $mc): ?>
                        <option value="<?php echo $mc['course_id']; ?>">[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label font-weight-bold">Priority Level *</label>
                <select class="form-select" name="priority" required>
                    <option value="low">Low (General updates)</option>
                    <option value="normal" selected>Normal (Standard lesson notes)</option>
                    <option value="high">High (Assessments notices)</option>
                    <option value="urgent">Urgent (Immediate alerts)</option>
                </select>
            </div>
            <div class="col-12">
              <label class="form-label font-weight-bold">Announcement Title *</label>
              <input class="form-control" name="title" maxlength="255" required placeholder="e.g., Clinical Practical Session Rescheduled">
            </div>
            <div class="col-12">
              <label class="form-label font-weight-bold">Content Message *</label>
              <textarea class="form-control" name="content" rows="4" required placeholder="Type the broadcast message details here..."></textarea>
            </div>

            <!-- Switch Toggles -->
            <div class="col-md-6 pt-2">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_pinned" id="pinned_create" value="1">
                    <label class="form-check-label font-weight-bold" for="pinned_create">Pin to Top of Student Feed</label>
                </div>
            </div>
            <div class="col-md-6 pt-2">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_published" id="published_create" checked value="1">
                    <label class="form-check-label font-weight-bold text-success" for="published_create">Publish Immediately</label>
                </div>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <!-- Linked using HTML5 forms standard -->
        <button type="submit" form="createForm" class="btn btn-primary">Publish Announcement</button>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  EDIT MODAL (Form bounds structurally unified)
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Edit Announcement</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="editForm" method="POST" action="announcements.php">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="action" value="update_announcement">
          <input type="hidden" name="announcement_id" id="edit_announcement_id">

          <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label font-weight-bold">Target Unit Class *</label>
                <select class="form-select" name="course_id" id="edit_course_id" required>
                    <?php foreach ($myCourses as $mc): ?>
                        <option value="<?php echo $mc['course_id']; ?>">[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label font-weight-bold">Priority Level *</label>
                <select class="form-select" name="priority" id="edit_priority" required>
                    <option value="low">Low</option>
                    <option value="normal">Normal</option>
                    <option value="high">High</option>
                    <option value="urgent">Urgent</option>
                </select>
            </div>
            <div class="col-12">
              <label class="form-label font-weight-bold">Announcement Title *</label>
              <input class="form-control" name="title" id="edit_title" maxlength="255" required>
            </div>
            <div class="col-12">
              <label class="form-label font-weight-bold">Content Message *</label>
              <textarea class="form-control" name="content" id="edit_content" rows="4" required></textarea>
            </div>

            <!-- Switch Toggles -->
            <div class="col-md-6 pt-2">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_pinned" id="edit_pinned" value="1">
                    <label class="form-check-label font-weight-bold" for="edit_pinned">Pin to Top of Student Feed</label>
                </div>
            </div>
            <div class="col-md-6 pt-2">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_published" id="edit_published" value="1">
                    <label class="form-check-label font-weight-bold text-success" for="edit_published">Published</label>
                </div>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <!-- Linked using HTML5 forms standard -->
        <button type="submit" form="editForm" class="btn btn-primary">Save Changes</button>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL DATA BINDING SCRIPT
══════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    const editButtons = document.querySelectorAll(".edit-btn");
    
    editButtons.forEach(button => {
        button.addEventListener("click", function() {
            // Read target row attributes
            const id = this.getAttribute("data-id");
            const courseId = this.getAttribute("data-course-id");
            const title = this.getAttribute("data-title");
            const content = this.getAttribute("data-content");
            const priority = this.getAttribute("data-priority");
            const isPinned = this.getAttribute("data-pinned") === "1";
            const isPublished = this.getAttribute("data-published") === "1";

            // Bind values directly into Edit Modal inputs
            document.getElementById("edit_announcement_id").value = id;
            document.getElementById("edit_course_id").value = courseId;
            document.getElementById("edit_title").value = title;
            document.getElementById("edit_content").value = content;
            document.getElementById("edit_priority").value = priority;
            
            document.getElementById("edit_pinned").checked = isPinned;
            document.getElementById("edit_published").checked = isPublished;

            // Launch Bootstrap Modal instance
            const editModalEl = document.getElementById("editModal");
            const modal = bootstrap.Modal.getOrCreateInstance(editModalEl);
            modal.show();
        });
    });
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>