<?php
if (!isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}
require_once '../connection.php';

$user = isset($_GET['id']) ? intval($_GET['id']) : $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_id = (int)$_POST['course_id'];
    $title = trim($_POST['title']);
    $content = trim($_POST['content']);
    
    // Verify enrollment
    $stmt = $conn->prepare("SELECT id FROM enrollments WHERE course_id = ? AND student_id = ?");
    $stmt->execute([$course_id, $user['id']]);
    
    if ($stmt->fetch() && !empty($title) && !empty($content)) {
        $stmt = $conn->prepare("INSERT INTO forum_threads (course_id, user_id, title, content) VALUES (?, ?, ?, ?)");
        $stmt->execute([$course_id, $user['id'], $title, $content]);
        $_SESSION['success'] = "Discussion thread created successfully!";
    }
}

header("Location: forum.php");
exit();