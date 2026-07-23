<?php
$pageTitle = "Watch Lecture - TSMHS LMS";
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

require_once '../config/database.php';
requireRole('student');

$db = (new Database())->getConnection();
$user = getCurrentUser();
$lecture_id = (int)($_GET['id'] ?? 0);

// Get lecture details
$stmt = $db->prepare("
    SELECT l.*, c.title as course_title
    FROM lectures l
    JOIN courses c ON l.course_id = c.id
    JOIN enrollments e ON c.id = e.course_id
    WHERE l.id = ? AND e.student_id = ?
");
$stmt->execute([$lecture_id, $user['id']]);
$lecture = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$lecture) {
    $_SESSION['error'] = "Lecture not found or access denied.";
    header("Location: lectures.php");
    exit();
}

// Get lecture progress
$stmt = $db->prepare("SELECT * FROM lecture_progress WHERE lecture_id = ? AND student_id = ?");
$stmt->execute([$lecture_id, $user['id']]);
$progress = $stmt->fetch(PDO::FETCH_ASSOC);

// Get next/previous lectures
$stmt = $db->prepare("
    SELECT id, title FROM lectures 
    WHERE course_id = ? AND id != ?
    ORDER BY id
");
$stmt->execute([$lecture['course_id'], $lecture_id]);
$otherLectures = $stmt->fetchAll(PDO::FETCH_ASSOC);
$lectureIndex = array_search($lecture_id, array_column($otherLectures, 'id'));
$nextLecture = $otherLectures[$lectureIndex + 1] ?? null;
$prevLecture = isset($otherLectures[$lectureIndex - 1]) ? $otherLectures[$lectureIndex - 1] : null;

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- Student Sidebar -->
<div class="sidebar">
    <div class="logo">
        <h4



        <?php include 'includes/footer.php'; ?>
