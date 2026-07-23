<?php
/**
 * Advanced Header Template
 * Medical School LMS
 * Version: 2.0
 */
include 'database.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Get current user data
$is_logged_in = isset($_SESSION['user_id']);
$user_id = $_SESSION['user_id'] ?? null;
$username = $_SESSION['username'] ?? '';
$user_role = $_SESSION['role'] ?? null;
$first_name = $_SESSION['first_name'] ?? '';
$last_name = $_SESSION['last_name'] ?? '';
$user_avatar = $_SESSION['avatar'] ?? '/assets/images/default-avatar.png';

// Get current page for active nav highlighting
$current_page = basename($_SERVER['PHP_SELF'], '.php');

// Notification count (you can fetch from database)
$notification_count = 3; // Example count
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="description" content="Medical School Learning Management System - Advanced medical education platform with virtual labs, case studies, and interactive learning.">
    <meta name="keywords" content="medical school, LMS, e-learning, medical education, virtual labs">
    <meta name="author" content="MedSchool LMS">
    
    <title><?php echo isset($page_title) ? $page_title . ' - ' : ''; ?>TSMHS School LMS</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="/assets/images/favicon.png">
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/main.css">

    <style>
        :root {
            --primary-color: #ff6505;
            --primary-dark: #c24a00;
            --secondary-color: #ff8c00;
            --accent-color: #ff6505;
            --dark-bg: #1a1a2e;
            --darker-bg: #16213e;
            --text-dark: #333;
            --text-light: #6c757d;
            --border-color: #dee2e6;
            --glass-bg: rgba(255, 255, 255, 0.1);
            --glass-border: rgba(255, 255, 255, 0.2);
            --header-height: 70px;
            --nav-height: 60px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            padding-top: calc(var(--header-height) + var(--nav-height));
            overflow-x: hidden;
        }

        /* Top Bar */
        .top-bar {
            background: var(--dark-bg);
            color: #fff;
            padding: 8px 0;
            font-size: 0.85rem;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1040;
            transition: transform 0.3s ease;
        }

        .top-bar.hidden {
            transform: translateY(-100%);
        }

        .top-bar-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .top-bar-left {
            display: flex;
            gap: 20px;
            align-items: center;
        }

        .top-bar-item {
            display: flex;
            align-items: center;
            gap: 6px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .top-bar-item:hover {
            color: var(--secondary-color);
        }

        .top-bar-item i {
            font-size: 0.9rem;
        }

        .top-bar-right {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .social-icon {
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            color: #fff;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .social-icon:hover {
            background: var(--primary-color);
            transform: translateY(-2px);
            color: #fff;
        }

        /* Main Header */
        .main-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.1);
            position: fixed;
            top: 35px;
            left: 0;
            right: 0;
            z-index: 1030;
            transition: all 0.3s ease;
        }

        .main-header.scrolled {
            box-shadow: 0 5px 30px rgba(0, 0, 0, 0.15);
            top: 0;
        }

        .main-header.scrolled .top-bar {
            display: none;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
        }

        /* Logo Section with Campus Image */
        .logo-section {
            display: flex;
            align-items: center;
            gap: 15px;
            text-decoration: none;
        }

        .logo-container {
            position: relative;
            width: 60px;
            height: 60px;
            margin: 0 auto 10px;
        }

        .tsmhs-logo {
            width: 100%;
            height: 100%;
            object-fit: contain;
            max-width: 120px;
            margin: 0 auto;
            filter: drop-shadow(0 2px 4px rgba(0,0,0,0.2));
            transition: all 0.3s ease;
        }

        .tsmhs-logo:hover {
            transform: scale(1.05) rotate(1deg);
        }

        .logo-text {
            display: flex;
            flex-direction: column;
        }

        .logo-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #fff;
            line-height: 1;
            letter-spacing: -0.5px;
        }

        .logo-subtitle {
            font-size: 0.7rem;
            color: rgba(255, 255, 255, 0.8);
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-top: 2px;
        }

        /* Search Bar */
        .header-search {
            flex: 1;
            max-width: 500px;
            margin: 0 30px;
        }

        .search-wrapper {
            position: relative;
        }

        .search-input {
            width: 100%;
            padding: 12px 45px 12px 45px;
            border: none;
            border-radius: 50px;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
            color: #fff;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }

        .search-input::placeholder {
            color: rgba(255, 255, 255, 0.6);
        }

        .search-input:focus {
            outline: none;
            background: rgba(255, 255, 255, 0.25);
            box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.1);
        }

        .search-icon {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.7);
            pointer-events: none;
        }

        .search-btn {
            position: absolute;
            right: 5px;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(255, 255, 255, 0.9);
            color: var(--primary-color);
            border: none;
            border-radius: 50px;
            padding: 8px 18px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .search-btn:hover {
            background: #fff;
            transform: translateY(-50%) scale(1.05);
        }

        /* Header Actions */
        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .action-btn {
            position: relative;
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 10px;
            color: #fff;
            font-size: 1.1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .action-btn:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: translateY(-2px);
            color: #fff;
        }

        .badge-notify {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #dc3545;
            color: #fff;
            font-size: 0.65rem;
            font-weight: 600;
            padding: 2px 6px;
            border-radius: 10px;
            border: 2px solid var(--primary-color);
            min-width: 20px;
            text-align: center;
        }

        /* User Profile Dropdown */
        .user-profile {
            position: relative;
        }

        .profile-toggle {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 5px 15px 5px 5px;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 50px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .profile-toggle:hover {
            background: rgba(255, 255, 255, 0.25);
        }

        .profile-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: 2px solid rgba(255, 255, 255, 0.5);
            object-fit: cover;
        }

        .profile-info {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .profile-name {
            color: #fff;
            font-size: 0.9rem;
            font-weight: 600;
            line-height: 1;
        }

        .profile-role {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.7rem;
            text-transform: capitalize;
        }

        .dropdown-arrow {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.7rem;
            margin-left: 5px;
            transition: transform 0.3s ease;
        }

        .user-profile.active .dropdown-arrow {
            transform: rotate(180deg);
        }

        .profile-dropdown {
            position: absolute;
            top: calc(100% + 10px);
            right: 0;
            width: 280px;
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.3s ease;
            z-index: 100;
        }

        .user-profile.active .profile-dropdown {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-header {
            padding: 20px;
            border-bottom: 1px solid #f0f0f0;
            text-align: center;
        }

        .dropdown-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            margin: 0 auto 10px;
            border: 3px solid var(--primary-color);
        }

        .dropdown-name {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 3px;
        }

        .dropdown-email {
            font-size: 0.85rem;
            color: var(--text-light);
        }

        .dropdown-menu-custom {
            padding: 10px;
        }

        .dropdown-item-custom {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 15px;
            color: var(--text-dark);
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }

        .dropdown-item-custom:hover {
            background: #f8f9fa;
            color: var(--primary-color);
            transform: translateX(5px);
        }

        .dropdown-item-custom i {
            width: 20px;
            font-size: 1rem;
            color: var(--primary-color);
        }

        .dropdown-divider {
            margin: 10px 0;
            border-top: 1px solid #f0f0f0;
        }

        .dropdown-item-danger {
            color: #dc3545 !important;
        }

        .dropdown-item-danger:hover {
            background: #fff5f5;
            color: #dc3545 !important;
        }

        .dropdown-item-danger i {
            color: #dc3545;
        }

        /* Navigation */
        .main-navigation {
            background: #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            position: fixed;
            top: calc(var(--header-height) + 35px);
            left: 0;
            right: 0;
            z-index: 1020;
            transition: all 0.3s ease;
        }

        .main-header.scrolled + .main-navigation {
            top: var(--header-height);
        }

        .nav-content {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 0;
        }

        .nav-menu {
            display: flex;
            list-style: none;
            margin: 0;
            padding: 0;
            gap: 5px;
        }

        .nav-item {
            position: relative;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 18px 20px;
            color: var(--text-dark);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            position: relative;
        }

        .nav-link::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
            transition: width 0.3s ease;
        }

        .nav-link:hover,
        .nav-link.active {
            color: var(--primary-color);
        }

        .nav-link:hover::before,
        .nav-link.active::before {
            width: 100%;
        }

        .nav-link i {
            font-size: 1rem;
        }

        /* Mega Menu */
        .mega-menu {
            position: absolute;
            top: 100%;
            left: 50%;
            transform: translateX(-50%);
            width: 800px;
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.1);
            padding: 30px;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
            margin-top: 10px;
        }

        .nav-item:hover .mega-menu {
            opacity: 1;
            visibility: visible;
            margin-top: 0;
        }

        .mega-menu-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 25px;
        }

        .mega-menu-column h6 {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 15px;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .mega-menu-column h6 i {
            color: var(--primary-color);
        }

        .mega-menu-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            color: var(--text-light);
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }

        .mega-menu-link:hover {
            background: #f8f9fa;
            color: var(--primary-color);
            transform: translateX(5px);
        }

        .mega-menu-link i {
            font-size: 0.8rem;
            color: var(--primary-color);
        }

        /* Mobile Menu Toggle */
        .mobile-toggle {
            display: none;
            width: 42px;
            height: 42px;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 10px;
            color: #fff;
            font-size: 1.2rem;
            cursor: pointer;
            align-items: center;
            justify-content: center;
        }

        /* Scroll Progress Bar */
        .scroll-progress {
            position: fixed;
            top: calc(var(--header-height) + var(--nav-height) + 35px);
            left: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
            width: 0%;
            z-index: 1050;
            transition: width 0.1s ease;
        }

        .main-header.scrolled + .main-navigation + .scroll-progress {
            top: calc(var(--header-height) + var(--nav-height));
        }

        /* Breadcrumb */
        .breadcrumb-section {
            background: #f8f9fa;
            padding: 15px 0;
            margin-top: calc(var(--header-height) + var(--nav-height) + 35px);
        }

        .breadcrumb-custom {
            background: transparent;
            margin: 0;
            padding: 0;
            font-size: 0.9rem;
        }

        .breadcrumb-custom .breadcrumb-item {
            color: var(--text-light);
        }

        .breadcrumb-custom .breadcrumb-item a {
            color: var(--primary-color);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .breadcrumb-custom .breadcrumb-item a:hover {
            color: var(--primary-dark);
        }

        .breadcrumb-custom .breadcrumb-item.active {
            color: var(--text-dark);
            font-weight: 500;
        }

        /* Responsive Styles */
        @media (max-width: 991px) {
            .top-bar-left,
            .header-search {
                display: none;
            }

            .mobile-toggle {
                display: flex;
            }

            .nav-menu {
                position: fixed;
                top: calc(var(--header-height) + 35px);
                left: -100%;
                width: 300px;
                height: calc(100vh - var(--header-height) - 35px);
                background: #fff;
                flex-direction: column;
                padding: 20px;
                box-shadow: 5px 0 15px rgba(0, 0, 0, 0.1);
                transition: left 0.3s ease;
                overflow-y: auto;
                gap: 0;
            }

            .nav-menu.active {
                left: 0;
            }

            .nav-link {
                padding: 15px;
                border-bottom: 1px solid #f0f0f0;
            }

            .nav-link::before {
                display: none;
            }

            .mega-menu {
                position: static;
                width: 100%;
                transform: none;
                box-shadow: none;
                padding: 15px 0;
                margin-top: 0;
                opacity: 1;
                visibility: visible;
                display: none;
            }

            .nav-item.active .mega-menu {
                display: block;
            }

            .mega-menu-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .header-actions {
                gap: 10px;
            }

            .action-btn {
                width: 38px;
                height: 38px;
                font-size: 1rem;
            }

            .profile-info {
                display: none;
            }
        }

        @media (max-width: 576px) {
            .logo-title {
                font-size: 1.2rem;
            }

            .logo-subtitle {
                font-size: 0.6rem;
            }

            .logo-icon {
                width: 40px;
                height: 40px;
                font-size: 20px;
            }

            .top-bar-right {
                gap: 8px;
            }

            .social-icon {
                width: 24px;
                height: 24px;
                font-size: 0.75rem;
            }

            .profile-dropdown {
                width: 260px;
            }
        }
    </style>
</head>

<body>

    <?php if (isset($show_breadcrumb) && $show_breadcrumb): ?>
<div class="breadcrumb-section">
    <div class="container">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb breadcrumb-custom">
                <li class="breadcrumb-item"><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
                <?php if (isset($breadcrumbs) && is_array($breadcrumbs)): ?>
                    <?php foreach ($breadcrumbs as $index => $crumb): ?>
                        <?php if ($index === array_key_last($breadcrumbs)): ?>
                            <li class="breadcrumb-item active" aria-current="page"><?php echo htmlspecialchars($crumb['title']); ?></li>
                        <?php else: ?>
                            <li class="breadcrumb-item"><a href="<?php echo htmlspecialchars($crumb['url']); ?>"><?php echo htmlspecialchars($crumb['title']); ?></a></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ol>
        </nav>
    </div>
</div>
<?php endif; ?>

    <!-- Scroll Progress Bar -->
    <div class="scroll-progress" id="scrollProgress"></div>

    <!-- Top Bar -->
    <div class="top-bar" id="topBar">
        <div class="container">
            <div class="top-bar-content">
                <div class="top-bar-left">
                    <a href="tel:+1234567890" class="top-bar-item">
                        <i class="fas fa-phone-alt"></i>
                        <span>+(254) 7173-10141</span>
                    </a>
                    <a href="mailto:mombasacampus@tsmhs.ac.ke." class="top-bar-item">
                        <i class="fas fa-envelope"></i>
                        <span>mombasacampus@tsmhs.ac.ke.</span>
                    </a>
                    <span class="top-bar-item">
                        <i class="fas fa-clock"></i>
                        <span>Mon - Fri: 8:00 AM - 5:00 PM</span>
                    </span>
                </div>
                <div class="top-bar-right">
                    <a href="#" class="social-icon" title="Facebook">
                    <a href="https://www.facebook.com/share/1EtFEKuda2/" class="social-icon" title="Facebook">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="#" class="social-icon" title="Twitter">
                        <i class="fab fa-twitter"></i>
                    </a>
                    <a href="#" class="social-icon" title="LinkedIn">
                        <i class="fab fa-linkedin-in"></i>
                    </a>
                    <a href="https://www.instagram.com/tsmhsmombasa?igsh=MXhwZGg2aXVmZWxoaw==" class="social-icon" title="Instagram">
                        <i class="fab fa-instagram"></i>
                    </a>
                    <a href="https://www.tiktok.com/@tsmhsmombasa?_=1&_t=ZS-95X6xA1J1Cm" class="social-icon" title="TikTok">
                        <i class="fab fa-tiktok"></i>
                    </a>
                    <a href="https://www.tsmhs.ac.ke" target="_blank" class="social-icon" title="Website">
                        <i class="fas fa-globe"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Header -->
    <header class="main-header" id="mainHeader">
        <div class="container">
            <div class="header-content">
                <!-- Logo with Campus Image -->
                <a href="index.php" class="logo-section">
                    <div class="logo-container">
                        <img src="assets/images/tsmhs_logo.jpg" alt="TSMHS Campus" class="tsmhs-logo"> 
                    </div>
                    <div class="logo-text">
                        <span class="logo-title">Thika School of Medical and Health Sciences</span>
                        <span class="logo-subtitle">Learning Management System</span>
                    </div>
                </a>

                <!-- Search Bar -->
                <div class="header-search">
                    <form action="search.php" method="GET" class="search-wrapper">
                        <i class="fas fa-search search-icon"></i>
                        <input 
                            type="text" 
                            name="q" 
                            class="search-input" 
                            placeholder="Search courses, lectures, case studies..."
                            autocomplete="off"
                        >
                        <button type="submit" class="search-btn">Search</button>
                    </form>
                </div>

                <!-- Header Actions -->
                <div class="header-actions">
                    <?php if ($is_logged_in): ?>
                        <!-- Notifications -->
                        <a href="notifications.php" class="action-btn" title="Notifications">
                            <i class="fas fa-bell"></i>
                            <?php if ($notification_count > 0): ?>
                                <span class="badge-notify"><?php echo $notification_count; ?></span>
                            <?php endif; ?>
                        </a>

                        <!-- Messages -->
                        <a href="messages.php" class="action-btn" title="Messages">
                            <i class="fas fa-envelope"></i>
                        </a>

                        <!-- User Profile Dropdown -->
                        <div class="user-profile" id="userProfile">
                            <div class="profile-toggle" id="profileToggle">
                                <img src="<?php echo htmlspecialchars($user_avatar); ?>" 
                                     alt="Profile" 
                                     class="profile-avatar"
                                     onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22%3E%3Ccircle cx=%2250%22 cy=%2250%22 r=%2250%22 fill=%22%23007bff%22/%3E%3Ctext x=%2250%22 y=%2255%22 font-size=%2235%22 text-anchor=%22middle%22 fill=%22white%22%3E👤%3C/text%3E%3C/svg%3E'">
                                <div class="profile-info">
                                    <span class="profile-name"><?php echo htmlspecialchars($first_name ?: $username); ?></span>
                                    <span class="profile-role"><?php echo htmlspecialchars($user_role); ?></span>
                                </div>
                                <i class="fas fa-chevron-down dropdown-arrow"></i>
                            </div>

                            <!-- Dropdown Menu -->
                            <div class="profile-dropdown">
                                <div class="dropdown-header">
                                    <img src="<?php echo htmlspecialchars($user_avatar); ?>" 
                                         alt="Profile" 
                                         class="dropdown-avatar"
                                         onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22%3E%3Ccircle cx=%2250%22 cy=%2250%22 r=%2250%22 fill=%22%23007bff%22/%3E%3Ctext x=%2250%22 y=%2255%22 font-size=%2235%22 text-anchor=%22middle%22 fill=%22white%22%3E👤%3C/text%3E%3C/svg%3E'">
                                    <div class="dropdown-name"><?php echo htmlspecialchars($first_name . ' ' . $last_name); ?></div>
                                    <div class="dropdown-email"><?php echo htmlspecialchars($_SESSION['email'] ?? ''); ?></div>
                                </div>
                                <div class="dropdown-menu-custom">
                                    <a href="<?php echo $user_role; ?>/dashboard.php" class="dropdown-item-custom">
                                        <i class="fas fa-tachometer-alt"></i>
                                        <span>Dashboard</span>
                                    </a>
                                    <a href="<?php echo $user_role; ?>/profile.php" class="dropdown-item-custom">
                                        <i class="fas fa-user"></i>
                                        <span>My Profile</span>
                                    </a>
                                    <?php if ($user_role === 'student'): ?>
                                        <a href="student/courses.php" class="dropdown-item-custom">
                                            <i class="fas fa-book"></i>
                                            <span>My Courses</span>
                                        </a>
                                        <a href="student/grades.php" class="dropdown-item-custom">
                                            <i class="fas fa-chart-line"></i>
                                            <span>My Grades</span>
                                        </a>
                                    <?php elseif ($user_role === 'instructor'): ?>
                                        <a href="instructor/courses.php" class="dropdown-item-custom">
                                            <i class="fas fa-chalkboard"></i>
                                            <span>My Courses</span>
                                        </a>
                                        <a href="instructor/students.php" class="dropdown-item-custom">
                                            <i class="fas fa-users"></i>
                                            <span>Students</span>
                                        </a>
                                    <?php elseif ($user_role === 'admin'): ?>
                                        <a href="admin/users.php" class="dropdown-item-custom">
                                            <i class="fas fa-users-cog"></i>
                                            <span>Manage Users</span>
                                        </a>
                                        <a href="admin/settings.php" class="dropdown-item-custom">
                                            <i class="fas fa-cog"></i>
                                            <span>Settings</span>
                                        </a>
                                    <?php endif; ?>
                                    <div class="dropdown-divider"></div>
                                    <a href="settings.php" class="dropdown-item-custom">
                                        <i class="fas fa-sliders-h"></i>
                                        <span>Settings</span>
                                    </a>
                                    <a href="help.php" class="dropdown-item-custom">
                                        <i class="fas fa-question-circle"></i>
                                        <span>Help Center</span>
                                    </a>
                                    <div class="dropdown-divider"></div>
                                    <a href="logout.php" class="dropdown-item-custom dropdown-item-danger">
                                        <i class="fas fa-sign-out-alt"></i>
                                        <span>Logout</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <!-- Guest Actions -->
                        <a href="signin.php" class="btn btn-light btn-sm" style="border-radius: 50px; padding: 10px 25px; font-weight: 600;">
                            <i class="fas fa-sign-in-alt me-2"></i>Login
                        </a>
                        <a href="register.php" class="btn btn-warning btn-sm" style="border-radius: 50px; padding: 10px 25px; font-weight: 600;">
                            <i class="fas fa-user-plus me-2"></i>Sign Up
                        </a>
                    <?php endif; ?>

                    <!-- Mobile Menu Toggle -->
                    <button class="mobile-toggle" id="mobileToggle">
                        <i class="fas fa-bars"></i>
                    </button>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Navigation -->
    <nav class="main-navigation">
        <div class="container">
            <div class="nav-content">
                <ul class="nav-menu" id="navMenu">
                    <li class="nav-item">
                        <a href="index.php" class="nav-link <?php echo $current_page === 'index' ? 'active' : ''; ?>">
                            <i class="fas fa-home"></i>
                            <span>Home</span>
                        </a>
                    </li>

                    <?php if ($is_logged_in): ?>
                        <!-- Student Navigation -->
                        <?php if ($user_role === 'student'): ?>
                            <li class="nav-item">
                                <a href="student/dashboard.php" class="nav-link">
                                    <i class="fas fa-tachometer-alt"></i>
                                    <span>Dashboard</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="student/courses.php" class="nav-link">
                                    <i class="fas fa-book"></i>
                                    <span>My Courses</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="#" class="nav-link">
                                    <i class="fas fa-flask"></i>
                                    <span>Virtual Labs</span>
                                </a>
                                <!-- Mega Menu -->
                                <div class="mega-menu">
                                    <div class="mega-menu-grid">
                                        <div class="mega-menu-column">
                                            <h6><i class="fas fa-microscope"></i> Basic Sciences</h6>
                                            <a href="student/labs/anatomy.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Anatomy Lab
                                            </a>
                                            <a href="student/labs/physiology.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Physiology Lab
                                            </a>
                                            <a href="student/labs/biochemistry.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Biochemistry Lab                                            </a>
                                        </div>
                                        <div class="mega-menu-column">
                                            <h6><i class="fas fa-bacterium"></i> Clinical Sciences</h6>
                                            <a href="student/labs/pathology.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Pathology Lab
                                            </a>
                                            <a href="student/labs/microbiology.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Microbiology Lab
                                            </a>
                                            <a href="student/labs/pharmacology.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Pharmacology Lab
                                            </a>
                                        </div>
                                        <div class="mega-menu-column">
                                            <h6><i class="fas fa-heartbeat"></i> Advanced Labs</h6>
                                            <a href="student/labs/surgery.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Surgical Simulation
                                            </a>
                                            <a href="student/labs/diagnostics.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Diagnostic Lab
                                            </a>
                                            <a href="student/labs/emergency.php" class="mega-menu-link">
                                                <i class="fas fa-chevron-right"></i> Emergency Medicine
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </li>
                            <li class="nav-item">
                                <a href="student/case_studies.php" class="nav-link">
                                    <i class="fas fa-file-medical"></i>
                                    <span>Case Studies</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="forum.php" class="nav-link">
                                    <i class="fas fa-comments"></i>
                                    <span>Forum</span>
                                </a>
                            </li>

                        <!-- Instructor Navigation -->
                        <?php elseif ($user_role === 'instructor'): ?>
                            <li class="nav-item">
                                <a href="instructor/dashboard.php" class="nav-link">
                                    <i class="fas fa-tachometer-alt"></i>
                                    <span>Dashboard</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="instructor/courses.php" class="nav-link">
                                    <i class="fas fa-chalkboard"></i>
                                    <span>My Courses</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="instructor/students.php" class="nav-link">
                                    <i class="fas fa-users"></i>
                                    <span>Students</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="instructor/analytics.php" class="nav-link">
                                    <i class="fas fa-chart-bar"></i>
                                    <span>Analytics</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="forum.php" class="nav-link">
                                    <i class="fas fa-comments"></i>
                                    <span>Forum</span>
                                </a>
                            </li>

                        <!-- Admin Navigation -->
                        <?php elseif ($user_role === 'admin'): ?>
                            <li class="nav-item">
                                <a href="admin/dashboard.php" class="nav-link">
                                    <i class="fas fa-tachometer-alt"></i>
                                    <span>Dashboard</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="admin/users.php" class="nav-link">
                                    <i class="fas fa-users-cog"></i>
                                    <span>Users</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="admin/courses.php" class="nav-link">
                                    <i class="fas fa-book-open"></i>
                                    <span>Courses</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="admin/reports.php" class="nav-link">
                                    <i class="fas fa-chart-pie"></i>
                                    <span>Reports</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="admin/settings.php" class="nav-link">
                                    <i class="fas fa-cog"></i>
                                    <span>Settings</span>
                                </a>
                            </li>
                        <?php endif; ?>

                    <?php else: ?>
                        <!-- Guest Navigation -->
                        <li class="nav-item">
                            <a href="courses.php" class="nav-link">
                                <i class="fas fa-book"></i>
                                <span>Courses</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="about.php" class="nav-link">
                                <i class="fas fa-info-circle"></i>
                                <span>About</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="contact.php" class="nav-link">
                                <i class="fas fa-envelope"></i>
                                <span>Contact</span>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- JavaScript -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            
            // Header Scroll Effect
            const mainHeader = document.getElementById('mainHeader');
            const topBar = document.getElementById('topBar');
            const scrollProgress = document.getElementById('scrollProgress');
            let lastScroll = 0;

            window.addEventListener('scroll', function() {
                const currentScroll = window.pageYOffset;

                // Add scrolled class
                if (currentScroll > 100) {
                    mainHeader.classList.add('scrolled');
                } else {
                    mainHeader.classList.remove('scrolled');
                }

                // Hide top bar on scroll down
                if (currentScroll > lastScroll && currentScroll > 100) {
                    topBar.classList.add('hidden');
                } else {
                    topBar.classList.remove('hidden');
                }

                lastScroll = currentScroll;

                // Update scroll progress
                const winScroll = document.body.scrollTop || document.documentElement.scrollTop;
                const height = document.documentElement.scrollHeight - document.documentElement.clientHeight;
                const scrolled = (winScroll / height) * 100;
                scrollProgress.style.width = scrolled + '%';
            });

            // User Profile Dropdown
            const userProfile = document.getElementById('userProfile');
            const profileToggle = document.getElementById('profileToggle');

            if (profileToggle) {
                profileToggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    userProfile.classList.toggle('active');
                });

                // Close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (!userProfile.contains(e.target)) {
                        userProfile.classList.remove('active');
                    }
                });
            }

            // Mobile Menu Toggle            const mobileToggle = document.getElementById('mobileToggle');
            const navMenu = document.getElementById('navMenu');

            if (mobileToggle) {
                mobileToggle.addEventListener('click', function() {
                    navMenu.classList.toggle('active');
                    const icon = this.querySelector('i');
                    icon.classList.toggle('fa-bars');
                    icon.classList.toggle('fa-times');
                });

                // Close menu when clicking nav link
                const navLinks = navMenu.querySelectorAll('.nav-link');
                navLinks.forEach(link => {
                    link.addEventListener('click', function() {
                        if (window.innerWidth <= 991) {
                            navMenu.classList.remove('active');
                            mobileToggle.querySelector('i').classList.add('fa-bars');
                            mobileToggle.querySelector('i').classList.remove('fa-times');
                        }
                    });
                });
            }

            // Mobile Mega Menu Toggle
            if (window.innerWidth <= 991) {
                const navItems = document.querySelectorAll('.nav-item');
                navItems.forEach(item => {
                    const link = item.querySelector('.nav-link');
                    const megaMenu = item.querySelector('.mega-menu');
                    
                    if (megaMenu) {
                        link.addEventListener('click', function(e) {
                            e.preventDefault();
                            item.classList.toggle('active');
                        });
                    }
                });
            }

            // Search functionality enhancement
            const searchInput = document.querySelector('.search-input');
            if (searchInput) {
                searchInput.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'scale(1.02)';
                });

                searchInput.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'scale(1)';
                });
            }

        });
    </script>

    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            duration: 800,
            easing: 'ease-in-out',
            once: true,
            offset: 100
        });
    </script>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Main Content Starts Here -->
</body>
</html>