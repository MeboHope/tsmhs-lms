<?php
// ══════════════════════════════════════════════════════════════
//  student/quizzes.php  –  My Active Quizzes & Test Center (PREMIUM THEME)
//  - Displays published quizzes inside registered unit classes
//  - Calculates available attempts, test windows, and high scores
//  - Features a high-class, beautiful SaaS card-based UI
//  - Local includes mapping for student folder configurations
//  - FIXED: Action labels set to exactly "Take Quiz" and "Repeat Quiz"
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Quizzes - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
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

// Enforce Access Control
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// Generate and define CSRF Protection Token early
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Retrieve Active Current Semester
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;
$currentSemesterName = $currentSem 
    ? ($currentSem['academic_year'] . ' - Term ' . $currentSem['term']) 
    : 'Not Set';

$quizzes = [];
if ($currentSemesterId) {
    $sql = "
        SELECT 
          q.id AS quiz_id,
          q.title AS quiz_title,
          q.description AS quiz_desc,
          q.total_marks,
          q.passing_marks,
          q.duration,
          q.max_attempts,
          q.max_violations,
          q.start_date,
          q.end_date,
          u.code AS unit_code,
          u.title AS unit_title,
          c.id AS course_id,
          -- Subquery to fetch attempt count for this student (excluding drafts in_progress)
          (SELECT COUNT(*) FROM quiz_submissions WHERE quiz_id = q.id AND student_id = ? AND status != 'in_progress') AS attempt_count,
          -- Subquery to fetch highest graded/submitted score
          (SELECT MAX(score) FROM quiz_submissions WHERE quiz_id = q.id AND student_id = ? AND status IN ('submitted', 'graded')) AS high_score,
          -- Subquery to check if student passed
          (SELECT MAX(passed) FROM quiz_submissions WHERE quiz_id = q.id AND student_id = ? AND status = 'graded') AS has_passed
        FROM quizzes q
        JOIN courses c ON c.id = q.course_id
        JOIN enrollments e ON e.course_id = c.id AND e.student_id = ? AND e.status = 'active'
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        WHERE q.is_published = 1
          AND uo.semester_id = ?
          AND uo.is_active = 1
        ORDER BY u.code ASC, q.created_at DESC
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$studentId, $studentId, $studentId, $studentId, $currentSemesterId]);
    $quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Local Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.student-portal-body { background: #f8fafc; min-height: 100vh; }
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); overflow: hidden; }
.premium-card:hover { transform: translateY(-4px); box-shadow: 0 16px 24px rgba(0,0,0,0.04); }

