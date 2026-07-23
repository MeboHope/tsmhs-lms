<?php
/**
 * admin_portal.php
 * This is the entry point from the main site header navigation.
 * It checks if user is logged in as admin and redirects accordingly.
 */
session_start();

// Already logged in as admin? Go straight to dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header('Location: admdashboard.php');
    exit();
}

// Logged in but NOT admin? Show access denied
if (isset($_SESSION['user_id']) && $_SESSION['role'] !== 'admin') {
    // Redirect to their own portal
    $redirects = [
        'student' => 'student_portal.php',
        'faculty' => 'staff_portal.php',
        'parent'  => 'parent_portal.php',
    ];
    $redirect = $redirects[$_SESSION['role']] ?? 'login.php';
    
    $_SESSION['error_msg'] = 'Access denied. You do not have admin privileges.';
    header("Location: $redirect");
    exit();
}

// Not logged in at all? Redirect to login with return URL
$_SESSION['redirect_after_login'] = 'dashboard.php';
header('Location: ../signin.php?portal=admin');
exit();
?>