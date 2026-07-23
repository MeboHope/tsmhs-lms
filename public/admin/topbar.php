<?php
// admin/topbar.php — Premium dark top navigation (matches sidebar), with fully clickable dropdowns
if (session_status() === PHP_SESSION_NONE) session_start();

// ── Pull user info (safe fallbacks) ────────────────────────────────────────
$user = [
  'first_name' => $_SESSION['first_name'] ?? null,
  'last_name'  => $_SESSION['last_name']  ?? null,
  'username'   => $_SESSION['username']   ?? null,
  'email'      => $_SESSION['email']      ?? null,
  'role'       => $_SESSION['role']       ?? 'User',
  'avatar_url' => $_SESSION['avatar_url'] ?? null,
];

// Display name + initials
$fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
$displayName = $fullName !== ''
  ? $fullName
  : ($user['username'] ?? ($user['email'] ?? 'User'));

$f = $user['first_name'] ?? '';
$l = $user['last_name']  ?? '';
if ($f !== '' && $l !== '') {
  $initials = strtoupper(substr($f, 0, 1) . substr($l, 0, 1));
} elseif ($f !== '') {
  $initials = strtoupper(substr($f, 0, 2));
} elseif (!empty($user['username'])) {
  $initials = strtoupper(substr($user['username'], 0, 2));
} else {
  $initials = 'IN';
}

// ── Breadcrumbs based on current page ─────────────────────────────────────
$currentPage = basename($_SERVER['PHP_SELF']);
$crumbMap = [
  'dashboard.php'      => ['Dashboard'],
  'Userss.php'         => ['User Management'],
  'coursess.php'       => ['Courses'],
  'departments.php'    => ['Departments'],
  'enrollments.php'    => ['Enrollments'],
  'admin_fees.php'     => ['Fee Management'],
  'schedule.php'       => ['Schedule'],
  'reports.php'        => ['Reports'],
  'announcements.php'  => ['Announcements'],
  'settings.php'       => ['Settings'],
  'profilee.php'       => ['Profile'],
  'security.php'       => ['Security'],
  'notifications.php'  => ['Notifications'],
  'search.php'         => ['Search'],
];
$breadcrumbs = $crumbMap[$currentPage] ?? ['Admin'];
$id = (int)($_GET['id'] ?? 0);

