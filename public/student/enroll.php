<?php
// student/enroll.php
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

    
    $courseId = (int)$_POST['course_id'];
    
    // Check if already enrolled
    $stmt = $db->prepare("SELECT id FROM enrollments WHERE course_id = ? AND student_id = ?");
    $stmt->execute([$courseId, $user['id']]);
    
    if ($stmt->rowCount() == 0) {
        // Enroll student
        $stmt = $db->prepare("INSERT INTO enrollments (course_id, student_id) VALUES (?, ?)");
        $stmt->execute([$courseId, $user['id']]);
        
        // Create notification
        $stmt = $db->prepare("
            INSERT INTO notifications (user_id, title, message, type) 
            VALUES (?, 'Course Enrollment', 'You have successfully enrolled in a new course!', 'success')
        ");
        $stmt->execute([$user['id']]);
        
        $_SESSION['success'] = "Successfully enrolled in the course!";
    } else {
        $_SESSION['error'] = "You are already enrolled in this course.";
    }


header("Location: dashboard.php");
exit();
?>