/* Premium Quiz Cards */
.quiz-display-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 25px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); border-left: 4px solid #cbd5e1; margin-bottom: 15px; }
.quiz-display-card:hover { transform: translateY(-3px); border-color: #4f46e5; box-shadow: 0 12px 24px rgba(79, 70, 229, 0.05); }
.quiz-display-card.eligible-active-card { border-left-color: #4f46e5 !important; }

.proctor-alert-tag { background: #fee2e2; color: #ef4444; border: 1px solid #fca5a5; font-size: 0.72rem; padding: 4px 8px; border-radius: 6px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; }
</style>

<div class="student-portal-body content-area">

    <!-- HEADER PANEL -->
    <div class="mb-4">
        <h4 class="mb-1" style="font-weight: 700; color: #0f172a;"><i class="fas fa-question-circle me-2 text-indigo"></i>My Assessment Quizzes</h4>
        <p class="text-muted small mb-0">Select and start any available proctored quiz or exam linked to your registered unit classes below</p>
    </div>

    <!-- Alert Banner System -->
    <?php if (isset($_SESSION['flash_msg'])): ?>
        <div class="alert alert-<?php echo $_SESSION['flash_type'] ?? 'success'; ?> alert-dismissible fade show mb-4" role="alert" style="border-radius:12px;">
            <?php echo htmlspecialchars($_SESSION['flash_msg']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['flash_msg'], $_SESSION['flash_type']); ?>
    <?php endif; ?>

    <!-- QUIZ ROSTER GRID -->
    <div class="row g-4">
        <div class="col-12">
            <?php if (empty($quizzes)): ?>
                <div class="premium-card text-center py-5">
                    <div class="card-body">
                        <i class="far fa-smile fa-3x mb-3 text-muted"></i>
                        <h5>No Quizzes Currently Assigned</h5>
                        <p class="small text-muted mb-0">All clear! There are no published quizzes inside your registered units right now.</p>
                    </div>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($quizzes as $q): 
                        $now = time();
                        $start = $q['start_date'] ? strtotime($q['start_date']) : null;
                        $end = $q['end_date'] ? strtotime($q['end_date']) : null;
                        
                        $isWindowOpen = true;
                        $windowMessage = '';

                        if ($start && $now < $start) {
                            $isWindowOpen = false;
                            $windowMessage = 'Opens ' . date('M d, h:i A', $start);
                        }
                        if ($end && $now > $end) {
                            $isWindowOpen = false;
                            $windowMessage = 'Closed ' . date('M d, h:i A', $end);
                        }

                        $attemptsLeft = (int)$q['max_attempts'] - (int)$q['attempt_count'];
                        $isEligible = ($attemptsLeft > 0 && $isWindowOpen);
                    ?>
                        <div class="col-12">
                            <!-- Target Card -->
                            <div class="quiz-display-card <?php echo $isEligible ? 'eligible-active-card' : ''; ?>">
                                <div class="row g-3 align-items-center">
                                    <!-- Left Side Details -->
                                    <div class="col-lg-8">
                                        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap" style="font-size:0.7rem;">
                                            <span class="badge bg-light text-primary border font-monospace" style="padding: 4px 8px; border-radius: 6px;"><?php echo htmlspecialchars($q['unit_code'] ?? ''); ?></span>
                                            <span class="text-muted fw-bold"><?php echo htmlspecialchars($q['unit_title'] ?? ''); ?></span>
                                            
                                            <?php if ($q['duration']): ?>
                                                <span class="badge bg-light text-dark border" style="padding: 4px 8px; border-radius: 6px;"><i class="far fa-clock me-1"></i><?php echo (int)$q['duration']; ?> Mins Limit</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-dark border" style="padding: 4px 8px; border-radius: 6px;"><i class="far fa-clock me-1"></i>Untimed</span>
                                            <?php endif; ?>

                                            <!-- Attempts Capability Badge -->
                                            <?php if ((int)$q['max_attempts'] > 1): ?>
                                                <span class="badge bg-success-light text-success border-success-subtle border" style="padding: 4px 8px; border-radius: 6px; background:#e0f5e9;"><i class="fas fa-redo me-1"></i>Multiple Attempts Allowed</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border" style="padding: 4px 8px; border-radius: 6px;"><i class="fas fa-lock me-1"></i>Single Attempt Only</span>
                                            <?php endif; ?>

                                            <!-- Tab proctoring alert -->
                                            <?php if ((int)$q['max_violations'] > 0): ?>
                                                <span class="proctor-alert-tag"><i class="fas fa-user-shield me-1"></i>Proctored: Max <?php echo (int)$q['max_violations']; ?> Violations</span>
                                            <?php endif; ?>
                                        </div>

                                        <h5 style="font-weight: 700; color: #1e293b;" class="mb-1"><?php echo htmlspecialchars($q['quiz_title'] ?? ''); ?></h5>
                                        <?php if ($q['quiz_desc']): ?>
                                            <p class="text-muted small mb-3"><?php echo htmlspecialchars($q['quiz_desc']); ?></p>
                                        <?php endif; ?>

                                        <!-- Test Window Timelines -->
                                        <?php if ($start || $end): ?>
                                            <div class="text-muted mb-0" style="font-size: 0.76rem;">
                                                <i class="far fa-calendar-alt me-1"></i>
                                                <strong>Testing Window:</strong> 
                                                <?php echo $start ? date('M d, Y h:i A', $start) : 'Open Now'; ?> &bull; 
                                                <?php echo $end ? date('M d, Y h:i A', $end) : 'No Closing Window'; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Right Side Actions & Stats -->
                                    <div class="col-lg-4 text-lg-end">
                                        <div class="mb-3 mb-lg-0">
                                            <!-- High Score Display -->
                                            <?php if ($q['attempt_count'] > 0): ?>
                                                <div class="mb-1.5" style="font-size: 0.85rem; font-weight: 600; color:#334155;">
                                                    <span class="text-muted fw-normal">High Score:</span> 
                                                    <strong class="text-success"><?php echo number_format($q['high_score'], 1); ?></strong> / <?php echo (int)$q['total_marks']; ?> Marks
                                                </div>
                                            <?php endif; ?>

                                            <div style="font-size: 0.78rem;" class="text-muted mb-3">
                                                Attempts Used: <strong><?php echo (int)$q['attempt_count']; ?></strong> of <strong><?php echo (int)$q['max_attempts']; ?></strong> allowed
                                            </div>

                                            <!-- Dynamic Action Button (FIXED: Handles exact labels) -->
                                            <?php if ($attemptsLeft <= 0): ?>
                                                <span class="btn btn-secondary btn-sm px-3 disabled w-100 rounded-pill" style="font-weight:700;"><i class="fas fa-lock me-1"></i> Attempts Exhausted</span>
                                            <?php elseif (!$isWindowOpen): ?>
                                                <span class="btn btn-danger-light btn-sm px-3 disabled w-100 rounded-pill" style="font-weight:700; background:#fff5f5; color:#f43f5e; border:1px solid #fecdd3;"><i class="fas fa-clock-lock me-1"></i> <?php echo $windowMessage; ?></span>
                                            <?php else: ?>
                                                <!-- FIXED: Updated exact dynamic labels to "Repeat Quiz" and "Take Quiz" -->
                                                <a href="take_quiz.php?quiz_id=<?php echo $q['quiz_id']; ?>" 
                                                   class="btn btn-primary btn-sm px-4 w-100 rounded-pill" 
                                                   style="font-weight:700;"
                                                   onclick="return confirm('Do you want to start this assessment? Your proctoring controls and countdown timer will initiate immediately.');">
                                                    <i class="fas fa-edit me-1"></i> <?php echo $q['attempt_count'] > 0 ? 'Repeat Quiz' : 'Take Quiz'; ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php 
// Include shared local student layout footer
include 'includes/footer.php'; 
?>