<?php
// ══════════════════════════════════════════════════════════════
//  edit_quiz.php  –  TSMHS LMS (MOBILE FIXED)
// ══════════════════════════════════════════════════════════════

$pageTitle = "Edit Quiz - TSMHS LMS";
require_once '../database.php';
session_start();

// ── Auth & Helpers ─────────────────────────────────────────────
function isLoggedIn() { return isset($_SESSION['user_id']); }
function requireLogin() { if (!isLoggedIn()) { header("Location: signin.php"); exit(); } }
function requireRole($roles) { requireLogin(); if (!in_array($_SESSION['role'], (array)$roles)) { header("Location: unauthorized.php"); exit(); } }
function getCurrentUser() { return ['id' => $_SESSION['user_id'] ?? null, 'role' => $_SESSION['role'] ?? null]; }

requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$instructorId = $user['id'];

// ── VALIDATE QUIZ ID & OWNERSHIP ───────────────────────────────
$quiz_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $db->prepare("
    SELECT q.*, c.title as course_title 
    FROM quizzes q 
    JOIN courses c ON q.course_id = c.id 
    WHERE q.id = ? AND c.instructor_id = ?
");
$stmt->execute([$quiz_id, $instructorId]);
$quiz = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    $_SESSION['error'] = "Quiz not found or access denied.";
    header("Location: quizzes.php");
    exit();
}

