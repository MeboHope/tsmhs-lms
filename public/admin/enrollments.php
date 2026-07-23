<?php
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

if(isset($_POST['enroll'])) {
    $stmt = $db->prepare("INSERT INTO enrollments (course_id, student_id) VALUES (?, ?)");
    $stmt->execute([$_POST['course_id'], $_POST['student_id']]);
}

$enrollments = $db->query("SELECT e.id, u.first_name, u.last_name, c.title, e.enrolled_at FROM enrollments e JOIN users u ON e.student_id = u.id JOIN courses c ON e.course_id = c.id ORDER BY e.enrolled_at DESC")->fetchAll();
$students = $db->query("SELECT id, first_name, last_name FROM users WHERE role = 'student'")->fetchAll();
$courses = $db->query("SELECT id, title FROM courses")->fetchAll();

include 'sidebar.php';
?>
<?php include 'topbar.php'; ?>
<div class="main-content">
    <div class="top-navbar"><h5>Course Enrollments</h5></div>
    
    <div class="content-card mb-4">
        <div class="card-header"><h5>Manual Enrollment</h5></div>
        <div class="card-body">
            <form method="POST" class="row g-3">
                <div class="col-md-5">
                    <select name="student_id" class="form-select" required>
                        <option value="">Select Student</option>
                        <?php foreach($students as $s) echo "<option value='{$s['id']}'>{$s['first_name']} {$s['last_name']}</option>"; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <select name="course_id" class="form-select" required>
                        <option value="">Select Course</option>
                        <?php foreach($courses as $c) echo "<option value='{$c['id']}'>{$c['title']}</option>"; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button name="enroll" type="submit" class="btn btn-primary w-100">Enroll</button>
                </div>
            </form>
        </div>
    </div>

    <div class="content-card">
        <div class="card-body">
            <table class="table table-custom">
                <thead><tr><th>Student</th><th>Course</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach($enrollments as $e): ?>
                    <tr>
                        <td><?php echo $e['first_name'].' '.$e['last_name']; ?></td>
                        <td><?php echo $e['title']; ?></td>
                        <td><?php echo date('M d, Y', strtotime($e['enrolled_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>