// ── Example notifications (replace with DB query in production) ────────────
$notifications = [
  [
    'id'        => 1,
    'title'     => 'New enrollment',
    'message'   => 'Maria Santos (Web Development 101)',
    'link'      => 'enrollments.php?highlight=student_123',
    'time_ago'  => '2 minutes ago',
    'is_read'   => false,
  ],
  [
    'id'        => 2,
    'title'     => 'Fee payment received',
    'message'   => 'Invoice #10234 — ₱5,000',
    'link'      => 'admin_fees.php?invoice=10234',
    'time_ago'  => '1 hour ago',
    'is_read'   => false,
  ],
  [
    'id'        => 3,
    'title'     => 'Announcement posted',
    'message'   => 'Midterm schedule update',
    'link'      => 'announcements.php?id=42',
    'time_ago'  => 'Yesterday',
    'is_read'   => true,
  ],
];
$unreadCount = count(array_filter($notifications, fn($n) => !$n['is_read']));
?>
<!-- Premium dark topbar styles (sidebar-aware) -->
<style>
  /* ── Theme tokens (match sidebar) ─────────────────────────────────────── */
  :root {
    --ink: #e6f1ff;
    --ink-2: rgba(230,241,255,.78);
    --ink-3: rgba(230,241,255,.58);
    --border: rgba(255,255,255,.08);
    --border-strong: rgba(255,255,255,.12);
    --glass: rgba(255,255,255,.06);
    --glass-2: rgba(255,255,255,.08);
    --hover: rgba(255,255,255,.10);
    --active-glow: rgba(79,195,247,.18);
    --accent: #4fc3f7;
    --accent-ink: #08131a;
    --danger: #fecaca;
    --danger-bg: rgba(239,68,68,.15);
    --ok: #22c55e;
  }

  /* ── Topbar container ─────────────────────────────────────────────────── */
  .topbar {
    position: sticky;
    top: 0;
    /* Desktop: sit to the right of fixed 260px sidebar */
    left: 120px;
    width: calc(100% - 70px);
    z-index: 950; /* below sidebar (1000), above content */
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 14px 24px;
    /* Premium dark gradient matching sidebar */
    background:
      radial-gradient(1200px 600px at 20% -10%, rgba(79,195,247,.08), transparent 60%),
      linear-gradient(180deg, rgba(15,32,39,.995) 0%, rgba(32,58,67,.995) 55%, rgba(44,83,100,.995) 100%);
    border-bottom: 1px solid var(--border);
    box-shadow:
      0 1px 0 rgba(0,0,0,.35),
      inset 0 -1px 0 rgba(255,255,255,.06),
      0 10px 30px -20px rgba(0,0,0,.8);
    backdrop-filter: saturate(140%) blur(3px);
    -webkit-backdrop-filter: saturate(140%) blur(3px);
  }

  .topbar-left,
  .topbar-right {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
  }

  /* ── Breadcrumbs ─────────────────────────────────────────────────────── */
  .topbar-breadcrumbs {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--ink-2);
    font-size: 0.875rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    padding: 4px 8px;
    border-radius: 10px;
    border: 1px solid transparent;
    transition: background .15s ease, border-color .15s ease, box-shadow .15s ease;
  }
  .topbar-breadcrumbs:hover {
    background: var(--glass);
    border-color: var(--border);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.06);
  }
  .topbar-breadcrumbs .crumb { display: inline-flex; align-items: center; gap: 6px; }
  .topbar-breadcrumbs .crumb i { font-size: 0.72rem; color: var(--ink-3); }
  .topbar-breadcrumbs .crumb a { color: inherit; text-decoration: none; }
  .topbar-breadcrumbs .crumb a:hover { color: var(--ink); text-decoration: underline; text-underline-offset: 2px; }
  .topbar-breadcrumbs .crumb.active { color: var(--ink); font-weight: 800; letter-spacing: .2px; }

  /* ── Global search ───────────────────────────────────────────────────── */
  .topbar-search {
    position: relative;
    width: 460px;
    max-width: 100%;
  }
  .topbar-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--ink-3);
    font-size: 0.92rem;
  }
  .topbar-search input[type="search"] {
    width: 100%;
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 10px 14px 10px 40px;
    font-size: 0.875rem;
    color: var(--ink);
    background:
      linear-gradient(180deg, rgba(0,0,0,.35) 0%, rgba(0,0,0,.25) 100%);
    box-shadow:
      inset 0 1px 0 rgba(255,255,255,.06),
      0 0 0 1px rgba(0,0,0,.25);
    transition: box-shadow .15s ease, border-color .15s ease, background .15s ease, transform .08s ease;
  }
  .topbar-search input[type="search"]::placeholder { color: var(--ink-3); }
  .topbar-search input[type="search"]:hover {
    border-color: var(--border-strong);
    background: linear-gradient(180deg, rgba(0,0,0,.42) 0%, rgba(0,0,0,.32) 100%);
  }
  .topbar-search input[type="search"]:focus {
    outline: none;
    border-color: rgba(79,195,247,.45);
    background: linear-gradient(180deg, rgba(0,0,0,.48) 0%, rgba(0,0,0,.38) 100%);
    box-shadow:
      0 0 0 4px rgba(79,195,247,.14),
      inset 0 1px 0 rgba(255,255,255,.08),
      0 0 0 1px rgba(79,195,247,.25);
    transform: translateY(-1px);
  }

  /* ── Quick actions ───────────────────────────────────────────────────── */
  .topbar-quick { display: inline-flex; align-items: center; gap: 8px; }
  .btn-quiet {
    border: 1px solid transparent;
    background: transparent;
    color: var(--ink);
    border-radius: 12px;
    padding: 8px 12px;
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    font-weight: 600; letter-spacing: .2px;
    transition: background .15s ease, border-color .15s ease, box-shadow .15s ease, color .15s ease, transform .08s ease;
    text-decoration: none;
  }
  .btn-quiet i { font-size: 0.95rem; }
  .btn-quiet:hover {
    background: var(--hover);
    border-color: var(--border);
    color: #fff;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.08), 0 0 0 1px rgba(0,0,0,.25);
    transform: translateY(-1px);
  }
  .btn-quiet:active { transform: translateY(0); }
  .btn-quiet:focus-visible {
    outline: none;
    border-color: rgba(79,195,247,.45);
    box-shadow: 0 0 0 4px rgba(79,195,247,.14);
  }

  /* ── Notifications dropdown ───────────────────────────────────────────── */
  .notification-dropdown { position: relative; }
  .notification-badge {
    position: absolute; top: 4px; right: 4px; min-width: 18px; height: 18px; border-radius: 999px;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 0.68rem; font-weight: 900; color: #fff;
    background: linear-gradient(180deg, #f87171 0%, #ef4444 100%);
    border: 2px solid rgba(15,32,39,.995);
    box-shadow: 0 0 0 2px rgba(239,68,68,.18), 0 2px 8px rgba(239,68,68,.25);
    padding: 0 4px;
  }
  .dropdown-menu.notifications {
    width: 380px; max-height: 460px; overflow-y: auto; padding: 0; border-radius: 16px;
    border: 1px solid var(--border-strong);
    background:
      radial-gradient(600px 300px at 20% -10%, rgba(79,195,247,.08), transparent 60%),
      linear-gradient(180deg, rgba(20,42,52,.995) 0%, rgba(32,58,67,.995) 100%);
    color: var(--ink);
    box-shadow:
      0 24px 60px -28px rgba(0,0,0,.95),
      0 2px 18px rgba(0,0,0,.55),
      inset 0 1px 0 rgba(255,255,255,.08);
    backdrop-filter: saturate(140%) blur(3px);
    -webkit-backdrop-filter: saturate(140%) blur(3px);
  }
  .notifications-header {
    display: flex; align-items: center; justify-content: space-between;
    padding: 16px 18px; border-bottom: 1px solid var(--border);
    background:
      linear-gradient(180deg, rgba(255,255,255,.08) 0%, rgba(255,255,255,.04) 100%);
    position: sticky; top: 0; z-index: 1;
  }
  .notifications-header strong { font-size: 0.95rem; letter-spacing: .3px; }
  .notifications-header a {
    color: var(--accent);
    text-decoration: none; font-weight: 700; font-size: 0.82rem; letter-spacing: .2px;
    border-radius: 8px; padding: 2px 6px; transition: background .15s ease, color .15s ease;
  }
  .notifications-header a:hover { background: rgba(79,195,247,.12); color: #fff; text-decoration: underline; text-underline-offset: 2px; }

  .notifications-list { list-style: none; margin: 0; padding: 4px; }
  .notifications-list li { margin: 2px 0; }
  .notifications-list li a {
    display: flex; gap: 12px; align-items: flex-start;
    padding: 12px 14px; border-radius: 12px;
    color: var(--ink); text-decoration: none;
    border: 1px solid transparent;
    transition: background .15s ease, border-color .15s ease, box-shadow .15s ease, transform .08s ease;
  }
  .notifications-list li a:hover {
    background: var(--glass-2);
    border-color: var(--border);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.08), 0 0 0 1px rgba(0,0,0,.25);
    transform: translateY(-1px);
  }
  .notifications-list li a:active { transform: translateY(0); }
  .notifications-list li a.unread { background: linear-gradient(180deg, rgba(79,195,247,.10) 0%, rgba(79,195,247,.06) 100%); }
  .notification-dot {
    width: 9px; height: 9px; border-radius: 999px; margin-top: 6px; flex-shrink: 0;
    background: radial-gradient(circle at 30% 30%, #fff, #22c55e 65%);
    box-shadow: 0 0 0 3px rgba(34,197,94,.12), 0 0 12px rgba(34,197,94,.25);
  }
  .notification-title { font-weight: 800; letter-spacing: .2px; color: var(--ink); }
  .notification-message { color: var(--ink-2); margin-top: 2px; line-height: 1.4; }
  .notification-time { font-size: 0.75rem; color: var(--ink-3); margin-top: 4px; }

  .notifications-footer {
    padding: 14px 18px; border-top: 1px solid var(--border);
    text-align: center; font-size: 0.875rem; position: sticky; bottom: 0;
    background:
      linear-gradient(180deg, rgba(255,255,255,.06) 0%, rgba(255,255,255,.03) 100%);
  }
  .notifications-footer a {
    color: var(--accent); text-decoration: none; font-weight: 800; letter-spacing: .2px;
    border-radius: 10px; padding: 4px 10px; transition: background .15s ease, color .15s ease;
  }
  .notifications-footer a:hover { background: rgba(79,195,247,.12); color: #fff; text-decoration: underline; text-underline-offset: 2px; }

  /* ── Profile dropdown ─────────────────────────────────────────────────── */
  .profile-dropdown { position: relative; }
  .profile-trigger {
    display: inline-flex; align-items: center; gap: 10px; padding: 4px 10px 4px 4px;
    border-radius: 999px; border: 1px solid transparent; background: transparent; cursor: pointer;
    transition: background .15s ease, border-color .15s ease, box-shadow .15s ease, transform .08s ease;
    text-decoration: none; color: var(--ink);
  }
  .profile-trigger:hover {
    background: var(--hover);
    border-color: var(--border);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.08), 0 0 0 1px rgba(0,0,0,.25);
    transform: translateY(-1px);
  }
  .profile-trigger:active { transform: translateY(0); }
  .profile-trigger:focus-visible {
    outline: none; border-color: rgba(79,195,247,.45); box-shadow: 0 0 0 4px rgba(79,195,247,.14);
  }
  .profile-avatar {
    width: 38px; height: 38px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center;
    font-weight: 900; font-size: 0.82rem; color: #fff; letter-spacing: .5px;
    background: linear-gradient(135deg, #4fc3f7 0%, #1565c0 100%);
    box-shadow:
      inset 0 0 0 2px rgba(255,255,255,.95),
      0 1px 2px rgba(0,0,0,.55),
      0 0 0 6px rgba(79,195,247,.08);
    overflow: hidden;
  }
  .profile-avatar img { width: 100%; height: 100%; object-fit: cover; }
  .profile-meta { line-height: 1.2; text-align: left; }
  .profile-name { font-weight: 900; font-size: 0.9rem; color: var(--ink); letter-spacing: .2px; }
  .profile-role { font-size: 0.75rem; color: var(--ink-2); }
  .profile-caret { color: var(--ink-3); font-size: 0.72rem; margin-left: 2px; transition: transform .15s ease; }
  .profile-trigger[aria-expanded="true"] .profile-caret { transform: rotate(180deg); }

  .dropdown-menu.profile {
    width: 300px; border-radius: 16px; border: 1px solid var(--border-strong);
    background:
      radial-gradient(600px 300px at 20% -10%, rgba(79,195,247,.08), transparent 60%),
      linear-gradient(180deg, rgba(20,42,52,.995) 0%, rgba(32,58,67,.995) 100%);
    color: var(--ink);
    box-shadow:
      0 24px 60px -28px rgba(0,0,0,.95),
      0 2px 18px rgba(0,0,0,.55),
      inset 0 1px 0 rgba(255,255,255,.08);
    padding: 8px;
    backdrop-filter: saturate(140%) blur(3px);
    -webkit-backdrop-filter: saturate(140%) blur(3px);
  }
  .profile-menu-header {
    display: flex; align-items: center; gap: 12px; padding: 10px 10px 14px;
    border-bottom: 1px solid var(--border); margin-bottom: 6px;
  }
  .profile-menu-header .fw-semibold { font-weight: 900; letter-spacing: .2px; color: var(--ink); }
  .profile-menu-header .small { color: var(--ink-2); }
  .profile-menu-list { list-style: none; margin: 0; padding: 0; }
  .profile-menu-list li { margin: 2px 0; }
  .profile-menu-list li a {
    display: flex; align-items: center; gap: 10px; padding: 11px 12px; border-radius: 12px;
    color: var(--ink); text-decoration: none; font-size: 0.875rem; font-weight: 700; letter-spacing: .2px;
    border: 1px solid transparent;
    transition: background .15s ease, border-color .15s ease, box-shadow .15s ease, color .15s ease, transform .08s ease;
  }
  .profile-menu-list li a i { width: 18px; text-align: center; color: var(--ink-2); }
  .profile-menu-list li a:hover {
    background: var(--glass-2);
    border-color: var(--border);
    color: #fff;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.08), 0 0 0 1px rgba(0,0,0,.25);
    transform: translateY(-1px);
  }
  .profile-menu-list li a:active { transform: translateY(0); }
  .profile-menu-list li a:focus-visible {
    outline: none; border-color: rgba(79,195,247,.45); box-shadow: 0 0 0 4px rgba(79,195,247,.14);
  }
  .profile-menu-list li a.danger { color: var(--danger); }
  .profile-menu-list li a.danger i { color: var(--danger); }
  .profile-menu-list li a.danger:hover {
    background: var(--danger-bg);
    border-color: rgba(239,68,68,.25);
    color: #fff;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.06), 0 0 0 1px rgba(239,68,68,.25);
  }
  .profile-menu-divider { height: 1px; background: var(--border); margin: 6px 2px; }

  /* ── Responsive ──────────────────────────────────────────────────────── */
  @media (max-width: 1024px) {
    .topbar-search { width: 360px; }
  }
  @media (max-width: 768px) {
    .topbar {
      left: 0;
      width: 100%;
      padding: 8px 16px;
      gap: 10px;
      flex-wrap: wrap;
      row-gap: 10px;
      z-index: 940; /* below sliding sidebar overlay logic */
    }
    .topbar-left { order: 1; flex: 1 1 auto; min-width: 0; }
    .topbar-right { order: 2; margin-left: auto; }
    .topbar-search { width: 100%; order: 3; }
    .topbar-breadcrumbs { max-width: calc(100% - 56px); }
    .dropdown-menu.notifications { width: calc(100vw - 32px); left: 16px !important; right: 16px !important; }
    .dropdown-menu.profile { width: calc(100vw - 32px); left: auto !important; right: 16px !important; }
  }
  @media (max-width: 480px) {
    .profile-meta { display: none; }
    .topbar-quick .btn-quiet span { display: none; }
    .topbar-search { margin-top: 2px; }
  }

  /* Utility */
  .visually-hidden {
    position: absolute !important; height: 1px; width: 1px; overflow: hidden; clip: rect(1px,1px,1px,1px);
    white-space: nowrap; border: 0; padding: 0; margin: -1px;
  }
</style>

<header class="topbar" role="banner">
  <!-- Left: breadcrumbs -->
  <div class="topbar-left">
    <nav class="topbar-breadcrumbs" aria-label="Breadcrumb">
      <span class="crumb">
        <i class="fas fa-home" aria-hidden="true"></i>
        <a href="dashboard.php">Admin</a>
      </span>
      <?php foreach ($breadcrumbs as $i => $label): ?>
        <span class="crumb <?php echo ($i === count($breadcrumbs)-1) ? 'active' : ''; ?>">
          <i class="fas fa-chevron-right" aria-hidden="true"></i>
          <?php if ($i === count($breadcrumbs)-1): ?>
            <?php echo htmlspecialchars($label); ?>
          <?php else: ?>
            <a href="#"><?php echo htmlspecialchars($label); ?></a>
          <?php endif; ?>
        </span>
      <?php endforeach; ?>
    </nav>
  </div>

  <!-- Center: global search -->
  <div class="topbar-search" role="search">
    <label for="globalSearch" class="visually-hidden">Search students, courses, invoices, announcements…</label>
    <i class="fas fa-search" aria-hidden="true"></i>
    <input id="globalSearch" type="search" placeholder="Search students, courses, invoices, announcements…" aria-label="Global search">
  </div>

  <!-- Right: quick actions + notifications + profile -->
  <div class="topbar-right">
    <!-- Quick actions -->
    <div class="topbar-quick">
      <a class="btn-quiet" href="announcements.php" title="Create a new announcement">
        <i class="fas fa-bullhorn"></i><span class="ms-1 d-none d-lg-inline">New Post</span>
      </a>
      <a class="btn-quiet" href="enrollments.php" title="Enroll a student">
        <i class="fas fa-user-plus"></i><span class="ms-1 d-none d-lg-inline">Enroll</span>
      </a>
      <a class="btn-quiet" href="reports.php" title="Generate & export reports">
        <i class="fas fa-file-export"></i><span class="ms-1 d-none d-lg-inline">Export</span>
      </a>
    </div>

    <!-- Notifications -->
    <div class="dropdown notification-dropdown">
      <button class="btn-quiet position-relative" id="notificationsBtn" type="button"
              data-bs-toggle="dropdown" aria-expanded="false" aria-haspopup="true"
              aria-label="Open notifications">
        <i class="fas fa-bell"></i>
        <?php if ($unreadCount > 0): ?>
          <span class="notification-badge" aria-hidden="true"><?php echo $unreadCount > 99 ? '99+' : $unreadCount; ?></span>
          <span class="visually-hidden"><?php echo $unreadCount; ?> unread notifications</span>
        <?php endif; ?>
      </button>
      <div class="dropdown-menu dropdown-menu-end notifications" aria-labelledby="notificationsBtn">
        <div class="notifications-header">
          <strong>Notifications</strong>
          <a href="notifications.php?action=mark_all_read">Mark all as read</a>
        </div>
        <ul class="notifications-list">
          <?php if (count($notifications) === 0): ?>
            <li>
              <div class="px-3 py-4 text-center text-muted" style="color: var(--ink-3);">
                <i class="fas fa-inbox fa-2x mb-2"></i>
                <div>No notifications yet.</div>
              </div>
            </li>
          <?php else: ?>
            <?php foreach ($notifications as $n): ?>
              <li>
                <a href="<?php echo htmlspecialchars($n['link']); ?>" class="<?php echo $n['is_read'] ? '' : 'unread'; ?>">
                  <span class="notification-dot" aria-hidden="true"></span>
                  <div>
                    <div class="notification-title"><?php echo htmlspecialchars($n['title']); ?></div>
                    <div class="notification-message"><?php echo htmlspecialchars($n['message']); ?></div>
                    <div class="notification-time"><?php echo htmlspecialchars($n['time_ago']); ?></div>
                  </div>
                </a>
              </li>
            <?php endforeach; ?>
          <?php endif; ?>
        </ul>
        <div class="notifications-footer">
          <a href="notifications.php">View all notifications</a>
        </div>
      </div>
    </div>

    <!-- Profile -->
    <div class="dropdown profile-dropdown">
      <button class="profile-trigger" id="profileBtn" type="button"
              data-bs-toggle="dropdown" aria-expanded="false" aria-haspopup="true"
              aria-label="Open profile menu">
        <span class="profile-avatar" aria-hidden="true">
          <?php if (!empty($user['avatar_url'])): ?>
            <img src="<?php echo htmlspecialchars($user['avatar_url']); ?>" alt="Profile avatar">
          <?php else: ?>
            <?php echo htmlspecialchars($initials); ?>
          <?php endif; ?>
        </span>
        <span class="profile-meta d-none d-sm-block">
          <span class="profile-name"><?php echo htmlspecialchars($displayName); ?></span>
          <span class="profile-role"><?php echo htmlspecialchars(ucfirst($user['role'])); ?></span>
        </span>
        <i class="fas fa-chevron-down profile-caret" aria-hidden="true"></i>
      </button>
      <div class="dropdown-menu dropdown-menu-end profile" aria-labelledby="profileBtn">
        <div class="profile-menu-header">
          <span class="profile-avatar" aria-hidden="true">
            <?php if (!empty($user['avatar_url'])): ?>
              <img src="<?php echo htmlspecialchars($user['avatar_url']); ?>" alt="Profile avatar">
            <?php else: ?>
              <?php echo htmlspecialchars($initials); ?>
            <?php endif; ?>
          </span>
          <div>
            <div class="fw-semibold"><?php echo htmlspecialchars($displayName); ?></div>
            <div class="small"><?php echo htmlspecialchars($user['email'] ?? ''); ?></div>
          </div>
        </div>
        <ul class="dropdown-menu dropdown-menu-end premium-dropdown premium-profile-menu">
                <li class="premium-dropdown-user">
                    <div class="premium-dropdown-user-avatar">
                        <?php echo htmlspecialchars($topbarInitials); ?>
                    </div>
                    <div class="premium-dropdown-user-info">
                        <strong><?php echo htmlspecialchars($topbarName); ?></strong>
                        <span><?php echo htmlspecialchars(ucfirst($topbarUser['role'])); ?></span>
                    </div>
                </li>

                <li><hr class="dropdown-divider"></li>

                <li>
                    <a class="dropdown-item <?php echo $currentPage === 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </a>
                </li>

                <li>
                    <a class="dropdown-item <?php echo $currentPage === 'profile.php' ? 'active' : ''; ?>" href="profile.php">
                        <i class="fas fa-user"></i>
                        <span>My Profile</span>
                    </a>
                </li>

                <li>
                    <a class="dropdown-item <?php echo $currentPage === 'settings.php' ? 'active' : ''; ?>" href="settings.php">
                        <i class="fas fa-cog"></i>
                        <span>Settings</span>
                    </a>
                </li>

                <li>
                    <a class="dropdown-item <?php echo $currentPage === 'reports.php' ? 'active' : ''; ?>" href="reports.php">
                        <i class="fas fa-chart-pie"></i>
                        <span>Analytics</span>
                    </a>
                </li>

                <li><hr class="dropdown-divider"></li>

                <li>
                    <a class="dropdown-item logout-item" href="../logout.php">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>
                </li>
            </ul>
      </div>
    </div>
  </div>
</header>

<!-- Topbar-only JS: search redirect + optional future enhancements -->
<script>
  (function () {
    const searchInput = document.getElementById('globalSearch');
    if (searchInput) {
      searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          const q = encodeURIComponent(searchInput.value.trim());
          if (q.length) {
            window.location.href = 'search.php?q=' + q;
          }
        }
      });
    }

    // Optional: close dropdowns on Escape (Bootstrap already does, but explicit is fine)
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        const openDropdowns = document.querySelectorAll('.dropdown-menu.show');
        openDropdowns.forEach(menu => {
          const trigger = document.querySelector(`[aria-expanded="true"][aria-controls="${menu.id}"], [data-bs-toggle="dropdown"][aria-expanded="true"]`);
          if (trigger) bootstrap.Dropdown.getOrCreateInstance(trigger).hide();
        });
      }
    });
  })();
</script>