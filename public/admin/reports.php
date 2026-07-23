<?php
$pageTitle = "Reports - TSMHS LMS";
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

// Avg Quiz Score
$stmt = $db->query("SELECT AVG(percentage) as avg FROM quiz_submissions");
$avgScore = $stmt->fetchColumn();

// Top Courses
$stmt = $db->query("SELECT c.title, COUNT(e.id) as cnt FROM courses c LEFT JOIN enrollments e ON c.id = e.course_id GROUP BY c.id ORDER BY cnt DESC LIMIT 5");
$topCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'sidebar.php';
?>
<?php include 'topbar.php'; ?>
<div class="main-content">
    <div class="top-navbar"><div class="welcome-text"><h5>Reports & Analytics</h5></div></div>
    
    <div class="row g-4 mb-4">
        <div class="col-md-6">
            <div class="stat-card">
                <div class="icon blue"><i class="fas fa-percentage"></i></div>
                <h3><?php echo number_format($avgScore, 1); ?>%</h3>
                <p>Average Quiz Score</p>
            </div>
        </div>
        <div class="col-md-6">
            <div class="stat-card">
                <div class="icon green"><i class="fas fa-trophy"></i></div>
                <h3><?php echo $topCourses[0]['title'] ?? 'N/A'; ?></h3>
                <p>Most Popular Course</p>
            </div>
        </div>
    </div>

    <div class="content-card">
        <div class="card-header"><h5>Top Courses by Enrollment</h5></div>
        <div class="card-body">
            <?php foreach($topCourses as $c): ?>
            <div class="d-flex justify-content-between mb-2">
                <span><?php echo htmlspecialchars($c['title']); ?></span>
                <span class="badge bg-primary"><?php echo $c['cnt']; ?> students</span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>