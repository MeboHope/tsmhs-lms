<?php
// public/exams/portal_layout.php

if (!function_exists('portalNavActive')) {
    function portalNavActive(string $page): string {
        return basename($_SERVER['PHP_SELF']) === $page ? 'active' : '';
    }
}

if (!function_exists('portalRenderSidebar')) {
    function portalRenderSidebar(string $portal): void {
        $role = $_SESSION['role'] ?? '';
        ?>
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-logo">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <div class="sidebar-title">
                    <h5>TSMHS LMS</h5>
                    <span><?php echo $portal === 'student' ? 'Student Portal' : 'Instructor Portal'; ?></span>
                </div>
            </div>

            <div class="sidebar-menu">
                <span class="menu-heading">Main Menu</span>

                <?php if ($portal === 'student'): ?>
                    <ul class="nav-list">
                        <li class="nav-item">
                            <a href="dashboard.php" class="nav-link">
                                <i class="fas fa-tachometer-alt"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="exam_results.php" class="nav-link <?php echo portalNavActive('exam_results.php'); ?>">
                                <i class="fas fa-list"></i>
                                <span>My Results</span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="transcript.php" class="nav-link <?php echo portalNavActive('transcript.php'); ?>">
                                <i class="fas fa-file-contract"></i>
                                <span>Transcript</span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="exam_card.php" class="nav-link <?php echo portalNavActive('exam_card.php'); ?>">
                                <i class="fas fa-id-card"></i>
                                <span>Exam Card</span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="exam_timetable.php" class="nav-link <?php echo portalNavActive('exam_timetable.php'); ?>">
                                <i class="fas fa-calendar-alt"></i>
                                <span>Exam Timetable</span>
                            </a>
                        </li>
                    </ul>
                <?php else: ?>
                    <ul class="nav-list">
                        <li class="nav-item">
                            <a href="dashboard.php" class="nav-link">
                                <i class="fas fa-tachometer-alt"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="exams.php" class="nav-link <?php echo portalNavActive('exams.php'); ?>">
                                <i class="fas fa-graduation-cap"></i>
                                <span>My Exam Units</span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="../exams/marks_entry.php" class="nav-link">
                                <i class="fas fa-edit"></i>
                                <span>Mark Entry</span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="../exams/practical_assessment.php" class="nav-link">
                                <i class="fas fa-vials"></i>
                                <span>Practical Assessment</span>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="exam_timetable.php" class="nav-link <?php echo portalNavActive('exam_timetable.php'); ?>">
                                <i class="fas fa-calendar-alt"></i>
                                <span>Exam Timetable</span>
                            </a>
                        </li>
                    </ul>
                <?php endif; ?>

                <hr class="nav-divider">

                <ul class="nav-list">
                    <li class="nav-item">
                        <a href="profile.php" class="nav-link">
                            <i class="fas fa-user"></i>
                            <span>Profile</span>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="../logout.php" class="nav-link text-warning">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Logout</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
        <?php
    }
}

if (!function_exists('portalRenderTopbar')) {
    function portalRenderTopbar(string $pageTitle, array $user, array $notifications = []): void {
        $notificationCount = count($notifications);
        ?>
        <div class="top-navbar">
            <div class="welcome-text">
                <h5><?php echo h($pageTitle); ?></h5>
                <span>
                    <i class="fas fa-calendar-alt me-1"></i>
                    <?php echo date('l, F j, Y'); ?>
                </span>
            </div>

            <div class="d-flex align-items-center gap-3">
                <div class="dropdown">
                    <button class="btn btn-light position-relative" data-bs-toggle="dropdown">
                        <i class="fas fa-bell"></i>

                        <?php if ($notificationCount > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                <?php echo $notificationCount; ?>
                            </span>
                        <?php endif; ?>
                    </button>

                    <div class="dropdown-menu dropdown-menu-end p-3" style="width:350px;max-height:400px;overflow-y:auto;">
                        <h6 class="mb-3">Notifications</h6>

                        <?php if (!empty($notifications)): ?>
                            <?php foreach ($notifications as $notif): ?>
                                <div class="p-2 mb-2 rounded <?php echo !empty($notif['is_read']) ? 'bg-light' : 'bg-warning-subtle'; ?>" style="border-left:3px solid #e67e22;">
                                    <strong><?php echo h($notif['title'] ?? 'Notification'); ?></strong>
                                    <p class="mb-0 small text-muted"><?php echo h($notif['message'] ?? ''); ?></p>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted text-center mb-0 py-3">No notifications</p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="dropdown">
                    <button class="btn btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                        <div class="avatar" style="width:35px;height:35px;font-size:14px;background:#e67e22;color:#fff;">
                            <?php echo strtoupper(substr((string)($user['first_name'] ?? 'U'), 0, 1)); ?>
                        </div>
                        <span><?php echo h(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))); ?></span>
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
        <?php
    }
}

if (!function_exists('portalStart')) {
    function portalStart(string $pageTitle, string $portal, array $user, array $notifications = []): void {
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <?php exam_render_head($pageTitle); ?>
        </head>
        <body>

        <?php portalRenderSidebar($portal); ?>

        <div class="main-content">
            <?php portalRenderTopbar($pageTitle, $user, $notifications); ?>

            <div class="dashboard-body">
        <?php
    }
}

if (!function_exists('portalEnd')) {
    function portalEnd(): void {
        ?>
            </div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        </body>
        </html>
        <?php
    }
}