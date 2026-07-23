<?php
// admin/users.php
$pageTitle = "User Management - TSMHS LMS";
session_start();

// ============================================
// AUTH FUNCTIONS
// ============================================
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: signin.php");
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: unauthorized.php");
        exit();
    }
}

function getCurrentUser() {
    return [
        'id'         => $_SESSION['user_id'] ?? null,
        'username'   => $_SESSION['username'] ?? null,
        'email'      => $_SESSION['email'] ?? null,
        'first_name' => $_SESSION['first_name'] ?? null,
        'last_name'  => $_SESSION['last_name'] ?? null,
        'role'       => $_SESSION['role'] ?? null,
        'department' => $_SESSION['department'] ?? null
    ];
}

require_once 'database.php';
requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

// ============================================
// CSRF TOKEN
// ============================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ============================================
// ROLE & DISPLAY HELPERS
// ============================================
$roleLabels = [
    'student'      => 'Student',
    'instructor'   => 'Instructor',
    'admin'        => 'Administrator',
    'exam_officer' => 'Exam Officer',
    'accountant'   => 'Accountant',
    'librarian'    => 'Librarian',
    'hod'          => 'Head of Department'
];

$roleIcons = [
    'student'      => 'user-graduate',
    'instructor'   => 'chalkboard-teacher',
    'admin'        => 'user-shield',
    'exam_officer' => 'file-alt',
    'accountant'   => 'calculator',
    'librarian'    => 'book-reader',
    'hod'          => 'user-tie'
];

$roleColors = [
    'student'      => 'success',
    'instructor'   => 'primary',
    'admin'        => 'danger',
    'exam_officer' => 'warning',
    'accountant'   => 'info',
    'librarian'    => 'secondary',
    'hod'          => 'dark'
];

// ============================================
// HANDLE USER ACTIONS (with CSRF)
// ============================================

