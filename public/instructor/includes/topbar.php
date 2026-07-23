<?php
$csrf_token = $_SESSION['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  $csrf_token = $_SESSION['csrf_token'];
}
?>

<!-- ══════════════════════════════════════════════════════════════
   INSTRUCTOR TOPBAR (Responsive & Scoped)
══════════════════════════════════════════════════════════════ -->
<style>

/* TOPBAR SCOPED STYLES */
.instructor-topbar { background: orange; border-bottom: 1px solid #eef0f7; padding: 15px 20px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 1020; overflow: visible; flex-wrap: wrap; gap: 10px; }
.instructor-topbar .topbar-left { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
.instructor-topbar .sidebar-toggle { background: none; border: none; font-size: 1.2rem; color: #555; cursor: pointer; display: none; padding: 5px; }
@media (max-width: 991px) { .instructor-topbar .sidebar-toggle { display: block; } }
.instructor-topbar .welcome-text h5 { margin: 0; font-weight: 700; color: #222; font-size: 1.1rem; }
.instructor-topbar .welcome-text small { color: #666; font-size: .75rem; }
.instructor-topbar .topbar-right { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
.instructor-topbar .btn-icon { background: #fafbff; border: 1px solid #eef0f7; border-radius: 10px; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; color: #555; transition: all .2s; position: relative; }
.instructor-topbar .btn-icon:hover { background: #f0f5ff; color: #1a73e8; border-color: #1a73e8; }
.instructor-topbar .badge-notif { position: absolute; top: -5px; right: -5px; background: #ea4335; color: #fff; font-size: .65rem; padding: 2px 5px; border-radius: 10px; }
.instructor-topbar .avatar { width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, #1a73e8, #0d47a1); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .9rem; }
.instructor-topbar .user-name { display: none; font-weight: 600; color: #333; margin-left: 8px; }
@media (min-width: 768px) { .instructor-topbar .user-name { display: inline; } }

/* DROPDOWN STYLES */
.instructor-topbar .dropdown-menu { border: 1px solid #eef0f7; box-shadow: 0 10px 30px rgba(0,0,0,.08); border-radius: 12px; margin-top: 10px; min-width: 280px; }
.instructor-topbar .dropdown-header { padding: 15px; border-bottom: 1px solid #f0f0f0; display: flex; justify-content: space-between; align-items: center; }
.instructor-topbar .dropdown-item { padding: 12px 15px; font-size: .85rem; }
.instructor-topbar .notif-item { padding: 12px 15px; border-bottom: 1px solid #f9f9f9; cursor: pointer; transition: background .2s; }
.instructor-topbar .notif-item:last-child { border-bottom: none; }
.instructor-topbar .notif-item.unread { background: #f0f5ff; }
.instructor-topbar .notif-title { font-weight: 600; font-size: .85rem; color: #222; }
.instructor-topbar .notif-msg { font-size: .75rem; color: #666; margin: 2px 0 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.instructor-topbar .notif-time { font-size: .65rem; color: #aaa; }
</style>

<header class="instructor-topbar">
  <div class="topbar-left">
    <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle Menu">
      <i class="fas fa-bars"></i>
    </button>

    <div class="welcome-text">
      <h5><?php echo htmlspecialchars($pageTitle ?? 'Dashboard'); ?></h5>
      <small><?php echo htmlspecialchars($user['department'] ?? 'Instructor Panel'); ?></small>
    </div>
  </div>

  <div class="topbar-right">
    <div class="dropdown">
      <button class="btn-icon position-relative" data-bs-toggle="dropdown" aria-label="Notifications">
        <i class="fas fa-bell"></i>
        <?php if (($unreadCount ?? 0) > 0): ?>
          <span class="badge-notif"><?php echo $unreadCount > 9 ? '9+' : (int)$unreadCount; ?></span>
        <?php endif; ?>
      </button>

      <div class="dropdown-menu dropdown-menu-end">
        <div class="dropdown-header d-flex justify-content-between align-items-center">
          <h6 class="mb-0">Notifications</h6>
          <?php if (($unreadCount ?? 0) > 0): ?>
            <form method="POST" action="" style="margin:0;">
              <input type="hidden" name="action" value="mark_read">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
              <button type="submit" class="btn btn-sm btn-link text-primary p-0">Mark all read</button>
            </form>
          <?php endif; ?>
        </div>

        <?php foreach (($notifications ?? []) as $n): ?>
          <div class="notif-item <?php echo !empty($n['is_read']) ? '' : 'unread'; ?>">
            <div class="notif-title"><?php echo htmlspecialchars($n['title'] ?? ''); ?></div>
            <div class="notif-msg"><?php echo htmlspecialchars($n['message'] ?? ''); ?></div>
            <div class="notif-time"><?php echo timeAgo($n['created_at']); ?></div>
          </div>
        <?php endforeach; ?>

        <?php if (empty($notifications)): ?>
          <div class="text-center text-muted py-3">No notifications</div>
        <?php endif; ?>
      </div>
    </div>

    <div class="dropdown">
      <button class="btn d-flex align-items-center gap-0" data-bs-toggle="dropdown" aria-label="Profile">
        <div class="avatar"><?php echo strtoupper(($user['first_name'] ?? 'U')[0]); ?></div>
        <span class="user-name"><?php echo htmlspecialchars($user['first_name'] ?? 'User'); ?></span>
      </button>
      <div class="dropdown-menu dropdown-menu-end">
        <a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a>
        <a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a>
        <hr class="dropdown-divider">
        <a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
      </div>
    </div>
  </div>
</header>

   