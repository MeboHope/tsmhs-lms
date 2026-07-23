<?php
/**
 * Messages Page
 * TSMHS LMS - Internal Messaging System
 */
require_once 'connection.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: signin.php');
    exit;
}

$page_title = "Messages";
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Handle sending new message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $recipient_id = (int)$_POST['recipient_id'];
    $subject = trim($_POST['subject']);
    $message_body = trim($_POST['message_body']);
    
    if ($recipient_id && !empty($message_body)) {
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, recipient_id, subject, message_body, sent_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("iiss", $user_id, $recipient_id, $subject, $message_body);
        $stmt->execute();
        $stmt->close();
        
        $_SESSION['success_message'] = "Message sent successfully!";
        header("Location: messages.php");
        exit;
    }
}

// Handle delete message
if (isset($_POST['delete_message'])) {
    $message_id = (int)$_POST['message_id'];
    $stmt = $conn->prepare("UPDATE messages SET deleted_by_recipient = 1 WHERE message_id = ? AND recipient_id = ?");
    $stmt->bind_param("ii", $message_id, $user_id);
    $stmt->execute();
    $stmt->close();
    header("Location: messages.php");
    exit;
}

// Handle mark as read
if (isset($_GET['read'])) {
    $message_id = (int)$_GET['read'];
    $stmt = $conn->prepare("UPDATE messages SET is_read = 1, read_at = NOW() WHERE message_id = ? AND recipient_id = ?");
    $stmt->bind_param("ii", $message_id, $user_id);
    $stmt->execute();
    $stmt->close();
}

// Get current view
$view = isset($_GET['view']) ? $_GET['view'] : 'inbox';

// Fetch messages based on view
if ($view === 'inbox') {
    $query = "SELECT m.*, 
              CONCAT(u.first_name, ' ', u.last_name) as sender_name,
              u.avatar as sender_avatar,
              u.role as sender_role
              FROM messages m
              JOIN users u ON m.sender_id = u.user_id
              WHERE m.recipient_id = ? AND m.deleted_by_recipient = 0
              ORDER BY m.sent_at DESC";
} elseif ($view === 'sent') {
    $query = "SELECT m.*, 
              CONCAT(u.first_name, ' ', u.last_name) as recipient_name,
              u.avatar as recipient_avatar,
              u.role as recipient_role
              FROM messages m
              JOIN users u ON m.recipient_id = u.user_id
              WHERE m.sender_id = ? AND m.deleted_by_sender = 0
              ORDER BY m.sent_at DESC";
}

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get unread count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM messages WHERE recipient_id = ? AND is_read = 0 AND deleted_by_recipient = 0");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$unread_count = $stmt->get_result()->fetch_assoc()['count'];
$stmt->close();

