<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle ?? 'TSMHS LMS'); ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
          rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"
          rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap"
          rel="stylesheet">

<style>
/* ═══════════════════════════════════════════════════════════════
   LAYOUT FIX — replaces previous main-content rules
   ═══════════════════════════════════════════════════════════════ */

/* ─── Reset everything that could cause gaps ─────────────────── */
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
    font-family: 'Inter', sans-serif;
    background: #f0f4f8;
    color: #2d3748;
    min-height: 100vh;
    overflow-x: hidden;
    /* ✅ NO display:flex on body */
}

/* ─── Page Wrapper ───────────────────────────────────────────── */
.page-wrapper {
    display: flex;
    min-height: 100vh;
    width: 100%;
    overflow-x: hidden;
}

/* ─── Sidebar ────────────────────────────────────────────────── */
.sidebar {
    width: 260px;
    min-width: 260px;
    flex-shrink: 0;          /* ✅ sidebar never shrinks */
    height: 100vh;
    position: fixed;
    left: 0;
    top: 0;
    z-index: 1000;
    display: flex;
    flex-direction: column;
    background: linear-gradient(180deg,
        #0f2027 0%,
        #203a43 50%,
        #2c5364 100%
    );
    box-shadow: 4px 0 24px rgba(0,0,0,0.4);
    overflow-y: auto;
    overflow-x: hidden;
    scrollbar-width: thin;
    scrollbar-color: rgba(255,255,255,0.2) transparent;
    transition: transform 0.3s ease;
}

/* ─── Main Content ───────────────────────────────────────────── */
.main-content {
    /* ✅ This is the key fix:
       margin-left must equal exact sidebar width.
       width must account for that margin.
       NO padding here — padding goes on .content-area */
    margin-left: 140px;
    width: calc(100% - 150px); /* ✅ never overflows */
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    background: #f0f4f8;
    overflow-x: hidden;       /* ✅ prevents horizontal scroll */
}

/* ─── Content Area (inner wrapper with padding) ──────────────── */
.content-area {
    flex: 1;
    padding: 0 24px 40px 24px;
    width: 100%;              /* ✅ full width of main-content */
    max-width: 100%;          /* ✅ never wider than parent */
    overflow-x: hidden;
}

/* ─── Top Navbar ─────────────────────────────────────────────── */
.top-navbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;          /* ✅ wraps on small screens */
    gap: 12px;
    padding: 20px 24px 18px;  /* ✅ matches content-area padding */
    border-bottom: 1px solid #e2e8f0;
    margin-bottom: 24px;
    background: #f0f4f8;
    width: 100%;
}

.top-navbar .welcome-text h5 {
    font-size: 1.18rem;
    font-weight: 700;
    color: #1a202c;
    margin: 0 0 2px;
}

.top-navbar .welcome-text span {
    font-size: 0.8rem;
    color: #718096;
}

/* ─── Fix Bootstrap row/col overflows ───────────────────────── */
/* Bootstrap adds negative margins to .row — this fixes overflow */
.content-area .row {
    margin-left: 0;
    margin-right: 0;
}

/* ✅ Ensure columns don't overflow their container */
.content-area [class*="col-"] {
    padding-left: 12px;
    padding-right: 12px;
}

/* ─── Stat Cards ─────────────────────────────────────────────── */
.stat-card {
    background: #fff;
    border-radius: 14px;
    padding: 20px 18px;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: 0 1px 8px rgba(0,0,0,0.07);
    border: 1px solid #e8edf2;
    transition: transform 0.2s, box-shadow 0.2s;
    height: 100%;
    width: 100%;              /* ✅ never wider than column */
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0,0,0,0.1);
}

.stat-card .icon {
    width: 48px;
    height: 48px;
    min-width: 48px;          /* ✅ icon never shrinks */
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    flex-shrink: 0;
}

