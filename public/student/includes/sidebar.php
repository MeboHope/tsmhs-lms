<?php
// ══════════════════════════════════════════════════════════════
//  includes/sidebar.php  –  Universal Polymorphic Sidebar (MIDNIGHT GLASS)
//  - Fully redesigned into an ultra-premium, modern SaaS layout
//  - Translucent backdrops, floating active pill indicators, and soft glows
//  - Fluid micro-interactions (cubic-bezier transition curves)
//  - Retains all 7 operational roles and precise dynamic pathing
// ══════════════════════════════════════════════════════════════

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ──────────────────────────────────────────────────────────────
// 1. DYNAMIC NESTED DIRECTORY RESOLVER
// ──────────────────────────────────────────────────────────────
$__scriptName = $_SERVER['SCRIPT_NAME'];
$__isNested = (
    strpos($__scriptName, '/admin/') !== false ||
    strpos($__scriptName, '/instructor/') !== false ||
    strpos($__scriptName, '/hod/') !== false ||
    strpos($__scriptName, '/student/') !== false ||
    strpos($__scriptName, '/exams/') !== false ||
    strpos($__scriptName, '/accounts/') !== false ||
    strpos($__scriptName, '/library/') !== false ||
    strpos($__scriptName, '/librarian/') !== false
);
$__pathPrefix = $__isNested ? '../' : './';

// ──────────────────────────────────────────────────────────────
// 2. USER SESSION & DATA BINDING LOOKUP
// ──────────────────────────────────────────────────────────────
$__headerUser = [
    'id'         => $_SESSION['user_id']    ?? null,
    'username'   => $_SESSION['username']   ?? null,
    'email'      => $_SESSION['email']      ?? null,
    'first_name' => $_SESSION['first_name'] ?? null,
    'last_name'  => $_SESSION['last_name']  ?? null,
    'role'       => $_SESSION['role']       ?? null,
    'department' => $_SESSION['department'] ?? null
];

// Fallback session lookup
if (empty($__headerUser['first_name']) && !empty($__headerUser['id'])) {
    try {
        if (!isset($db)) {
            require_once __DIR__ . '/../database.php';
            $__database = new Database();
            $db = $__database->getConnection();
        }
        $__stmt = $db->prepare("SELECT first_name, last_name, username, role, department FROM users WHERE id = ? LIMIT 1");
        $__stmt->execute([$__headerUser['id']]);
        $__row = $__stmt->fetch(PDO::FETCH_ASSOC);
        if ($__row) {
            $_SESSION['first_name']     = $__row['first_name'];
            $_SESSION['last_name']      = $__row['last_name'];
            $_SESSION['username']       = $__row['username'];
            $_SESSION['role']           = $__row['role'];
            $_SESSION['department']     = $__row['department'];
            
            $__headerUser['first_name'] = $__row['first_name'];
            $__headerUser['last_name']  = $__row['last_name'];
            $__headerUser['username']   = $__row['username'];
            $__headerUser['role']       = $__row['role'];
            $__headerUser['department'] = $__row['department'];
        }
    } catch (Throwable $__e) { /* Recover silently */ }
}

// Build User Initials
$__f = $__headerUser['first_name'] ?? '';
$__l = $__headerUser['last_name']  ?? '';
if (!empty($__f) && !empty($__l)) {
    $__initials = strtoupper(substr($__f, 0, 1) . substr($__l, 0, 1));
} else {
    $__initials = strtoupper(substr($__f ?: ($__headerUser['username'] ?: 'U'), 0, 2));
}

$__displayName = htmlspecialchars(trim(($__f . ' ' . $__l) ?: ($__headerUser['username'] ?: $__headerUser['email'])));
$__displayRole = htmlspecialchars($__headerUser['department'] ?: ($__headerUser['role'] ?? 'LMS Guest'));
$__role        = $__headerUser['role'] ?? 'guest';
$__currentPage = basename($_SERVER['PHP_SELF']);

