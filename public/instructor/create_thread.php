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

requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_id = (int)$_POST['course_id'];
    $title = trim($_POST['title']);
    $content = trim($_POST['content']);
    
    // Verify enrollment
    $stmt = $db->prepare("SELECT id FROM enrollments WHERE course_id = ? AND student_id = ?");
    $stmt->execute([$course_id, $user['id']]);
    
    if ($stmt->fetch() && !empty($title) && !empty($content)) {
        $stmt = $db->prepare("INSERT INTO forum_threads (course_id, user_id, title, content) VALUES (?, ?, ?, ?)");
        $stmt->execute([$course_id, $user['id'], $title, $content]);
        $_SESSION['success'] = "Discussion thread created successfully!";
    }
}

header("Location: forum.php");
exit();