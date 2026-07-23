<?php
// ══════════════════════════════════════════════════════════════
//  instructor/forum.php  –  Discussion Forums & Moderation Hub
//  - Displays general and course-specific forum threads
//  - Instructor-only moderation suite: Pin, Lock, and Delete threads
//  - Fully secured against cross-instructor modifications (IDOR)
// ══════════════════════════════════════════════════════════════

$pageTitle = "Discussion Forums - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested /instructor/ folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested /instructor/ folder
function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: ../unauthorized.php");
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

if (!function_exists('cleanStr')) {
    function cleanStr($v): string { return trim((string)$v); }
}

if (!function_exists('timeAgo')) {
    function timeAgo($datetime): string {
        if (empty($datetime)) return 'N/A';
        $timestamp = strtotime($datetime);
        if ($timestamp === false || $timestamp <= 0) return 'N/A';
        
        $time = time() - $timestamp;
        if ($time < 0) return 'just now';
        if ($time < 60) return 'just now';
        if ($time < 3600) return floor($time / 60) . 'm ago';
        if ($time < 86400) return floor($time / 3600) . 'h ago';
        return floor($time / 86400) . 'd ago';
    }
}

// Enforce Access Control
requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$instructorId = (int)$user['id'];

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Retrieve dynamic filters
$selectedCategoryId = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS MODERATION COMMANDS (PIN, LOCK, DELETE)
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');
        $threadId = isset($_POST['thread_id']) ? (int)$_POST['thread_id'] : 0;

        // Security Validation Check: Ensure this thread belongs to a category / course the instructor has access to (Anti-IDOR)
        $check = $db->prepare("
            SELECT ft.id, ft.title, ft.is_pinned, ft.is_locked, ft.course_id 
            FROM forum_threads ft
            LEFT JOIN courses c ON c.id = ft.course_id
            WHERE ft.id = ? AND (ft.course_id IS NULL OR c.instructor_id = ?)
            LIMIT 1
        ");
        $check->execute([$threadId, $instructorId]);
        $thread = $check->fetch(PDO::FETCH_ASSOC);

        if (!$thread) {
            throw new Exception("Access Denied: Thread not found or unauthorized access parameters.");
        }

        // Action A: TOGGLE PIN TO TOP
        if ($action === 'toggle_pin') {
            $newPin = ((int)$thread['is_pinned'] === 1) ? 0 : 1;
            $update = $db->prepare("UPDATE forum_threads SET is_pinned = ? WHERE id = ? LIMIT 1");
            $update->execute([$newPin, $threadId]);

            $_SESSION['flash_msg'] = "Thread pin state modified successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: forum.php" . ($selectedCategoryId ? "?category_id=$selectedCategoryId" : ""));
            exit();
        }

        // Action B: TOGGLE LOCK DISCUSSION
        elseif ($action === 'toggle_lock') {
            $newLock = ((int)$thread['is_locked'] === 1) ? 0 : 1;
            $update = $db->prepare("UPDATE forum_threads SET is_locked = ? WHERE id = ? LIMIT 1");
            $update->execute([$newLock, $threadId]);

            $_SESSION['flash_msg'] = "Thread locking state modified successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: forum.php" . ($selectedCategoryId ? "?category_id=$selectedCategoryId" : ""));
            exit();
        }

        // Action C: CASCADE DELETE THREAD
        elseif ($action === 'delete_thread') {
            // Delete record (Associated replies will cascade delete automatically)
            $delete = $db->prepare("DELETE FROM forum_threads WHERE id = ? LIMIT 1");
            $delete->execute([$threadId]);

            $_SESSION['flash_msg'] = "Thread '" . $thread['title'] . "' has been deleted.";
            $_SESSION['flash_type'] = "success";
            header("Location: forum.php" . ($selectedCategoryId ? "?category_id=$selectedCategoryId" : ""));
            exit();
        }

        // Action D: INLINE WRITE THREAD
        elseif ($action === 'create_thread') {
            $catId = isset($_POST['category_id']) ? (int)$_POST['category_id'] : 0;
            $title = cleanStr($_POST['title'] ?? '');
            $content = cleanStr($_POST['content'] ?? '');

            if ($catId <= 0 || $title === '' || $content === '') {
                throw new Exception("All fields are required to start a thread.");
            }

            // Verify that this category belongs to an assigned course or is system-wide
            $checkCat = $db->prepare("
                SELECT fc.course_id 
                FROM forum_categories fc
                LEFT JOIN courses c ON c.id = fc.course_id
                WHERE fc.id = ? AND (fc.course_id IS NULL OR c.instructor_id = ?)
                LIMIT 1
            ");
            $checkCat->execute([$catId, $instructorId]);
            $category = $checkCat->fetch(PDO::FETCH_ASSOC);

            if (!$category) {
                throw new Exception("Unauthorized category selected.");
            }

            $ins = $db->prepare("
                INSERT INTO forum_threads (course_id, category_id, user_id, title, content, is_pinned, is_locked, created_at)
                VALUES (?, ?, ?, ?, ?, 0, 0, CURRENT_TIMESTAMP)
            ");
            $ins->execute([$category['course_id'], $catId, $instructorId, $title, $content]);

            $_SESSION['flash_msg'] = "Discussion thread '$title' created successfully!";
            $_SESSION['flash_type'] = "success";
            header("Location: forum.php?category_id=" . $catId);
            exit();
        }
    } catch (Exception $e) {
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// Fetch dynamic Session Flash Messages
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: RETRIEVE COMPATIBLE CATEGORIES & THREADS
// ══════════════════════════════════════════════════════════════

// 1. Fetch Categories accessible to this instructor (System-wide OR assigned courses)
$sql = "
    SELECT fc.id, fc.name, fc.description, fc.course_id, c.code AS unit_code
    FROM forum_categories fc
    LEFT JOIN courses c ON c.id = fc.course_id
    WHERE fc.course_id IS NULL OR c.instructor_id = ?
    ORDER BY fc.sort_order ASC, fc.name ASC
";
$stmt = $db->prepare($sql);
$stmt->execute([$instructorId]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Validate selected category
$activeCategory = null;
if ($selectedCategoryId > 0) {
    foreach ($categories as $cat) {
        if ((int)$cat['id'] === $selectedCategoryId) {
            $activeCategory = $cat;
            break;
        }
    }
    if (!$activeCategory) $selectedCategoryId = 0; // Reset if unauthorized
}

// 2. Fetch Active Threads (Filtered by category if selected)
$threadSql = "
    SELECT 
      ft.id AS thread_id,
      ft.title AS thread_title,
      ft.content AS thread_content,
      ft.is_pinned,
      ft.is_locked,
      ft.is_answered,
      ft.views,
      ft.reply_count,
      ft.last_reply_at,
      ft.created_at,
      fc.name AS category_name,
      u.first_name, u.last_name, u.role AS creator_role,
      (SELECT CONCAT(r_u.first_name, ' ', r_u.last_name) FROM users r_u WHERE r_u.id = ft.last_reply_by) AS last_reply_name
    FROM forum_threads ft
    JOIN forum_categories fc ON fc.id = ft.category_id
    JOIN users u ON u.id = ft.user_id
    LEFT JOIN courses c ON c.id = ft.course_id
    WHERE (ft.course_id IS NULL OR c.instructor_id = ?)
      AND (? = 0 OR ft.category_id = ?)
    ORDER BY ft.is_pinned DESC, ft.created_at DESC
";
$stmt = $db->prepare($threadSql);
$stmt->execute([$instructorId, $selectedCategoryId, $selectedCategoryId]);
$threads = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- FORUMS HEADER BOARD -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #1a202c;">Discussion Forums</h4>
            <p class="text-muted small mb-0">Address student questions, announce exam guidelines, and moderate unit discussion boards</p>
        </div>
        <button class="btn btn-primary d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#createThreadModal">
            <i class="fas fa-comments"></i> Start Discussion
        </button>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- LEFT COLUMN: DISCUSSION CATEGORIES (BOARDS) -->
        <div class="col-lg-4">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-folder-open me-2"></i>Discussion Boards</h5>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <a href="forum.php" class="list-group-item list-group-item-action py-3 d-flex justify-content-between align-items-center <?php echo $selectedCategoryId === 0 ? 'active fw-bold' : ''; ?>">
                            <span><i class="fas fa-globe me-2"></i> All Topics</span>
                            <span class="badge bg-light text-dark border"><?php echo count($threads); ?> Threads</span>
                        </a>
                        <?php foreach ($categories as $cat): ?>
                            <a href="forum.php?category_id=<?php echo $cat['id']; ?>" class="list-group-item list-group-item-action py-3 d-flex justify-content-between align-items-center <?php echo $selectedCategoryId === (int)$cat['id'] ? 'active fw-bold' : ''; ?>">
                                <div style="min-width:0; flex-grow:1;" class="pe-2">
                                    <span class="d-block text-truncate" style="font-size:0.88rem;">
                                        <?php if ($cat['course_id']): ?>
                                            <span class="badge bg-secondary-light text-secondary font-monospace me-1" style="font-size:0.65rem;"><?php echo htmlspecialchars($cat['unit_code']); ?></span>
                                        <?php endif; ?>
                                        <?php echo htmlspecialchars($cat['name']); ?>
                                    </span>
                                    <small class="text-muted d-block text-truncate" style="font-size:0.75rem;"><?php echo htmlspecialchars($cat['description'] ?? ''); ?></small>
                                </div>
                                <i class="fas fa-chevron-right text-muted small flex-shrink-0"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: CHRONOLOGICAL THREADS LIST -->
        <div class="col-lg-8">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5>
                        <i class="fas fa-comments me-2"></i>
                        <?php echo $activeCategory ? htmlspecialchars($activeCategory['name']) . ' Feed' : 'All Combined Discussions'; ?>
                    </h5>
                </div>
                <div class="card-body" style="max-height: 540px; overflow-y: auto;">
                    <?php if (empty($threads)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="far fa-comments fa-3x mb-2" style="color: #cbd5e1;"></i>
                            <h6>No Discussions Started Yet</h6>
                            <p class="small">Click "Start Discussion" to post the first topic inside this board.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($threads as $t): ?>
                            <div class="p-3 mb-3 border rounded bg-white position-relative" style="box-shadow: 0 1px 6px rgba(0,0,0,0.02); <?php echo $t['is_pinned'] ? 'border-left: 4px solid #f5b041 !important;' : ''; ?>">
                                
                                <!-- Floating Moderation Controls (Anti-IDOR Secured) -->
                                <div style="position: absolute; top: 12px; right: 12px;" class="d-flex gap-2">
                                    <!-- Pin Toggle -->
                                    <form method="POST" action="" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="action" value="toggle_pin">
                                        <input type="hidden" name="thread_id" value="<?php echo $t['thread_id']; ?>">
                                        <button type="submit" class="btn btn-xs <?php echo $t['is_pinned'] ? 'btn-warning' : 'btn-outline-warning'; ?>" title="<?php echo $t['is_pinned'] ? 'Unpin Thread' : 'Pin to Top'; ?>">
                                            <i class="fas fa-thumbtack"></i>
                                        </button>
                                    </form>

                                    <!-- Lock Toggle -->
                                    <form method="POST" action="" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="action" value="toggle_lock">
                                        <input type="hidden" name="thread_id" value="<?php echo $t['thread_id']; ?>">
                                        <button type="submit" class="btn btn-xs <?php echo $t['is_locked'] ? 'btn-danger' : 'btn-outline-danger'; ?>" title="<?php echo $t['is_locked'] ? 'Unlock Discussion' : 'Lock Discussion'; ?>">
                                            <i class="fas <?php echo $t['is_locked'] ? 'fa-lock' : 'fa-lock-open'; ?>"></i>
                                        </button>
                                    </form>

                                    <!-- Cascade Delete -->
                                    <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this thread? All student replies will be permanently purged.');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="action" value="delete_thread">
                                        <input type="hidden" name="thread_id" value="<?php echo $t['thread_id']; ?>">
                                        <button type="submit" class="btn btn-xs btn-outline-danger" title="Delete Thread">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>

                                <div class="pe-5">
                                    <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                        <span class="badge bg-light text-secondary border" style="font-size:0.65rem;"><?php echo htmlspecialchars($t['category_name']); ?></span>
                                        <?php if ($t['is_pinned']): ?>
                                            <span class="badge bg-warning text-dark" style="font-size:0.65rem;"><i class="fas fa-thumbtack me-1"></i>Pinned</span>
                                        <?php endif; ?>
                                        <?php if ($t['is_locked']): ?>
                                            <span class="badge bg-danger" style="font-size:0.65rem;"><i class="fas fa-lock me-1"></i>Locked</span>
                                        <?php endif; ?>
                                        <?php if ($t['is_answered']): ?>
                                            <span class="badge bg-success" style="font-size:0.65rem;"><i class="fas fa-check-circle me-1"></i>Resolved</span>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Title link opens discussion subpage (passes dynamic subdirectory prefix) -->
                                    <h6 class="mt-2 mb-1" style="font-weight: 700; color:#1a73e8;">
                                        <a href="../forum_detail.php?id=<?php echo $t['thread_id']; ?>" class="text-decoration-none">
                                            <?php echo htmlspecialchars($t['thread_title']); ?>
                                        </a>
                                    </h6>
                                    
                                    <p class="text-muted mb-3" style="font-size: 0.8rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis;">
                                        <?php echo htmlspecialchars($t['thread_content']); ?>
                                    </p>

                                    <!-- Footer detail metrics -->
                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 text-muted" style="font-size:0.75rem;">
                                        <div>
                                            Posted by: <strong><?php echo htmlspecialchars($t['first_name'] . ' ' . $t['last_name']); ?></strong> 
                                            <span class="text-uppercase" style="font-size:0.62rem; font-weight:700;">(<?php echo htmlspecialchars($t['creator_role']); ?>)</span> &bull; 
                                            <?php echo timeAgo($t['created_at']); ?>
                                        </div>
                                        <div class="d-flex gap-3">
                                            <span><i class="far fa-eye me-1"></i> <?php echo (int)$t['views']; ?> views</span>
                                            <span><i class="far fa-comment me-1"></i> <?php echo (int)$t['reply_count']; ?> replies</span>
                                        </div>
                                    </div>

                                    <?php if ($t['last_reply_name']): ?>
                                        <div class="mt-2 p-2 bg-light rounded text-muted" style="font-size: 0.72rem; border:1px solid #edf2f7;">
                                            <i class="fas fa-reply me-1 text-primary"></i> Last reply by: <strong><?php echo htmlspecialchars($t['last_reply_name']); ?></strong> &bull; <?php echo timeAgo($t['last_reply_at']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CREATE DISCUSSION THREAD MODAL
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="createThreadModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Start Discussion Thread</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="createThreadForm" method="POST" action="forum.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="create_thread">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label font-weight-bold">Select Target Board *</label>
                            <select class="form-select" name="category_id" required>
                                <option value="">-- Choose Board Category --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>">
                                        <?php if ($cat['course_id']): ?>[<?php echo htmlspecialchars($cat['unit_code']); ?>] <?php endif; ?>
                                        <?php echo htmlspecialchars($cat['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label font-weight-bold">Discussion Title *</label>
                            <input class="form-control" name="title" required placeholder="e.g. Question regarding clinical lab 3 sterile prep steps..." maxlength="255">
                        </div>
                        <div class="col-12">
                            <label class="form-label font-weight-bold">Content Details *</label>
                            <textarea class="form-control" name="content" rows="5" required placeholder="Type the structural discussion details or student question here..."></textarea>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="createThreadForm" class="btn btn-primary">Publish Discussion</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>