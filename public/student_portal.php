<?php
/**
 * student_portal.php
 * Entry point from the main site navigation.
 * Checks if user is logged in as student and redirects accordingly.
 */
session_start();

// Already logged in as student? Go to student dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'student') {
        header('Location: student/dashboard.php');
        exit();
    }
    // Logged in but wrong role
    $redirects = [
        'admin'      => 'admin/dashboard.php',
        'instructor' => 'staff/dashboard.php',
        'parent'     => 'parent/dashboard.php',
    ];
    $redirect = $redirects[$_SESSION['role']] ?? 'index.php';
    $_SESSION['error_msg'] = 'Access denied. Please log in as a student.';
    header("Location: $redirect");
    exit();
}

// Not logged in — redirect to login
$_SESSION['redirect_after_login'] = 'student/dashboard.php';
header('Location: signin.php?portal=student');
exit();
?>