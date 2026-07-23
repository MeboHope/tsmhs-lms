<?php
/**
 * Forum Page
 * TSMHS LMS - Community Discussion Forum
 */

require_once 'includes/session.php';
require_once 'database.php';

$page_title = "Discussion Forum";
$is_logged_in = isset($_SESSION['user_id']);
$user_id = $_SESSION['user_id'] ?? null;
$user_role = $_SESSION['role'] ?? null;

// Handle new topic submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_topic']) && $is_logged_in) {
    $title = trim($_POST['title']);
    $content = trim($_POST['content']);
    $category = $_POST['category'];
    
    if (!empty($title) && !empty($content)) {
        $stmt = $conn->prepare("INSERT INTO forum_topics (user_id, title, content, category, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("isss", $user_id, $title, $content, $category);
        $stmt->execute();
        $stmt->close();
        
        $_SESSION['success_message'] = "Topic created successfully!";
        header("Location: forum.php");
        exit;
    }
}

// Handle reply submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['post_reply']) && $is_logged_in) {
    $topic_id = (int)$_POST['topic_id'];
    $content = trim($_POST['reply_content']);
    
    if (!empty($content)) {
        $stmt = $conn->prepare("INSERT INTO forum_replies (topic_id, user_id, content, created_at) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("iis", $topic_id, $user_id, $content);
        $stmt->execute();
        $stmt->close();
        
        // Update topic reply count
        $conn->query("UPDATE forum_topics SET reply_count = reply_count + 1, last_activity = NOW() WHERE topic_id = $topic_id");
        
        header("Location: forum.php?topic=$topic_id");
        exit;
    }
}

// Get filter/category
$category_filter = isset($_GET['category']) ? $_GET['category'] : 'all';
$view_topic = isset($_GET['topic']) ? (int)$_GET['topic'] : null;

// Fetch categories
$categories = [
    'general' => ['title' => 'General Discussion', 'icon' => 'fa-comments', 'color' => '#007bff'],
    'courses' => ['title' => 'Course Help', 'icon' => 'fa-book', 'color' => '#28a745'],
    'clinical' => ['title' => 'Clinical Cases', 'icon' => 'fa-stethoscope', 'color' => '#dc3545'],
    'resources' => ['title' => 'Resources & Materials', 'icon' => 'fa-folder-open', 'color' => '#ffc107'],
    'tech' => ['title' => 'Technical Support', 'icon' => 'fa-laptop', 'color' => '#6f42c1'],
    'careers' => ['title' => 'Career & Jobs', 'icon' => 'fa-briefcase', 'color' => '#17a2b8']
];

