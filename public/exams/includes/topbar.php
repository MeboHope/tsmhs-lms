<?php
// public/exams/includes/topbar.php

if (!function_exists('h')) {
    function h($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$notifications = $notifications ?? [];

$user = $user ?? [
    'first_name' => $_SESSION['first_name'] ?? 'User',
    'last_name'  => $_SESSION['last_name'] ?? '',
    'role'       => $_SESSION['role'] ?? ''
];

$notificationCount = count($notifications);
?>

<div class="top-navbar">
    <div class="welcome-text">
        <h5><?php echo h($pageTitle ?? 'Exams Center'); ?></h5>
        <span>
            <i class="fas fa-calendar-alt me-1"></i>
            <?php echo date('l, F j, Y'); ?>
        </span>
    </div>

    <div class="d-flex align-items-center gap-3">
        <!-- Notifications -->
        <div class="dropdown">
            <button class="btn btn-light position-relative" data-bs-toggle="dropdown">
                <i class="fas fa-bell"></i>

                <?php if ($notificationCount > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                        <?php echo (int)$notificationCount; ?>
                    </span>
                <?php endif; ?>
            </button>

            <div class="dropdown-menu dropdown-menu-end p-3" style="width: 350px; max-height: 400px; overflow-y: auto;">
                <h6 class="mb-3">Notifications</h6>

                <?php if (!empty($notifications)): ?>
                    <?php foreach ($notifications as $notif): ?>
                        <div class="p-2 mb-2 rounded <?php echo !empty($notif['is_read']) ? 'bg-light' : 'bg-warning-subtle'; ?>" style="border-left: 3px solid #e67e22;">
                            <strong><?php echo h($notif['title'] ?? 'Notification'); ?></strong>
                            <p class="mb-0 small text-muted">
                                <?php echo h($notif['message'] ?? ''); ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted text-center mb-0 py-3">No notifications</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- User Profile -->
        <div class="dropdown">
            <button class="btn btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                <div class="avatar" style="width:35px;height:35px;font-size:14px;background:#e67e22;color:#fff;">
                    <?php echo strtoupper(substr((string)($user['first_name'] ?? 'U'), 0, 1)); ?>
                </div>

                <span>
                    <?php echo h(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))); ?>
                </span>
            </button>

            <div class="dropdown-menu dropdown-menu-end">
                <a class="dropdown-item" href="profile.php">
                    <i class="fas fa-user me-2"></i>Profile
                </a>

                <hr class="dropdown-divider">

                <a class="dropdown-item text-danger" href="../logout.php">
                    <i class="fas fa-sign-out-alt me-2"></i>Logout
                </a>
            </div>
        </div>
    </div>
</div>