<?php
$pageTitle = "My Courses - TSMHS LMS";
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


// Get enrolled courses with progress
$stmt = $db->prepare("
    SELECT 
        c.*, 
        e.enrolled_at, 
        e.completed_at,
        u.first_name as instructor_first, 
        u.last_name as instructor_last,
        (SELECT COUNT(*) FROM lectures WHERE course_id = c.id) as total_lectures,
        (SELECT COUNT(*) FROM lecture_progress lp 
         JOIN lectures l ON lp.lecture_id = l.id 
         WHERE l.course_id = c.id AND lp.student_id = ? AND lp.completed = 1) as completed_lectures,
        (SELECT COUNT(*) FROM quizzes WHERE course_id = c.id) as total_quizzes,
        (SELECT COUNT(*) FROM quiz_submissions qs 
         JOIN quizzes q ON qs.quiz_id = q.id 
         WHERE q.course_id = c.id AND qs.student_id = ?) as completed_quizzes,
        (SELECT AVG(percentage) FROM quiz_submissions qs 
         JOIN quizzes q ON qs.quiz_id = q.id 
         WHERE q.course_id = c.id AND qs.student_id = ?) as avg_quiz_score,
        (SELECT COUNT(*) FROM course_materials WHERE course_id = c.id) as total_materials,
        (SELECT COUNT(*) FROM case_studies WHERE course_id = c.id) as total_cases,
        (SELECT COUNT(*) FROM virtual_labs WHERE course_id = c.id) as total_labs
    FROM enrollments e
    JOIN courses c ON e.course_id = c.id
    JOIN users u ON c.instructor_id = u.id
    WHERE e.student_id = ?
    ORDER BY e.enrolled_at DESC
");
$stmt->execute([$user['id'], $user['id'], $user['id'], $user['id']]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$totalEnrolled = count($courses);
$completedCourses = count(array_filter($courses, fn($c) => $c['completed_at']));
$inProgressCourses = $totalEnrolled - $completedCourses;

// Overall average score
$allScores = array_filter(array_column($courses, 'avg_quiz_score'));
$overallAvgScore = count($allScores) > 0 ? array_sum($allScores) / count($allScores) : 0;

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-book me-2"></i>My Units</h5>
            <span>View and continue your enrolled units</span>
        </div>
        <a href="browse_courses.php" class="btn btn-primary">
            <i class="fas fa-search me-2"></i>Browse More Units
        </a>
    </div>

    <!-- Statistics Cards -->
    <div class="row g-4 mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="icon blue"><i class="fas fa-book-open"></i></div>
                <h3><?php echo $totalEnrolled; ?></h3>
                <p>Enrolled Units</p>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="icon orange"><i class="fas fa-spinner"></i></div>
                <h3><?php echo $inProgressCourses; ?></h3>
                <p>In Progress</p>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="icon green"><i class="fas fa-check-circle"></i></div>
                <h3><?php echo $completedCourses; ?></h3>
                <p>Completed</p>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="icon purple"><i class="fas fa-percentage"></i></div>
                <h3><?php echo number_format($overallAvgScore, 1); ?>%</h3>
                <p>Avg Quiz Score</p>
            </div>
        </div>
    </div>

    <!-- Filter Tabs -->
    <ul class="nav nav-pills mb-4" id="courseFilter">
        <li class="nav-item">
            <button class="nav-link active" data-filter="all">All Units (<?php echo $totalEnrolled; ?>)</button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-filter="progress">In Progress (<?php echo $inProgressCourses; ?>)</button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-filter="completed">Completed (<?php echo $completedCourses; ?>)</button>
        </li>
    </ul>

    <!-- Courses Grid -->
    <?php if (empty($courses)): ?>
        <div class="content-card">
            <div class="card-body text-center py-5">
                <i class="fas fa-book-open fa-4x text-muted mb-4"></i>
                <h4 class="text-muted">No Enrolled Units</h4>
                <p class="text-muted mb-4">You haven't enrolled in any units yet. Start learning today!</p>
                <a href="browse_courses.php" class="btn btn-primary btn-lg">
                    <i class="fas fa-search me-2"></i>Browse Available Units
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4" id="coursesContainer">
            <?php foreach ($courses as $course): 
                $lectureProgress = $course['total_lectures'] > 0 
                    ? ($course['completed_lectures'] / $course['total_lectures']) * 100 
                    : 0;
                $quizProgress = $course['total_quizzes'] > 0 
                    ? ($course['completed_quizzes'] / $course['total_quizzes']) * 100 
                    : 0;
                $overallProgress = ($lectureProgress + $quizProgress) / 2;
                $isCompleted = $course['completed_at'] !== null;
            ?>
            <div class="col-lg-6 col-xl-4 course-item" data-status="<?php echo $isCompleted ? 'completed' : 'progress'; ?>">
                <div class="content-card h-100">
                    <!-- Course Header -->
                    <div class="position-relative">
                        <div class="course-image" style="height: 140px; background: linear-gradient(135deg, <?php echo $isCompleted ? '#4caf50, #8bc34a' : '#2c5aa0, #1e3a5f'; ?>); border-radius: 12px 12px 0 0; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-<?php echo $isCompleted ? 'trophy' : 'book-medical'; ?> fa-3x text-white opacity-75"></i>
                        </div>
                        <?php if ($isCompleted): ?>
                            <span class="position-absolute top-0 end-0 m-2 badge bg-success">
                                <i class="fas fa-check me-1"></i>Completed
                            </span>
                        <?php else: ?>
                            <span class="position-absolute top-0 end-0 m-2 badge bg-warning text-dark">
                                <i class="fas fa-spinner me-1"></i>In Progress
                            </span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="card-body">
                        <!-- Course Title -->
                        <h5 class="card-title mb-2"><?php echo htmlspecialchars($course['title']); ?></h5>
                        <p class="text-muted small mb-2">
                            <i class="fas fa-chalkboard-teacher me-1"></i>
                            <?php echo htmlspecialchars($course['instructor_first'] . ' ' . $course['instructor_last']); ?>
                        </p>
                        <span class="badge bg-secondary mb-3"><?php echo htmlspecialchars($course['department'] ?? 'General'); ?></span>
                        
                        <!-- Overall Progress Bar -->
                        <div class="mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <small>Overall Progress</small>
                                <small class="fw-bold"><?php echo number_format($overallProgress, 0); ?>%</small>
                            </div>
                            <div class="progress" style="height: 10px;">
                                <div class="progress-bar <?php echo $isCompleted ? 'bg-success' : 'bg-primary'; ?>" 
                                     style="width: <?php echo $overallProgress; ?>%"></div>
                            </div>
                        </div>
                        
                        <!-- Course Stats -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <div class="bg-light rounded p-2 text-center">
                                    <small class="d-block text-muted">Lectures</small>
                                    <strong><?php echo $course['completed_lectures']; ?>/<?php echo $course['total_lectures']; ?></strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="bg-light rounded p-2 text-center">
                                    <small class="d-block text-muted">Quizzes</small>
                                    <strong><?php echo $course['completed_quizzes']; ?>/<?php echo $course['total_quizzes']; ?></strong>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Additional Info -->
                        <div class="d-flex justify-content-between text-muted small mb-3">
                            <span><i class="fas fa-file-alt me-1"></i><?php echo $course['total_materials']; ?> Materials</span>
                            <span><i class="fas fa-briefcase-medical me-1"></i><?php echo $course['total_cases']; ?> Cases</span>
                            <span><i class="fas fa-flask me-1"></i><?php echo $course['total_labs']; ?> Labs</span>
                        </div>
                        
                        <!-- Quiz Score -->
                        <?php if ($course['avg_quiz_score']): ?>
                        <div class="mb-3">
                            <small class="text-muted">Average Quiz Score:</small>
                            <span class="badge <?php echo $course['avg_quiz_score'] >= 50 ? 'bg-success' : 'bg-danger'; ?> ms-2">
                                <?php echo number_format($course['avg_quiz_score'], 1); ?>%
                            </span>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Enrolled Date -->
                        <div class="text-muted small mb-3">
                            <i class="fas fa-calendar-plus me-1"></i>
                            Enrolled: <?php echo date('M d, Y', strtotime($course['enrolled_at'])); ?>
                        </div>
                        
                        <!-- Action Button -->
                        <a href="course.php?id=<?php echo $course['id']; ?>" class="btn btn-<?php echo $isCompleted ? 'success' : 'primary'; ?> w-100">
                            <i class="fas fa-<?php echo $isCompleted ? 'redo' : 'play'; ?> me-2"></i>
                            <?php echo $isCompleted ? 'Review Course' : 'Continue Learning'; ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
// Filter functionality
document.querySelectorAll('#courseFilter .nav-link').forEach(btn => {
    btn.addEventListener('click', function() {
        // Update active state
        document.querySelectorAll('#courseFilter .nav-link').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        
        const filter = this.dataset.filter;
        const items = document.querySelectorAll('.course-item');
        
        items.forEach(item => {
            if (filter === 'all') {
                item.style.display = '';
            } else if (filter === 'completed') {
                item.style.display = item.dataset.status === 'completed' ? '' : 'none';
            } else if (filter === 'progress') {
                item.style.display = item.dataset.status === 'progress' ? '' : 'none';
            }
        });
    });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>