// Fetch single topic with replies
if ($view_topic) {
    // Update view count
    $conn->query("UPDATE forum_topics SET views = views + 1 WHERE topic_id = $view_topic");
    
    $stmt = $conn->prepare("SELECT t.*, CONCAT(u.first_name, ' ', u.last_name) as author_name, 
                           u.avatar as author_avatar, u.role as author_role
                           FROM forum_topics t
                           JOIN users u ON t.user_id = u.user_id
                           WHERE t.topic_id = ?");
    $stmt->bind_param("i", $view_topic);
    $stmt->execute();
    $topic = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    // Fetch replies
    $stmt = $conn->prepare("SELECT r.*, CONCAT(u.first_name, ' ', u.last_name) as author_name,
                           u.avatar as author_avatar, u.role as author_role
                           FROM forum_replies r
                           JOIN users u ON r.user_id = u.user_id
                           WHERE r.topic_id = ?
                           ORDER BY r.created_at ASC");
    $stmt->bind_param("i", $view_topic);
    $stmt->execute();
    $replies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Fetch topics list
$where_clause = "";
if ($category_filter !== 'all') {
    $where_clause = "WHERE t.category = '$category_filter'";
}

$topics_query = "SELECT t.*, CONCAT(u.first_name, ' ', u.last_name) as author_name,
                u.avatar as author_avatar
                FROM forum_topics t
                JOIN users u ON t.user_id = u.user_id
                $where_clause
                ORDER BY t.is_pinned DESC, t.last_activity DESC
                LIMIT 50";
$topics = $conn->query($topics_query)->fetch_all(MYSQLI_ASSOC);

// Get stats
$stats = $conn->query("SELECT 
    COUNT(*) as total_topics,
    (SELECT COUNT(*) FROM forum_replies) as total_replies,
    (SELECT COUNT(DISTINCT user_id) FROM forum_topics) as total_contributors
    FROM forum_topics")->fetch_assoc();

include 'includes/header.php';
?>

<style>
    .forum-page {
        padding: 40px 0 80px;
        background: #f8f9fa;
        min-height: calc(100vh - 200px);
    }

    .forum-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        padding: 40px;
        border-radius: 20px;
        color: white;
        margin-bottom: 30px;
    }

    .forum-header h1 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 10px;
    }

    .forum-stats {
        display: flex;
        gap: 40px;
        margin-top: 25px;
    }

    .stat {
        text-align: center;
    }

    .stat-number {
        font-size: 1.8rem;
        font-weight: 700;
    }

    .stat-label {
        font-size: 0.9rem;
        opacity: 0.8;
    }

    .forum-container {
        display: grid;
        grid-template-columns: 280px 1fr;
        gap: 30px;
    }

    .forum-sidebar {
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    .sidebar-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .sidebar-card h4 {
        font-weight: 600;
        margin-bottom: 20px;
        color: #333;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .new-topic-btn {
        width: 100%;
        padding: 15px;
        background: linear-gradient(135deg, #007bff, #0056b3);
        color: white;
        border: none;
        border-radius: 50px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        margin-bottom: 20px;
    }

    .new-topic-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0, 123, 255, 0.4);
    }

    .category-list {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .category-item {
        margin-bottom: 5px;
    }

    .category-item a {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 15px;
        color: #666;
        text-decoration: none;
        border-radius: 10px;
        transition: all 0.3s ease;
    }

    .category-item a:hover,
    .category-item a.active {
        background: #f8f9fa;
        color: #333;
    }

    .category-icon {
        width: 35px;
        height: 35px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 0.9rem;
    }

    .forum-main {
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    .topics-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: white;
        padding: 20px 25px;
        border-radius: 15px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .topics-header h2 {
        font-size: 1.3rem;
        font-weight: 600;
        margin: 0;
    }

    .topic-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
        border-left: 4px solid transparent;
    }

    .topic-card:hover {
        transform: translateX(5px);
        border-left-color: #007bff;
    }

    .topic-card.pinned {
        border-left-color: #ffc107;
        background: #fffef0;
    }

    .topic-header {
        display: flex;
        align-items: start;
        gap: 15px;
        margin-bottom: 15px;
    }

    .topic-avatar {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        object-fit: cover;
    }

    .topic-info {
        flex: 1;
    }

    .topic-title {
        font-size: 1.2rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 5px;
    }

    .topic-title a {
        color: inherit;
        text-decoration: none;
    }

    .topic-title a:hover {
        color: #007bff;
    }

    .topic-meta {
        display: flex;
        gap: 15px;
        color: #6c757d;
        font-size: 0.85rem;
    }

    .topic-excerpt {
        color: #666;
        line-height: 1.6;
        margin-bottom: 15px;
    }

    .topic-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .topic-stats {
        display: flex;
        gap: 20px;
    }

    .topic-stat {
        display: flex;
        align-items: center;
        gap: 5px;
        color: #6c757d;
        font-size: 0.9rem;
    }

    .topic-category {
        padding: 5px 15px;
        border-radius: 50px;
        font-size: 0.8rem;
        font-weight: 500;
        color: white;
    }

    /* Topic View */
    .topic-view {
        background: white;
        border-radius: 15px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .topic-main {
        padding: 30px;
        border-bottom: 1px solid #e9ecef;
    }

    .topic-content {
        color: #444;
        line-height: 1.8;
        font-size: 1rem;
    }

    .reply-card {
        padding: 25px 30px;
        border-bottom: 1px solid #f0f0f0;
        display: flex;
        gap: 20px;
    }

    .reply-card:last-child {
        border-bottom: none;
    }

    .reply-avatar {
        width: 45px;
        height: 45px;
        border-radius: 50%;
        object-fit: cover;
    }

    .reply-content {
        flex: 1;
    }

    .reply-author {
        font-weight: 600;
        color: #333;
        margin-bottom: 5px;
    }

    .reply-time {
        font-size: 0.85rem;
        color: #6c757d;
        margin-bottom: 10px;
    }

    .reply-text {
        color: #555;
        line-height: 1.7;
    }

    .reply-form {
        padding: 30px;
        background: #f8f9fa;
    }

    .reply-form h4 {
        margin-bottom: 20px;
        font-weight: 600;
    }

    .empty-state {
        text-align: center;
        padding: 60px 20px;
        background: white;
        border-radius: 15px;
    }

    .empty-state i {
        font-size: 4rem;
        color: #dee2e6;
        margin-bottom: 20px;
    }

    @media (max-width: 991px) {
        .forum-container {
            grid-template-columns: 1fr;
        }

        .forum-sidebar {
            order: -1;
        }

        .forum-stats {
            flex-wrap: wrap;
            gap: 20px;
        }
    }
</style>

<div class="forum-page">
    <div class="container">
        <!-- Header -->
        <div class="forum-header" data-aos="fade-down">
            <h1><i class="fas fa-comments me-2"></i>Discussion Forum</h1>
            <p>Connect with fellow students and instructors, share knowledge, and get help</p>
            <div class="forum-stats">
                <div class="stat">
                    <div class="stat-number"><?php echo $stats['total_topics'] ?? 0; ?></div>
                    <div class="stat-label">Topics</div>
                </div>
                <div class="stat">
                    <div class="stat-number"><?php echo $stats['total_replies'] ?? 0; ?></div>
                    <div class="stat-label">Replies</div>
                </div>
                <div class="stat">
                    <div class="stat-number"><?php echo $stats['total_contributors'] ?? 0; ?></div>
                    <div class="stat-label">Contributors</div>
                </div>
            </div>
        </div>

        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="forum-container">
            <!-- Sidebar -->
            <div class="forum-sidebar" data-aos="fade-right">
                <?php if ($is_logged_in): ?>
                <button class="new-topic-btn" data-bs-toggle="modal" data-bs-target="#newTopicModal">
                    <i class="fas fa-plus me-2"></i>New Topic
                </button>
                <?php else: ?>
                <a href="signin.php" class="new-topic-btn text-center text-decoration-none">
                    <i class="fas fa-sign-in-alt me-2"></i>Login to Post
                </a>
                <?php endif; ?>

                <div class="sidebar-card">
                    <h4><i class="fas fa-folder"></i> Categories</h4>
                    <ul class="category-list">
                        <li class="category-item">
                            <a href="?category=all" class="<?php echo $category_filter === 'all' ? 'active' : ''; ?>">
                                <div class="category-icon" style="background: #6c757d;">
                                    <i class="fas fa-globe"></i>
                                </div>
                                <span>All Topics</span>
                            </a>
                        </li>
                        <?php foreach ($categories as $key => $cat): ?>
                        <li class="category-item">
                            <a href="?category=<?php echo $key; ?>" class="<?php echo $category_filter === $key ? 'active' : ''; ?>">
                                <div class="category-icon" style="background: <?php echo $cat['color']; ?>;">
                                    <i class="fas <?php echo $cat['icon']; ?>"></i>
                                </div>
                                <span><?php echo $cat['title']; ?></span>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="forum-main" data-aos="fade-up">
                <?php if ($view_topic && $topic): ?>
                    <!-- Single Topic View -->
                    <a href="forum.php" class="btn btn-light mb-3">
                        <i class="fas fa-arrow-left me-2"></i>Back to Topics
                    </a>

                    <div class="topic-view">
                        <div class="topic-main">
                            <div class="topic-header">
                                <img src="<?php echo htmlspecialchars($topic['author_avatar'] ?: '/assets/images/default-avatar.png'); ?>" 
                                     alt="Avatar" class="topic-avatar">
                                <div class="topic-info">
                                    <h2 class="topic-title"><?php echo htmlspecialchars($topic['title']); ?></h2>
                                    <div class="topic-meta">
                                        <span><i class="fas fa-user me-1"></i><?php echo htmlspecialchars($topic['author_name']); ?></span>
                                        <span><i class="fas fa-clock me-1"></i><?php echo date('M j, Y g:i A', strtotime($topic['created_at'])); ?></span>
                                        <span><i class="fas fa-eye me-1"></i><?php echo $topic['views']; ?> views</span>
                                    </div>
                                </div>
                            </div>
                            <div class="topic-content">
                                <?php echo nl2br(htmlspecialchars($topic['content'])); ?>
                            </div>
                        </div>

                        <!-- Replies -->
                        <div class="replies-section">
                            <div class="p-4 border-bottom">
                                <h5 class="mb-0"><i class="fas fa-comments me-2"></i><?php echo count($replies); ?> Replies</h5>
                            </div>

                            <?php foreach ($replies as $reply): ?>
                            <div class="reply-card">
                                <img src="<?php echo htmlspecialchars($reply['author_avatar'] ?: '/assets/images/default-avatar.png'); ?>" 
                                     alt="Avatar" class="reply-avatar">
                                <div class="reply-content">
                                    <div class="reply-author"><?php echo htmlspecialchars($reply['author_name']); ?></div>
                                    <div class="reply-time"><?php echo date('M j, Y g:i A', strtotime($reply['created_at'])); ?></div>
                                    <div class="reply-text"><?php echo nl2br(htmlspecialchars($reply['content'])); ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Reply Form -->
                        <?php if ($is_logged_in): ?>
                        <div class="reply-form">
                            <h4><i class="fas fa-reply me-2"></i>Post a Reply</h4>
                            <form method="POST">
                                <input type="hidden" name="topic_id" value="<?php echo $view_topic; ?>">
                                <div class="mb-3">
                                    <textarea name="reply_content" class="form-control" rows="4" required 
                                              placeholder="Write your reply..."></textarea>
                                </div>
                                <button type="submit" name="post_reply" class="btn btn-primary">
                                    <i class="fas fa-paper-plane me-2"></i>Post Reply
                                </button>
                            </form>
                        </div>
                        <?php else: ?>
                        <div class="reply-form text-center">
                            <p class="mb-3">Please <a href="signin.php">login</a> to reply to this topic.</p>
                        </div>
                        <?php endif; ?>
                    </div>

                <?php else: ?>
                    <!-- Topics List -->
                    <div class="topics-header">
                        <h2>
                            <?php 
                            if ($category_filter !== 'all' && isset($categories[$category_filter])) {
                                echo $categories[$category_filter]['title'];
                            } else {
                                echo 'All Topics';
                            }
                            ?>
                        </h2>
                        <span class="text-muted"><?php echo count($topics); ?> topics</span>
                    </div>

                    <?php if (empty($topics)): ?>
                        <div class="empty-state">
                            <i class="fas fa-comments"></i>
                            <h3>No Topics Yet</h3>
                            <p>Be the first to start a discussion!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($topics as $t): ?>
                        <div class="topic-card <?php echo $t['is_pinned'] ? 'pinned' : ''; ?>">
                            <div class="topic-header">
                                <img src="<?php echo htmlspecialchars($t['author_avatar'] ?: '/assets/images/default-avatar.png'); ?>" 
                                     alt="Avatar" class="topic-avatar">
                                <div class="topic-info">
                                    <h3 class="topic-title">
                                        <?php if ($t['is_pinned']): ?>
                                            <i class="fas fa-thumbtack text-warning me-2"></i>
                                        <?php endif; ?>
                                        <a href="?topic=<?php echo $t['topic_id']; ?>"><?php echo htmlspecialchars($t['title']); ?></a>
                                    </h3>
                                    <div class="topic-meta">
                                        <span><i class="fas fa-user me-1"></i><?php echo htmlspecialchars($t['author_name']); ?></span>
                                        <span><i class="fas fa-clock me-1"></i><?php echo date('M j, Y', strtotime($t['created_at'])); ?></span>
                                    </div>
                                </div>
                            </div>
                            <p class="topic-excerpt"><?php echo htmlspecialchars(substr($t['content'], 0, 150)) . '...'; ?></p>
                            <div class="topic-footer">
                                <div class="topic-stats">
                                    <span class="topic-stat"><i class="fas fa-comments"></i> <?php echo $t['reply_count']; ?></span>
                                    <span class="topic-stat"><i class="fas fa-eye"></i> <?php echo $t['views']; ?></span>
                                </div>
                                <span class="topic-category" style="background: <?php echo $categories[$t['category']]['color'] ?? '#6c757d'; ?>">
                                    <?php echo $categories[$t['category']]['title'] ?? 'General'; ?>
                                </span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- New Topic Modal -->
<div class="modal fade" id="newTopicModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Create New Topic</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Category</label>
                        <select name="category" class="form-select" required>
                            <?php foreach ($categories as $key => $cat): ?>
                            <option value="<?php echo $key; ?>"><?php echo $cat['title']; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input type="text" name="title" class="form-control" required placeholder="Enter topic title...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Content</label>
                        <textarea name="content" class="form-control" rows="8" required placeholder="Write your topic content..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="create_topic" class="btn btn-primary">
                        <i class="fas fa-paper-plane me-2"></i>Create Topic
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>