<?php
// ══════════════════════════════════════════════════════════════
//  hod/instructors.php – Department Instructors Management (FINAL)
//  - HoD manages instructors in their department only
//  - Tracks current semester teaching workloads
//  - Protects against cross-department editing
// ══════════════════════════════════════════════════════════════

$pageTitle = "Department Instructors - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested /hod/ directory
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested /hod/ directory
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

requireRole('HoD');

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$hodId = (int)$user['id'];

// ══════════════════════════════════════════════════════════════
//  ROBUST DEPARTMENT RESOLVER
// ══════════════════════════════════════════════════════════════
function getHodDepartmentId(PDO $db, int $hodId): ?int {
    try {
        $s = $db->prepare("SELECT department_id FROM staff WHERE user_id = ? LIMIT 1");
        $s->execute([$hodId]);
        $d = $s->fetchColumn();
        if ($d) return (int)$d;
    } catch (Throwable $e) {}
    try {
        $s = $db->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
        $s->execute([$hodId]);
        $d = $s->fetchColumn();
        if ($d) return (int)$d;
    } catch (Throwable $e) {}
    return null;
}

$deptId = getHodDepartmentId($db, $hodId);
if (!$deptId) {
    die("Error: HoD not assigned to any department");
}

// --- CURRENT SEMESTER FOR WORKLOAD STATISTICS ---
$currentSemester = $db->query("
    SELECT id, academic_year, term
    FROM semesters
    WHERE is_current = 1
    ORDER BY id DESC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

$currentSemesterId = $currentSemester ? (int)$currentSemester['id'] : 0;
$currentSemesterName = $currentSemester
    ? ($currentSemester['academic_year'] . ' - Term ' . $currentSemester['term'])
    : 'Not set';

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROFILE UPDATES & STATUS TOGGLES
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed.");
        }

        $action = cleanStr($_POST['action'] ?? '');
        $trainerId = isset($_POST['trainer_id']) ? (int)$_POST['trainer_id'] : 0;

        // Security check: Verify that this instructor actually belongs to the HoD's department
        $checkDept = $db->prepare("SELECT COUNT(*) FROM users WHERE id = ? AND department_id = ? AND role = 'instructor'");
        $checkDept->execute([$trainerId, $deptId]);
        if ((int)$checkDept->fetchColumn() === 0) {
            throw new Exception("Instructor not found or access denied.");
        }

        // Action: TOGGLE ACTIVE / SUSPENDED STATUS
        if ($action === 'toggle_status') {
            $update = $db->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ?");
            $update->execute([$trainerId]);

            $_SESSION['flash_msg'] = "Instructor status updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: instructors.php");
            exit();
        }

        // Action: UPDATE PROFILE DETAILS (Phone & Bio)
        elseif ($action === 'update_instructor') {
            $phone = cleanStr($_POST['phone'] ?? '');
            $bio = cleanStr($_POST['bio'] ?? '');

            if ($phone !== '' && strlen($phone) > 20) {
                throw new Exception("Phone number is too long.");
            }

            $update = $db->prepare("UPDATE users SET phone = ?, bio = ? WHERE id = ?");
            $update->execute([$phone, $bio, $trainerId]);

            $_SESSION['flash_msg'] = "Instructor profile updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: instructors.php");
            exit();
        }
    } catch (Exception $e) {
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
//  FETCH DIRECT DEPARTMENT TRAINERS & COMPUTE SEMESTER WORKLOAD
// ══════════════════════════════════════════════════════════════
$sql = "
    SELECT 
      u.id, 
      u.first_name, 
      u.last_name, 
      u.email, 
      u.phone, 
      u.bio,
      u.is_active,
      (SELECT COUNT(*) FROM unit_offerings uo WHERE uo.instructor_id = u.id AND uo.semester_id = ? AND uo.is_active = 1) AS active_load
    FROM users u
    WHERE u.role = 'instructor' 
      AND u.department_id = ?
    ORDER BY u.first_name ASC
";
$stmt = $db->prepare($sql);
$stmt->execute([$currentSemesterId, $deptId]);
$trainers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Shared Layout Header Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-user-tie me-2"></i>Faculty Management</h5>
                <p class="text-muted small mb-0">Monitor active teaching workloads and profiles for instructors inside your department</p>
            </div>
            <div class="text-end text-muted small">
                Current Semester: <strong><?php echo htmlspecialchars($currentSemesterName); ?></strong>
            </div>
        </div>

        <div class="card-body">
            <!-- Alert Banner -->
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
                            <th>Trainer Name</th>
                            <th>Email Address</th>
                            <th>Contact Phone</th>
                            <th>Semester Load</th>
                            <th>Assigned Classes</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($trainers as $t): 
                            // Fetch assigned units for this specific trainer in current semester
                            $unitStmt = $db->prepare("
                                SELECT u.code, u.title 
                                FROM unit_offerings uo
                                JOIN units u ON u.id = uo.unit_id
                                WHERE uo.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1
                            ");
                            $unitStmt->execute([$t['id'], $currentSemesterId]);
                            $assignedUnits = $unitStmt->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar" style="width: 32px; height: 32px; font-size: 0.8rem;">
                                            <?php echo strtoupper($t['first_name'][0]); ?>
                                        </div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($t['first_name'] . ' ' . $t['last_name']); ?></strong>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($t['email']); ?></td>
                                <td><?php echo htmlspecialchars($t['phone'] ?? 'N/A'); ?></td>
                                <td>
                                    <?php if ($t['active_load'] > 0): ?>
                                        <span class="badge bg-primary" style="font-weight:700;"><?php echo (int)$t['active_load']; ?> Units</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Unallocated</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (empty($assignedUnits)): ?>
                                        <span class="text-muted small">None assigned</span>
                                    <?php else: ?>
                                        <?php foreach ($assignedUnits as $au): ?>
                                            <div class="small" style="font-weight: 500;">
                                                <span class="text-primary"><?php echo htmlspecialchars($au['code']); ?></span> • <?php echo htmlspecialchars($au['title']); ?>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t['is_active']): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Suspended</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <!-- Edit Contact/Bio Button -->
                                        <button class="btn btn-sm btn-outline-primary edit-btn"
                                                data-id="<?php echo $t['id']; ?>"
                                                data-name="<?php echo htmlspecialchars($t['first_name'] . ' ' . $t['last_name']); ?>"
                                                data-phone="<?php echo htmlspecialchars($t['phone'] ?? ''); ?>"
                                                data-bio="<?php echo htmlspecialchars($t['bio'] ?? ''); ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <!-- Status Toggle Button -->
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to change this instructor\'s access status?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="trainer_id" value="<?php echo $t['id']; ?>">
                                            <?php if ($t['is_active']): ?>
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Suspend Instructor">
                                                    <i class="fas fa-ban"></i>
                                                </button>
                                            <?php else: ?>
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Activate Instructor">
                                                    <i class="fas fa-check-circle"></i>
                                                </button>
                                            <?php endif; ?>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($trainers)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No active instructors registered inside your department.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  EDIT TRAINER PROFILE MODAL
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalTitle">Edit Instructor Profile</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="editForm" method="POST" action="instructors.php">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="action" value="update_instructor">
          <input type="hidden" name="trainer_id" id="edit_trainer_id">

          <div class="mb-3">
              <label class="form-label">Instructor</label>
              <input class="form-control" id="edit_name" readonly style="background-color:#f1f5f9;">
          </div>
          <div class="mb-3">
              <label class="form-label">Phone Number</label>
              <input class="form-control" name="phone" id="edit_phone" maxlength="20">
          </div>
          <div class="mb-3">
              <label class="form-label">Instructor Bio</label>
              <textarea class="form-control" name="bio" id="edit_bio" rows="4" placeholder="Brief teaching background, specialized clinical tracks, etc..."></textarea>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" form="editForm" class="btn btn-primary">Save Changes</button>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL DATA BINDING SCRIPT
══════════════════════════════════════════════════════════════ -->

<script>
document.addEventListener("DOMContentLoaded", function() {
    const editButtons = document.querySelectorAll(".edit-btn");
    
    editButtons.forEach(button => {
        button.addEventListener("click", function() {
            // Read row data elements
            const id = this.getAttribute("data-id");
            const name = this.getAttribute("data-name");
            const phone = this.getAttribute("data-phone");
            const bio = this.getAttribute("data-bio");

            // Populate form inputs
            document.getElementById("edit_trainer_id").value = id;
            document.getElementById("edit_name").value = name;
            document.getElementById("edit_phone").value = phone || "";
            document.getElementById("edit_bio").value = bio || "";

            // Open Bootstrap Modal
            const editModalEl = document.getElementById("editModal");
            const modal = bootstrap.Modal.getOrCreateInstance(editModalEl);
            modal.show();
        });
    });
});
</script>

<?php 
// Render layout footer
include 'includes/footer.php'; 
?>