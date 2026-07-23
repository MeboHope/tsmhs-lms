<?php
$pageTitle = "All Courses - TSMHS LMS";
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
    SELECT c.*, u.first_name, u.last_name, 
    (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id) as enrolled
    FROM courses c JOIN users u ON c.instructor_id = u.id ORDER BY c.created_at DESC
");
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
include 'sidebar.php';

?>
<?php include 'topbar.php'; ?>

<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text"><h5>All Courses</h5></div>
    </div>
    <div class="content-card">
        <div class="card-body">
            <table class="table table-custom table-hover">
                <thead><tr><th>Course</th><th>Instructor</th><th>Department</th><th>Enrolled</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach($courses as $c): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($c['title']); ?></strong><br><small class="text-muted"><?php echo substr($c['description'] ?? '',0,50); ?>...</small></td>
                        <td><?php echo $c['first_name'] . ' ' . $c['last_name']; ?></td>
                        <td><span class="badge bg-secondary"><?php echo $c['department']; ?></span></td>
                        <td><span class="badge bg-success"><?php echo $c['enrolled']; ?></span></td>
                        <td><?php echo date('M d, Y', strtotime($c['created_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
<?php include 'footer.php'; ?>