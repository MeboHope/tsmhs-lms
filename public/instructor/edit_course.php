<?php
$pageTitle = "Edit Course - TSMHS LMS";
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

$course_id = (int)($_GET['id'] ?? 0);
$errors = [];
$success = '';

// Verify ownership
$stmt = $db->prepare("SELECT * FROM courses WHERE id = ? AND instructor_id = ?");
$stmt->execute([$course_id, $user['id']]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    $_SESSION['error'] = "Course not found or access denied.";
    header("Location: my_courses.php");
    exit();
}

// Available departments
$departments = [
    'POTT' => 'Pharmacy & Operating Theatre Technology (POTT)',
    'HRIT' => 'Health Records & Information Technology (HRIT)',
    'Nutrition' => 'Nutrition & Dietetics',
    'Nursing' => 'Nursing',
    'Clinical Medicine' => 'Clinical Medicine',
    'Medical Laboratory' => 'Medical Laboratory Sciences',
    'Public Health' => 'Public Health',
    'Health and Social Sciences' => 'Health and Social Sciences',
    'Counseling Psychology' => 'Counseling Psychology',
    'Radiography' => 'Radiography & Imaging',
    'Physiotherapy' => 'Physiotherapy',
    'Dental Technology' => 'Dental Technology',
    'Community Health' => 'Community Health'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $department = $_POST['department'];
    
    // Validation
    if (empty($title)) {
        $errors[] = "Course title is required.";
    } elseif (strlen($title) > 255) {
        $errors[] = "Course title must not exceed 255 characters.";
    }
    
    if (empty($department)) {
        $errors[] = "Please select a department.";
    }
    
    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE courses SET title = ?, description = ?, department = ? WHERE id = ?");
        $stmt->execute([$title, $description, $department, $course_id]);
        
        $success = "Course updated successfully!";
        
        // Refresh course data
        $stmt = $db->prepare("SELECT * FROM courses WHERE id = ?");
        $stmt->execute([$course_id]);
        $course = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>


<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-edit me-2"></i>Edit Course</h5>
            <span>Update course information</span>
        </div>
        <div class="d-flex gap-2">
            <a href="course_detail.php?id=<?php echo $course_id; ?>" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left me-2"></i>Back to Course
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-header">
                    <h5>Course Information</h5>
                </div>
                <div class="card-body">
                    <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show">
                            <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i>
                            <?php foreach ($errors as $e): ?>
                                <p class="mb-0"><?php echo $e; ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Course Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control" 
                                   value="<?php echo htmlspecialchars($course['title']); ?>" required>
                            <small class="text-muted">Choose a clear, descriptive title for your course.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Department <span class="text-danger">*</span></label>
                            <select name="department" class="form-select" required>
                                <option value="">-- Select Department --</option>
                                <?php foreach ($departments as $key => $value): ?>
                                    <option value="<?php echo $key; ?>" <?php echo $course['department'] === $key ? 'selected' : ''; ?>>
                                        <?php echo $value; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="6" 
                                      placeholder="Provide a detailed description of what students will learn..."><?php echo htmlspecialchars($course['description'] ?? ''); ?></textarea>
                            <small class="text-muted">A good description helps students understand what the course covers.</small>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Save Changes
                            </button>
                            <a href="course_detail.php?id=<?php echo $course_id; ?>" class="btn btn-secondary">
                                Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <!-- Course Stats Sidebar -->
            <div class="content-card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-chart-pie me-2"></i>Course Stats</h5>
                </div>
                <div class="card-body">
                    <?php
                    // Get stats
                    $stmt = $db->prepare("SELECT COUNT(*) FROM enrollments WHERE course_id = ?");
                    $stmt->execute([$course_id]);
                    $enrolledCount = $stmt->fetchColumn();
                    
                    $stmt = $db->prepare("SELECT COUNT(*) FROM lectures WHERE course_id = ?");
                    $stmt->execute([$course_id]);
                    $lectureCount = $stmt->fetchColumn();
                    
                    $stmt = $db->prepare("SELECT COUNT(*) FROM quizzes WHERE course_id = ?");
                    $stmt->execute([$course_id]);
                    $quizCount = $stmt->fetchColumn();
                    ?>
                    
                    <div class="d-flex justify-content-between mb-2">
                        <span><i class="fas fa-users text-primary me-2"></i>Enrolled Students</span>
                        <strong><?php echo $enrolledCount; ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span><i class="fas fa-video text-success me-2"></i>Lectures</span>
                        <strong><?php echo $lectureCount; ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span><i class="fas fa-question-circle text-warning me-2"></i>Quizzes</span>
                        <strong><?php echo $quizCount; ?></strong>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between text-muted small">
                        <span>Created</span>
                        <span><?php echo date('M d, Y', strtotime($course['created_at'])); ?></span>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="add_lecture.php?course_id=<?php echo $course_id; ?>" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-video me-2"></i>Add Lecture
                        </a>
                        <a href="create_quiz.php?course_id=<?php echo $course_id; ?>" class="btn btn-outline-warning btn-sm">
                            <i class="fas fa-question-circle me-2"></i>Create Quiz
                        </a>
                        <a href="upload_material.php?course_id=<?php echo $course_id; ?>" class="btn btn-outline-success btn-sm">
                            <i class="fas fa-upload me-2"></i>Upload Material
                        </a>
                        <a href="create_announcement.php?course_id=<?php echo $course_id; ?>" class="btn btn-outline-info btn-sm">
                            <i class="fas fa-bullhorn me-2"></i>Post Announcement
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>