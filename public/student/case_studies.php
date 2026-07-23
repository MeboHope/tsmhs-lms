<?php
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
    SELECT cs.*, c.title as course_title, s.score, s.submitted_at
    FROM case_studies cs
    JOIN enrollments e ON cs.course_id = e.course_id
    JOIN courses c ON cs.course_id = c.id
    LEFT JOIN case_submissions s ON cs.id = s.case_id AND s.student_id = ?
    WHERE e.student_id = ?
");
$stmt->execute([$user['id'], $user['id']]);
$cases = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="main-content">
    <div class="top-navbar"><h5>Clinical Case Studies</h5></div>
    <div class="row">
        <?php foreach($cases as $case): ?>
        <div class="col-md-6 mb-4">
            <div class="content-card h-100">
                <div class="card-body">
                    <span class="badge bg-info mb-2"><?php echo $case['course_title']; ?></span>
                    <h5><?php echo htmlspecialchars($case['title']); ?></h5>
                    <p class="small text-muted"><?php echo substr($case['description'], 0, 100); ?>...</p>
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <?php if($case['submitted_at']): ?>
                            <span class="text-success small"><i class="fas fa-check"></i> Submitted</span>
                            <a href="case_study.php?id=<?php echo $case['id']; ?>" class="btn btn-sm btn-outline-primary">View Result</a>
                        <?php else: ?>
                            <span class="text-warning small"><i class="fas fa-exclamation-circle"></i> Pending</span>
                            <a href="case_study.php?id=<?php echo $case['id']; ?>" class="btn btn-sm btn-primary">Start Analysis</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>