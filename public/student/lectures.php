<?php
$pageTitle = "My Lectures - TSMHS LMS";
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


// Get all lectures from enrolled courses
$stmt = $db->prepare("
    SELECT l.*, c.title as course_title, c.id as course_id,
           lp.watch_percentage, lp.completed, lp.last_watched_at
    FROM lectures l
    JOIN courses c ON l.course_id = c.id
    JOIN enrollments e ON c.id = e.course_id
    LEFT JOIN lecture_progress lp ON l.id = lp.lecture_id AND lp.student_id = ?
    WHERE e.student_id = ?
    ORDER BY c.title, l.created_at
");
$stmt->execute([$user['id'], $user['id']]);
$lectures = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group by course
$lecturesByCourse = [];
foreach ($lectures as $lecture) {
    $lecturesByCourse[$lecture['course_title']][] = $lecture;
}

$totalLectures = count($lectures);
$completedLectures = count(array_filter($lectures, fn($l) => $l['completed']));
$inProgressLectures = count(array_filter($lectures, fn($l) => !$l['completed'] && $l['watch_percentage'] > 0));

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-video me-2"></i>My Lectures</h5>
            <span>Watch video lectures from your enrolled courses</span>
        </div>
    </div>

    <!-- Stats -->
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="stat-card">
                <div class="icon blue"><i class="fas fa-video"></i></div>
                <h3><?php echo $totalLectures; ?></h3>
                <p>Total Lectures</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="icon green"><i class="fas fa-check-circle"></i></div>
                <h3><?php echo $completedLectures; ?></h3>
                <p>Completed</p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="icon orange"><i class="fas fa-play-circle"></i></div>
                <h3><?php echo $inProgressLectures; ?></h3>
                <p>In Progress</p>
            </div>
        </div>
    </div>

    <?php if (empty($lectures)): ?>
        <div class="content-card">
            <div class="card-body text-center py-5 text-muted">
                <i class="fas fa-video fa-3x mb-3"></i>
                <p>No lectures available. Enroll in courses to access lectures.</p>
                <a href="browse_courses.php" class="btn btn-primary">Browse Courses</a>
            </div>
        </div>
    <?php else: ?>
        <!-- Lectures grouped by course -->
        <?php foreach ($lecturesByCourse as $courseName => $courseLectures): ?>
        <div class="content-card mb-4">
            <div class="card-header">
                <h5><i class="fas fa-book me-2"></i><?php echo htmlspecialchars($courseName); ?></h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <?php foreach ($courseLectures as $index => $lecture): ?>
                    <div class="col-lg-6 col-xl-4">
                        <div class="border rounded p-3 h-100 <?php echo $lecture['completed'] ? 'border-success' : ''; ?>">
                            <div class="d-flex align-items-start gap-3">
                                <div class="bg-<?php echo $lecture['completed'] ? 'success' : ($lecture['watch_percentage'] > 0 ? 'warning' : 'secondary'); ?> text-white rounded d-flex align-items-center justify-content-center" style="width:50px;height:50px;">
                                    <?php if ($lecture['completed']): ?>
                                        <i class="fas fa-check"></i>
                                    <?php else: ?>
                                        <span><?php echo $index + 1; ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($lecture['title']); ?></h6>
                                    <small class="text-muted">
                                        <i class="fas fa-clock me-1"></i><?php echo $lecture['duration'] ?? 'N/A'; ?> mins
                                    </small>
                                    
                                    <?php if ($lecture['watch_percentage'] > 0): ?>
                                    <div class="progress mt-2" style="height:5px;">
                                        <div class="progress-bar bg-<?php echo $lecture['completed'] ? 'success' : 'primary'; ?>" 
                                             style="width:<?php echo $lecture['watch_percentage']; ?>%"></div>
                                    </div>
                                    <small class="text-muted"><?php echo number_format($lecture['watch_percentage'], 0); ?>% watched</small>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <a href="watch_lecture.php?id=<?php echo $lecture['id']; ?>" class="btn btn-sm btn-<?php echo $lecture['completed'] ? 'outline-success' : 'primary'; ?> w-100 mt-3">
                                <i class="fas fa-play me-1"></i>
                                <?php echo $lecture['completed'] ? 'Watch Again' : ($lecture['watch_percentage'] > 0 ? 'Continue' : 'Start'); ?>
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>