// --- Deactivate User ---
if (isset($_POST['delete_user']) && isset($_POST['user_id'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "Security error: Invalid request.";
        header("Location: Userss.php");
        exit();
    }

    $userId = (int)$_POST['user_id'];
    if ($userId !== (int)$user['id']) {
        try {
            $stmt = $db->prepare("UPDATE users SET is_active = 0, account_status = 'suspended' WHERE id = ?");
            $stmt->execute([$userId]);

            $logStmt = $db->prepare("
                INSERT INTO activity_log (user_id, action, description, model_type, model_id)
                VALUES (?, 'user_deactivated', ?, 'users', ?)
            ");
            $logStmt->execute([$user['id'], 'Deactivated user ID: ' . $userId, $userId]);

            $_SESSION['success'] = "User has been deactivated successfully.";
        } catch (PDOException $e) {
            $_SESSION['error'] = "Failed to deactivate user.";
            error_log("Deactivation error: " . $e->getMessage());
        }
    } else {
        $_SESSION['error'] = "You cannot deactivate your own account.";
    }
    header("Location: Userss.php");
    exit();
}

// --- Reactivate User ---
if (isset($_POST['reactivate_user']) && isset($_POST['user_id'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "Security error: Invalid request.";
        header("Location: Userss.php");
        exit();
    }

    $userId = (int)$_POST['user_id'];
    try {
        $stmt = $db->prepare("UPDATE users SET is_active = 1, account_status = 'active' WHERE id = ?");
        $stmt->execute([$userId]);

        $logStmt = $db->prepare("
            INSERT INTO activity_log (user_id, action, description, model_type, model_id)
            VALUES (?, 'user_reactivated', ?, 'users', ?)
        ");
        $logStmt->execute([$user['id'], 'Reactivated user ID: ' . $userId, $userId]);

        $_SESSION['success'] = "User has been reactivated successfully.";
    } catch (PDOException $e) {
        $_SESSION['error'] = "Failed to reactivate user.";
        error_log("Reactivation error: " . $e->getMessage());
    }
    header("Location: Userss.php");
    exit();
}

// ============================================
// FETCH DEPARTMENTS FROM DATABASE
// ============================================
$departments = [];
try {
    $deptStmt = $db->query("SELECT id, name FROM departments ORDER BY name");
    while ($row = $deptStmt->fetch(PDO::FETCH_ASSOC)) {
        $departments[$row['id']] = $row['name'];
    }
} catch (PDOException $e) {
    error_log("Failed to load departments: " . $e->getMessage());
}

// ============================================
// FILTERS
// ============================================
$roleFilter       = $_GET['role'] ?? '';
$departmentFilter = $_GET['department'] ?? '';
$statusFilter     = $_GET['status'] ?? '';
$searchQuery      = trim($_GET['search'] ?? '');
$currentPage      = max(1, (int)($_GET['page'] ?? 1));
$perPage          = 20;
$offset           = ($currentPage - 1) * $perPage;

// ============================================
// BUILD QUERY
// ============================================
$countSql = "SELECT COUNT(*) FROM users WHERE 1=1";
$sql      = "SELECT * FROM users WHERE 1=1";
$params   = [];

if ($roleFilter && array_key_exists($roleFilter, $roleLabels)) {
    $sql      .= " AND role = ?";
    $countSql .= " AND role = ?";
    $params[]  = $roleFilter;
}

if ($departmentFilter && array_key_exists((int)$departmentFilter, $departments)) {
    $sql      .= " AND department_id = ?";
    $countSql .= " AND department_id = ?";
    $params[]  = (int)$departmentFilter;
}

if ($statusFilter && in_array($statusFilter, ['active', 'pending', 'suspended'])) {
    $sql      .= " AND account_status = ?";
    $countSql .= " AND account_status = ?";
    $params[]  = $statusFilter;
}

if ($searchQuery) {
    $sql      .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR username LIKE ? OR admission_number LIKE ? OR employment_number LIKE ?)";
    $countSql .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR username LIKE ? OR admission_number LIKE ? OR employment_number LIKE ?)";
    $searchTerm = "%$searchQuery%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm]);
}

// ============================================
// GET TOTAL COUNT
// ============================================
$totalUsers = 0;
try {
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $totalUsers = (int)$countStmt->fetchColumn();
} catch (PDOException $e) {
    error_log("Count error: " . $e->getMessage());
}

$totalPages = max(1, ceil($totalUsers / $perPage));
if ($currentPage > $totalPages) $currentPage = $totalPages;
$offset = ($currentPage - 1) * $perPage;

// ============================================
// FETCH USERS
// ============================================
$sql .= " ORDER BY created_at DESC LIMIT $perPage OFFSET $offset";

$users = [];
try {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Users query error: " . $e->getMessage());
}

// ============================================
// STATISTICS
// ============================================
$stats = [
    'total' => 0, 'students' => 0, 'instructors' => 0,
    'admins' => 0, 'staff' => 0, 'active' => 0,
    'pending' => 0, 'suspended' => 0
];

try {
    $roleStmt = $db->query("SELECT role, COUNT(*) as cnt FROM users GROUP BY role");
    while ($row = $roleStmt->fetch(PDO::FETCH_ASSOC)) {
        $stats['total'] += $row['cnt'];
        if ($row['role'] === 'student') $stats['students'] = $row['cnt'];
        elseif (in_array($row['role'], ['instructor', 'hod'])) $stats['instructors'] += $row['cnt'];
        elseif ($row['role'] === 'admin') $stats['admins'] = $row['cnt'];
        else $stats['staff'] += $row['cnt'];
    }

    $statusStmt = $db->query("SELECT account_status, COUNT(*) as cnt FROM users GROUP BY account_status");
    while ($row = $statusStmt->fetch(PDO::FETCH_ASSOC)) {
        $stats[$row['account_status']] = $row['cnt'];
    }
} catch (PDOException $e) {
    error_log("Stats error: " . $e->getMessage());
}

include 'sidebar.php';

?>

<!-- ============================================ -->
<!-- MAIN CONTENT                                  -->
<!-- ============================================ -->
<div class="main-content">
    <!-- Top Navbar -->
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-users me-2"></i>User Management</h5>
            <span>Manage all system users</span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <a href="addUser.php" class="btn btn-primary">
                <i class="fas fa-user-plus me-2"></i>Add New User
            </a>
        </div>
    </div>

    <!-- Alerts -->
    <?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="fas fa-check-circle me-2"></i>
        <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="fas fa-exclamation-circle me-2"></i>
        <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="icon blue"><i class="fas fa-users"></i></div>
                <h3><?= $stats['total'] ?></h3>
                <p>Total Users</p>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="icon green"><i class="fas fa-user-graduate"></i></div>
                <h3><?= $stats['students'] ?></h3>
                <p>Students</p>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="icon orange"><i class="fas fa-chalkboard-teacher"></i></div>
                <h3><?= $stats['instructors'] ?></h3>
                <p>Instructors</p>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="stat-card">
                <div class="icon purple"><i class="fas fa-user-shield"></i></div>
                <h3><?= $stats['admins'] + $stats['staff'] ?></h3>
                <p>Admin & Staff</p>
            </div>
        </div>
    </div>

    <!-- Quick Status Tabs -->
    <div class="d-flex gap-2 mb-4 flex-wrap">
        <a href="Userss.php" class="btn btn-sm <?= empty($statusFilter) && empty($roleFilter) ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i class="fas fa-list me-1"></i>All <span class="badge bg-white text-primary ms-1"><?= $stats['total'] ?></span>
        </a>
        <a href="Userss.php?status=active" class="btn btn-sm <?= $statusFilter === 'active' ? 'btn-success' : 'btn-outline-success' ?>">
            <i class="fas fa-check-circle me-1"></i>Active <span class="badge bg-white text-success ms-1"><?= $stats['active'] ?? 0 ?></span>
        </a>
        <a href="Userss.php?status=pending" class="btn btn-sm <?= $statusFilter === 'pending' ? 'btn-warning' : 'btn-outline-warning' ?>">
            <i class="fas fa-clock me-1"></i>Pending <span class="badge bg-white text-warning ms-1"><?= $stats['pending'] ?? 0 ?></span>
        </a>
        <a href="Userss.php?status=suspended" class="btn btn-sm <?= $statusFilter === 'suspended' ? 'btn-danger' : 'btn-outline-danger' ?>">
            <i class="fas fa-ban me-1"></i>Suspended <span class="badge bg-white text-danger ms-1"><?= $stats['suspended'] ?? 0 ?></span>
        </a>
    </div>

    <!-- Filters -->
    <div class="content-card mb-4">
        <div class="card-body">
            <form method="GET" action="" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" 
                           placeholder="Name, email, ID number..."
                           value="<?= htmlspecialchars($searchQuery) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Role</label>
                    <select name="role" class="form-select">
                        <option value="">All Roles</option>
                        <?php foreach ($roleLabels as $rKey => $rLabel): ?>
                        <option value="<?= $rKey ?>" <?= $roleFilter === $rKey ? 'selected' : '' ?>><?= $rLabel ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Department</label>
                    <select name="department" class="form-select">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $deptId => $deptName): ?>
                        <option value="<?= $deptId ?>" <?= (int)$departmentFilter === (int)$deptId ? 'selected' : '' ?>>
                            <?= htmlspecialchars($deptName) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                    </select>
                </div>
                <div class="col-md-1">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search"></i>
                    </button>
                </div>
                <div class="col-md-2">
                    <a href="Userss.php" class="btn btn-secondary w-100">
                        <i class="fas fa-times me-1"></i>Clear
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================ -->
    <!-- USERS TABLE                                  -->
    <!-- ============================================ -->
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5><i class="fas fa-list me-2"></i>Users List</h5>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary"><?= $totalUsers ?> total</span>
                <?php if ($totalUsers !== count($users)): ?>
                    <span class="badge bg-info"><?= count($users) ?> shown</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-custom table-hover mb-0">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>ID Number</th>
                            <th>Role</th>
                            <th>Department</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                        <?php
                            $uIsStudent = ($u['role'] === 'student');
                            $uIdLabel   = $uIsStudent ? 'ADM' : 'EMP';
                            $uIdValue   = $uIsStudent
                                ? ($u['admission_number'] ?? null)
                                : ($u['employment_number'] ?? null);

                            $uStatusColors = [
                                'active' => 'success', 'pending' => 'warning',
                                'suspended' => 'danger', 'rejected' => 'dark'
                            ];
                            $uStatusColor = $uStatusColors[$u['account_status'] ?? 'pending'] ?? 'secondary';
                            $uIsActive    = ($u['is_active'] ?? 1) == 1;
                            $uIsSelf      = ((int)$u['id'] === (int)$user['id']);
                        ?>
                        <tr>
                            <!-- User -->
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="avatar-sm">
                                        <?= strtoupper(substr($u['first_name'], 0, 1) . substr($u['last_name'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <strong>
                                            <a href="view_profile.php?id=<?= $u['id'] ?>" class="text-decoration-none text-dark">
                                                <?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) ?>
                                            </a>
                                        </strong>
                                        <br><small class="text-muted"><?= htmlspecialchars($u['email']) ?></small>
                                    </div>
                                </div>
                            </td>

                            <!-- ID Number -->
                            <td>
                                <?php if ($uIdValue): ?>
                                    <small class="text-muted"><?= $uIdLabel ?>:</small>
                                    <br><code class="small"><?= htmlspecialchars($uIdValue) ?></code>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>

                            <!-- Role -->
                            <td>
                                <span class="badge badge-role badge-<?= $u['role'] ?>">
                                    <i class="fas fa-<?= $roleIcons[$u['role']] ?? 'user' ?> me-1" style="font-size:0.65rem;"></i>
                                    <?= $roleLabels[$u['role']] ?? ucfirst($u['role']) ?>
                                </span>
                            </td>

                            <!-- Department -->
                            <td>
                                <?php $uDeptName = $departments[$u['department_id'] ?? 0] ?? ($u['department'] ?? null); ?>
                                <?php if ($uDeptName): ?>
                                    <small><?= htmlspecialchars($uDeptName) ?></small>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>

                            <!-- Status -->
                            <td>
                                <span class="badge bg-<?= $uStatusColor ?> bg-opacity-10 text-<?= $uStatusColor ?> border border-<?= $uStatusColor ?>">
                                    <i class="fas fa-circle me-1" style="font-size:0.4rem;vertical-align:middle;"></i>
                                    <?= ucfirst($u['account_status'] ?? 'pending') ?>
                                </span>
                                <?php if (!$uIsActive): ?>
                                    <br><small class="text-danger"><i class="fas fa-ban me-1"></i>Inactive</small>
                                <?php endif; ?>
                            </td>

                            <!-- Joined -->
                            <td><small><?= date('M d, Y', strtotime($u['created_at'])) ?></small></td>

                            <!-- ============================================ -->
                            <!-- ✅ ACTIONS (completely rewritten for clickability) -->
                            <!-- ============================================ -->
                            <td class="text-center">
                                <div class="action-dropdown">
                                    <button type="button" class="btn btn-sm btn-outline-secondary action-toggle" 
                                            onclick="toggleActionMenu(this)">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <div class="action-menu" id="actionMenu_<?= $u['id'] ?>">
                                        
                                        <!-- VIEW PROFILE -->
                                        <a href="view_profile.php?id=<?= $u['id'] ?>" class="action-item">
                                            <i class="fas fa-eye text-primary"></i>
                                            <span>View Profile</span>
                                        </a>

                                        <!-- EDIT USER -->
                                        <a href="edit_user.php?id=<?= $u['id'] ?>" class="action-item">
                                            <i class="fas fa-edit text-info"></i>
                                            <span>Edit User</span>
                                        </a>

                                        <!-- RESET PASSWORD -->
                                        <a href="reset_password.php?id=<?= $u['id'] ?>" class="action-item">
                                            <i class="fas fa-key text-warning"></i>
                                            <span>Reset Password</span>
                                        </a>

                                        <?php if (!$uIsSelf): ?>
                                        <div class="action-divider"></div>

                                        <?php if (!$uIsActive || ($u['account_status'] ?? '') === 'suspended'): ?>
                                        <!-- REACTIVATE -->
                                        <form method="POST" action="" class="action-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <button type="submit" name="reactivate_user" class="action-item text-success"
                                                    onclick="return confirm('Reactivate this user?')">
                                                <i class="fas fa-check-circle text-success"></i>
                                                <span>Reactivate User</span>
                                            </button>
                                        </form>
                                        <?php else: ?>
                                        <!-- DEACTIVATE -->
                                        <form method="POST" action="" class="action-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <button type="submit" name="delete_user" class="action-item text-danger"
                                                    onclick="return confirm('Are you sure you want to deactivate <?= htmlspecialchars(addslashes($u['first_name'] . ' ' . $u['last_name'])) ?>?')">
                                                <i class="fas fa-ban text-danger"></i>
                                                <span>Deactivate User</span>
                                            </button>
                                        </form>
                                        <?php endif; ?>

                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <!-- Empty State -->
                        <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5">
                                <i class="fas fa-users fa-3x text-muted mb-3 d-block"></i>
                                <h5 class="text-muted">No users found</h5>
                                <p class="text-muted mb-3">
                                    <?php if (!empty($searchQuery) || !empty($roleFilter) || !empty($departmentFilter) || !empty($statusFilter)): ?>
                                        Try adjusting your filters or search terms.
                                    <?php else: ?>
                                        No users have been created yet.
                                    <?php endif; ?>
                                </p>
                                <?php if (!empty($searchQuery) || !empty($roleFilter) || !empty($departmentFilter) || !empty($statusFilter)): ?>
                                <a href="Userss.php" class="btn btn-outline-secondary btn-sm">
                                    <i class="fas fa-times me-1"></i>Clear Filters
                                </a>
                                <?php else: ?>
                                <a href="addUser.php" class="btn btn-primary btn-sm">
                                    <i class="fas fa-user-plus me-1"></i>Add First User
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <small class="text-muted">
                Showing <?= (($currentPage - 1) * $perPage) + 1 ?>–<?= min($currentPage * $perPage, $totalUsers) ?> of <?= $totalUsers ?>
            </small>
            <nav>
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $currentPage - 1])) ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    </li>
                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage   = min($totalPages, $currentPage + 2);
                    if ($startPage > 1): ?>
                        <li class="page-item"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>">1</a></li>
                        <?php if ($startPage > 2): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                    <?php endif; ?>
                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                    <li class="page-item <?= $i === $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                    </li>
                    <?php endfor; ?>
                    <?php if ($endPage < $totalPages): ?>
                        <?php if ($endPage < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                        <li class="page-item"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $totalPages])) ?>"><?= $totalPages ?></a></li>
                    <?php endif; ?>
                    <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $currentPage + 1])) ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ============================================ -->
