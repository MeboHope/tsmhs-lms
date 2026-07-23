<?php
if (session_status() === PHP_SESSION_NONE) session_start();

// Ensure DB is available if sidebar or pages need it
if (!isset($db)) {
    require_once __DIR__ . '/../includes/Database.php';
    $db = (new Database())->getConnection();
}

// Optional: auth guard (recommended)
if (empty($_SESSION['user_id'])) {
    header('Location: ../signin.php');
    exit;
}

// Pull basic user info for top navbar greeting (optional)
$__userFirst = $_SESSION['first_name'] ?? ($_SESSION['username'] ?? 'User');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="description" content="TSMHS Medical College Learning Management System">
  <meta name="author" content="TSMHS">
  <title><?php echo htmlspecialchars($pageTitle ?? 'TSMHS LMS'); ?></title>

  <!-- CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <!-- Layout + Sidebar Styles (single source of truth) -->
  <style>
    /* ═════════ RESET ═════════ */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html { height: 100%; overflow-x: hidden; }
    body { font-family: 'Inter', sans-serif; background: #f0f4f8; color: #2d3748; min-height: 100vh; overflow-x: hidden; }

    /* ═════════ PAGE STRUCTURE ═════════ */
    .page-wrapper { display: flex; min-height: 100vh; width: 100%; overflow-x: hidden; }

    /* Sidebar */
    .sidebar {
      width: 260px; min-width: 260px; flex-shrink: 0; height: 100vh; position: fixed; left: 0; top: 0; z-index: 1000;
      display: flex; flex-direction: column;
      background: linear-gradient(180deg, #0f2027 0%, #203a43 50%, #2c5364 100%);
      box-shadow: 4px 0 24px rgba(0,0,0,.4);
      overflow-y: auto; overflow-x: hidden; scrollbar-width: thin; scrollbar-color: rgba(255,255,255,.2) transparent;
      transition: transform 0.3s ease;
    }

    /* Main content */
    .main-content {
      margin-left: 260px; width: calc(100% - 260px); min-height: 100vh; display: flex; flex-direction: column;
      background: #f0f4f8; overflow-x: hidden;
    }
    .content-area { flex: 1; padding: 0 24px 40px; width: 100%; max-width: 100%; overflow-x: hidden; }

    /* Top navbar */
    .top-navbar {
      display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;
      padding: 20px 24px 18px; border-bottom: 1px solid #e2e8f0; margin-bottom: 24px; background: #f0f4f8; width: 100%;
    }

    /* Bootstrap overflow guards */
    .content-area .row { margin-left: 0; margin-right: 0; }
    .content-area [class*="col-"] { padding-left: 12px; padding-right: 12px; }

    /* Footer */
    .page-footer {
      margin-left: 260px; width: calc(100% - 260px); padding: 16px 24px; border-top: 1px solid #e2e8f0; background: #fff;
      display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;
      color: #a0aec0; font-size: 0.75rem;
    }
    .page-footer .footer-links a { color: #a0aec0; text-decoration: none; margin-left: 16px; transition: color .2s; }
    .page-footer .footer-links a:hover { color: #4a5568; }

    /* Mobile toggle + overlay */
    .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.5); z-index: 999; backdrop-filter: blur(2px); }
    .sidebar-overlay.show { display: block; }
    .sidebar-toggle {
      display: none; position: fixed; top: 14px; left: 14px; z-index: 1100; width: 40px; height: 40px; border-radius: 10px;
      background: #0f2027; border: none; color: #fff; font-size: 1rem; align-items: center; justify-content: center;
      box-shadow: 0 2px 10px rgba(0,0,0,.3); cursor: pointer; transition: background .2s;
    }
    .sidebar-toggle:hover { background: #203a43; }

    /* Responsive */
    @media (max-width: 991px) {
      .content-area { padding: 0 16px 32px; }
      .top-navbar { padding: 20px 16px 16px; }
    }
    @media (max-width: 768px) {
      .sidebar { transform: translateX(-260px); }
      .sidebar.open { transform: translateX(0); box-shadow: 4px 0 40px rgba(0,0,0,.5); }
      .main-content { margin-left: 0; width: 100%; }
      .page-footer { margin-left: 0; width: 100%; }
      .top-navbar { padding-top: 64px; }
      .content-area { padding: 0 12px 28px; }
      .sidebar-toggle { display: flex; }
    }
    @media (max-width: 480px) {
      .stat-card { padding: 14px 12px; gap: 10px; }
      .stat-card .icon { width: 38px; height: 38px; min-width: 38px; font-size: 1rem; }
      .stat-card .stat-info h3 { font-size: 1.25rem; }
    }

    /* Sidebar internals (logo/user/nav/footer) */
    .sidebar .logo {
      flex-shrink: 0; padding: 24px 20px 20px; border-bottom: 1px solid rgba(255,255,255,.08); background: rgba(0,0,0,.25);
      position: relative; overflow: hidden;
    }
    .sidebar .logo::after {
      content: ''; position: absolute; top: -30px; left: -30px; width: 120px; height: 120px;
      background: radial-gradient(circle, rgba(79,195,247,.18) 0%, transparent 70%); pointer-events: none;
    }
    .sidebar .logo h4 {
      color: #fff; font-size: 1.15rem; font-weight: 700; margin: 0 0 6px; display: flex; align-items: center; gap: 10px;
      position: relative; z-index: 1;
    }
    .sidebar .logo h4 i { color: #4fc3f7; font-size: 1.2rem; filter: drop-shadow(0 0 8px rgba(79,195,247,.8)); }
    .sidebar .logo .tagline {
      display: block; color: rgba(255,255,255,.4); font-size: .66rem; letter-spacing: 1.8px; text-transform: uppercase;
      padding-left: 32px; position: relative; z-index: 1;
    }

    .sidebar-user {
      flex-shrink: 0; display: flex; align-items: center; gap: 10px; margin: 12px 10px 8px; padding: 10px 12px;
      background: rgba(255,255,255,.07); border: 1px solid rgba(255,255,255,.09); border-radius: 11px;
      text-decoration: none; cursor: pointer; transition: background .2s ease; min-width: 0;
    }
    .sidebar-user:hover { background: rgba(255,255,255,.12); text-decoration: none; }
    .sidebar-user .avatar {
      flex-shrink: 0; width: 38px; height: 38px; border-radius: 50%;
      background: linear-gradient(135deg, #4fc3f7 0%, #1565c0 100%);
      display: flex; align-items: center; justify-content: center; font-size: .85rem; font-weight: 700; color: #fff;
      letter-spacing: .5px; box-shadow: 0 0 0 2px rgba(79,195,247,.3), 0 2px 8px rgba(79,195,247,.3);
    }
    .sidebar-user .u-info { flex: 1; min-width: 0; }
    .sidebar-user .u-name {
      display: block; color: #fff; font-size: .83rem; font-weight: 600; line-height: 1.3;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .sidebar-user .u-role {
      display: block; color: #4fc3f7; font-size: .65rem; text-transform: uppercase; letter-spacing: 1.2px; margin-top: 2px;
      white-space: nowrap;
    }
    .sidebar-user .u-chevron { flex-shrink: 0; color: rgba(255,255,255,.25); font-size: .7rem; margin-left: 4px; }

    .sidebar-nav-wrapper { flex: 1; display: flex; flex-direction: column; padding-bottom: 6px; }
    .nav-section-label {
      display: block; flex-shrink: 0; color: rgba(255,255,255,.25); font-size: .6rem; font-weight: 700; letter-spacing: 2.2px;
      text-transform: uppercase; padding: 14px 20px 4px; pointer-events: none; user-select: none;
    }
    .sidebar .nav { flex-shrink: 0; flex-direction: column; padding: 2px 8px; gap: 1px; }
    .sidebar .nav-link {
      display: flex; align-items: center; gap: 10px; padding: 9px 12px; border-radius: 8px; color: rgba(255,255,255,.58);
      font-size: .84rem; font-weight: 500; text-decoration: none; white-space: nowrap; border: 1px solid transparent;
      min-height: 38px; cursor: pointer; position: relative; overflow: hidden;
      transition: color .2s ease, background .2s ease, transform .2s ease, border-color .2s ease;
    }
    .sidebar .nav-link::before {
      content: ''; position: absolute; inset: 0;
      background: linear-gradient(90deg, transparent 0%, rgba(255,255,255,.05) 50%, transparent 100%);
      transform: translateX(-100%); transition: transform .5s ease; pointer-events: none; z-index: 0;
    }
    .sidebar .nav-link:hover::before { transform: translateX(100%); }
    .sidebar .nav-link.active::after {
      content: ''; position: absolute; left: 0; top: 20%; height: 60%; width: 3px;
      background: linear-gradient(180deg, #4fc3f7, #1565c0); border-radius: 0 3px 3px 0; pointer-events: none; z-index: 0;
    }
    .sidebar .nav-link i {
      font-size: .9rem; width: 17px; text-align: center; flex-shrink: 0; position: relative; z-index: 1;
      transition: color .2s, transform .2s;
    }
    .sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,.08); transform: translateX(3px); text-decoration: none; }
    .sidebar .nav-link:hover i { color: #4fc3f7; transform: scale(1.12); }
    .sidebar .nav-link.active {
      color: #fff; font-weight: 600;
      background: linear-gradient(135deg, rgba(79,195,247,.2) 0%, rgba(21,101,192,.2) 100%);
      border-color: rgba(79,195,247,.2); box-shadow: 0 2px 12px rgba(79,195,247,.08);
    }
    .sidebar .nav-link.active i { color: #4fc3f7; filter: drop-shadow(0 0 4px rgba(79,195,247,.6)); }
    .sidebar .nav-link.logout-link {
      color: rgba(255,100,100,.6); margin-top: 6px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,.06);
      border-radius: 0 0 8px 8px;
    }
    .sidebar .nav-link.logout-link:hover { color: #ff6b6b; background: rgba(255,80,80,.1); transform: translateX(3px); border-radius: 8px; }
    .sidebar .nav-link.logout-link:hover i { color: #ff6b6b; }

    .sidebar-footer {
      flex-shrink: 0; padding: 16px 20px; border-top: 1px solid rgba(255,255,255,.08);
      color: rgba(255,255,255,.35); font-size: .7rem; text-align: center;
    }
  </style>
</head>
<body>
  <!-- Mobile toggle + overlay -->
  <button class="sidebar-toggle" id="sidebarToggle" aria-controls="sidebar" aria-expanded="false" title="Toggle Menu">
    <i class="fas fa-bars"></i>
  </button>
  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <div class="page-wrapper">
    <?php require __DIR__ . '/sidebar.php'; ?>

    <main class="main-content" id="mainContent">
      <div class="content-area">
        <!-- Top navbar -->
        <header class="top-navbar">
          <div class="welcome-text">
            <h5>Welcome back, <?php echo htmlspecialchars($__userFirst); ?>!</h5>
            <span>Here’s what’s happening today.</span>
          </div>
          <div>
            <button class="btn btn-outline-secondary btn-sm">
              <i class="fas fa-bell"></i> Notifications
            </button>
          </div>
        </header>

        <!-- Page-specific content injected here -->
        <?php echo $pageContent ?? '<div class="alert alert-info">No content provided.</div>'; ?>
      </div>

      <!-- Footer -->
      <footer class="page-footer">
        <span>© <?php echo date('Y'); ?> TSMHS LMS. All rights reserved.</span>
        <div class="footer-links">
          <a href="#">Privacy</a>
          <a href="#">Terms</a>
          <a href="#">Support</a>
        </div>
      </footer>
    </main>
  </div>

  <!-- JS -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    (function () {
      const sidebar = document.getElementById('sidebar');
      const toggleBtn = document.getElementById('sidebarToggle');
      const overlay = document.getElementById('sidebarOverlay');

      function openSidebar() {
        sidebar.classList.add('open');
        overlay.classList.add('show');
        sidebar.setAttribute('aria-hidden', 'false');
        toggleBtn.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
      }
      function closeSidebar() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
        sidebar.setAttribute('aria-hidden', 'true');
        toggleBtn.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
      }

      if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
      if (overlay) overlay.addEventListener('click', closeSidebar);

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar && sidebar.classList.contains('open')) {
          closeSidebar();
        }
      });

      window.addEventListener('resize', function () {
        if (window.innerWidth > 768) closeSidebar();
      });

      if (sidebar && toggleBtn) {
        sidebar.setAttribute('aria-hidden', window.innerWidth <= 768 ? 'true' : 'false');
        toggleBtn.setAttribute('aria-expanded', 'false');
      }
    })();
  </script>
</body>
</html>