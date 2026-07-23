<?php
// student/header.php
// Shared header for all student portal pages

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auth check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../signin.php");
    exit();
}

// Get current page for active link highlighting
$currentStudentPage = basename($_SERVER['PHP_SELF'], '.php');

// Get user info for display
$sidebarUser = [
    'first_name' => $_SESSION['first_name'] ?? 'Student',
    'last_name'  => $_SESSION['last_name'] ?? '',
    'email'      => $_SESSION['email'] ?? '',
    'id'         => $_SESSION['user_id'] ?? 0,
];

// ── Fetch sidebar badge counts (fee alerts) ──
$sidebarOverdueCount  = 0;
$sidebarPendingCount  = 0;
$sidebarNotifCount    = 0;

try {
    if (!isset($db)) {
        require_once '../database.php';
        $database = new Database();
        $db = $database->getConnection();
    }

    // Check if fees table exists
    try {
        $stmt = $db->prepare("
            SELECT 
                COUNT(CASE WHEN status = 'overdue' THEN 1 END) AS overdue,
                COUNT(CASE WHEN status = 'pending_verification' THEN 1 END) AS pending
            FROM fees WHERE student_id = ?
        ");
        $stmt->execute([$sidebarUser['id']]);
        $feeBadges = $stmt->fetch(PDO::FETCH_ASSOC);
        $sidebarOverdueCount = $feeBadges['overdue'] ?? 0;
        $sidebarPendingCount = $feeBadges['pending'] ?? 0;
    } catch (Exception $e) {
        // fees table doesn't exist yet
    }

    // Notification count
    try {
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$sidebarUser['id']]);
        $sidebarNotifCount = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    } catch (Exception $e) {}

    // Get student profile extras for sidebar
    $sidebarProfile = [];
    try {
        $cols = [];
        $colCheck = $db->query("SHOW COLUMNS FROM users");
        foreach ($colCheck->fetchAll(PDO::FETCH_ASSOC) as $c) $cols[] = $c['Field'];

        $select = "id, first_name, last_name, email";
        if (in_array('student_id_number', $cols)) $select .= ", student_id_number";
        if (in_array('program', $cols))           $select .= ", program";
        if (in_array('year_level', $cols))        $select .= ", year_level";
        if (in_array('profile_photo', $cols))     $select .= ", profile_photo";

        $stmt = $db->prepare("SELECT $select FROM users WHERE id = ?");
        $stmt->execute([$sidebarUser['id']]);
        $sidebarProfile = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    // Active courses count
    $sidebarActiveCourses = 0;
    try {
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM enrollments WHERE student_id = ? AND completed_at IS NULL");
        $stmt->execute([$sidebarUser['id']]);
        $sidebarActiveCourses = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    } catch (Exception $e) {}

} catch (Exception $e) {
    // Database not available
}