// Fetch users for compose
$users_query = "SELECT user_id, first_name, last_name, role, avatar FROM users WHERE user_id != ? AND status = 'active' ORDER BY first_name ASC";
$stmt = $conn->prepare($users_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$available_users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get selected message
$selected_message = null;
if (isset($_GET['read'])) {
    $message_id = (int)$_GET['read'];
    $stmt = $conn->prepare("SELECT m.*, 
                           CONCAT(u.first_name, ' ', u.last_name) as sender_name,
                           u.avatar as sender_avatar,
                           u.email as sender_email
                           FROM messages m
                           JOIN users u ON m.sender_id = u.user_id
                           WHERE m.message_id = ? AND (m.recipient_id = ? OR m.sender_id = ?)");
    $stmt->bind_param("iii", $message_id, $user_id, $user_id);
    $stmt->execute();
    $selected_message = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

include 'includes/header.php';
?>

<style>
    .messages-page {
        padding: 40px 0;
        background: #f8f9fa;
        min-height: calc(100vh - 200px);
    }

    .messages-container {
        display: grid;
        grid-template-columns: 280px 1fr;
        gap: 25px;
        background: white;
        border-radius: 20px;
        overflow: hidden;
        box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        min-height: 600px;
    }

    .messages-sidebar {
        background: #f8f9fa;
        padding: 25px;
        border-right: 1px solid #e9ecef;
    }

    .compose-btn {
        width: 100%;
        padding: 15px 25px;
        background: linear-gradient(135deg, #007bff, #0056b3);
        color: white;
        border: none;
        border-radius: 50px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
    }

    .compose-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0, 123, 255, 0.4);
    }

    .nav-folders {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .nav-folder {
        margin-bottom: 5px;
    }

    .nav-folder a {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 15px;
        color: #666;
        text-decoration: none;
        border-radius: 10px;
        transition: all 0.3s ease;
    }

    .nav-folder a:hover,
    .nav-folder a.active {
        background: white;
        color: #007bff;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }

    .nav-folder i {
        width: 20px;
        font-size: 1rem;
    }

    .nav-folder .badge {
        margin-left: auto;
        background: #dc3545;
        color: white;
        padding: 3px 8px;
        border-radius: 50px;
        font-size: 0.75rem;
    }

    .messages-main {
        padding: 25px;
        display: flex;
        flex-direction: column;
    }

    .messages-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-bottom: 20px;
        border-bottom: 1px solid #e9ecef;
        margin-bottom: 20px;
    }

    .messages-header h2 {
        font-size: 1.5rem;
        font-weight: 700;
        color: #333;
        margin: 0;
    }

    .message-list {
        flex: 1;
        overflow-y: auto;
    }

    .message-item {
        display: flex;
        align-items: center;
        padding: 15px;
        border-bottom: 1px solid #f0f0f0;
        cursor: pointer;
        transition: all 0.3s ease;
        border-left: 3px solid transparent;
    }

    .message-item:hover {
        background: #f8f9fa;
    }

    .message-item.unread {
        background: #f0f7ff;
        border-left-color: #007bff;
    }

    .message-item.unread .message-subject {
        font-weight: 700;
    }

    .message-avatar {
        width: 45px;
        height: 45px;
        border-radius: 50%;
        margin-right: 15px;
        object-fit: cover;
    }

    .message-info {
        flex: 1;
        min-width: 0;
    }

    .message-sender {
        font-weight: 600;
        color: #333;
        margin-bottom: 3px;
    }

    .message-subject {
        color: #666;
        font-size: 0.9rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .message-time {
        font-size: 0.8rem;
        color: #999;
        white-space: nowrap;
    }

    .message-view {
        padding: 30px;
        background: #fff;
        border-radius: 15px;
        border: 1px solid #e9ecef;
    }

    .message-view-header {
        display: flex;
        align-items: center;
        gap: 15px;
        padding-bottom: 20px;
        border-bottom: 1px solid #e9ecef;
        margin-bottom: 20px;
    }

    .message-view-avatar {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        object-fit: cover;
    }

    .message-view-sender h4 {
        margin: 0 0 5px 0;
        color: #333;
    }

    .message-view-sender p {
        margin: 0;
        color: #666;
        font-size: 0.9rem;
    }

    .message-view-subject {
        font-size: 1.3rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 20px;
    }

    .message-view-body {
        color: #555;
        line-height: 1.8;
        font-size: 1rem;
    }

    .message-actions {
        display: flex;
        gap: 10px;
        margin-top: 25px;
        padding-top: 20px;
        border-top: 1px solid #e9ecef;
    }

    .message-action-btn {
        padding: 10px 20px;
        border: 2px solid #dee2e6;
        background: white;
        border-radius: 50px;
        font-weight: 500;
        color: #666;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .message-action-btn:hover {
        border-color: #007bff;
        color: #007bff;
    }

    .message-action-btn.danger:hover {
        border-color: #dc3545;
        color: #dc3545;
    }

    .empty-state {
        text-align: center;
        padding: 60px 20px;
        color: #666;
    }

    .empty-state i {
        font-size: 4rem;
        color: #dee2e6;
        margin-bottom: 20px;
    }

    /* Compose Modal */
    .modal-content {
        border-radius: 20px;
        border: none;
    }

    .modal-header {
        background: linear-gradient(135deg, #007bff, #0056b3);
        color: white;
        border-radius: 20px 20px 0 0;
        padding: 20px 25px;
    }

    .modal-header .btn-close {
        filter: brightness(0) invert(1);
    }

    .modal-body {
        padding: 25px;
    }

    .form-label {
        font-weight: 600;
        color: #333;
        margin-bottom: 8px;
    }

    .form-control, .form-select {
        border-radius: 10px;
        padding: 12px 15px;
        border: 2px solid #e9ecef;
    }

    .form-control:focus, .form-select:focus {
        border-color: #007bff;
        box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
    }

    @media (max-width: 991px) {
        .messages-container {
            grid-template-columns: 1fr;
        }

        .messages-sidebar {
            display: none;
        }
    }
</style>

<div class="messages-page">
    <div class="container">
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="messages-container" data-aos="fade-up">
            <!-- Sidebar -->
            <div class="messages-sidebar">
                <button class="compose-btn" data-bs-toggle="modal" data-bs-target="#composeModal">
                    <i class="fas fa-plus"></i> Compose
                </button>

                <ul class="nav-folders">
                    <li class="nav-folder">
                        <a href="?view=inbox" class="<?php echo $view === 'inbox' ? 'active' : ''; ?>">
                            <i class="fas fa-inbox"></i>
                            <span>Inbox</span>
                            <?php if ($unread_count > 0): ?>
                                <span class="badge"><?php echo $unread_count; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-folder">
                        <a href="?view=sent" class="<?php echo $view === 'sent' ? 'active' : ''; ?>">
                            <i class="fas fa-paper-plane"></i>
                            <span>Sent</span>
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Main Content -->
            <div class="messages-main">
                <?php if ($selected_message): ?>
                    <!-- View Single Message -->
                    <div class="message-view">
                        <a href="messages.php?view=<?php echo $view; ?>" class="btn btn-light mb-3">
                            <i class="fas fa-arrow-left me-2"></i> Back to <?php echo ucfirst($view); ?>
                        </a>
                        
                        <div class="message-view-header">
                            <img src="<?php echo htmlspecialchars($selected_message['sender_avatar'] ?: '/assets/images/default-avatar.png'); ?>" 
                                 alt="Avatar" class="message-view-avatar">
                            <div class="message-view-sender">
                                <h4><?php echo htmlspecialchars($selected_message['sender_name']); ?></h4>
                                <p><?php echo htmlspecialchars($selected_message['sender_email']); ?></p>
                                <small class="text-muted">
                                    <?php echo date('F j, Y \a\t g:i A', strtotime($selected_message['sent_at'])); ?>
                                </small>
                            </div>
                        </div>

                        <h3 class="message-view-subject"><?php echo htmlspecialchars($selected_message['subject']); ?></h3>
                        
                        <div class="message-view-body">
                            <?php echo nl2br(htmlspecialchars($selected_message['message_body'])); ?>
                        </div>

                        <div class="message-actions">
                            <button class="message-action-btn" data-bs-toggle="modal" data-bs-target="#replyModal">
                                <i class="fas fa-reply"></i> Reply
                            </button>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="message_id" value="<?php echo $selected_message['message_id']; ?>">
                                <button type="submit" name="delete_message" class="message-action-btn danger">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Message List -->
                    <div class="messages-header">
                        <h2><i class="fas fa-<?php echo $view === 'inbox' ? 'inbox' : 'paper-plane'; ?> me-2"></i><?php echo ucfirst($view); ?></h2>
                        <span class="text-muted"><?php echo count($messages); ?> messages</span>
                    </div>

                    <div class="message-list">
                        <?php if (empty($messages)): ?>
                            <div class="empty-state">
                                <i class="fas fa-envelope-open"></i>
                                <h3>No messages</h3>
                                <p>Your <?php echo $view; ?> is empty</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($messages as $msg): ?>
                                <a href="?view=<?php echo $view; ?>&read=<?php echo $msg['message_id']; ?>" 
                                   class="message-item <?php echo isset($msg['is_read']) && !$msg['is_read'] ? 'unread' : ''; ?>" 
                                   style="text-decoration: none;">
                                    <img src="<?php echo htmlspecialchars(($view === 'inbox' ? $msg['sender_avatar'] : $msg['recipient_avatar']) ?: '/assets/images/default-avatar.png'); ?>" 
                                         alt="Avatar" class="message-avatar">
                                    <div class="message-info">
                                        <div class="message-sender">
                                            <?php echo htmlspecialchars($view === 'inbox' ? $msg['sender_name'] : $msg['recipient_name']); ?>
                                        </div>
                                        <div class="message-subject">
                                            <?php echo htmlspecialchars($msg['subject']); ?> - 
                                            <?php echo htmlspecialchars(substr($msg['message_body'], 0, 50)) . '...'; ?>
                                        </div>
                                    </div>
                                    <div class="message-time">
                                        <?php 
                                        $date = new DateTime($msg['sent_at']);
                                        $now = new DateTime();
                                        $diff = $now->diff($date);
                                        
                                        if ($diff->days == 0) {
                                            echo $date->format('g:i A');
                                        } elseif ($diff->days == 1) {
                                            echo 'Yesterday';
                                        } elseif ($diff->days < 7) {
                                            echo $date->format('D');
                                        } else {
                                            echo $date->format('M j');
                                        }
                                        ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Compose Modal -->
<div class="modal fade" id="composeModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-pen me-2"></i>New Message</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <div class="mb-3">
                        <label for="recipient_id" class="form-label">To</label>
                        <select name="recipient_id" id="recipient_id" class="form-select" required>
                            <option value="">Select recipient...</option>
                            <?php foreach ($available_users as $user): ?>
                                <option value="<?php echo $user['user_id']; ?>">
                                    <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?> 
                                    (<?php echo ucfirst($user['role']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="subject" class="form-label">Subject</label>
                        <input type="text" name="subject" id="subject" class="form-control" required placeholder="Enter subject...">
                    </div>
                    <div class="mb-3">
                        <label for="message_body" class="form-label">Message</label>
                        <textarea name="message_body" id="message_body" class="form-control" rows="8" required placeholder="Write your message..."></textarea>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="send_message" class="btn btn-primary">
                            <i class="fas fa-paper-plane me-2"></i>Send Message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>