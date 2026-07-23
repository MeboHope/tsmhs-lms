<?php
$pageTitle = "Create Announcement - TSMHS LMS";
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

$errors = [];
$success = '';

// Get instructor's courses
$stmt = $db->prepare("SELECT id, title FROM courses WHERE instructor_id = ? ORDER BY title");
$stmt->execute([$user['id']]);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_id = (int)$_POST['course_id'];
    $title = trim($_POST['title']);
    $content = trim($_POST['content']);
    
    if (empty($title)) $errors[] = "Title is required.";
    if (empty($content)) $errors[] = "Content is required.";
    if (empty($course_id)) $errors[] = "Please select a course.";
    
    // Verify course ownership
    $stmt = $db->prepare("SELECT id FROM courses WHERE id = ? AND instructor_id = ?");
    $stmt->execute([$course_id, $user['id']]);
    if (!$stmt->fetch()) {
        $errors[] = "Invalid course selected.";
    }
    
    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO announcements (course_id, instructor_id, title, content) VALUES (?, ?, ?, ?)");
        $stmt->execute([$course_id, $user['id'], $title, $content]);
        
        // Notify enrolled students
        $stmt = $db->prepare("SELECT student_id FROM enrollments WHERE course_id = ?");
        $stmt->execute([$course_id]);
        $students = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($students as $student_id) {
            $stmt = $db->prepare("
                INSERT INTO notifications (user_id, title, message, type) 
                VALUES (?, ?, ?, 'info')
            ");
            $stmt->execute([$student_id, "New Announcement: $title", "A new announcement has been posted in your course."]);
        }
        
        $success = "Announcement created successfully!";
    }
}


include 'includes/sidebar.php';
include 'includes/topbar.php';
?>


<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-plus me-2"></i>Create Announcement</h5>
            <span>Post a new announcement to your students</span>
        </div>
        <a href="announcements.php" class="btn btn-outline-primary">
            <i class="fas fa-arrow-left me-2"></i>Back
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-body">
                    <?php if ($success): ?>
                        <div class="alert alert-success"><i class="fas fa-check-circle me-2"></i><?php echo $success; ?></div>
                    <?php endif; ?>
                    
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <?php foreach ($errors as $e): ?><p class="mb-0"><?php echo $e; ?></p><?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($courses)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                            <p>Create a course first to post announcements.</p>
                            <a href="create_course.php" class="btn btn-primary">Create Course</a>
                        </div>
                    <?php else: ?>
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Course <span class="text-danger">*</span></label>
                                <select name="course_id" class="form-select" required>
                                    <option value="">-- Select Course --</option>
                                    <?php foreach ($courses as $c): ?>
                                        <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['title']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Title <span class="text-danger">*</span></label>
                                <input type="text" name="title" class="form-control" placeholder="Announcement title" required>
                            </div>

                            <div class="mb-4">
                                <label class="form-label">Content <span class="text-danger">*</span></label>
                                <textarea name="content" class="form-control" rows="6" placeholder="Write your announcement here..." required></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane me-2"></i>Post Announcement
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'includes/footer.php'; ?>