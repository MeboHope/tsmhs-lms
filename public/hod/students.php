<?php
// ══════════════════════════════════════════════════════════════
//  hod/students.php – Department Students Management (FINAL)
//  - HoD manages students in their department only
//  - Secure AJAX endpoints for toggling access & details updates
//  - Clean integration with shared sidebar & topbar
// ══════════════════════════════════════════════════════════════

$pageTitle = "Department Students - TSMHS LMS";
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

// ══════════════════════════════════════════════════════════════
//  AJAX CONTROLLER: SECURITY VERIFIED & SCOPED TO DEPARTMENT
// ══════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Token Validation
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token verification. Please reload the page.']);
        exit;
    }

    try {
        $action = (string)$_POST['action'];

        // Action 1: Toggle Access Status (active/inactive)
        if ($action === 'toggle_status') {
            $studentId = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
            if ($studentId <= 0) throw new Exception("Invalid student reference ID.");

            // Security check: Verify that this student belongs to a programme in the HoD's department
            $check = $db->prepare("
                SELECT u.is_active 
                FROM users u
                JOIN students s ON s.user_id = u.id
                JOIN programmes p ON p.id = s.programme_id
                WHERE u.id = ? AND p.department_id = ? AND u.role = 'student' 
                LIMIT 1
            ");
            $check->execute([$studentId, $deptId]);
            $row = $check->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception("Access Denied: Student does not belong to your department.");

            $newStatus = ((int)$row['is_active'] === 1) ? 0 : 1;
            $stmt = $db->prepare("UPDATE users SET is_active = ? WHERE id = ? LIMIT 1");
            $stmt->execute([$newStatus, $studentId]);

            echo json_encode(['success' => true, 'message' => $newStatus ? 'Activated' : 'Deactivated', 'status' => $newStatus]);
            exit;
        }

        // Action 2: Fetch Student Profile Details for Modal Binding
        if ($action === 'get_student_details') {
            $studentId = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
            if ($studentId <= 0) throw new Exception("Invalid student reference ID.");

            // Scoped lookup query
            $stmt = $db->prepare("
                SELECT u.id, u.username, u.first_name, u.last_name, u.email, u.phone, u.bio, u.is_active, u.last_login,
                       s.admission_no, s.current_year, s.programme_id,
                       p.code AS programme_code, p.title AS programme_title
                FROM users u
                LEFT JOIN students s ON u.id = s.user_id
                LEFT JOIN programmes p ON s.programme_id = p.id
                WHERE u.id = ? AND p.department_id = ? AND u.role = 'student'
                LIMIT 1
            ");
            $stmt->execute([$studentId, $deptId]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$student) throw new Exception("Student not found or access denied.");

            echo json_encode(['success' => true, 'data' => $student]);
            exit;
        }

        // Action 3: Write Profile & Academic Year Updates
        if ($action === 'update_student_details') {
            $studentId = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
            if ($studentId <= 0) throw new Exception("Invalid student reference ID.");

            // Scoped write verification check
            $check = $db->prepare("
                SELECT COUNT(*) 
                FROM users u
                JOIN students s ON s.user_id = u.id
                JOIN programmes p ON p.id = s.programme_id
                WHERE u.id = ? AND p.department_id = ? AND u.role = 'student'
                LIMIT 1
            ");
            $check->execute([$studentId, $deptId]);
            if ((int)$check->fetchColumn() === 0) throw new Exception("Access Denied: Not authorized.");

            $phone       = cleanStr($_POST['phone'] ?? '');
            $bio         = cleanStr($_POST['bio'] ?? '');
            $programmeId = isset($_POST['programme_id']) ? (int)$_POST['programme_id'] : 0;
            $currentYear = isset($_POST['current_year']) ? (int)$_POST['current_year'] : 0;

            if (strlen($phone) > 20) throw new Exception("Phone number is too long.");
            if (strlen($bio) > 2000) throw new Exception("Bio is too long.");
            if ($programmeId <= 0) throw new Exception("Invalid Programme selected.");
            if ($currentYear <= 0 || $currentYear > 6) throw new Exception("Invalid Year parameter.");

            $db->beginTransaction();

            // Write to users table
            $stmtU = $db->prepare("UPDATE users SET phone = ?, bio = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? LIMIT 1");
            $stmtU->execute([$phone !== '' ? $phone : null, $bio !== '' ? $bio : null, $studentId]);

            // Write to students table
            $stmtS = $db->prepare("UPDATE students SET programme_id = ?, current_year = ? WHERE user_id = ? LIMIT 1");
            $stmtS->execute([$programmeId, $currentYear, $studentId]);

            $db->commit();

            echo json_encode(['success' => true, 'message' => 'Student details updated successfully.']);
            exit;
        }

        throw new Exception("Unknown action parameter received.");
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// ══════════════════════════════════════════════════════════════
//  DATA FETCHING (LOAD DEPARTMENTAL STUDENTS & PROGRAMMES)
// ══════════════════════════════════════════════════════════════

// Fetch list of students inside this HOD's department
$sql = "
    SELECT 
      u.id AS student_id,
      u.first_name, 
      u.last_name, 
      u.email, 
      u.phone,
      u.is_active,
      s.admission_no,
      s.current_year,
      p.code AS programme_code,
      p.title AS programme_title,
      COALESCE(sb.balance, 0.00) AS fee_balance
    FROM students s
    JOIN users u ON u.id = s.user_id
    JOIN programmes p ON p.id = s.programme_id
    LEFT JOIN student_balances sb ON sb.student_id = u.id
    WHERE p.department_id = ? AND u.role = 'student'
    ORDER BY u.first_name ASC
";
$stmt = $db->prepare($sql);
$stmt->execute([$deptId]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch active programmes for the modal select dropdown
$progStmt = $db->prepare("SELECT id, code, title FROM programmes WHERE department_id = ? AND status = 'active' ORDER BY code ASC");
$progStmt->execute([$deptId]);
$programmesList = $progStmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header">
            <div>
                <h5><i class="fas fa-user-graduate me-2"></i>Student Administration</h5>
                <p class="text-muted small mb-0">Manage profile data, year trackers, and status metrics for students inside your department</p>
            </div>
        </div>

        <div class="card-body">
            <div id="alertPlaceholder"></div>

            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Adm Number</th>
                            <th>Student Name</th>
                            <th>Email Address</th>
                            <th>Programme</th>
                            <th>Year Track</th>
                            <th>Fee Balance</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="studentTableBody">
                        <?php foreach ($students as $s): ?>
                            <tr id="row_<?php echo $s['student_id']; ?>">
                                <td><span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($s['admission_no']); ?></span></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar" style="width:32px; height:32px; font-size: 0.8rem;">
                                            <?php echo strtoupper($s['first_name'][0]); ?>
                                        </div>
                                        <strong><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></strong>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($s['email']); ?></td>
                                <td><span class="text-primary" style="font-weight:700;">[<?php echo htmlspecialchars($s['programme_code']); ?>]</span></td>
                                <td>Year <?php echo (int)$s['current_year']; ?></td>
                                <td>
                                    <?php if ($s['fee_balance'] > 0): ?>
                                        <span class="text-danger" style="font-weight: 700;">KES <?php echo number_format($s['fee_balance'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-success" style="font-weight: 700;">Cleared</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge status-badge <?php echo $s['is_active'] ? 'bg-success' : 'bg-danger'; ?>" id="badge_<?php echo $s['student_id']; ?>">
                                        <?php echo $s['is_active'] ? 'Active' : 'Suspended'; ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <button class="btn btn-sm btn-outline-primary btn-edit" data-id="<?php echo $s['student_id']; ?>" title="Edit Profile Details">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        
                                        <button class="btn btn-sm <?php echo $s['is_active'] ? 'btn-outline-danger' : 'btn-outline-success'; ?> btn-toggle" 
                                                id="toggle_<?php echo $s['student_id']; ?>" 
                                                data-id="<?php echo $s['student_id']; ?>" 
                                                title="<?php echo $s['is_active'] ? 'Suspend Access' : 'Restore Access'; ?>">
                                            <i class="fas <?php echo $s['is_active'] ? 'fa-ban' : 'fa-check-circle'; ?>"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No active students registered inside your programmes.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  EDIT STUDENT MODAL (Fully Corrected for AJAX submissions)
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editStudentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Student Registry</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="modalAlertPlaceholder"></div>
                <form id="editStudentForm">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="update_student_details">
                    <input type="hidden" name="student_id" id="modal_student_id">

                    <div class="mb-3">
                        <label class="form-label">Student Name</label>
                        <input class="form-control" id="modal_name" readonly style="background-color:#f1f5f9; font-weight:600;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Admission Number</label>
                        <input class="form-control" id="modal_adm" readonly style="background-color:#f1f5f9;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Active Programme *</label>
                        <select class="form-select" name="programme_id" id="modal_programme" required>
                            <?php foreach ($programmesList as $p): ?>
                                <option value="<?php echo $p['id']; ?>">[<?php echo htmlspecialchars($p['code']); ?>] <?php echo htmlspecialchars($p['title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Current Year of Study *</label>
                        <select class="form-select" name="current_year" id="modal_year" required>
                            <option value="1">Year 1</option>
                            <option value="2">Year 2</option>
                            <option value="3">Year 3</option>
                            <option value="4">Year 4</option>
                            <option value="5">Year 5</option>
                            <option value="6">Year 6</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input class="form-control" name="phone" id="modal_phone" maxlength="20">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Student Bio</label>
                        <textarea class="form-control" name="bio" id="modal_bio" rows="3" maxlength="2000"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <!-- Linked using HTML5 forms standard -->
                <button type="submit" form="editStudentForm" class="btn btn-primary" id="btnSaveDetails">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL CONTROLLER & ASYNC AJAX CALLS
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const csrfToken = "<?php echo $csrf_token; ?>";

    // 1. AJAX Status Toggler
    document.querySelectorAll(".btn-toggle").forEach(btn => {
        btn.addEventListener("click", function () {
            const studentId = this.getAttribute("data-id");
            const btnEl = this;

            if (!confirm("Are you sure you want to change this student's portal access?")) return;

            const formData = new FormData();
            formData.append("action", "toggle_status");
            formData.append("student_id", studentId);
            formData.append("csrf_token", csrfToken);

            fetch("students.php", {
                method: "POST",
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const badge = document.getElementById("badge_" + studentId);
                    if (data.status === 1) {
                        badge.className = "badge status-badge bg-success";
                        badge.textContent = "Active";
                        btnEl.className = "btn btn-sm btn-outline-danger btn-toggle";
                        btnEl.innerHTML = '<i class="fas fa-ban"></i>';
                        btnEl.title = "Suspend Access";
                    } else {
                        badge.className = "badge status-badge bg-danger";
                        badge.textContent = "Suspended";
                        btnEl.className = "btn btn-sm btn-outline-success btn-toggle";
                        btnEl.innerHTML = '<i class="fas fa-check-circle"></i>';
                        btnEl.title = "Restore Access";
                    }
                    showAlert("success", "Student state altered successfully.");
                } else {
                    showAlert("danger", "Error: " + data.message);
                }
            })
            .catch(() => showAlert("danger", "Connection timed out. Please check your network connection."));
        });
    });

    // 2. AJAX Detail Loader (Loads profiles dynamically on Edit click)
    document.querySelectorAll(".btn-edit").forEach(btn => {
        btn.addEventListener("click", function () {
            const studentId = this.getAttribute("data-id");

            const formData = new FormData();
            formData.append("action", "get_student_details");
            formData.append("student_id", studentId);
            formData.append("csrf_token", csrfToken);

            fetch("students.php", {
                method: "POST",
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const s = data.data;
                    document.getElementById("modal_student_id").value = s.id;
                    document.getElementById("modal_name").value = s.first_name + " " + s.last_name;
                    document.getElementById("modal_adm").value = s.admission_no;
                    document.getElementById("modal_programme").value = s.programme_id;
                    document.getElementById("modal_year").value = s.current_year;
                    document.getElementById("modal_phone").value = s.phone || "";
                    document.getElementById("modal_bio").value = s.bio || "";

                    const modal = new bootstrap.Modal(document.getElementById("editStudentModal"));
                    modal.show();
                } else {
                    showAlert("danger", "Could not fetch details: " + data.message);
                }
            })
            .catch(() => showAlert("danger", "Network error while loading student profile."));
        });
    });

    // 3. AJAX Profile Details Writer
    const editForm = document.getElementById("editStudentForm");
    if (editForm) {
        editForm.addEventListener("submit", function (e) {
            e.preventDefault();

            const saveBtn = document.getElementById("btnSaveDetails");
            saveBtn.disabled = true;
            saveBtn.textContent = "Saving...";

            const formData = new FormData(this);

            fetch("students.php", {
                method: "POST",
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                saveBtn.disabled = false;
                saveBtn.textContent = "Save Changes";

                if (data.success) {
                    const modalEl = document.getElementById("editStudentModal");
                    const modalInstance = bootstrap.Modal.getInstance(modalEl);
                    modalInstance.hide();
                    
                    showAlert("success", "Student record modified successfully!");
                    setTimeout(() => location.reload(), 1000); // Reload dynamically to reflect table updates
                } else {
                    showModalAlert("danger", data.message);
                }
            })
            .catch(() => {
                saveBtn.disabled = false;
                saveBtn.textContent = "Save Changes";
                showModalAlert("danger", "Network error while compiling profiles.");
            });
        });
    }

    // Dynamic Alert Banner generators
    function showAlert(type, msg) {
        document.getElementById("alertPlaceholder").innerHTML = `
            <div class="alert alert-${type} alert-dismissible fade show">
                ${msg}
                <button class="btn-close" data-bs-dismiss="alert"></button>
            </div>`;
    }

    function showModalAlert(type, msg) {
        document.getElementById("modalAlertPlaceholder").innerHTML = `
            <div class="alert alert-${type} alert-dismissible fade show">
                ${msg}
                <button class="btn-close" data-bs-dismiss="alert"></button>
            </div>`;
    }
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>