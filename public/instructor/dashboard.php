<?php
// ══════════════════════════════════════════════════════════════
//  instructor/dashboard.php  –  Instructor Dashboard (Units-Focused)
//  Fully optimized for academic units tracking, strict SQL 
//  configurations, and synchronized grading states.
// ══════════════════════════════════════════════════════════════

$pageTitle = "Dashboard - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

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

if (!function_exists('cleanStr')) {
    function cleanStr($v): string { return trim((string)$v); }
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

// --- CURRENT SEMESTER ---
$currentSemester = $db->query("
    SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1
")->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSemester ? (int)$currentSemester['id'] : null;

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: DYNAMIC NOTIFICATION MARKER
// ══════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_read') {
    header('Content-Type: application/json');
    
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (empty($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        echo json_encode(['success' => false, 'message' => 'CSRF verification failed.']);
        exit;
    }
    
    $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->execute([$instructorId]);
    echo json_encode(['success' => true]); 
    exit;
}

// ══════════════════════════════════════════════════════════════
//  FETCH STATISTICS (Units and Offerings Specific)
// ══════════════════════════════════════════════════════════════
$statsSql = "
    SELECT 
      (SELECT COUNT(*) FROM unit_offerings WHERE instructor_id = ? AND semester_id = ? AND is_active = 1) as total_units,
      
      (SELECT COUNT(DISTINCT e.student_id) FROM enrollments e 
       JOIN courses c ON e.course_id = c.id 
       JOIN unit_offerings uo ON uo.id = c.unit_offering_id
       WHERE uo.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1) as total_students,
       
      (SELECT COUNT(*) FROM lectures l 
       JOIN courses c ON l.course_id = c.id 
       JOIN unit_offerings uo ON uo.id = c.unit_offering_id
       WHERE uo.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1) as total_lectures,
       
      (SELECT COUNT(*) FROM quizzes q 
       JOIN courses c ON q.course_id = c.id 
       JOIN unit_offerings uo ON uo.id = c.unit_offering_id
       WHERE uo.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1) as total_quizzes,
       
      (SELECT COUNT(*) FROM quiz_submissions qs 
       JOIN quizzes q ON qs.quiz_id = q.id 
       JOIN courses c ON q.course_id = c.id 
       JOIN unit_offerings uo ON uo.id = c.unit_offering_id
       WHERE uo.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1 AND qs.status = 'submitted') as pending_quizzes,
       
      (SELECT COUNT(*) FROM case_submissions cs 
       JOIN case_studies cst ON cs.case_id = cst.id 
       JOIN courses c ON cst.course_id = c.id 
       JOIN unit_offerings uo ON uo.id = c.unit_offering_id
       WHERE uo.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1 AND cs.status = 'submitted') as pending_cases
";

$stmt = $db->prepare($statsSql);
$stmt->execute([
    $instructorId, $currentSemesterId,
    $instructorId, $currentSemesterId,
    $instructorId, $currentSemesterId,
    $instructorId, $currentSemesterId,
    $instructorId, $currentSemesterId,
    $instructorId, $currentSemesterId
]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// ══════════════════════════════════════════════════════════════
//  FETCH DYNAMIC INSTRUCTOR DATA
// ══════════════════════════════════════════════════════════════

// 1. Recent Assigned Units (Queries unit_offerings truth)
$stmt = $db->prepare("
    SELECT 
      uo.id AS offering_id, 
      u.code AS unit_code, 
      u.title AS unit_title, 
      p.code AS programme_code,
      (SELECT COUNT(e.id) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.unit_offering_id = uo.id) as student_count
    FROM unit_offerings uo
    JOIN units u ON u.id = uo.unit_id
    JOIN programmes p ON p.id = uo.programme_id
    WHERE uo.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1
    ORDER BY uo.created_at DESC 
    LIMIT 4
");
$stmt->execute([$instructorId, $currentSemesterId]);
$recentUnits = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Pending Quiz Reviews
$pendingReviews = [];
$stmt = $db->prepare("
    SELECT qs.id, qs.submitted_at, q.title as item_title, 'quiz' as type, u.first_name, u.last_name 
    FROM quiz_submissions qs 
    JOIN quizzes q ON qs.quiz_id = q.id 
    JOIN users u ON qs.student_id = u.id 
    JOIN courses c ON q.course_id = c.id 
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    WHERE uo.instructor_id = ? AND uo.semester_id = ? AND qs.status = 'submitted' 
    ORDER BY qs.submitted_at DESC 
    LIMIT 5
");
$stmt->execute([$instructorId, $currentSemesterId]); 
$pendingReviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 3. Pending Case Study Reviews
$stmt = $db->prepare("
    SELECT cs.id, cs.submitted_at, cst.title as item_title, 'case' as type, u.first_name, u.last_name 
    FROM case_submissions cs 
    JOIN case_studies cst ON cs.case_id = cst.id 
    JOIN users u ON cs.student_id = u.id 
    JOIN courses c ON cst.course_id = c.id 
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    WHERE uo.instructor_id = ? AND uo.semester_id = ? AND cs.status = 'submitted' 
    ORDER BY cs.submitted_at DESC 
    LIMIT 5
");
$stmt->execute([$instructorId, $currentSemesterId]); 
$caseReviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Merge & Sort Reviews Chronologically
$pendingReviews = array_merge($pendingReviews, $caseReviews);
usort($pendingReviews, fn($a, $b) => strtotime($b['submitted_at']) - strtotime($a['submitted_at']));
$pendingReviews = array_slice($pendingReviews, 0, 5);

// 4. Notifications Loader
$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->execute([$instructorId]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
$unreadCount = count(array_filter($notifications, fn($n) => !($n['is_read'] ?? 1)));

// 5. Chart Visualization Dataset compilation (Assigned Units student load)
$stmt = $db->prepare("
    SELECT 
      u.code AS label, 
      (SELECT COUNT(e.id) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.unit_offering_id = uo.id) as count
    FROM unit_offerings uo
    JOIN units u ON u.id = uo.unit_id
    WHERE uo.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1
    ORDER BY uo.created_at DESC 
    LIMIT 6
");
$stmt->execute([$instructorId, $currentSemesterId]);
$chartData = $stmt->fetchAll(PDO::FETCH_ASSOC);
$reversedData = array_reverse($chartData);

$chartLabels = json_encode(array_column($reversedData, 'label'));
$chartValues = json_encode(array_map('intval', array_column($reversedData, 'count')));

// Render Layout Inclusions
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   SCOPED CSS THEME
══════════════════════════════════════════════════════════════ -->
<style>
.instructor-dashboard { font-family: 'Inter', 'Segoe UI', sans-serif; background: #f4f6fb; min-height: 100vh; }
.instructor-dashboard .content-card { background: #fff; border-radius: 16px; box-shadow: 0 2px 16px rgba(0,0,0,.04); border: 1px solid #eef0f7; margin-bottom: 24px; }
.instructor-dashboard .card-header { background: #fafbff; border-bottom: 1px solid #eef0f7; padding: 18px 25px; font-weight: 600; color: #333; display: flex; justify-content: space-between; align-items: center; }
.instructor-dashboard .card-body { padding: 25px; }

/* STAT CARDS */
.instructor-dashboard .stat-card { background: #fff; border-radius: 16px; padding: 25px; box-shadow: 0 2px 16px rgba(0,0,0,.04); border: 1px solid #eef0f7; display: flex; align-items: center; gap: 20px; transition: transform .2s; }
.instructor-dashboard .stat-card:hover { transform: translateY(-4px); box-shadow: 0 10px 30px rgba(0,0,0,.08); }
.instructor-dashboard .stat-icon { width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; color: #fff; flex-shrink: 0; }
.instructor-dashboard .stat-icon.primary { background: linear-gradient(135deg, #1a73e8, #4d9cff); }
.instructor-dashboard .stat-icon.success { background: linear-gradient(135deg, #34a853, #5cd671); }
.instructor-dashboard .stat-icon.warning { background: linear-gradient(135deg, #f9ab00, #ffd43b); }
.instructor-dashboard .stat-icon.danger { background: linear-gradient(135deg, #ea4335, #ff6b6b); }
.instructor-dashboard .stat-info h3 { margin: 0; font-size: 1.75rem; font-weight: 700; color: #222; }
.instructor-dashboard .stat-info p { margin: 0; color: #888; font-size: .85rem; }

/* QUICK ACTIONS */
.instructor-dashboard .quick-actions { display: flex; flex-wrap: wrap; gap: 12px; }
.instructor-dashboard .btn-action { flex: 1; min-width: 140px; padding: 14px 20px; border-radius: 12px; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: 10px; transition: all .2s; border: none; text-decoration: none; color: #fff; }
.instructor-dashboard .btn-action:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0,0,0,.1); text-decoration: none; color: #fff; }

/* COURSE CARD */
.instructor-dashboard .course-card { background: #fafbff; border: 1px solid #eef0f7; border-radius: 12px; overflow: hidden; height: 100%; transition: all .2s; }
.instructor-dashboard .course-card:hover { border-color: #1a73e8; box-shadow: 0 8px 20px rgba(26,115,232,.1); }
.instructor-dashboard .course-thumb { height: 120px; background: linear-gradient(135deg, #e8f0fe, #fff); display: flex; align-items: center; justify-content: center; font-size: 3rem; color: #1a73e8; }
.instructor-dashboard .course-info { padding: 20px; }
.instructor-dashboard .course-info h6 { font-weight: 700; margin-bottom: 5px; color: #222; }
.instructor-dashboard .course-info .meta { font-size: .8rem; color: #888; margin-bottom: 15px; }

/* PENDING REVIEWS */
.instructor-dashboard .review-item { display: flex; align-items: center; gap: 15px; padding: 15px; background: #fafbff; border-radius: 10px; margin-bottom: 10px; border-left: 3px solid transparent; }
.instructor-dashboard .review-item:hover { background: #fff; border-left-color: #1a73e8; }
.instructor-dashboard .review-avatar { width: 40px; height: 40px; border-radius: 50%; background: #1a73e8; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; }
.instructor-dashboard .review-details { min-width: 0; flex-grow: 1; }
.instructor-dashboard .review-name { font-weight: 600; font-size: .9rem; color: #222; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.instructor-dashboard .review-meta { font-size: .75rem; color: #888; display: flex; align-items: center; gap: 6px; margin-top: 2px; }
.instructor-dashboard .review-type { padding: 2px 8px; border-radius: 20px; font-size: .65rem; font-weight: 700; text-transform: uppercase; }
.instructor-dashboard .review-type.quiz { background: #e8f0fe; color: #1a73e8; }
.instructor-dashboard .review-type.case { background: #fef7e0; color: #f9ab00; }
.instructor-dashboard .review-time { flex-shrink: 0; }

/* CHART & WRAPPING */
.instructor-dashboard .chart-wrap { height: 250px; position: relative; }
.instructor-dashboard .empty-state { text-align: center; padding: 40px 20px; color: #888; }
.instructor-dashboard .empty-state h6 { color: #555; font-weight: 600; margin-top: 10px; }
</style>

<!-- ══════════════════════════════════════════════════════════════
   DASHBOARD PRESENTATION LAYOUT
══════════════════════════════════════════════════════════════ -->
<div class="instructor-dashboard">
    <div class="content-area">

        <!-- METRIC CARDS ROW -->
        <div class="row g-4 mb-4">
            <div class="col-lg-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon primary"><i class="fas fa-book-medical"></i></div>
                    <div class="stat-info">
                        <h3><?php echo (int)$stats['total_units']; ?></h3>
                        <p>Assigned Units</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon success"><i class="fas fa-user-graduate"></i></div>
                    <div class="stat-info">
                        <h3><?php echo (int)$stats['total_students']; ?></h3>
                        <p>Enrolled Students</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon warning"><i class="fas fa-video"></i></div>
                    <div class="stat-info">
                        <h3><?php echo (int)$stats['total_lectures']; ?></h3>
                        <p>Total Lectures</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card">
                    <div class="stat-icon danger"><i class="fas fa-question-circle"></i></div>
                    <div class="stat-info">
                        <h3><?php echo (int)$stats['total_quizzes']; ?></h3>
                        <p>Quizzes Created</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- QUICK ACTIONS & GRADING FEEDS -->
        <div class="row g-4 mb-4">
            <div class="col-lg-8">
                <div class="content-card">
                    <div class="card-header"><h5><i class="fas fa-bolt me-2"></i>Quick Actions</h5></div>
                    <div class="card-body">
                        <div class="quick-actions">
                            <a href="add_lecture.php" class="btn-action" style="background: linear-gradient(135deg, #34a853, #2d8a3e);"><i class="fas fa-video"></i> Add Lecture</a>
                            <a href="create_quiz.php" class="btn-action" style="background: linear-gradient(135deg, #f9ab00, #e69900); color: #fff;"><i class="fas fa-question-circle"></i> Create Quiz</a>
                            <a href="add_case_study.php" class="btn-action" style="background: linear-gradient(135deg, #17a2b8, #138496);"><i class="fas fa-briefcase-medical"></i> Add Case Study</a>
                            <a href="upload_material.php" class="btn-action" style="background: linear-gradient(135deg, #6c757d, #5a6268);"><i class="fas fa-upload"></i> Upload Material</a>
                            <a href="create_announcement.php" class="btn-action" style="background: linear-gradient(135deg, #ea4335, #d3382c);"><i class="fas fa-bullhorn"></i> Announcement</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pending Review List -->
            <div class="col-lg-4">
                <div class="content-card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-tasks me-2"></i>Pending Review</h5>
                        <span class="badge bg-danger rounded-pill px-3 py-2"><?php echo ($stats['pending_quizzes'] + $stats['pending_cases']); ?></span>
                    </div>
                    <div class="card-body p-0">
                        <?php if(empty($pendingReviews)): ?>
                            <div class="empty-state p-4">
                                <i class="fas fa-clipboard-check fa-2x mb-2" style="color: #cbd5e1;"></i>
                                <h6>All Caught Up!</h6>
                                <p class="small text-muted mb-0">No pending student submissions.</p>
                            </div>
                        <?php else: ?>
                            <div class="p-3">
                                <?php foreach($pendingReviews as $r): ?>
                                    <div class="review-item">
                                        <div class="review-avatar"><?php echo strtoupper(substr($r['first_name'] ?? 'U', 0, 1)); ?></div>
                                        <div class="review-details">
                                            <div class="review-name"><?php echo htmlspecialchars(($r['first_name'] ?? '').' '.($r['last_name'] ?? '')); ?></div>
                                            <div class="review-meta">
                                                <span class="review-type <?php echo $r['type']; ?>"><?php echo ucfirst($r['type']); ?></span>
                                                <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 130px; display: inline-block;" title="<?php echo htmlspecialchars($r['item_title'] ?? ''); ?>"><?php echo htmlspecialchars($r['item_title'] ?? ''); ?></span>
                                            </div>
                                        </div>
                                        <small class="review-time text-muted"><?php echo timeAgo($r['submitted_at']); ?></small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- RECENT UNITS & ANALYTICS VISUALIZATION -->
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="content-card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><i class="fas fa-book-medical me-2"></i>My Assigned Units</h5>
                        <a href="my_units.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body p-0">
                        <div class="row g-0">
                            <?php foreach($recentUnits as $u): ?>
                                <div class="col-md-6 border-bottom border-end" style="border-color: #f0f4f8 !important;">
                                    <div class="course-card border-0 rounded-0 h-100">
                                        <div class="course-thumb"><i class="fas fa-book-medical"></i></div>
                                        <div class="course-info">
                                            <span class="badge bg-light text-primary font-monospace mb-2" style="font-size: 0.75rem; border: 1px solid #cbd5e1;"><?php echo htmlspecialchars($u['unit_code'] ?? ''); ?></span>
                                            <h6 style="font-weight: 700; color: #1a202c;"><?php echo htmlspecialchars($u['unit_title'] ?? ''); ?></h6>
                                            <p class="meta"><?php echo htmlspecialchars($u['programme_code'] ?? 'Programme'); ?> • <?php echo (int)$u['student_count']; ?> Students Enrolled</p>
                                            <a href="unit_detail.php?id=<?php echo $u['offering_id']; ?>" class="btn btn-outline-primary btn-sm">Manage Unit</a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            
                            <?php if(empty($recentUnits)): ?>
                                <div class="col-12 empty-state py-5">
                                    <i class="fas fa-book-medical fa-2x mb-2" style="color: #cbd5e1;"></i>
                                    <h6>No Active Units Allocated</h6>
                                    <p class="small text-muted mb-3">Ask your Department HoD to allocate your classes.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Enrollment Bar Chart -->
            <div class="col-lg-4">
                <div class="content-card h-100">
                    <div class="card-header"><h5><i class="fas fa-chart-bar me-2"></i>Enrollment Overview</h5></div>
                    <div class="card-body">
                        <div class="chart-wrap">
                            <canvas id="enrollmentChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CHART.JS VISUALIZATION INITIALIZATION
══════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function () {
    const ctx = document.getElementById('enrollmentChart');
    if (!ctx) return;

    const labels = <?php echo $chartLabels; ?>;
    const dataValues = <?php echo $chartValues; ?>;

    // Gracefully handle empty chart states
    if (labels.length === 0 || dataValues.length === 0) {
        ctx.parentNode.innerHTML = '<div class="text-muted text-center py-5">No enrollment data currently available.</div>';
        return;
    }

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Students Enrolled',
                data: dataValues,
                backgroundColor: 'rgba(26, 115, 232, 0.85)', // Theme Primary Blue
                borderColor: 'rgb(26, 115, 232)',
                borderWidth: 1,
                borderRadius: 6,
                maxBarThickness: 35
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false // Keeps visual interface clean
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1, // Student counts are discrete integers
                        color: '#718096',
                        font: {
                            family: 'Inter, system-ui, sans-serif'
                        }
                    },
                    grid: {
                        color: '#edf2f7'
                    }
                },
                x: {
                    ticks: {
                        color: '#718096',
                        font: {
                            family: 'Inter, system-ui, sans-serif',
                            weight: '600'
                        }
                    },
                    grid: {
                        display: false // Hides redundant background grid lines
                    }
                }
            }
        }
    });
});
</script>

<?php 
// Render global layout footer
include 'includes/footer.php'; 
?>