// Helper to resolve active state including multiple subpages
if (!function_exists('__isActive')) {
    function __isActive($currentPage, $matchPages, $href) {
        if (!empty($matchPages) && in_array($currentPage, $matchPages, true)) return true;
        return $currentPage === basename($href);
    }
}

// ──────────────────────────────────────────────────────────────
// 3. MASTER POLYMORPHIC ROLE MENUS CONFIGURATION
// ──────────────────────────────────────────────────────────────
$__menusByRole = [
    'admin' => [
        'Operations' => [
            ['admin/dashboard.php', 'Dashboard', 'fas fa-tachometer-alt', ['dashboard.php']],
            ['admin/users.php', 'User Management', 'fas fa-users', ['users.php']],
            ['admin/courses.php', 'Manage Courses', 'fas fa-book', ['courses.php']],
            ['admin/departments.php', 'Departments', 'fas fa-building', ['departments.php']],
            ['admin/enrollments.php', 'Enrollments', 'fas fa-user-plus', ['enrollments.php']],
            ['admin/reports.php', 'Reports Panel', 'fas fa-chart-bar', ['reports.php']],
            ['admin/announcements.php', 'Announcements', 'fas fa-bullhorn', ['announcements.php']]
        ]
    ],
    'instructor' => [
        'Main' => [
            ['dashboard.php', 'Dashboard', 'fas fa-tachometer-alt', ['dashboard.php']],
            ['my_units.php', 'My Units', 'fas fa-book-medical', ['my_units.php', 'unit_detail.php']],
        ],
        'Teaching' => [
            ['lectures.php', 'Lectures', 'fas fa-video', ['lectures.php', 'add_lecture.php']],
            ['materials.php', 'Materials', 'fas fa-file-alt', ['materials.php', 'upload_material.php']],
            ['announcements.php', 'Announcements', 'fas fa-bullhorn', ['announcements.php', 'create_announcement.php']],
        ],
        'Assessment' => [
            ['quizzes.php', 'Quizzes', 'fas fa-question-circle', ['quizzes.php', 'create_quiz.php', 'create_questions.php']],
            ['case_studies.php', 'Case Studies', 'fas fa-briefcase-medical', ['case_studies.php', 'add_case_study.php']],
            ['virtual_labs.php', 'Virtual Labs', 'fas fa-flask', ['virtual_labs.php']],
            ['grades.php', 'Grades', 'fas fa-chart-line', ['grades.php']],
        ],
        'People' => [
            ['students.php', 'Students', 'fas fa-user-graduate', ['students.php']],
            ['forum.php', 'Forums', 'fas fa-comments', ['forum.php']],
        ],
        'Exams & Mark Entries' => [
            ['exams.php', 'My Exam Units', 'fas fa-graduation-cap', ['exams.php']],
            ['../exams/marks_entry.php', 'Mark Entry', 'fas fa-edit', ['marks_entry.php']],
            ['../exams/practical_assessment.php', 'Practical Assessment', 'fas fa-vials', ['practical_assessment.php']],
            ['exam_timetable.php', 'Exam Timetable', 'fas fa-calendar-alt', ['exam_timetable.php']],
        ],
        'Account' => [
            ['profile.php', 'Profile', 'fas fa-user', ['profile.php']],
            ['../logout.php', 'Logout', 'fas fa-sign-out-alt', [], 'logout-link'],
        ],
    ],
    'student' => [
        'Main Portal' => [
            ['dashboard.php', 'Dashboard', 'fas fa-tachometer-alt', ['dashboard.php']],
            ['unit_registration.php', 'Unit Registration', 'fas fa-clipboard-list', ['unit_registration.php']],
            ['my_units.php', 'My Registered Units', 'fas fa-book', ['my_units.php', 'course.php']],
        ],
        'Academics & Learning' => [
            ['grades.php', 'My Grades', 'fas fa-chart-line', ['grades.php']],
            ['quizzes.php', 'Quizzes', 'fas fa-question-circle', ['quizzes.php', 'take_quiz.php']],
            ['browse_units.php', 'Browse Available Units', 'fas fa-search', ['browse_units.php']],
            ['forum.php', 'Discussion Forums', 'fas fa-comments', ['forum.php']],
            ['announcements.php', 'Announcements', 'fas fa-bullhorn', ['announcements.php']],
        ],
        'Schedules' => [
            ['timetable.php', 'Class Timetable', 'fas fa-calendar-alt', ['timetable.php']],
            ['schedule.php', 'My Schedule', 'fas fa-clock', ['schedule.php']],
        ],
        'Student Exams' => [
            ['exam_results.php', 'My Results', 'fas fa-list', ['exam_results.php']],
            ['transcript.php', 'Transcript', 'fas fa-file-contract', ['transcript.php']],
            ['exam_card.php', 'Exam Card', 'fas fa-id-card', ['exam_card.php']],
            ['exam_timetable.php', 'Exam Timetable', 'fas fa-calendar-check', ['exam_timetable.php']],
        ],
        'Campus Services' => [
            ['my_fees.php', 'My Fees', 'fas fa-wallet', ['my_fees.php', 'ledger.php', 'pay_fees.php']],
            ['library.php', 'Library Portal', 'fas fa-book-reader', ['library.php']],
        ],
        'Account' => [
            ['profile.php', 'Profile', 'fas fa-user', ['profile.php']],
            ['settings.php', 'Settings', 'fas fa-cog', ['settings.php']],
            ['../logout.php', 'Logout', 'fas fa-sign-out-alt', [], 'logout-link'],
        ],
    ],
    'HoD' => [
        'Main' => [
            ['dashboard.php', 'Dashboard', 'fas fa-tachometer-alt', ['dashboard.php']],
            ['set_current_semester.php', 'Set Current Semester', 'fas fa-calendar-check', ['set_current_semester.php']],
        ],
        'Academics' => [
            ['programmes.php', 'Programmes', 'fas fa-layer-group', ['programmes.php']],
            ['units.php', 'Units', 'fas fa-book-medical', ['units.php']],
            ['curriculum.php', 'Curriculum', 'fas fa-sitemap', ['curriculum.php']],
            ['unit_offerings.php', 'Offer Units (Semester)', 'fas fa-calendar-plus', ['unit_offerings.php']],
            ['allocate_instructors.php', 'Allocate Instructors', 'fas fa-user-tie', ['allocate_instructors.php']],
        ],
        'Department' => [
            ['instructors.php', 'Instructors', 'fas fa-chalkboard-teacher', ['instructors.php']],
            ['students.php', 'Students', 'fas fa-user-graduate', ['students.php']],
            ['reports.php', 'Reports', 'fas fa-chart-pie', ['reports.php']],
        ],
        'Account' => [
            ['profile.php', 'Profile', 'fas fa-user', ['profile.php']],
            ['../logout.php', 'Logout', 'fas fa-sign-out-alt', [], 'logout-link'],
        ],
    ],
    'Exams' => [
        'Main' => [
            ['dashboard.php', 'Dashboard', 'fas fa-tachometer-alt', ['dashboard.php']],
        ],
        'Exams' => [
            ['results.php', 'Results', 'fas fa-poll', ['results.php']],
            ['grade_items.php', 'Grade Items', 'fas fa-list-check', ['grade_items.php']],
            ['reports.php', 'Reports', 'fas fa-file-signature', ['reports.php']],
        ],
        'Account' => [
            ['profile.php', 'Profile', 'fas fa-user', ['profile.php']],
            ['../logout.php', 'Logout', 'fas fa-sign-out-alt', [], 'logout-link'],
        ],
    ],
    'Accounts' => [
        'Main' => [
            ['dashboard.php', 'Dashboard', 'fas fa-tachometer-alt', ['dashboard.php']],
        ],
        'Ledger Operations' => [
            ['manage_payments.php', 'Manage Payments', 'fas fa-cash-register', ['manage_payments.php']],
            ['invoices.php', 'Student Invoices', 'fas fa-file-invoice', ['invoices.php']],
            ['student_statements.php', 'Fee Statements', 'fas fa-file-invoice-dollar', ['student_statements.php']],
            ['fees.php', 'Fee Structures', 'fas fa-cogs', ['fees.php']],
            ['import_fees.php', 'Bulk Import Fees', 'fas fa-file-csv', ['import_fees.php']],
            ['reports.php', 'Financial Reports', 'fas fa-chart-line', ['reports.php']],
            ['my_activity.php', 'Audit Trail Log', 'fas fa-history', ['my_activity.php']]
        ],
        'Account' => [
            ['profile.php', 'Profile', 'fas fa-user', ['profile.php']],
            ['../logout.php', 'Logout', 'fas fa-sign-out-alt', [], 'logout-link'],
        ],
    ],
    'Librarian' => [
        'Main' => [
            ['dashboard.php', 'Dashboard', 'fas fa-tachometer-alt', ['dashboard.php']],
        ],
        'Library' => [
            ['books.php', 'Books', 'fas fa-book', ['books.php']],
            ['borrowings.php', 'Borrowings', 'fas fa-hand-holding', ['borrowings.php']],
            ['fines.php', 'Fines', 'fas fa-coins', ['fines.php']],
            ['clearance.php', 'Clearance', 'fas fa-check-circle', ['clearance.php']],
        ],
        'Account' => [
            ['profile.php', 'Profile', 'fas fa-user', ['profile.php']],
            ['../logout.php', 'Logout', 'fas fa-sign-out-alt', [], 'logout-link'],
        ],
    ],
    'guest' => [
        'Main' => [
            ['../signin.php', 'Sign In', 'fas fa-sign-in-alt', ['signin.php']],
        ],
    ],
];