.stat-card .icon.orange { background: #fff3e0; color: #f57c00; }
.stat-card .icon.blue   { background: #e3f2fd; color: #1565c0; }
.stat-card .icon.green  { background: #e8f5e9; color: #2e7d32; }
.stat-card .icon.purple { background: #f3e5f5; color: #7b1fa2; }

.stat-card .stat-info {
    min-width: 0;             /* ✅ allows text to shrink/wrap */
    flex: 1;
}

.stat-card .stat-info h3 {
    font-size: 1.5rem;
    font-weight: 700;
    color: #1a202c;
    line-height: 1;
    margin: 0 0 4px;
}

.stat-card .stat-info p {
    font-size: 0.76rem;
    color: #718096;
    margin: 0;
    font-weight: 500;
}

/* ─── Content Card ───────────────────────────────────────────── */
.content-card {
    background: #fff;
    border-radius: 14px;
    box-shadow: 0 1px 8px rgba(0,0,0,0.07);
    border: 1px solid #e8edf2;
    overflow: hidden;
    width: 100%;              /* ✅ never wider than parent */
    margin-bottom: 24px;
    margin-left: 4px;
}

.content-card .card-header {
    padding: 16px 20px;
    border-bottom: 1px solid #f0f4f8;
    background: #fafbfc;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
}

.content-card .card-header h5 {
    font-size: 0.92rem;
    font-weight: 600;
    color: #2d3748;
    margin: 0;
}

.content-card .card-body {
    padding: 20px;
}

/* ─── Table ──────────────────────────────────────────────────── */
/* ✅ table-responsive prevents table from overflowing */
.table-responsive {
    width: 100%;
    overflow-x: auto;         /* horizontal scroll on small screens */
    -webkit-overflow-scrolling: touch;
}

.table-custom {
    width: 100%;
    min-width: 600px;         /* table scrolls before this width */
}

.table-custom thead th {
    background: #f7fafc;
    color: #4a5568;
    font-size: 0.74rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    border-bottom: 2px solid #e2e8f0;
    padding: 12px 16px;
    white-space: nowrap;
}

.table-custom tbody td {
    padding: 13px 16px;
    vertical-align: middle;
    border-bottom: 1px solid #f0f4f8;
    font-size: 0.865rem;
    color: #2d3748;
}

.table-custom tbody tr:last-child td {
    border-bottom: none;
}

.table-custom tbody tr:hover td {
    background: #f7fafc;
}

/* ─── Page Footer ────────────────────────────────────────────── */
.page-footer {
    margin-left: 260px;       /* ✅ matches sidebar width */
    width: calc(100% - 260px);/* ✅ fills remaining width */
    padding: 16px 24px;
    border-top: 1px solid #e2e8f0;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
}

.page-footer span {
    color: #a0aec0;
    font-size: 0.75rem;
}

.page-footer .footer-links a {
    color: #a0aec0;
    font-size: 0.75rem;
    text-decoration: none;
    margin-left: 16px;
    transition: color 0.2s;
}

.page-footer .footer-links a:hover {
    color: #4a5568;
}

/* ─── Sidebar Overlay ────────────────────────────────────────── */
.sidebar-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.5);
    z-index: 999;
    backdrop-filter: blur(2px);
}

.sidebar-overlay.show {
    display: block;
}

/* ─── Mobile Toggle ──────────────────────────────────────────── */
.sidebar-toggle {
    display: none;
    position: fixed;
    top: 14px;
    left: 14px;
    z-index: 1100;
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: #0f2027;
    border: none;
    color: #fff;
    font-size: 1rem;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 10px rgba(0,0,0,0.3);
    cursor: pointer;
    transition: background 0.2s;
}

.sidebar-toggle:hover {
    background: #203a43;
}

/* ═══════════════════════════════════════════════════════════════
   RESPONSIVE
   ═══════════════════════════════════════════════════════════════ */
@media (max-width: 991px) {
    /* On tablets reduce padding */
    .content-area {
        padding: 0 16px 32px;
    }
    .top-navbar {
        padding: 20px 16px 16px;
    }
}

@media (max-width: 768px) {
    /* Sidebar slides off screen */
    .sidebar {
        transform: translateX(-260px);
    }
    .sidebar.open {
        transform: translateX(0);
        box-shadow: 4px 0 40px rgba(0,0,0,0.5);
    }

    /* Main takes full width */
    .main-content {
        margin-left: 0;
        width: 100%;
    }

    /* Footer takes full width */
    .page-footer {
        margin-left: 0;
        width: 100%;
    }

    /* Space for mobile toggle button */
    .top-navbar {
        padding-top: 64px;
    }
    .content-area {
        padding: 0 12px 28px;
    }

    .sidebar-toggle {
        display: flex;
    }
}

@media (max-width: 480px) {
    .stat-card {
        padding: 14px 12px;
        gap: 10px;
    }
    .stat-card .icon {
        width: 38px;
        height: 38px;
        min-width: 38px;
        font-size: 1rem;
    }
    .stat-card .stat-info h3 {
        font-size: 1.25rem;
    }
}

/* ── Logo ─────────────────────────────────────────────────────── */
.sidebar .logo {
    flex-shrink: 0;
    padding: 24px 20px 20px;
    border-bottom: 1px solid rgba(255,255,255,0.08);
    background: rgba(0,0,0,0.25);
    position: relative;
    overflow: hidden;
}

.sidebar .logo::after {
    content: '';
    position: absolute;
    top: -30px;
    left: -30px;
    width: 120px;
    height: 120px;
    background: radial-gradient(circle,
        rgba(79,195,247,0.18) 0%,
        transparent 70%
    );
    pointer-events: none;
}

.sidebar .logo h4 {
    color: #ffffff;
    font-size: 1.15rem;
    font-weight: 700;
    margin: 0 0 6px 0;
    display: flex;
    align-items: center;
    gap: 10px;
    position: relative;
    z-index: 1;
}

.sidebar .logo h4 i {
    color: #4fc3f7;
    font-size: 1.2rem;
    filter: drop-shadow(0 0 8px rgba(79,195,247,0.8));
}

.sidebar .logo .tagline {
    display: block;
    color: rgba(255,255,255,0.4);
    font-size: 0.66rem;
    letter-spacing: 1.8px;
    text-transform: uppercase;
    padding-left: 32px;
    position: relative;
    z-index: 1;
}

/* ── User Strip ───────────────────────────────────────────────── */
.sidebar-user {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 12px 10px 8px;
    padding: 10px 12px;
    background: rgba(255,255,255,0.07);
    border: 1px solid rgba(255,255,255,0.09);
    border-radius: 11px;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.2s ease;
    min-width: 0;
}

.sidebar-user:hover {
    background: rgba(255,255,255,0.12);
    text-decoration: none;
}

.sidebar-user .avatar {
    flex-shrink: 0;
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: linear-gradient(135deg, #4fc3f7 0%, #1565c0 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.85rem;
    font-weight: 700;
    color: #ffffff;
    letter-spacing: 0.5px;
    box-shadow: 0 0 0 2px rgba(79,195,247,0.3),
                0 2px 8px rgba(79,195,247,0.3);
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
    color: #4fc3f7;
    font-size: 0.65rem;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    margin-top: 2px;
    white-space: nowrap;
}

.sidebar-user .u-chevron {
    flex-shrink: 0;
    color: rgba(255,255,255,0.25);
    font-size: 0.7rem;
    margin-left: 4px;
}

/* ── Nav Wrapper ──────────────────────────────────────────────── */
.sidebar-nav-wrapper {
    flex: 1;
    display: flex;
    flex-direction: column;
    padding-bottom: 6px;
}

/* ── Section Labels ───────────────────────────────────────────── */
.nav-section-label {
    display: block;
    flex-shrink: 0;
    color: rgba(255,255,255,0.25);
    font-size: 0.6rem;
    font-weight: 700;
    letter-spacing: 2.2px;
    text-transform: uppercase;
    padding: 14px 20px 4px;
    pointer-events: none;
    user-select: none;
}

/* ── Nav ──────────────────────────────────────────────────────── */
.sidebar .nav {
    flex-shrink: 0;
    flex-direction: column;
    padding: 2px 8px 2px;
    gap: 1px;
}

/* ── Nav Links ────────────────────────────────────────────────── */
.sidebar .nav-link {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    border-radius: 8px;
    color: rgba(255,255,255,0.58);
    font-size: 0.84rem;
    font-weight: 500;
    text-decoration: none;
    white-space: nowrap;
    border: 1px solid transparent;
    min-height: 38px;
    cursor: pointer;
    position: relative;
    overflow: hidden;
    transition: color 0.2s ease,
                background 0.2s ease,
                transform 0.2s ease,
                border-color 0.2s ease;
}

.sidebar .nav-link::before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg,
        transparent 0%,
        rgba(255,255,255,0.05) 50%,
        transparent 100%
    );
    transform: translateX(-100%);
    transition: transform 0.5s ease;
    pointer-events: none;
    z-index: 0;
}

.sidebar .nav-link:hover::before {
    transform: translateX(100%);
}

.sidebar .nav-link.active::after {
    content: '';
    position: absolute;
    left: 0;
    top: 20%;
    height: 60%;
    width: 3px;
    background: linear-gradient(180deg, #4fc3f7, #1565c0);
    border-radius: 0 3px 3px 0;
    pointer-events: none;
    z-index: 0;
}

.sidebar .nav-link i {
    font-size: 0.9rem;
    width: 17px;
    text-align: center;
    flex-shrink: 0;
    position: relative;
    z-index: 1;
    pointer-events: none;
    transition: color 0.2s, transform 0.2s;
}

.sidebar .nav-link:hover {
    color: #ffffff;
    background: rgba(255,255,255,0.08);
    transform: translateX(3px);
    text-decoration: none;
}

.sidebar .nav-link:hover i {
    color: #4fc3f7;
    transform: scale(1.12);
}

.sidebar .nav-link.active {
    color: #ffffff;
    font-weight: 600;
    background: linear-gradient(135deg,
        rgba(79,195,247,0.2)  0%,
        rgba(21,101,192,0.2) 100%
    );
    border-color: rgba(79,195,247,0.2);
    box-shadow: 0 2px 12px rgba(79,195,247,0.08);
}

.sidebar .nav-link.active i {
    color: #4fc3f7;
    filter: drop-shadow(0 0 4px rgba(79,195,247,0.6));
}

/* ── Logout ───────────────────────────────────────────────────── */
.sidebar .nav-link.logout-link {
    color: rgba(255,100,100,0.6);
    margin-top: 6px;
    padding-top: 12px;
    border-top: 1px solid rgba(255,255,255,0.06);
    border-radius: 0 0 8px 8px;
}

.sidebar .nav-link.logout-link:hover {
    color: #ff6b6b;
    background: rgba(255,80,80,0.1);
    transform: translateX(3px);
    border-radius: 8px;
}

.sidebar .nav-link.logout-link:hover i {
    color: #ff6b6b;
}


</style>
</head>
<body>

<div class="page-wrapper">

<!-- Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"
     onclick="closeSidebar()"></div>

<!-- Mobile Toggle -->
<button class="sidebar-toggle" id="sidebarToggle"
        onclick="toggleSidebar()" title="Toggle Menu">
    <i class="fas fa-bars"></i>
</button>

<!-- ═══════════════════════════════════ SIDEBAR -->
<div class="sidebar" id="sidebar">

    <div class="logo">
        <h4><i class="fas fa-graduation-cap"></i>TSMHS</h4>
        <span class="tagline">Medical College LMS</span>
    </div>

    <?php
    // ── Resolve user for sidebar ──────────────────────────────────
    // Works whether called from a page that already ran getCurrentUser()
    // or directly from header.php
    $__headerUser = [
        'id'         => $_SESSION['user_id']    ?? null,
        'username'   => $_SESSION['username']   ?? null,
        'email'      => $_SESSION['email']      ?? null,
        'first_name' => $_SESSION['first_name'] ?? null,
        'last_name'  => $_SESSION['last_name']  ?? null,
        'role'       => $_SESSION['role']       ?? null,
    ];

    // If name missing — fetch from DB
    if (empty($__headerUser['first_name']) && !empty($__headerUser['id'])) {
        try {
            // reuse $db if available, else create connection
            $__db = isset($db) ? $db : (new Database())->getConnection();
            $__s  = $__db->prepare("
                SELECT first_name, last_name, username
                FROM   users WHERE id = ?
            ");
            $__s->execute([$__headerUser['id']]);
            $__row = $__s->fetch(PDO::FETCH_ASSOC);
            if ($__row) {
                $_SESSION['first_name']      = $__row['first_name'];
                $_SESSION['last_name']       = $__row['last_name'];
                $_SESSION['username']        = $__row['username'];
                $__headerUser['first_name']  = $__row['first_name'];
                $__headerUser['last_name']   = $__row['last_name'];
                $__headerUser['username']    = $__row['username'];
            }
        } catch (Exception $__e) { /* silently skip */ }
    }

    // Build display name
    $__full = trim(
        ($__headerUser['first_name'] ?? '') . ' ' .
        ($__headerUser['last_name']  ?? '')
    );
    $__displayName = !empty($__full)
        ? $__full
        : ($__headerUser['username']
            ?? ($__headerUser['email'] ?? 'User'));

    // Build initials
    $__f = $__headerUser['first_name'] ?? '';
    $__l = $__headerUser['last_name']  ?? '';
    if (!empty($__f) && !empty($__l)) {
        $__initials = strtoupper(substr($__f,0,1).substr($__l,0,1));
    } elseif (!empty($__f)) {
        $__initials = strtoupper(substr($__f,0,2));
    } elseif (!empty($__headerUser['username'])) {
        $__initials = strtoupper(substr($__headerUser['username'],0,2));
    } else {
        $__initials = 'IN';
    }

    $__currentPage = basename($_SERVER['PHP_SELF']);
    ?>

    <a href="profile.php" class="sidebar-user" title="View Profile">
        <div class="avatar">
            <?php echo htmlspecialchars($__initials); ?>
        </div>
        <div class="u-info">
            <span class="u-name">
                <?php echo htmlspecialchars($__displayName); ?>
            </span>
            <span class="u-role">
                <?php echo htmlspecialchars(
                    ucfirst($__headerUser['role'] ?? 'User')
                ); ?>
            </span>
        </div>
        <i class="fas fa-chevron-right u-chevron"></i>
    </a>

  <div class="sidebar-nav-wrapper">
    <span class="nav-section-label">Main</span>
    <nav class="nav flex-column">
      <a class="nav-link <?php echo $__currentPage === 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
        <i class="fas fa-tachometer-alt"></i> Dashboard
      </a>
      <a class="nav-link <?php echo $__currentPage === 'Userss.php' ? 'active' : ''; ?>" href="Userss.php">
        <i class="fas fa-users"></i> User Management
      </a>
       <a class="nav-link <?php echo $__currentPage === 'manage_curriculum.php' ? 'active' : ''; ?>" href="manage_curriculum.php">
        <i class="fas fa-users"></i> Curriculum Management
      </a>
      <a class="nav-link <?php echo $__currentPage === 'coursess.php' ? 'active' : ''; ?>" href="coursess.php">
        <i class="fas fa-book"></i> Courses
      </a>
      <a class="nav-link <?php echo $__currentPage === 'departments.php' ? 'active' : ''; ?>" href="departments.php">
        <i class="fas fa-building"></i> Departments
      </a>
      <a class="nav-link <?php echo $__currentPage === 'enrollments.php' ? 'active' : ''; ?>" href="enrollments.php">
        <i class="fas fa-user-plus"></i> Enrollments
      </a>
      <a class="nav-link <?php echo $__currentPage === 'admin_fees.php' ? 'active' : ''; ?>" href="fee_structures.php">
        <i class="fas fa-file-invoice-dollar"></i> Fee Management
      </a>
      <a class="nav-link" href="import_fee_structures.php">
    <i class="fas fa-upload me-2"></i> Import Fees
</a>
      <a class="nav-link <?php echo $__currentPage === 'schedule.php' ? 'active' : ''; ?>" href="schedule.php">
        <i class="fas fa-calendar-alt"></i> Schedule
      </a>
      <a class="nav-link <?php echo $__currentPage === 'reports.php' ? 'active' : ''; ?>" href="reports.php">
        <i class="fas fa-chart-bar"></i> Reports
      </a>
      <a class="nav-link <?php echo $__currentPage === 'announcements.php' ? 'active' : ''; ?>" href="announcements.php">
        <i class="fas fa-bullhorn"></i> Announcements
      </a>
      <a class="nav-link <?php echo $__currentPage === 'settings.php' ? 'active' : ''; ?>" href="settings.php">
        <i class="fas fa-cog"></i> Settings
      </a>
      <a class="nav-link <?php echo $__currentPage === 'profilee.php' ? 'active' : ''; ?>" href="profilee.php">
        <i class="fas fa-user"></i> Profile
      </a>
      <a class="nav-link logout-link" href="../logout.php">
        <i class="fas fa-sign-out-alt"></i> Logout
      </a>
    </nav>
  </div>

    <div class="sidebar-footer">
        <span>&copy; <?php echo date('Y'); ?> TSMHS LMS</span>
    </div>

</div><!-- /sidebar -->

<!-- Main content starts — each page fills this -->
<div class="main-content" id="mainContent">