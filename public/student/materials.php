<?php
$pageTitle = "Study Materials - TSMHS LMS";
require_once '../database.php';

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

requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();


$stmt = $db->prepare("
    SELECT cm.*, c.title as course_title
    FROM course_materials cm
    JOIN courses c ON cm.course_id = c.id
    JOIN enrollments e ON c.id = e.course_id
    WHERE e.student_id = ?
    ORDER BY cm.uploaded_at DESC
");
$stmt->execute([$user['id']]);
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>
<div class="sidebar">

<div class="main-content">
    <div class="top-navbar"><div class="welcome-text"><h5>Study Materials</h5></div></div>
    <div class="content-card">
        <div class="card-body">
            <table class="table table-custom table-hover">
                <thead><tr><th>Material</th><th>Course</th><th>Type</th><th>Date</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach($materials as $m): ?>
                    <tr>
                        <td><i class="fas fa-file-alt me-2 text-primary"></i><?php echo htmlspecialchars($m['title']); ?></td>
                        <td><?php echo htmlspecialchars($m['course_title']); ?></td>
                        <td><span class="badge bg-secondary"><?php echo strtoupper($m['file_type'] ?? 'FILE'); ?></span></td>
                        <td><?php echo date('M d, Y', strtotime($m['uploaded_at'])); ?></td>
                        <td><a href="../<?php echo $m['file_path']; ?>" class="btn btn-sm btn-outline-primary" download><i class="fas fa-download"></i></a></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($materials)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No materials available.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>