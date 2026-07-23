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

requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();


// Handle course deletion
if (isset($_POST['delete_course'])) {
    $course_id = (int)$_POST['course_id'];
    
    // Verify ownership
    $stmt = $db->prepare("SELECT id FROM courses WHERE id = ? AND instructor_id = ?");
    $stmt->execute([$course_id, $user['id']]);
    
    if ($stmt->fetch()) {
        try {
            $db->beginTransaction();
            
            // Delete related data first (due to foreign key constraints)
            // Delete quiz submissions
            $db->prepare("DELETE qs FROM quiz_submissions qs 
                          JOIN quizzes q ON qs.quiz_id = q.id 
                          WHERE q.course_id = ?")->execute([$course_id]);
            
            // Delete options for questions in quizzes
            $db->prepare("DELETE o FROM options o 
                          JOIN questions q ON o.question_id = q.id 
                          JOIN quizzes qz ON q.quiz_id = qz.id 
                          WHERE qz.course_id = ?")->execute([$course_id]);
            
            // Delete questions
            $db->prepare("DELETE q FROM questions q 
                          JOIN quizzes qz ON q.quiz_id = qz.id 
                          WHERE qz.course_id = ?")->execute([$course_id]);
            
            // Delete quizzes
            $db->prepare("DELETE FROM quizzes WHERE course_id = ?")->execute([$course_id]);
            
            // Delete lecture progress
            $db->prepare("DELETE lp FROM lecture_progress lp 
                          JOIN lectures l ON lp.lecture_id = l.id 
                          WHERE l.course_id = ?")->execute([$course_id]);
            
            // Delete lectures
            $db->prepare("DELETE FROM lectures WHERE course_id = ?")->execute([$course_id]);
            
            // Delete course materials
            $db->prepare("DELETE FROM course_materials WHERE course_id = ?")->execute([$course_id]);
            
            // Delete forum replies
            $db->prepare("DELETE fr FROM forum_replies fr 
                          JOIN forum_threads ft ON fr.thread_id = ft.id 
                          WHERE ft.course_id = ?")->execute([$course_id]);
            
            // Delete forum threads
            $db->prepare("DELETE FROM forum_threads WHERE course_id = ?")->execute([$course_id]);
            
            // Delete announcements
            $db->prepare("DELETE FROM announcements WHERE course_id = ?")->execute([$course_id]);
            
            // Delete case submissions
            $db->prepare("DELETE cs FROM case_submissions cs 
                          JOIN case_studies c ON cs.case_id = c.id 
                          WHERE c.course_id = ?")->execute([$course_id]);
            
            // Delete case studies
            $db->prepare("DELETE FROM case_studies WHERE course_id = ?")->execute([$course_id]);
            
            // Delete lab attempts
            $db->prepare("DELETE la FROM lab_attempts la 
                          JOIN virtual_labs vl ON la.lab_id = vl.id 
                          WHERE vl.course_id = ?")->execute([$course_id]);
            
            // Delete virtual labs
            $db->prepare("DELETE FROM virtual_labs WHERE course_id = ?")->execute([$course_id]);
            
            // Delete enrollments
            $db->prepare("DELETE FROM enrollments WHERE course_id = ?")->execute([$course_id]);
            
            // Finally delete the course
            $db->prepare("DELETE FROM courses WHERE id = ?")->execute([$course_id]);
            
            $db->commit();
            $_SESSION['success'] = "Course deleted successfully.";
        } catch (Exception $e) {
            $db->rollBack();
            $_SESSION['error'] = "Failed to delete course. Please try again.";
        }
    }
    
    header("Location: my_courses.php");
    exit();
}

// Fetch instructor's courses with statistics
$stmt = $db->prepare("
    SELECT 
        c.*,
        (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id) as enrolled_count,
        (SELECT COUNT(*) FROM lectures WHERE course_id = c.id) as lecture_count,
        (SELECT COUNT(*) FROM quizzes WHERE course_id = c.id) as quiz_count,
        (SELECT COUNT(*) FROM course_materials WHERE course_id = c.id) as material_count,
        (SELECT COUNT(*) FROM case_studies WHERE course_id = c.id) as case_count,
        (SELECT COUNT(*) FROM virtual_labs WHERE course_id = c.id) as lab_count,
        (SELECT COUNT(*) FROM announcements WHERE course_id = c.id) as announcement_count
    FROM courses c
    WHERE c.instructor_id = ?
    ORDER BY c.created_at DESC
");
$stmt->execute([$user['id']]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$totalStudents = array_sum(array_column($courses, 'enrolled_count'));
$totalLectures = array_sum(array_column($courses, 'lecture_count'));
$totalQuizzes = array_sum(array_column($courses, 'quiz_count'));



include 'includes/sidebar.php';
include 'includes/topbar.php';
?>


<div class="main-content">
    <!-- Top Navbar -->
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-book me-2"></i>My Courses</h5>
            <span>Manage your courses and content</span>
        </div>
        <a href="create_course.php" class="btn btn-primary">
            <i class="fas fa-plus me-2"></i>Create New Course
        </a>
    </div>

    <!-- Alerts -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon purple">
                    <i class="fas fa-book-open"></i>
                </div>
                <h3><?php echo count($courses); ?></h3>
                <p>Total Courses</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon green">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <h3><?php echo $totalStudents; ?></h3>
                <p>Total Students</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon blue">
                    <i class="fas fa-video"></i>
                </div>
                <h3><?php echo $totalLectures; ?></h3>
                <p>Total Lectures</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon orange">
                    <i class="fas fa-question-circle"></i>
                </div>
                <h3><?php echo $totalQuizzes; ?></h3>
                <p>Total Quizzes</p>
            </div>
        </div>
    </div>

    <!-- Courses Grid -->
    <?php if (empty($courses)): ?>
        <div class="content-card">
            <div class="card-body text-center py-5">
                <i class="fas fa-book-open fa-4x text-muted mb-4"></i>
                <h4 class="text-muted">No Courses Yet</h4>
                <p class="text-muted mb-4">You haven't created any courses. Get started by creating your first course!</p>
                <a href="create_course.php" class="btn btn-primary btn-lg">
                    <i class="fas fa-plus me-2"></i>Create Your First Course
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($courses as $course): ?>
            <div class="col-lg-6 col-xl-4">
                <div class="content-card h-100">
                    <!-- Course Header -->
                    <div class="position-relative">
                        <div class="course-image" style="height: 120px; background: linear-gradient(135deg, #2c5aa0 0%, #1e3a5f 100%); border-radius: 12px 12px 0 0; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-book-medical fa-3x text-white opacity-75"></i>
                        </div>
                        <span class="position-absolute top-0 end-0 m-2 badge bg-light text-dark">
                            <i class="fas fa-users me-1"></i><?php echo $course['enrolled_count']; ?> students
                        </span>
                    </div>
                    
                    <div class="card-body">
                        <!-- Course Title & Department -->
                        <h5 class="card-title mb-2"><?php echo htmlspecialchars($course['title']); ?></h5>
                        <span class="badge bg-secondary mb-3"><?php echo htmlspecialchars($course['department'] ?? 'General'); ?></span>
                        
                        <!-- Description -->
                        <p class="text-muted small mb-3">
                            <?php echo htmlspecialchars(substr($course['description'] ?? 'No description available.', 0, 100)); ?>
                            <?php echo strlen($course['description'] ?? '') > 100 ? '...' : ''; ?>
                        </p>
                        
                        <!-- Course Stats -->
                        <div class="row g-2 mb-3">
                            <div class="col-4 text-center">
                                <div class="bg-light rounded p-2">
                                    <i class="fas fa-video text-primary"></i>
                                    <div class="small fw-bold"><?php echo $course['lecture_count']; ?></div>
                                    <div class="small text-muted">Lectures</div>
                                </div>
                            </div>
                            <div class="col-4 text-center">
                                <div class="bg-light rounded p-2">
                                    <i class="fas fa-question-circle text-warning"></i>
                                    <div class="small fw-bold"><?php echo $course['quiz_count']; ?></div>
                                    <div class="small text-muted">Quizzes</div>
                                </div>
                            </div>
                            <div class="col-4 text-center">
                                <div class="bg-light rounded p-2">
                                    <i class="fas fa-file-alt text-success"></i>
                                    <div class="small fw-bold"><?php echo $course['material_count']; ?></div>
                                    <div class="small text-muted">Materials</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Additional Stats (Collapsed) -->
                        <div class="d-flex justify-content-between text-muted small mb-3">
                            <span><i class="fas fa-briefcase-medical me-1"></i><?php echo $course['case_count']; ?> Cases</span>
                            <span><i class="fas fa-flask me-1"></i><?php echo $course['lab_count']; ?> Labs</span>
                            <span><i class="fas fa-bullhorn me-1"></i><?php echo $course['announcement_count']; ?> Posts</span>
                        </div>
                        
                        <!-- Created Date -->
                        <div class="text-muted small mb-3">
                            <i class="fas fa-calendar me-1"></i>Created: <?php echo date('M d, Y', strtotime($course['created_at'])); ?>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="d-flex gap-2">
                            <a href="course_detail.php?id=<?php echo $course['id']; ?>" class="btn btn-primary btn-sm flex-grow-1">
                                <i class="fas fa-eye me-1"></i>View & Manage
                            </a>
                            <div class="dropdown">
                                <button class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <a class="dropdown-item" href="edit_course.php?id=<?php echo $course['id']; ?>">
                                            <i class="fas fa-edit me-2 text-warning"></i>Edit Course
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="add_lecture.php?course_id=<?php echo $course['id']; ?>">
                                            <i class="fas fa-video me-2 text-primary"></i>Add Lecture
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="create_quiz.php?course_id=<?php echo $course['id']; ?>">
                                            <i class="fas fa-question-circle me-2 text-info"></i>Add Quiz
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="upload_material.php?course_id=<?php echo $course['id']; ?>">
                                            <i class="fas fa-upload me-2 text-success"></i>Upload Material
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <a class="dropdown-item" href="course_students.php?id=<?php echo $course['id']; ?>">
                                            <i class="fas fa-users me-2 text-secondary"></i>View Students
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="course_grades.php?id=<?php echo $course['id']; ?>">
                                            <i class="fas fa-chart-bar me-2 text-purple"></i>View Grades
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <form method="POST" onsubmit="return confirm('Are you sure you want to delete this course? This action cannot be undone and will delete all associated content.');">
                                            <input type="hidden" name="course_id" value="<?php echo $course['id']; ?>">
                                            <button type="submit" name="delete_course" class="dropdown-item text-danger">
                                                <i class="fas fa-trash me-2"></i>Delete Course
                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'includes/footer.php'; ?>