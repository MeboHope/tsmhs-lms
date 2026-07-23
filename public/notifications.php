<?php
/**
 * Notifications Page
 * TSMHS LMS - User Notifications Center
 */

require_once 'connection.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: signin.php');
    exit;
}

$page_title = "Notifications";
$user_id = $_SESSION['user_id'];

// Handle mark as read
if (isset($_POST['mark_read']) && isset($_POST['notification_id'])) {
    $notif_id = (int)$_POST['notification_id'];
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE notification_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $notif_id, $user_id);
    $stmt->execute();
    $stmt->close();
    header("Location: notifications.php");
    exit;
}

// Handle mark all as read
if (isset($_POST['mark_all_read'])) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();
    header("Location: notifications.php");
    exit;
}

// Handle delete notification
if (isset($_POST['delete_notification']) && isset($_POST['notification_id'])) {
    $notif_id = (int)$_POST['notification_id'];
    $stmt = $conn->prepare("DELETE FROM notifications WHERE notification_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $notif_id, $user_id);
    $stmt->execute();
    $stmt->close();
    header("Location: notifications.php");
    exit;
}

// Handle clear all notifications
if (isset($_POST['clear_all'])) {
    $stmt = $conn->prepare("DELETE FROM notifications WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->close();
    header("Location: notifications.php");
    exit;
}

// Get filter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// Build query based on filter
$where_clause = "WHERE user_id = ?";
if ($filter === 'unread') {
    $where_clause .= " AND is_read = 0";
} elseif ($filter === 'read') {
    $where_clause .= " AND is_read = 1";
}

// Fetch notifications
$query = "SELECT * FROM notifications $where_clause ORDER BY created_at DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get counts
$stmt = $conn->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) as unread,
    SUM(CASE WHEN is_read = 1 THEN 1 ELSE 0 END) as read_count
    FROM notifications WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$counts = $stmt->get_result()->fetch_assoc();
$stmt->close();

include 'includes/header.php';
?>

<style>
    .notifications-page {
        padding: 40px 0;
        background: #f8f9fa;
        min-height: calc(100vh - 200px);
    }

    .page-header {
        background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
        padding: 40px;
        border-radius: 20px;
        color: white;
        margin-bottom: 30px;
    }

    .page-header h1 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 10px;
    }

    .page-header p {
        opacity: 0.9;
        margin: 0;
    }

    .notification-stats {
        display: flex;
        gap: 30px;
        margin-top: 20px;
    }

    .stat-item {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .stat-number {
        font-size: 1.5rem;
        font-weight: 700;
    }

    .stat-label {
        font-size: 0.9rem;
        opacity: 0.8;
    }

    .filter-section {
        background: white;
        padding: 20px;
        border-radius: 15px;
        margin-bottom: 25px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .filter-buttons {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .filter-btn {
        padding: 10px 20px;
        border: 2px solid #dee2e6;
        background: white;
        border-radius: 50px;
        font-weight: 500;
        color: #6c757d;
        cursor: pointer;
        transition: all 0.3s ease;
        text-decoration: none;
    }

    .filter-btn:hover,
    .filter-btn.active {
        background: #007bff;
        border-color: #007bff;
        color: white;
    }

    .filter-btn .badge {
        background: rgba(0,0,0,0.2);
        padding: 2px 8px;
        border-radius: 50px;
        font-size: 0.8rem;
        margin-left: 5px;
    }

    .action-buttons {
        display: flex;
        gap: 10px;
        margin-left: auto;
    }

    .action-btn {
        padding: 10px 20px;
        border: none;
        border-radius: 50px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .action-btn.primary {
        background: #007bff;
        color: white;
    }

    .action-btn.primary:hover {
        background: #0056b3;
    }

    .action-btn.danger {
        background: #dc3545;
        color: white;
    }

    .action-btn.danger:hover {
        background: #c82333;
    }

    .notifications-list {
        background: white;
        border-radius: 15px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .notification-item {
        display: flex;
        padding: 20px 25px;
        border-bottom: 1px solid #f0f0f0;
        transition: all 0.3s ease;
        position: relative;
    }

    .notification-item:last-child {
        border-bottom: none;
    }

    .notification-item:hover {
        background: #f8f9fa;
    }

    .notification-item.unread {
        background: #f0f7ff;
        border-left: 4px solid #007bff;
    }

    .notification-item.unread:hover {
        background: #e3f0ff;
    }

    .notification-icon {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        margin-right: 20px;
        flex-shrink: 0;
    }

    .notification-icon.info {
        background: #e3f2fd;
        color: #1976d2;
    }

    .notification-icon.success {
        background: #e8f5e9;
        color: #388e3c;
    }

    .notification-icon.warning {
        background: #fff3e0;
        color: #f57c00;
    }

    .notification-icon.danger {
        background: #ffebee;
        color: #d32f2f;
    }

    .notification-icon.course {
        background: #f3e5f5;
        color: #7b1fa2;
    }

    .notification-icon.grade {
        background: #e0f7fa;
        color: #0097a7;
    }

    .notification-content {
        flex: 1;
    }

    .notification-title {
        font-weight: 600;
        color: #333;
        margin-bottom: 5px;
        font-size: 1rem;
    }

    .notification-message {
        color: #666;
        font-size: 0.9rem;
        line-height: 1.5;
        margin-bottom: 10px;
    }

    .notification-time {
        color: #999;
        font-size: 0.8rem;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .notification-actions {
        display: flex;
        flex-direction: column;
        gap: 5px;
        margin-left: 20px;
    }

    .notif-action-btn {
        width: 35px;
        height: 35px;
        border: none;
        border-radius: 50%;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s ease;
        font-size: 0.9rem;
    }

    .notif-action-btn.read {
        background: #e3f2fd;
        color: #1976d2;
    }

    .notif-action-btn.read:hover {
        background: #1976d2;
        color: white;
    }

    .notif-action-btn.delete {
        background: #ffebee;
        color: #d32f2f;
    }

    .notif-action-btn.delete:hover {
        background: #d32f2f;
        color: white;
    }

    .empty-state {
        text-align: center;
        padding: 60px 20px;
    }

    .empty-state i {
        font-size: 4rem;
        color: #dee2e6;
        margin-bottom: 20px;
    }

    .empty-state h3 {
        color: #333;
        margin-bottom: 10px;
    }

    .empty-state p {
        color: #6c757d;
    }

    .unread-dot {
        width: 10px;
        height: 10px;
        background: #007bff;
        border-radius: 50%;
        position: absolute;
        top: 25px;
        left: 10px;
    }

    @media (max-width: 768px) {
        .notification-stats {
            flex-direction: column;
            gap: 15px;
        }

        .filter-section {
            flex-direction: column;
        }

        .action-buttons {
            margin-left: 0;
            margin-top: 15px;
        }

        .notification-item {
            flex-direction: column;
        }

        .notification-icon {
            margin-bottom: 15px;
        }

        .notification-actions {
            flex-direction: row;
            margin-left: 0;
            margin-top: 15px;
        }
    }
</style>

<div class="notifications-page">
    <div class="container">
        <!-- Page Header -->
        <div class="page-header" data-aos="fade-down">
            <h1><i class="fas fa-bell me-2"></i>Notifications</h1>
            <p>Stay updated with your courses, grades, and messages</p>
            <div class="notification-stats">
                <div class="stat-item">
                    <div>
                        <div class="stat-number"><?php echo $counts['total'] ?? 0; ?></div>
                        <div class="stat-label">Total</div>
                    </div>
                </div>
                <div class="stat-item">
                    <div>
                        <div class="stat-number"><?php echo $counts['unread'] ?? 0; ?></div>
                        <div class="stat-label">Unread</div>
                    </div>
                </div>
                <div class="stat-item">
                    <div>
                        <div class="stat-number"><?php echo $counts['read_count'] ?? 0; ?></div>
                        <div class="stat-label">Read</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section d-flex flex-wrap align-items-center" data-aos="fade-up">
            <div class="filter-buttons">
                <a href="?filter=all" class="filter-btn <?php echo $filter === 'all' ? 'active' : ''; ?>">
                    <i class="fas fa-inbox me-1"></i> All
                    <span class="badge"><?php echo $counts['total'] ?? 0; ?></span>
                </a>
                <a href="?filter=unread" class="filter-btn <?php echo $filter === 'unread' ? 'active' : ''; ?>">
                    <i class="fas fa-envelope me-1"></i> Unread
                    <span class="badge"><?php echo $counts['unread'] ?? 0; ?></span>
                </a>
                <a href="?filter=read" class="filter-btn <?php echo $filter === 'read' ? 'active' : ''; ?>">
                    <i class="fas fa-envelope-open me-1"></i> Read
                    <span class="badge"><?php echo $counts['read_count'] ?? 0; ?></span>
                </a>
            </div>
            <div class="action-buttons">
                <?php if (($counts['unread'] ?? 0) > 0): ?>
                <form method="POST" style="display: inline;">
                    <button type="submit" name="mark_all_read" class="action-btn primary">
                        <i class="fas fa-check-double"></i> Mark All Read
                    </button>
                </form>
                <?php endif; ?>
                <?php if (($counts['total'] ?? 0) > 0): ?>
                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to clear all notifications?');">
                    <button type="submit" name="clear_all" class="action-btn danger">
                        <i class="fas fa-trash"></i> Clear All
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Notifications List -->
        <div class="notifications-list" data-aos="fade-up">
            <?php if (empty($notifications)): ?>
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <h3>No Notifications</h3>
                    <p>You're all caught up! Check back later for updates.</p>
                </div>
            <?php else: ?>
                <?php foreach ($notifications as $notif): ?>
                    <?php
                    // Determine icon based on type
                    $icon_class = 'info';
                    $icon = 'fa-info-circle';
                    switch ($notif['type'] ?? 'info') {
                        case 'course':
                            $icon_class = 'course';
                            $icon = 'fa-book';
                            break;
                        case 'grade':
                            $icon_class = 'grade';
                            $icon = 'fa-chart-line';
                            break;
                        case 'assignment':
                            $icon_class = 'warning';
                            $icon = 'fa-tasks';
                            break;
                        case 'message':
                            $icon_class = 'info';
                            $icon = 'fa-envelope';
                            break;
                        case 'success':
                            $icon_class = 'success';
                            $icon = 'fa-check-circle';
                            break;
                        case 'warning':
                            $icon_class = 'warning';
                            $icon = 'fa-exclamation-triangle';
                            break;
                        case 'danger':
                            $icon_class = 'danger';
                            $icon = 'fa-times-circle';
                            break;
                    }
                    ?>
                    <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>">
                        <?php if (!$notif['is_read']): ?>
                            <span class="unread-dot"></span>
                        <?php endif; ?>
                        
                        <div class="notification-icon <?php echo $icon_class; ?>">
                            <i class="fas <?php echo $icon; ?>"></i>
                        </div>
                        
                        <div class="notification-content">
                            <div class="notification-title"><?php echo htmlspecialchars($notif['title']); ?></div>
                            <div class="notification-message"><?php echo htmlspecialchars($notif['message']); ?></div>
                            <div class="notification-time">
                                <i class="far fa-clock"></i>
                                <?php echo date('M j, Y \a\t g:i A', strtotime($notif['created_at'])); ?>
                            </div>
                        </div>
                        
                        <div class="notification-actions">
                            <?php if (!$notif['is_read']): ?>
                            <form method="POST">
                                <input type="hidden" name="notification_id" value="<?php echo $notif['notification_id']; ?>">
                                <button type="submit" name="mark_read" class="notif-action-btn read" title="Mark as read">
                                    <i class="fas fa-check"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                            <form method="POST" onsubmit="return confirm('Delete this notification?');">
                                <input type="hidden" name="notification_id" value="<?php echo $notif['notification_id']; ?>">
                                <button type="submit" name="delete_notification" class="notif-action-btn delete" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>