<!-- CSS (self-contained, no Bootstrap dropdown needed) -->
<!-- ============================================ -->
<style>
    /* Stat Cards */
    .stat-card {
        background: #fff;
        border-radius: 12px;
        padding: 20px;
        text-align: center;
        box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        border: 1px solid #e9ecef;
        transition: transform 0.2s;
    }
    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    }
    .stat-card .icon {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 10px;
        font-size: 1.2rem;
    }
    .stat-card .icon.blue   { background: rgba(13,110,253,0.1); color: #0d6efd; }
    .stat-card .icon.green  { background: rgba(25,135,84,0.1);  color: #198754; }
    .stat-card .icon.orange { background: rgba(255,193,7,0.1);  color: #ffc107; }
    .stat-card .icon.purple { background: rgba(111,66,193,0.1); color: #6f42c1; }
    .stat-card h3 { font-size: 1.8rem; font-weight: 700; margin: 5px 0; color: #333; }
    .stat-card p  { color: #6c757d; margin: 0; font-size: 0.85rem; }

    /* Role Badges */
    .badge-role {
        font-size: 0.75rem;
        padding: 4px 10px;
        border-radius: 20px;
        font-weight: 500;
    }
    .badge-student      { background: rgba(25,135,84,0.12); color: #198754; }
    .badge-instructor   { background: rgba(13,110,253,0.12); color: #0d6efd; }
    .badge-admin        { background: rgba(220,53,69,0.12);  color: #dc3545; }
    .badge-exam_officer { background: rgba(255,193,7,0.12);  color: #997404; }
    .badge-accountant   { background: rgba(13,202,240,0.12); color: #0dcaf0; }
    .badge-librarian    { background: rgba(108,117,125,0.12);color: #6c757d; }
    .badge-hod          { background: rgba(33,37,41,0.12);   color: #212529; }

    /* Avatar */
    .avatar-sm {
        width: 40px;
        height: 40px;
        min-width: 40px;
        background: linear-gradient(135deg, #667eea, #764ba2);
        color: #fff;
        font-weight: 700;
        font-size: 0.8rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
    }

    /* Content Card */
    .content-card {
        background: #fff;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        border: 1px solid #e9ecef;
        overflow: visible;
    }
    .content-card .card-header {
        background: none;
        border-bottom: 1px solid #e9ecef;
        padding: 16px 20px;
    }
    .content-card .card-body {
        padding: 20px;
    }
    .content-card .card-body.p-0 {
        padding: 0;
    }
    .content-card .card-footer {
        background: #f8f9fa;
        border-top: 1px solid #e9ecef;
        padding: 12px 20px;
    }

    /* Table */
    .table-custom th {
        font-size: 0.8rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #6c757d;
        background: #f8f9fa;
        border-bottom: 2px solid #e9ecef;
        padding: 12px 16px;
    }
    .table-custom td {
        vertical-align: middle;
        padding: 12px 16px;
    }
    .table-responsive {
        overflow: visible;
    }

    /* ============================================ */
    /* ✅ CUSTOM ACTION DROPDOWN (Bootstrap-free)    */
    /* ============================================ */
    .action-dropdown {
        position: relative;
        display: inline-block;
    }

    .action-toggle {
        width: 36px;
        height: 32px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #dee2e6;
        background: #fff;
        border-radius: 6px;
        cursor: pointer;
        transition: all 0.15s;
        color: #6c757d;
    }
    .action-toggle:hover {
        background: #e9ecef;
        color: #333;
        border-color: #adb5bd;
    }
    .action-toggle:focus {
        outline: none;
        box-shadow: 0 0 0 2px rgba(13,110,253,0.25);
    }

    .action-menu {
        display: none;
        position: absolute;
        right: 0;
        top: 100%;
        z-index: 9999;
        min-width: 200px;
        background: #fff;
        border: 1px solid #e0e0e0;
        border-radius: 10px;
        box-shadow: 0 10px 40px rgba(0,0,0,0.12);
        padding: 6px 0;
        margin-top: 4px;
        animation: actionFadeIn 0.15s ease;
    }

    @keyframes actionFadeIn {
        from { opacity: 0; transform: translateY(-4px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .action-menu.show {
        display: block;
    }

    .action-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 16px;
        font-size: 0.875rem;
        color: #333;
        text-decoration: none;
        cursor: pointer;
        border: none;
        background: none;
        width: 100%;
        text-align: left;
        transition: background 0.1s;
        font-family: inherit;
    }
    .action-item:hover {
        background: #f0f4ff;
        color: #0d6efd;
        text-decoration: none;
    }
    .action-item.text-danger:hover {
        background: #fff5f5;
        color: #dc3545;
    }
    .action-item.text-success:hover {
        background: #f0fff4;
        color: #198754;
    }
    .action-item i {
        width: 18px;
        text-align: center;
        font-size: 0.85rem;
    }

    .action-divider {
        height: 1px;
        background: #e9ecef;
        margin: 4px 0;
    }

    .action-form {
        margin: 0;
        padding: 0;
    }

    /* Pagination */
    .page-link {
        border: none;
        color: #6c757d;
        padding: 6px 12px;
        font-size: 0.85rem;
    }
    .page-item.active .page-link {
        background: #0d6efd;
        color: #fff;
        border-radius: 6px;
    }
    .page-link:hover {
        background: #e9ecef;
        color: #333;
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT (custom dropdown, no Bootstrap JS needed) -->
<!-- ============================================ -->
<script>
// ============================================
// CUSTOM ACTION MENU TOGGLE
// Works independently of Bootstrap
// ============================================
function toggleActionMenu(button) {
    // Close all other open menus first
    document.querySelectorAll('.action-menu.show').forEach(function(menu) {
        if (menu !== button.nextElementSibling) {
            menu.classList.remove('show');
        }
    });

    // Toggle this menu
    var menu = button.nextElementSibling;
    if (menu) {
        menu.classList.toggle('show');
    }
}

// Close menu when clicking outside
document.addEventListener('click', function(e) {
    if (!e.target.closest('.action-dropdown')) {
        document.querySelectorAll('.action-menu.show').forEach(function(menu) {
            menu.classList.remove('show');
        });
    }
});

// Close menu when pressing Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.action-menu.show').forEach(function(menu) {
            menu.classList.remove('show');
        });
    }
});

// Prevent menu from closing when clicking inside a form
document.querySelectorAll('.action-form').forEach(function(form) {
    form.addEventListener('click', function(e) {
        e.stopPropagation();
    });
});
</script>

<?php include '../includes/footer.php'; ?>