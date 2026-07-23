<?php
$pageTitle = "View Thread - TSMHS LMS";
require_once '../database.php';

session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: signin.php");
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: unauthorized.php");
        exit();
    }
}

function getCurrentUser() {
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? null,
        'email' => $_SESSION['email'] ?? null,
        'first_name' => $_SESSION['first_name'] ?? null,
        'last_name' => $_SESSION['last_name'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'department' => $_SESSION['department'] ?? null
    ];
}

requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

$thread_id = (int)($_GET['id'] ?? 0);

// Get thread
$stmt = $db->prepare("
    SELECT ft.*, c.title as course_title, u.first_name, u.last_name, u.role as author_role
    FROM forum_threads ft
    JOIN courses c ON ft.course_id = c.id
    JOIN users u ON ft.user_id = u.id
    WHERE ft.id = ?
");
$stmt->execute([$thread_id]);
$thread = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$thread) {
    header("Location: forum.php");
    exit();
}

// Handle new reply
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reply_content'])) {
    $reply_content = trim($_POST['reply_content']);
    if (!empty($reply_content)) {
        $stmt = $db->prepare("INSERT INTO forum_replies (thread_id, user_id, content) VALUES (?, ?, ?)");
        $stmt->execute([$thread_id, $user['id'], $reply_content]);
        $_SESSION['success'] = "Reply posted!";
        header("Location: view_thread.php?id=$thread_id");
        exit();
    }
}

// Get replies
$stmt = $db->prepare("
    SELECT fr.*, u.first_name, u.last_name, u.role
    FROM forum_replies fr
    JOIN users u ON fr.user_id = u.id
    WHERE fr.thread_id = ?
    ORDER BY fr.created_at ASC
");
$stmt->execute([$thread_id]);
$replies = $stmt->fetchAll(PDO::FETCH_ASSOC);



include 'includes/sidebar.php';
include 'includes/topbar.php';

// Determine sidebar based on role
$sidebarRole = $user['role'];
?>


<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><?php echo htmlspecialchars($thread['title']); ?></h5>
            <span><i class="fas fa-book me-1"></i><?php echo htmlspecialchars($thread['course_title']); ?></span>
        </div>
        <a href="forum.php" class="btn btn-outline-primary">
            <i class="fas fa-arrow-left me-2"></i>Back to Forums
        </a>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Original Post -->
    <div class="content-card mb-4">
        <div class="card-body">
            <div class="d-flex gap-3">
                <div class="avatar" style="width:50px;height:50px;">
                    <?php echo strtoupper(substr($thread['first_name'],0,1).substr($thread['last_name'],0,1)); ?>
                </div>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <strong><?php echo $thread['first_name'] . ' ' . $thread['last_name']; ?></strong>
                            <span class="badge <?php echo $thread['author_role'] === 'instructor' ? 'bg-primary' : 'bg-secondary'; ?> ms-2">
                                <?php echo ucfirst($thread['author_role']); ?>
                            </span>
                        </div>
                        <small class="text-muted"><?php echo date('F d, Y \a\t h:i A', strtotime($thread['created_at'])); ?></small>
                    </div>
                    <p class="mb-0"><?php echo nl2br(htmlspecialchars($thread['content'])); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Replies -->
    <div class="content-card mb-4">
        <div class="card-header">
            <h5><i class="fas fa-comments me-2"></i>Replies (<?php echo count($replies); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (empty($replies)): ?>
                <p class="text-muted text-center py-3">No replies yet. Be the first to reply!</p>
            <?php else: ?>
                <?php foreach ($replies as $r): ?>
                <div class="d-flex gap-3 mb-4 pb-3 border-bottom">
                    <div class="avatar" style="width:40px;height:40px;font-size:14px;">
                        <?php echo strtoupper(substr($r['first_name'],0,1).substr($r['last_name'],0,1)); ?>
                    </div>
                    <div class="flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <strong><?php echo $r['first_name'] . ' ' . $r['last_name']; ?></strong>
                                <span class="badge <?php echo $r['role'] === 'instructor' ? 'bg-primary' : 'bg-secondary'; ?> ms-1" style="font-size:10px;">
                                    <?php echo ucfirst($r['role']); ?>
                                </span>
                            </div>
                            <small class="text-muted"><?php echo date('M d, Y h:i A', strtotime($r['created_at'])); ?></small>
                        </div>
                        <p class="mb-0"><?php echo nl2br(htmlspecialchars($r['content'])); ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Reply Form -->
    <div class="content-card">
        <div class="card-header">
            <h5><i class="fas fa-reply me-2"></i>Post a Reply</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="mb-3">
                    <textarea name="reply_content" class="form-control" rows="4" placeholder="Write your reply here..." required></textarea>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane me-2"></i>Post Reply
                </button>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'includes/footer.php'; ?>