$totalSidebarAlerts = $sidebarOverdueCount + $sidebarPendingCount + $sidebarNotifCount;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle ?? 'Student Portal'; ?> | TSMHS LMS</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- Bootstrap -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">


    <!-- Admin/Portal Shared Styles -->
    <link rel="stylesheet" href="../css/portal.css">

    <style>
    /* ═══════════════════════════════════════════════
       STUDENT PORTAL STYLES
       ═══════════════════════════════════════════════ */
    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
        font-family: 'Inter', -apple-system, sans-serif;
        background: #f0f2f5;
        min-height: 100vh;
    }

    /* ── Sidebar ── */
    .sidebar {
        width: 260px;
        height: 100vh;
        background: linear-gradient(180deg, #0a1e3d 0%, #0d2847 40%, #091a30 100%);
        position: fixed;
        top: 0; left: 0;
        z-index: 1000;
        display: flex;
        flex-direction: column;
        transition: all 0.3s ease;
        overflow-y: auto;
        scrollbar-width: thin;
        scrollbar-color: rgba(255,255,255,0.1) transparent;
    }

    .sidebar .logo {
        padding: 20px;
        border-bottom: 1px solid rgba(255,255,255,0.08);
        text-align: center;
    }
    .sidebar .logo h4 {
        color: #fff;
        margin: 0;
        font-size: 1.3rem;
        font-weight: 800;
        letter-spacing: 1px;
    }
    .sidebar .logo span {
        color: rgba(255,255,255,0.5);
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 2px;
    }

    /* Sidebar Profile */
    .sidebar-profile {
        padding: 18px 16px;
        border-bottom: 1px solid rgba(255,255,255,0.06);
        text-align: center;
    }
    .sidebar-profile .avatar {
        width: 55px; height: 55px;
        border-radius: 14px;
        background: linear-gradient(135deg, #2e86c1, #3498db);
        color: #fff;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.3rem; font-weight: 700;
        margin: 0 auto 8px;
        border: 2px solid rgba(255,255,255,0.15);
    }
    .sidebar-profile h6 {
        color: #fff;
        font-size: 0.85rem;
        margin: 0 0 2px;
    }
    .sidebar-profile .student-id {
        color: rgba(255,255,255,0.45);
        font-size: 0.7rem;
        display: block;
    }
    .sidebar-profile .program-badge {
        display: inline-block;
        background: rgba(46,134,193,0.2);
        color: #7ec8e3;
        padding: 2px 10px;
        border-radius: 20px;
        font-size: 0.65rem;
        font-weight: 600;
        margin-top: 4px;
    }

    /* Sidebar Section Title */
    .sidebar .nav-section {
        color: rgba(255,255,255,0.3);
        font-size: 0.6rem;
        font-weight: 700;
        letter-spacing: 2px;
        text-transform: uppercase;
        padding: 14px 20px 4px;
    }

    /* Nav Links */
    .sidebar .nav-link {
        color: rgba(255,255,255,0.65);
        padding: 11px 20px;
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 0.85rem;
        font-weight: 500;
        transition: all 0.2s ease;
        border-left: 3px solid transparent;
        text-decoration: none;
        margin: 1px 0;
    }
    .sidebar .nav-link i {
        width: 20px;
        text-align: center;
        font-size: 0.9rem;
    }
    .sidebar .nav-link:hover {
        background: rgba(255,255,255,0.06);
        color: #fff;
        border-left-color: rgba(255,255,255,0.2);
    }
    .sidebar .nav-link.active {
        background: rgba(46,134,193,0.15);
        color: #fff;
        border-left-color: #2e86c1;
        font-weight: 600;
    }
    .sidebar .nav-link .badge {
        margin-left: auto;
        font-size: 0.65rem;
    }

    /* Sidebar Footer */
    .sidebar-footer {
        margin-top: auto;
        padding: 14px 20px;
        border-top: 1px solid rgba(255,255,255,0.06);
        text-align: center;
    }
    .sidebar-footer small {
        color: rgba(255,255,255,0.2);
        font-size: 0.65rem;
    }

    /* ── Main Content ── */
    .main-content {
        margin-left: 260px;
        min-height: 100vh;
        padding: 0;
    }

    /* Top Navbar */
    .top-navbar {
        background: #fff;
        padding: 16px 24px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-bottom: 1px solid #e9ecef;
        position: sticky;
        top: 0;
        z-index: 100;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }
    .top-navbar .welcome-text h5 {
        margin: 0;
        font-size: 1.05rem;
        font-weight: 700;
        color: #2d3748;
    }
    .top-navbar .welcome-text span {
        font-size: 0.8rem;
        color: #718096;
    }

    /* Content Padding */
    .content-area {
        padding: 24px;
    }

    /* Avatar */
    .avatar {
        width: 38px; height: 38px;
        border-radius: 10px;
        background: linear-gradient(135deg, #0a1e3d, #2e86c1);
        color: #fff;
        display: flex; align-items: center; justify-content: center;
        font-weight: 700;
        font-size: 0.9rem;
    }

    /* Stat Cards */
    .stat-card {
        background: #fff;
        border-radius: 12px;
        padding: 22px;
        text-align: center;
        box-shadow: 0 2px 12px rgba(0,0,0,0.04);
        transition: all 0.3s ease;
    }
    .stat-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 20px rgba(0,0,0,0.08);
    }
    .stat-card .icon {
        width: 48px; height: 48px;
        border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        margin: 0 auto 10px;
        font-size: 1.2rem;
    }
    .stat-card .icon.blue   { background: rgba(52,152,219,0.1);  color: #3498db; }
    .stat-card .icon.green  { background: rgba(39,174,96,0.1);   color: #27ae60; }
    .stat-card .icon.orange { background: rgba(243,156,18,0.1);  color: #f39c12; }
    .stat-card .icon.red    { background: rgba(231,76,60,0.1);   color: #e74c3c; }
    .stat-card .icon.purple { background: rgba(142,68,173,0.1);  color: #8e44ad; }
    .stat-card .icon.teal   { background: rgba(26,188,156,0.1);  color: #1abc9c; }
    .stat-card h3 { font-size: 1.5rem; font-weight: 800; margin: 0; color: #2d3748; }
    .stat-card p  { font-size: 0.8rem; color: #718096; margin: 4px 0 0; }

    /* Content Card */
    .content-card {
        background: #fff;
        border-radius: 12px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.04);
        overflow: hidden;
    }
    .content-card .card-header {
        padding: 16px 20px;
        border-bottom: 1px solid #f1f3f5;
        background: #fff;
    }
    .content-card .card-header h5 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: #2d3748;
    }
    .content-card .card-body {
        padding: 20px;
    }

    /* Table */
    .table-custom {
        margin: 0;
    }
    .table-custom thead th {
        background: #f8f9fa;
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #718096;
        border-bottom: 2px solid #e9ecef;
        padding: 12px 14px;
    }
    .table-custom tbody td {
        padding: 12px 14px;
        font-size: 0.85rem;
        vertical-align: middle;
        border-bottom: 1px solid #f1f3f5;
    }
    .table-custom tbody tr:hover {
        background: #f8fafb;
    }

    /* Notification Items */
    .notification-item {
        padding: 10px 12px;
        border-radius: 8px;
        margin-bottom: 8px;
        border-left: 3px solid transparent;
        transition: all 0.2s;
    }
    .notification-item:hover { background: #f8f9fa; }
    .notification-item.unread {
        background: #f0f7ff;
        border-left-color: #2e86c1;
    }

    /* Mobile Toggle */
    .mobile-sidebar-toggle {
        display: none;
        background: none; border: none;
        font-size: 1.3rem; color: #2d3748;
        cursor: pointer; padding: 4px 8px;
    }

    /* ── Responsive ── */
    @media (max-width: 768px) {
        .sidebar {
            transform: translateX(-100%);
        }
        .sidebar.mobile-open {
            transform: translateX(0);
        }
        .main-content {
            margin-left: 0;
        }
        .mobile-sidebar-toggle {
            display: block;
        }
        .content-area {
            padding: 16px;
        }
    }
    </style>
</head>
<body>

<!-- ═══════════════════════════════════════════════════
     STUDENT SIDEBAR
     ═══════════════════════════════════════════════════ -->
<div class="sidebar" id="studentSidebar">
    <div class="logo">
        <h4><i class="fas fa-graduation-cap me-2"></i>TSMHS</h4>
        <span>Student Portal</span>
    </div>

    <!-- Student Profile Mini -->
    <div class="sidebar-profile">
        <div class="avatar">
            <?php echo strtoupper(substr($sidebarUser['first_name'], 0, 1)); ?>
        </div>
        <h6><?php echo htmlspecialchars($sidebarUser['first_name'] . ' ' . $sidebarUser['last_name']); ?></h6>
        <span class="student-id">
            <?php echo htmlspecialchars($sidebarProfile['student_id_number'] ?? $sidebarUser['email']); ?>
        </span>
        <?php if (!empty($sidebarProfile['program'])): ?>
        <span class="program-badge">
            <?php echo htmlspecialchars($sidebarProfile['program']); ?>
            <?php if (!empty($sidebarProfile['year_level'])): ?>
             — Year <?php echo $sidebarProfile['year_level']; ?>
            <?php endif; ?>
        </span>
        <?php endif; ?>
    </div>

    <nav class="nav flex-column">
        <div class="nav-section">MAIN</div>
        <a class="nav-link <?php echo $currentStudentPage === 'dashboard' ? 'active' : ''; ?>" href="dashboard.php">
            <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>

        <div class="nav-section">ACADEMICS</div>
        <a class="nav-link <?php echo $currentStudentPage === 'my_courses' ? 'active' : ''; ?>" href="my_courses.php">
            <i class="fas fa-book-open"></i> My Courses
            <?php if ($sidebarActiveCourses > 0): ?>
            <span class="badge bg-primary rounded-pill"><?php echo $sidebarActiveCourses; ?></span>
            <?php endif; ?>
        </a>
        <a class="nav-link <?php echo $currentStudentPage === 'quizzes' ? 'active' : ''; ?>" href="quizzes.php">
            <i class="fas fa-question-circle"></i> Quizzes & Exams
        </a>
        <a class="nav-link <?php echo $currentStudentPage === 'grades' ? 'active' : ''; ?>" href="grades.php">
            <i class="fas fa-chart-bar"></i> My Grades
        </a>
        <a class="nav-link <?php echo $currentStudentPage === 'timetable' ? 'active' : ''; ?>" href="timetable.php">
            <i class="fas fa-calendar-alt"></i> Timetable
        </a>
        <a class="nav-link <?php echo $currentStudentPage === 'library' ? 'active' : ''; ?>" href="library.php">
            <i class="fas fa-book-reader"></i> Library
        </a>
        <a class="nav-link <?php echo $currentStudentPage === 'schedule' ? 'active' : ''; ?>" href="schedule.php">
            <i class="fas fa-calendar-alt"></i> Schedule
        </a>

        <div class="nav-section">FINANCE</div>
        <a class="nav-link <?php echo $currentStudentPage === 'my_fees' ? 'active' : ''; ?>" href="my_fees.php">
            <i class="fas fa-money-bill-wave"></i> My Fees
            <?php if ($sidebarOverdueCount > 0): ?>
            <span class="badge bg-danger rounded-pill"><?php echo $sidebarOverdueCount; ?></span>
            <?php elseif ($sidebarPendingCount > 0): ?>
            <span class="badge bg-warning text-dark rounded-pill"><?php echo $sidebarPendingCount; ?></span>
            <?php endif; ?>
        </a>

        <div class="nav-section">RESOURCES</div>
        <a class="nav-link <?php echo $currentStudentPage === 'resources' ? 'active' : ''; ?>" href="resources.php">
            <i class="fas fa-folder-open"></i> Resources
        </a>
        <a class="nav-link <?php echo $currentStudentPage === 'announcements' ? 'active' : ''; ?>" href="announcements.php">
            <i class="fas fa-bullhorn"></i> Announcements
        </a>

        <div class="nav-section">ACCOUNT</div>
        <a class="nav-link <?php echo $currentStudentPage === 'profile' ? 'active' : ''; ?>" href="profile.php">
            <i class="fas fa-user-edit"></i> My Profile
        </a>
        <a class="nav-link <?php echo $currentStudentPage === 'settings' ? 'active' : ''; ?>" href="settings.php">
            <i class="fas fa-cog"></i> Settings
        </a>
        <a class="nav-link" href="../logout.php">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </nav>

    <div class="sidebar-footer">
        <small>&copy; <?php echo date('Y'); ?> TSMHS Medical College</small>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════
     MAIN CONTENT WRAPPER START
     ═══════════════════════════════════════════════════ -->
<div class="main-content">
