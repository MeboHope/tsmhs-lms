<?php
$pageTitle = "Departments - TSMHS LMS";
session_start();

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
        'id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? null,
        'email' => $_SESSION['email'] ?? null,
        'first_name' => $_SESSION['first_name'] ?? null,
        'last_name' => $_SESSION['last_name'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'department' => $_SESSION['department'] ?? null
    ];
}

require_once 'database.php';
requireRole('admin');

$db = (new Database())->getConnection();
$stmt = $db->query("
    SELECT department, COUNT(*) as user_count,
    SUM(CASE WHEN role='student' THEN 1 ELSE 0 END) as students,
    SUM(CASE WHEN role='instructor' THEN 1 ELSE 0 END) as instructors
    FROM users WHERE department IS NOT NULL GROUP BY department ORDER BY department
");
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
include 'sidebar.php';
?>
<?php include 'topbar.php'; ?>

<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text"><h5>Departments</h5><span>Manage departments</span></div>
    </div>
    
    <div class="content-card">
        <div class="card-body">
            <table class="table table-custom table-hover">
                <thead><tr><th>Department</th><th>Total Users</th><th>Students</th><th>Instructors</th></tr></thead>
                <tbody>
                    <?php foreach($departments as $d): ?>
                    <tr>
                        <td><i class="fas fa-building me-2 text-primary"></i><?php echo htmlspecialchars($d['department']); ?></td>
                        <td><span class="badge bg-primary"><?php echo $d['user_count']; ?></span></td>
                        <td><?php echo $d['students']; ?></td>
                        <td><?php echo $d['instructors']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>