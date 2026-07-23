<?php
$pageTitle = "Create Course - TSMHS LMS";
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $department = trim($_POST['department']);
    
    if (empty($title)) $errors[] = "Title is required.";
    
    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO courses (title, description, instructor_id, department) VALUES (?, ?, ?, ?)");
        $stmt->execute([$title, $description, $user['id'], $department]);
        $success = "Course created successfully!";
    }
}
// ── AJAX HANDLER ───────────────────────────────────────────────
if (isset($_POST['action']) && $_POST['action'] === 'mark_read' && isset($_POST['csrf_token']) && $_POST['csrf_token'] === ($_SESSION['csrf_token'] ?? '')) {
    $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$instructorId]);
    echo json_encode(['success' => true]); exit;
}


include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="main-content">
    <div class="top-navbar"><div class="welcome-text"><h5>Create New Course</h5></div></div>
    
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-body">
                    <?php if($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
                    <?php if(!empty($errors)): ?><div class="alert alert-danger"><?php foreach($errors as $e) echo "<p class='mb-0'>$e</p>"; ?></div><?php endif; ?>
                    
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Course Title *</label>
                            <input type="text" name="title" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Department</label>
                            <select name="department" class="form-select">
                                <option value="POTT">POTT</option>
                                <option value="HRIT">HRIT</option>
                                <option value="Nutrition">Nutrition</option>
                                <option value="Clinical Medicine">Clinical Medicine</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="5"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Create Course</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body></html>

<?php include'includes/footter.php'; ?>