// Map Menu array based on user's active database role
$__menu = $__menusByRole[$__role] ?? $__menusByRole['guest'];

// Helper to resolve active state including multiple subpages
if (!function_exists('__isActive')) {
    function __isActive($currentPage, $matchPages, $href) {
        if (!empty($matchPages) && in_array($__currentPage, $matchPages, true)) return true;
        return $currentPage === basename($__href);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle ?? 'TSMHS LMS'); ?></title>

    <!-- Global Assets (PathPrefix Auto-Resolved) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
    /* ═══════════════════════════════════════════════════════════════
       SAAS-SPECIFIC ULTRALIGHT GLASSMORPHIC RESET
       ═══════════════════════════════════════════════════════════════ */
    :root {
        --sidebar-w: 260px;
        --sidebar-bg: #090d16; /* Sophisticated deep midnight black */
        --primary-accent: #6366f1; /* Premium Indigo Vercel-style accent */
        --text-muted-rgba: rgba(255, 255, 255, 0.5);
    }

    *, *::before, *::after {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    html {
        height: 100%;
        overflow-x: hidden;
    }

    body {
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        background: #f8fafc;
        color: #0f172a;
        min-height: 100vh;
        overflow-x: hidden;
    }

    /* Page Flex Container */
    .page-wrapper {
        display: flex;
        min-height: 100vh;
        width: 100%;
        overflow-x: hidden;
    }

    /* ─── CLASSY MIDNIGHT GLASS BAR ─── */
    .sidebar {
        width: var(--sidebar-w);
        min-width: var(--sidebar-w);
        flex-shrink: 0;
        height: 100vh;
        position: fixed;
        left: 0;
        top: 0;
        z-index: 1000;
        display: flex;
        flex-direction: column;
        background: var(--sidebar-bg);
        border-right: 1px solid rgba(255, 255, 255, 0.08); /* Hairline elegant border */
        overflow-y: auto;
        overflow-x: hidden;
        scrollbar-width: thin;
        scrollbar-color: rgba(255,255,255,0.1) transparent;
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    /* Main Content Structural Layout */
    .main-content {
        margin-left: var(--sidebar-w);
        width: calc(100% - var(--sidebar-w));
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        background: #f8fafc;
        overflow-x: hidden;
        transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1), width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    /* Content Inner Area Wrapper */
    .content-area {
        flex: 1;
        padding: 0 24px 40px 24px;
        width: 100%;
        max-width: 100%;
        overflow-x: hidden;
    }

    /* Structural Grid Fixes */
    .content-area .row {
        margin-left: -12px;
        margin-right: -12px;
    }

    .content-area [class*="col-"] {
        padding-left: 12px;
        padding-right: 12px;
    }

    /* Sidebar Logo Header */
    .sidebar .logo {
        flex-shrink: 0;
        padding: 28px 24px 20px;
        border-bottom: 1px solid rgba(255,255,255,0.06);
        position: relative;
    }

    .sidebar .logo h4 {
        color: #ffffff;
        font-size: 1.25rem;
        font-weight: 800;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 10px;
        letter-spacing: -0.5px;
    }

    .sidebar .logo h4 i {
        color: var(--primary-accent);
        font-size: 1.35rem;
        filter: drop-shadow(0 0 12px rgba(99, 102, 241, 0.6)); /* Indigo glowing icon */
    }

    .sidebar .logo .tagline {
        display: block;
        color: var(--text-muted-rgba);
        font-size: 0.62rem;
        font-weight: 700;
        letter-spacing: 2px;
        text-transform: uppercase;
        padding-left: 32px;
        margin-top: 5px;
    }

    /* Floating Glass User Strip */
    .sidebar-user {
        flex-shrink: 0;
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 16px 14px 10px;
        padding: 12px;
        background: rgba(255,255,255,0.03);
        border: 1px solid rgba(255,255,255,0.06);
        border-radius: 14px;
        text-decoration: none;
        cursor: pointer;
        transition: all 0.25s ease;
        min-width: 0;
    }

    .sidebar-user:hover {
        background: rgba(255,255,255,0.07);
        border-color: rgba(255,255,255,0.12);
        text-decoration: none;
    }

    .sidebar-user .avatar {
        flex-shrink: 0;
        width: 36px;
        height: 36px;
        border-radius: 10px; /* Modern squircle avatar */
        background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
        font-weight: 800;
        color: #ffffff;
        letter-spacing: 0.5px;
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.35);
    }

    .sidebar-user .u-info {
        flex: 1;
        min-width: 0;
    }

    .sidebar-user .u-name {
        display: block;
        color: #ffffff;
        font-size: 0.83rem;
        font-weight: 600;
        line-height: 1.3;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .sidebar-user .u-role {
        display: block;
        color: #818cf8; /* Light Indigo */
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1.2px;
        margin-top: 2px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Navigation Links Wrapper */
    .sidebar-nav-wrapper {
        flex: 1;
        display: flex;
        flex-direction: column;
        padding-bottom: 24px;
        padding-top: 10px;
    }

    .nav-section-label {
        display: block;
        flex-shrink: 0;
        color: rgba(255,255,255,0.22);
        font-size: 0.62rem;
        font-weight: 800;
        letter-spacing: 2.2px;
        text-transform: uppercase;
        padding: 18px 24px 6px;
        pointer-events: none;
        user-select: none;
    }

    .sidebar .nav {
        flex-shrink: 0;
        flex-direction: column;
        padding: 2px 12px;
        gap: 4px;
    }

    /* Floating Pill Navigation Links */
    .sidebar .nav-link {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px 16px;
        border-radius: 11px;
        color: rgba(255,255,255,0.55);
        font-size: 0.86rem;
        font-weight: 500;
        text-decoration: none;
        white-space: nowrap;
        border: 1px solid transparent;
        min-height: 40px;
        cursor: pointer;
        transition: all 0.22s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .sidebar .nav-link:hover {
        color: #ffffff;
        background: rgba(255,255,255,0.04);
        transform: translateX(4px);
        text-decoration: none;
    }

    .sidebar .nav-link i {
        font-size: 1rem;
        width: 18px;
        text-align: center;
        flex-shrink: 0;
        color: rgba(255,255,255,0.35);
        transition: color 0.2s, transform 0.2s;
    }

    .sidebar .nav-link:hover i {
        color: #818cf8; /* Icon glows Indigo on hover */
        transform: scale(1.1);
    }

    /* Active State Floating Pill */
    .sidebar .nav-link.active {
        color: #ffffff;
        font-weight: 600;
        background: rgba(99, 102, 241, 0.12); /* Glass Indigo Pill */
        border: 1px solid rgba(99, 102, 241, 0.25);
        box-shadow: 0 4px 15px rgba(99, 102, 241, 0.05);
    }

    .sidebar .nav-link.active i {
        color: #818cf8;
        filter: drop-shadow(0 0 6px rgba(99, 102, 241, 0.6));
    }

    /* Floating glowing capsule next to active item */
    .sidebar .nav-link.active::before {
        content: '';
        position: absolute;
        left: 0;
        top: 25%;
        height: 50%;
        width: 3px;
        background: #818cf8;
        border-radius: 0 4px 4px 0;
        box-shadow: 0 0 8px #818cf8;
    }

    /* Red Logout Button */
    .sidebar .nav-link.logout-link {
        color: rgba(244, 63, 94, 0.6);
        margin-top: 15px;
        padding-top: 12px;
        border-top: 1px solid rgba(255,255,255,0.05);
    }

    .sidebar .nav-link.logout-link:hover {
        color: #fb7185;
        background: rgba(244, 63, 94, 0.08);
        transform: translateX(4px);
    }

    .sidebar .nav-link.logout-link:hover i {
        color: #fb7185;
    }

    /* Sidebar Overlay */
    .sidebar-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.4);
        z-index: 999;
        backdrop-filter: blur(4px);
    }

    .sidebar-overlay.show {
        display: block;
    }

    /* Mobile Hamburger Menu */
    .sidebar-toggle {
        display: none;
        position: fixed;
        top: 14px;
        left: 14px;
        z-index: 1100;
        width: 40px;
        height: 40px;
        border-radius: 10px;
        background: var(--sidebar-bg);
        border: 1px solid rgba(255, 255, 255, 0.08);
        color: #fff;
        font-size: 1rem;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 20px rgba(0,0,0,0.25);
        cursor: pointer;
    }

    /* Page Footer */
    .page-footer {
        margin-left: var(--sidebar-w);
        width: calc(100% - var(--sidebar-w));
        padding: 16px 24px;
        border-top: 1px solid #e2e8f0;
        background: #ffffff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        transition: margin-left 0.3s ease, width 0.3s ease;
    }

    .page-footer span {
        color: #94a3b8;
        font-size: 0.75rem;
    }

    /* ═══════════════════════════════════════════════════════════════
       RESPONSIVE ADAPTATIONS
       ═══════════════════════════════════════════════════════════════ */
    @media (max-width: 991px) {
        .content-area { padding: 0 16px 32px; }
    }

    @media (max-width: 768px) {
        .sidebar {
            transform: translateX(-100%);
        }
        .sidebar.open {
            transform: translateX(0);
            box-shadow: 4px 0 40px rgba(0,0,0,0.5);
        }
        .main-content {
            margin-left: 0;
            width: 100%;
        }
        .page-footer {
            margin-left: 0;
            width: 100%;
        }
        .sidebar-toggle {
            display: flex;
        }
    }
    </style>
</head>
<body>

<!-- Mobile Hamburger Menu Button -->
<button class="sidebar-toggle" id="sidebarToggleBtn">
    <i class="fas fa-bars"></i>
</button>

<!-- Mobile Dark Overlay Backdrop -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="page-wrapper">

    <!-- SIDEBAR MAIN DRAW ELEMENT -->
    <aside class="sidebar" id="mainSidebar">
        <!-- Logo Branding Header -->
        <div class="logo">
            <h4><i class="fas fa-graduation-cap"></i> TSMHS</h4>
            <span class="tagline">Medical College LMS</span>
        </div>

        <!-- Dynamic User Identity Strip -->
        <a class="sidebar-user" href="<?php echo $__pathPrefix; ?>profile.php">
            <div class="avatar"><?php echo $__initials; ?></div>
            <div class="u-info">
                <span class="u-name"><?php echo $__displayName; ?></span>
                <span class="u-role"><?php echo $__displayRole; ?></span>
            </div>
        </a>

        <!-- Dynamic Academic Operations Menu Wrapper -->
        <div class="sidebar-nav-wrapper">
            <?php foreach ($__menu as $__section => $__items): ?>
                <span class="nav-section-label"><?php echo htmlspecialchars($__section); ?></span>
                <nav class="nav">
                    <?php foreach ($__items as $__item): 
                        $__href = $__item[0];
                        
                        // ──────────────────────────────────────────────────
                        // COMPREHENSIVE PATH RESOLVER
                        // ──────────────────────────────────────────────────
                        if (strpos($__href, '../') === 0) {
                            if ($__isNested) {
                                $__targetLink = $__href;
                            } else {
                                $__targetLink = substr($__href, 3);
                            }
                        } else {
                            if ($__isNested) {
                                $__targetLink = $__href;
                            } else {
                                $__folderMap = [
                                    'admin' => 'admin/',
                                    'instructor' => 'instructor/',
                                    'HoD' => 'hod/',
                                    'student' => 'student/',
                                    'Exams' => 'exams/',
                                    'Accounts' => 'accounts/',
                                    'Librarian' => 'library/'
                                ];
                                $__folder = $__folderMap[$__role] ?? '';
                                $__targetLink = $__pathPrefix . $__folder . $__href;
                            }
                        }

                        // ──────────────────────────────────────────────────
                        // DYNAMIC ACTIVE STATE MATCHER
                        // ──────────────────────────────────────────────────
                        $__activeFiles = $__item[3] ?? [];
                        $__isActive = __isActive($__currentPage, $__activeFiles, $__href);
                        
                        $__customClass = $__item[4] ?? '';
                    ?>
                        <a class="nav-link <?php echo $__isActive ? 'active' : ''; ?> <?php echo $__customClass; ?>" href="<?php echo $__targetLink; ?>">
                            <i class="<?php echo $__item[2]; ?>"></i> <?php echo htmlspecialchars($__item[1]); ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endforeach; ?>
        </div>
    </aside>

    <!-- 
      MAIN CONTENT FRAME (Layout context starts)
      Must be closed inside the page's structural footer template
    -->
    <main class="main-content" id="mainContent">

    <script>
    // Handles responsive sliding drawer navigation on mobile displays
    document.addEventListener("DOMContentLoaded", function() {
        const toggleBtn = document.getElementById("sidebarToggleBtn") || document.getElementById("sidebarToggle");
        const sidebar = document.getElementById("mainSidebar") || document.getElementById("sidebar");
        const overlay = document.getElementById("sidebarOverlay") || document.getElementById("sidebarOverlay");

        if (toggleBtn && sidebar && overlay) {
            function toggleSidebar() {
                sidebar.classList.toggle("open");
                overlay.classList.toggle("show");
            }
            toggleBtn.addEventListener("click", toggleSidebar);
            overlay.addEventListener("click", toggleSidebar);
        }
    });
    </script>