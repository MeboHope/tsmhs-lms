<?php
// Ensure session is active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// CSRF Protection Token
$csrf_token = $_SESSION['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $csrf_token = $_SESSION['csrf_token'];
}

// Safe session fallback checks
$user = isset($_SESSION['user_id']) ? [
    'id'         => $_SESSION['user_id'],
    'username'   => $_SESSION['username'] ?? 'User',
    'email'      => $_SESSION['email'] ?? '',
    'first_name' => $_SESSION['first_name'] ?? 'HoD',
    'last_name'  => $_SESSION['last_name'] ?? 'Staff',
    'role'       => $_SESSION['role'] ?? 'HoD',
    'department' => $_SESSION['department'] ?? 'Department'
] : null;

// ══════════════════════════════════════════════════════════════
//  SELF-HEALING ACADEMIC NOTIFICATIONS RESOLVER
//  Guarantees notifications load on every subpage automatically
// ══════════════════════════════════════════════════════════════
$notifications = [];
$unreadCount = 0;

if ($user && isset($db)) {
    try {
        $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
        $stmt->execute([$user['id']]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Count unread items efficiently in memory
        $unreadCount = count(array_filter($notifications, fn($n) => empty($n['is_read'])));
    } catch (Throwable $e) {
        // Fallback silently if table or query fails
    }
}

// Fallback helper function if not defined globally
if (!function_exists('timeAgo')) {
    function timeAgo($datetime): string {
        if (empty($datetime)) return '';
        $time = time() - strtotime($datetime);
        if ($time < 60) return 'just now';
        if ($time < 3600) return floor($time / 60) . 'm ago';
        if ($time < 86400) return floor($time / 3600) . 'h ago';
        return floor($time / 86400) . 'd ago';
    }
}
?>

<!-- ══════════════════════════════════════════════════════════════
   HOD TOPBAR (Self-Healing & Globally Accessible)
══════════════════════════════════════════════════════════════ -->
<style>
.instructor-topbar { 
    background: #ffffff; /* Clean, professional white background */
    border-bottom: 1px solid #eef0f7; 
    padding: 15px 24px; 
    display: flex; 
    justify-content: space-between; 
    align-items: center; 
    position: sticky; 
    top: 0; 
    z-index: 1020; 
    overflow: visible; 
    flex-wrap: wrap; 
    gap: 10px; 
    box-shadow: 0 2px 10px rgba(0,0,0,0.02);
}
.instructor-topbar .topbar-left { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
.instructor-topbar .welcome-text h5 { margin: 0; font-weight: 700; color: #1a202c; font-size: 1.15rem; }
.instructor-topbar .welcome-text small { color: #718096; font-size: .8rem; font-weight: 500; }
.instructor-topbar .topbar-right { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; justify-content: flex-end; }
.instructor-topbar .btn-icon { background: #fafbff; border: 1px solid #eef0f7; border-radius: 10px; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; color: #555; transition: all .2s; position: relative; }
.instructor-topbar .btn-icon:hover { background: #f0f5ff; color: #1a73e8; border-color: #1a73e8; }
.instructor-topbar .badge-notif { position: absolute; top: -5px; right: -5px; background: #ea4335; color: #fff; font-size: .65rem; padding: 2px 5px; border-radius: 10px; }
.instructor-topbar .avatar { width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, #4fc3f7 0%, #1565c0 100%); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .9rem; }
.instructor-topbar .user-name { display: none; font-weight: 600; color: #4a5568; margin-left: 8px; font-size: 0.9rem; }
@media (min-width: 768px) { .instructor-topbar .user-name { display: inline; } }

/* DROPDOWN MENU ELEVATION STYLES */
.instructor-topbar .dropdown-menu { border: 1px solid #e2e8f0; box-shadow: 0 10px 30px rgba(0,0,0,.08); border-radius: 12px; margin-top: 10px; min-width: 290px; padding: 0; overflow: hidden; }
.instructor-topbar .dropdown-header { padding: 15px; border-bottom: 1px solid #f0f0f0; display: flex; justify-content: space-between; align-items: center; background: #fafbfc; }
.instructor-topbar .dropdown-item { padding: 12px 15px; font-size: .85rem; color: #4a5568; transition: background 0.2s; }
.instructor-topbar .dropdown-item:hover { background: #f7fafc; color: #1a202c; }
.instructor-topbar .notif-item { padding: 12px 15px; border-bottom: 1px solid #f0f4f8; cursor: pointer; transition: background .2s; }
.instructor-topbar .notif-item:last-child { border-bottom: none; }
.instructor-topbar .notif-item.unread { background: #f0f5ff; }
.instructor-topbar .notif-title { font-weight: 600; font-size: .85rem; color: #2d3748; }
.instructor-topbar .notif-msg { font-size: .75rem; color: #718096; margin: 2px 0 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.instructor-topbar .notif-time { font-size: .65rem; color: #a0aec0; margin-top: 4px; }
</style>

<header class="instructor-topbar">
  <div class="topbar-left">
    <div class="welcome-text">
      <h5><?php echo htmlspecialchars($pageTitle ?? 'Dashboard'); ?></h5>
      <small><?php echo htmlspecialchars($user['department'] ?? 'Department'); ?></small>
    </div>
  </div>

  <div class="topbar-right">
    <!-- Notifications Dropdown -->
    <div class="dropdown">
      <button class="btn-icon position-relative" type="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Notifications">
        <i class="fas fa-bell"></i>
        <?php if ($unreadCount > 0): ?>
          <span class="badge-notif"><?php echo $unreadCount > 9 ? '9+' : (int)$unreadCount; ?></span>
        <?php endif; ?>
      </button>

      <div class="dropdown-menu dropdown-menu-end">
        <div class="dropdown-header">
          <h6 class="mb-0" style="font-weight: 700; color: #2d3748;">Notifications</h6>
          <?php if ($unreadCount > 0): ?>
            <form method="POST" action="" style="margin:0;">
              <input type="hidden" name="action" value="mark_read">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
              <button type="submit" class="btn btn-sm btn-link text-primary p-0 text-decoration-none" style="font-size: 0.75rem; font-weight: 600;">Mark all read</button>
            </form>
          <?php endif; ?>
        </div>

        <div style="max-height: 280px; overflow-y: auto;">
          <?php foreach (($notifications ?? []) as $n): ?>
            <div class="notif-item <?php echo empty($n['is_read']) ? 'unread' : ''; ?>">
              <div class="notif-title"><?php echo htmlspecialchars($n['title'] ?? ''); ?></div>
              <div class="notif-msg"><?php echo htmlspecialchars($n['message'] ?? ''); ?></div>
              <div class="notif-time"><i class="far fa-clock me-1"></i><?php echo timeAgo($n['created_at']); ?></div>
            </div>
          <?php endforeach; ?>

          <?php if (empty($notifications)): ?>
            <div class="text-center text-muted py-4" style="font-size: 0.8rem;">No notifications inside your feed.</div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- User Profile Dropdown -->
    <div class="dropdown">
      <button class="btn d-flex align-items-center gap-1 p-1 border-0 bg-transparent" type="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Profile">
        <div class="avatar"><?php echo strtoupper(($user['first_name'] ?? 'U')[0]); ?></div>
        <span class="user-name"><?php echo htmlspecialchars($user['first_name'] ?? 'User'); ?></span>
        <i class="fas fa-chevron-down ms-1 text-muted" style="font-size: 0.7rem;"></i>
      </button>
      <div class="dropdown-menu dropdown-menu-end">
        <div class="p-3 text-center border-bottom bg-light">
          <div class="avatar mx-auto mb-2" style="width: 45px; height: 45px; font-size: 1.1rem;">
              <?php echo strtoupper(($user['first_name'] ?? 'U')[0]); ?>
          </div>
          <h6 class="mb-0" style="font-weight: 700; color: #2d3748;"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h6>
          <small class="text-muted text-uppercase" style="font-size: 0.65rem; letter-spacing: 1px; font-weight: 600;"><?php echo htmlspecialchars($user['role']); ?></small>
        </div>
        <a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2 text-muted"></i>My Profile</a>
        <a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2 text-muted"></i>Settings</a>
        <hr class="dropdown-divider" style="margin: 0;">
        <a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
      </div>
    </div>
  </div>
</header>