// ── FETCH QUIZ STATS ───────────────────────────────────────────
$statsStmt = $db->prepare("SELECT COUNT(id) as total_q, COALESCE(SUM(marks),0) as allocated FROM questions WHERE quiz_id = ?");
$statsStmt->execute([$quiz_id]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

$total_questions = (int)$stats['total_q'];
$marks_allocated = (int)$stats['allocated'];
$marks_remaining = (int)$quiz['total_marks'] - $marks_allocated;
$progress = $quiz['total_marks'] > 0 ? min(100, round(($marks_allocated / $quiz['total_marks']) * 100)) : 0;

// ── HANDLE UPDATE POST ─────────────────────────────────────────
$success = ''; $errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $total_marks = (int)($_POST['total_marks'] ?? 0);
    $duration = (int)($_POST['duration'] ?? 0);
    $is_published = isset($_POST['is_published']) ? 1 : 0;

    if (!$title) $errors[] = "Quiz title is required.";
    if ($total_marks < 1) $errors[] = "Total marks must be at least 1.";
    if ($duration < 1) $errors[] = "Duration must be at least 1 minute.";
    if ($total_marks < $marks_allocated) $errors[] = "Cannot set Total Marks ($total_marks) below already allocated marks ($marks_allocated).";

    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE quizzes SET title = ?, description = ?, total_marks = ?, duration = ?, is_published = ? WHERE id = ?");
        $stmt->execute([$title, $description, $total_marks, $duration, $is_published, $quiz_id]);
        $success = "Quiz updated successfully!";
        $quiz['title'] = $title; $quiz['description'] = $description; $quiz['total_marks'] = $total_marks; $quiz['duration'] = $duration; $quiz['is_published'] = $is_published;
        $marks_remaining = $total_marks - $marks_allocated;
        $progress = $total_marks > 0 ? min(100, round(($marks_allocated / $total_marks) * 100)) : 0;
    }
}

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   SCOPED STYLES (MOBILE RESPONSIVE)
══════════════════════════════════════════════════════════════ -->
<style>
/* SCOPE WRAPPER */
.edit-quiz-page { font-family: 'Inter', 'Segoe UI', sans-serif; background: #f4f6fb; min-height: 100vh; }

/* SIDEBAR */
.edit-quiz-page .sidebar { position: fixed; top: 0; left: 0; bottom: 0; width: 260px; background: #fff; border-right: 1px solid #eef0f7; z-index: 1050; display: flex; flex-direction: column; transition: transform 0.3s ease; }
.edit-quiz-page .sidebar .logo { padding: 20px; border-bottom: 1px solid #eef0f7; display: flex; align-items: center; gap: 10px; }
.edit-quiz-page .sidebar .logo h4 { margin: 0; color: #1a73e8; font-weight: 800; }
.edit-quiz-page .sidebar .logo span { font-size: .75rem; color: #888; }
.edit-quiz-page .sidebar-nav { flex: 1; padding: 15px 10px; overflow-y: auto; }
.edit-quiz-page .nav-link { color: #555; padding: 12px 15px; border-radius: 10px; margin-bottom: 5px; display: flex; align-items: center; gap: 12px; font-weight: 500; text-decoration: none; white-space: nowrap; }
.edit-quiz-page .nav-link i { width: 20px; text-align: center; }
.edit-quiz-page .nav-link:hover, .edit-quiz-page .nav-link.active { background: #f0f5ff; color: #1a73e8; }
.edit-quiz-page .nav-link.active { background: #1a73e8; color: #fff; }
.edit-quiz-page .nav-link.active i { color: #fff; }

/* MOBILE SIDEBAR TOGGLE */
.edit-quiz-page .sidebar.show { transform: translateX(0); }
.edit-quiz-page .sidebar-overlay { display: none; position: fixed; top:0; left:0; right:0; bottom:0; background: rgba(0,0,0,0.5); z-index: 1040; }
.edit-quiz-page .sidebar-overlay.show { display: block; }

/* MAIN CONTENT */
.edit-quiz-page .main-content { margin-left: 260px; min-height: 100vh; transition: margin-left 0.3s ease; padding-bottom: 100px; } /* Space for sticky buttons */
@media (max-width: 991px) { 
    .edit-quiz-page .main-content { margin-left: 0; padding-bottom: 140px; } /* More space for stacked buttons */
    .edit-quiz-page .sidebar { transform: translateX(-100%); }
}

/* TOPBAR */
.edit-quiz-page .topbar { background: #fff; border-bottom: 1px solid #eef0f7; padding: 15px 20px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 1020; overflow: visible; }
.edit-quiz-page .topbar-left { display: flex; align-items: center; gap: 15px; }
.edit-quiz-page .sidebar-toggle { background: none; border: none; font-size: 1.2rem; color: #555; cursor: pointer; display: none; padding: 5px; }
@media (max-width: 991px) { .edit-quiz-page .sidebar-toggle { display: block; } }
.edit-quiz-page .welcome-text h5 { margin: 0; font-weight: 700; color: #222; font-size: 1.1rem; }
.edit-quiz-page .welcome-text small { color: #666; font-size: .75rem; }
/* ... (Keep previous CSS) ... */

/* TOPBAR - ALLOW WRAPPING */
.edit-quiz-page .topbar { 
    background: #fff; 
    border-bottom: 1px solid #eef0f7; 
    padding: 15px 20px; 
    display: flex; 
    justify-content: space-between; 
    align-items: center; 
    position: sticky; 
    top: 0; 
    z-index: 1020; 
    overflow: visible; 
    flex-wrap: wrap; /* ALLOW WRAPPING */
    gap: 10px; /* Gap when wrapped */
}
.edit-quiz-page .topbar-left { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
.edit-quiz-page .topbar-right { display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }

/* ACTION BUTTONS (DESKTOP) */
.edit-quiz-page .action-bar { 
    display: flex; 
    gap: 10px; 
    justify-content: flex-end; 
    flex-wrap: wrap; /* ALLOW WRAPPING */
    margin-top: 20px; 
    padding-top: 15px; 
    border-top: 1px solid #f0f0f0; 
}

/* MOBILE STICKY ACTION BAR */
@media (max-width: 900px) {
    .edit-quiz-page .action-bar.sticky-bottom {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: #fff;
        border-top: 1px solid #eef0f7;
        padding: 10px 15px; /* Smaller padding */
        box-shadow: 0 -5px 20px rgba(0,0,0,.05);
        z-index: 1000;
        display: flex;
        flex-direction: column; /* STACK VERTICALLY ON MOBILE */
        gap: 10px;
    }
    .edit-quiz-page .action-bar.sticky-bottom .btn {
        width: 100%; /* FULL WIDTH */
        text-align: center;
        padding: 14px;
        font-size: 0.95rem;
    }
}

/* BUTTON SIZING */
.edit-quiz-page .btn-primary-custom, 
.edit-quiz-page .btn-outline-custom { 
    white-space: nowrap; 
    padding: 10px 16px; /* Smaller padding */
    font-size: .85rem;
}
@media (max-width: 500px) {
    .edit-quiz-page .btn-primary-custom, 
    .edit-quiz-page .btn-outline-custom { 
        padding: 8px 12px; 
        font-size: .8rem;
    }
}

/* CARDS */
.edit-quiz-page .content-card { background: #fff; border-radius: 16px; box-shadow: 0 2px 16px rgba(0,0,0,.04); border: 1px solid #eef0f7; margin-bottom: 24px; }
.edit-quiz-page .card-header { background: #fafbff; border-bottom: 1px solid #eef0f7; padding: 15px 20px; font-weight: 600; color: #333; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
.edit-quiz-page .card-body { padding: 20px; }

/* STAT BOXES */
.edit-quiz-page .stat-box { background: #fff; border: 1px solid #eef0f7; border-radius: 12px; padding: 15px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,.03); }
.edit-quiz-page .stat-box .num { font-size: 1.25rem; font-weight: 700; display: block; color: #222; }
.edit-quiz-page .stat-box .lbl { font-size: .65rem; text-transform: uppercase; letter-spacing: .5px; color: #888; }
.edit-quiz-page .progress-wrap { background: #eef0f7; border-radius: 10px; height: 6px; margin-top: 8px; overflow: hidden; }
.edit-quiz-page .progress-bar { height: 100%; border-radius: 10px; transition: width .3s; background: linear-gradient(90deg, #34a853, #5cd671); }
.edit-quiz-page .progress-bar.danger { background: linear-gradient(90deg, #ea4335, #ff6b6b); }

/* FORM */
.edit-quiz-page .form-label { font-weight: 600; color: #333; margin-bottom: 6px; font-size: .85rem; }
.edit-quiz-page .form-control, .edit-quiz-page .form-select { border-radius: 10px !important; border: 1.5px solid #e0e4ef !important; padding: 10px 14px; transition: all .2s; }
.edit-quiz-page .form-control:focus { border-color: #1a73e8 !important; box-shadow: 0 0 0 3px rgba(26,115,232,.13) !important; }

/* SWITCH TOGGLE */
.edit-quiz-page .form-switch .form-check-input { width: 3rem; height: 1.5rem; background-color: #e0e4ef; border: none; }
.edit-quiz-page .form-switch .form-check-input:checked { background-color: #1a73e8; }
.edit-quiz-page .form-switch .form-check-label { cursor: pointer; font-weight: 500; color: #555; font-size: .9rem; }

/* ACTION BUTTONS (FIXED BOTTOM ON MOBILE) */
.edit-quiz-page .action-bar { 
    display: flex; 
    gap: 10px; 
    justify-content: flex-end; 
    flex-wrap: wrap; 
    margin-top: 20px; 
    padding-top: 15px; 
    border-top: 1px solid #f0f0f0; 
}

/* MOBILE STICKY ACTION BAR */
@media (max-width: 991px) {
    .edit-quiz-page .action-bar.sticky-bottom {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: #fff;
        border-top: 1px solid #eef0f7;
        padding: 15px 20px;
        box-shadow: 0 -5px 20px rgba(0,0,0,.05);
        z-index: 1000;
        justify-content: space-around;
    }
    .edit-quiz-page .action-bar.sticky-bottom .btn {
        flex: 1;
        text-align: center;
        padding: 12px;
        font-size: 0.9rem;
    }
}

.edit-quiz-page .btn-primary-custom { background: linear-gradient(135deg, #1a73e8, #0d47a1); color: #fff; border: none; border-radius: 10px; padding: 12px 24px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; }
.edit-quiz-page .btn-outline-custom { border: 2px solid #1a73e8; color: #1a73e8; border-radius: 10px; padding: 10px 20px; font-weight: 600; background: transparent; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
.edit-quiz-page .btn-outline-custom:hover { background: #1a73e8; color: #fff; }

/* ALERTS */
.edit-quiz-page .alert { border-radius: 12px; border: none; padding: 15px 20px; margin-bottom: 20px; }
.edit-quiz-page .alert-success { background: #e6f4ea; color: #1e6b3a; }
.edit-quiz-page .alert-danger { background: #fdecea; color: #b71c1c; }

/* CONTAINER PADDING */
.edit-quiz-page .container-fluid { padding: 20px; }
@media (max-width: 991px) { .edit-quiz-page .container-fluid { padding: 15px; } }
</style>

<div class="edit-quiz-page">

<!-- MOBILE OVERLAY -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>



<!-- MAIN CONTENT -->
<div class="main-content" id="mainContent">
    <!-- TOPBAR -->
    <header class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="fas fa-bars"></i></button>
            <div class="welcome-text">
                <h5>Edit Quiz</h5>
                <small><?php echo htmlspecialchars($quiz['course_title']); ?></small>
            </div>
        </div>
        <div class="topbar-right">
             <a href="manage_quiz.php?id=<?php echo $quiz_id; ?>" class="btn btn-sm btn-outline-primary" style="padding: 6px 12px; font-size: .8rem;"><i class="fas fa-list me-1"></i> Manage Questions</a>
        </div>
    </header>

    <div class="container-fluid">

        <!-- ALERTS -->
        <?php if($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
        <?php if($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo "<li>$e</li>"; ?></ul></div><?php endif; ?>

        <!-- STATS ROW -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3"><div class="stat-box"><span class="num"><?php echo $total_questions; ?></span><span class="lbl">Questions</span></div></div>
            <div class="col-6 col-md-3"><div class="stat-box"><span class="num"><?php echo $marks_allocated; ?> / <?php echo (int)$quiz['total_marks']; ?></span><span class="lbl">Marks Allocated</span></div></div>
            <div class="col-6 col-md-3"><div class="stat-box"><span class="num"><?php echo $marks_remaining; ?></span><span class="lbl">Marks Remaining</span><div class="progress-wrap"><div class="progress-bar <?php echo $marks_remaining < 0 ? 'danger' : ''; ?>" style="width:<?php echo $progress; ?>%"></div></div></div>
            <div class="col-6 col-md-3"><div class="stat-box"><span class="num"><?php echo (int)$quiz['duration']; ?> Mins</span><span class="lbl">Duration</span></div></div>
        </div>

        <!-- EDIT FORM -->
        <div class="content-card">
            <div class="card-header"><h5><i class="fas fa-edit me-2"></i>Quiz Details</h5></div>
            <div class="card-body">
                <form method="POST" id="quizForm">
                    <div class="row">
                        <div class="col-12">
                            <div class="mb-3">
                                <label class="form-label">Quiz Title *</label>
                                <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($quiz['title']); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars($quiz['description']); ?></textarea>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Total Marks *</label>
                                <input type="number" name="total_marks" class="form-control" min="1" value="<?php echo (int)$quiz['total_marks']; ?>" required>
                                <small class="text-muted">Current allocated: <?php echo $marks_allocated; ?> marks</small>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Duration (Minutes) *</label>
                                <input type="number" name="duration" class="form-control" min="1" value="<?php echo (int)$quiz['duration']; ?>" required>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_published" id="is_published" <?php echo $quiz['is_published'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="is_published">Published (Visible to Students)</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- DESKTOP ACTION BAR -->
                    <div class="action-bar d-none d-lg-flex">
                        <a href="quizzes.php" class="btn btn-outline-custom">Cancel</a>
                        <button type="submit" class="btn btn-primary-custom"><i class="fas fa-save me-2"></i>Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>

<!-- MOBILE STICKY ACTION BAR -->
<div class="action-bar sticky-bottom d-lg-none">
    <a href="quizzes.php" class="btn btn-outline-custom">Cancel</a>
    <button type="submit" form="quizForm" class="btn btn-primary-custom"><i class="fas fa-save me-2"></i>Save</button>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Sidebar Toggle
const toggle = document.getElementById('sidebarToggle');
const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('sidebarOverlay');

function openSidebar() { sidebar.classList.add('show'); overlay.classList.add('show'); }
function closeSidebar() { sidebar.classList.remove('show'); overlay.classList.remove('show'); }

toggle?.addEventListener('click', openSidebar);
overlay?.addEventListener('click', closeSidebar);

// Close sidebar on link click (mobile)
sidebar?.querySelectorAll('.nav-link').forEach(link => {
    link.addEventListener('click', () => { if(window.innerWidth < 992) closeSidebar(); });
});
</script>

<?php include 'includes/footer.php'; ?>