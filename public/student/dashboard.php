<?php
// ══════════════════════════════════════════════════════════════
//  student/dashboard.php  –  Student Academic Dashboard (PREMIUM THEME)
//  - Tracks active class enrollments and sequential progress bars
//  - Performs automatic financial clearance checks for exam card locks
//  - Displays recent academic grades, lesson tracking, and notifications
//  - Fully secured against cross-user data exposure (IDOR)
//  - Added: Direct "My Results" shortcut inside the Quick Actions panel
// ══════════════════════════════════════════════════════════════

$pageTitle = "Student Dashboard - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested /student/ folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested /student/ folder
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
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// 1. Fetch Student Demographics & Active Programme Mappings
$stmt = $db->prepare("
    SELECT s.current_year, p.id AS programme_id, p.title AS programme_title, p.code AS programme_code
    FROM students s
    JOIN programmes p ON p.id = s.programme_id
    WHERE s.user_id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$studentProfile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$studentProfile) {
    die("Error: Student profile mapping not found. Please contact the administrator.");
}

// 2. Fetch Active Current Semester
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;
$currentSemesterName = $currentSem 
    ? ($currentSem['academic_year'] . ' - Term ' . $currentSem['term']) 
    : 'Not Set';

// 3. Fetch Outstanding Financial Balance
$stmt = $db->prepare("SELECT COALESCE(balance, 0.00) AS balance FROM student_balances WHERE student_id = ? LIMIT 1");
$stmt->execute([$studentId]);
$feeBalance = (float)($stmt->fetchColumn() ?: 0.00);
$isCleared = ($feeBalance <= 0);

// 4. Fetch Enrolled Active Units Classes (Current Semester)
$activeEnrollments = [];
if ($currentSemesterId) {
    $stmt = $db->prepare("
        SELECT 
          e.progress_percentage, 
          e.final_score, 
          e.final_grade,
          e.status AS enroll_status,
          u.code AS unit_code, 
          u.title AS unit_title,
          c.id AS course_id,
          CONCAT(ins.first_name, ' ', ins.last_name) AS instructor_name
        FROM enrollments e
        JOIN courses c ON c.id = e.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        LEFT JOIN users ins ON ins.id = uo.instructor_id
        WHERE e.student_id = ? 
          AND uo.semester_id = ? 
          AND e.status != 'dropped'
        ORDER BY u.code ASC
    ");
    $stmt->execute([$studentId, $currentSemesterId]);
    $activeEnrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// 5. Compute Academic Progress Metrics
$totalActiveUnits = count($activeEnrollments);
$completedUnitsCount = 0;
$averageProgress = 0.00;
$totalProgressSum = 0.00;

foreach ($activeEnrollments as $ae) {
    $totalProgressSum += (float)$ae['progress_percentage'];
    if ($ae['enroll_status'] === 'completed' || (float)$ae['progress_percentage'] >= 100.00) {
        $completedUnitsCount++;
    }
}
if ($totalActiveUnits > 0) {
    $averageProgress = $totalProgressSum / $totalActiveUnits;
}

// 6. Fetch Recent Graded Tasks (Quizzes & Assignments)
$stmt = $db->prepare("
    SELECT 
      g.score, 
      g.percentage, 
      g.letter_grade, 
      g.graded_at,
      gi.name AS item_name, 
      gi.item_type,
      u.code AS unit_code
    FROM grades g
    JOIN grade_items gi ON gi.id = g.grade_item_id
    JOIN courses c ON c.id = gi.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE g.student_id = ?
    ORDER BY g.graded_at DESC
    LIMIT 5
");
$stmt->execute([$studentId]);
$recentGrades = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 7. Fetch Notifications
$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$studentId]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.student-portal-body { background: #f8fafc; min-height: 100vh; }
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); overflow: hidden; }
.premium-card:hover { transform: translateY(-4px); box-shadow: 0 20px 25px -5px rgba(0,0,0,0.05), 0 10px 10px -5px rgba(0,0,0,0.04); border-color: #cbd5e1; }

/* Stats Widget Design */
.premium-stat-box { display: flex; align-items: center; gap: 20px; padding: 24px; background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; transition: all 0.3s ease; }
.premium-stat-box:hover { transform: translateY(-3px); box-shadow: 0 12px 20px rgba(0,0,0,0.03); }
.premium-stat-icon { width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
.premium-stat-icon.indigo { background: #e0e7ff; color: #4f46e5; }
.premium-stat-icon.emerald { background: #d1fae5; color: #10b981; }
.premium-stat-icon.amber { background: #fef3c7; color: #d97706; }
.premium-stat-icon.rose { background: #ffe4e6; color: #f43f5e; }

/* Interactive Classroom Cards */
.classroom-card { border-radius: 16px; border: 1px solid #e2e8f0; background: #ffffff; padding: 24px; height: 100%; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.3s ease; }
.classroom-card:hover { border-color: #4f46e5; box-shadow: 0 12px 24px rgba(79, 70, 229, 0.06); }

/* Quick Navigation Links */
.action-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 12px; }
.action-link-btn { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; padding: 18px 12px; border-radius: 12px; background: #f8fafc; border: 1px solid #e2e8f0; color: #334155; text-decoration: none; font-weight: 600; font-size: 0.82rem; transition: all 0.2s ease; }
.action-link-btn:hover { background: #4f46e5; color: #ffffff; border-color: #4f46e5; transform: translateY(-2px); box-shadow: 0 8px 16px rgba(79,70,229,0.15); }
.action-link-btn i { font-size: 1.4rem; }

/* Custom Progress Meter */
.premium-progress-bar { height: 7px; background: #f1f5f9; border-radius: 100px; overflow: hidden; }
.premium-progress-fill { height: 100%; border-radius: 100px; transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1); }
</style>

<div class="student-portal-body content-area">

    <!-- TOP PROFILE COVER CARD -->
    <div class="premium-card mb-4" style="border: none;">
        <div style="height: 140px; background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); position: relative; overflow: hidden;">
            <div style="position: absolute; inset:0; background: radial-gradient(circle, rgba(79,195,247,0.15) 0%, transparent 80%);"></div>
        </div>
        <div class="px-4 pb-4 position-relative" style="margin-top: -45px;">
            <div class="d-flex align-items-end justify-content-between flex-wrap gap-3">
                <div class="d-flex align-items-end gap-3 flex-wrap">
                    <div class="rounded-circle border border-4 border-white text-white d-flex align-items-center justify-content-center" style="width: 100px; height: 100px; font-size: 2.2rem; font-weight: 800; background: linear-gradient(135deg, #4f46e5 0%, #06b6d4 100%); box-shadow: 0 10px 20px rgba(0,0,0,0.15);">
                        <?php echo strtoupper(substr($user['first_name'] ?? 'S', 0, 1) . substr($user['last_name'] ?? 'U', 0, 1)); ?>
                    </div>
                    <div>
                        <h4 class="mb-1" style="font-weight: 800; color: #0f172a; letter-spacing: -0.3px;"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h4>
                        <span class="badge bg-indigo text-indigo-light px-3 py-1.5 rounded-pill" style="font-size: 0.75rem; font-weight: 700; background: #e0e7ff; color: #4f46e5; border: 1px solid #c7d2fe;"><?php echo htmlspecialchars($studentProfile['programme_code']); ?> Track</span>
                        <span class="text-muted small ms-2"><i class="fas fa-university me-1 text-primary"></i><?php echo htmlspecialchars($studentProfile['programme_title']); ?></span>
                    </div>
                </div>
                <div class="text-md-end">
                    <a href="profile.php" class="btn btn-outline-primary btn-sm px-3 fw-bold rounded-pill"><i class="fas fa-id-card me-1"></i>View Portfolio</a>
                </div>
            </div>
        </div>
    </div>

    <!-- FINANCIAL BAR LOCK & EXAM CARD LINK -->
    <?php if ($feeBalance > 0): ?>
        <div class="alert alert-danger mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" style="border-radius: 12px; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.08);">
            <div class="d-flex align-items-center gap-3">
                <div class="p-2 rounded bg-danger text-white"><i class="fas fa-exclamation-triangle"></i></div>
                <div>
                    <h6 class="mb-0 font-weight-bold" style="color: #c53030;">Outstanding Fee Balance: KES <?php echo number_format($feeBalance, 2); ?></h6>
                    <small class="text-muted d-block">Your exam card generation is currently locked due to financial hold. Please clear your balance to grant exam eligibility.</small>
                </div>
            </div>
            <a href="ledger.php" class="btn btn-danger btn-sm px-3" style="font-weight: 700;">View Ledger</a>
        </div>
    <?php else: ?>
        <div class="alert alert-success mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" style="border-radius: 12px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.08);">
            <div class="d-flex align-items-center gap-3">
                <div class="p-2 rounded bg-success text-white"><i class="fas fa-check-circle"></i></div>
                <div>
                    <h6 class="mb-0 font-weight-bold" style="color: #2f855a;">Account Cleared & Exam Eligible</h6>
                    <small class="text-muted d-block">Excellent! Your fees are completely cleared. Your proctored exam cards are now active and ready.</small>
                </div>
            </div>
            <!-- Links dynamically to exam card printer -->
            <a href="exam_card.php" class="btn btn-success btn-sm px-3" style="font-weight: 700;"><i class="fas fa-id-card me-1"></i> Print Exam Cards</a>
        </div>
    <?php endif; ?>

    <!-- STATS ROW -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon indigo"><i class="fas fa-book-open"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalActiveUnits; ?></h3>
                    <p>Enrolled Units</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon emerald"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info">
                    <h3><?php echo $completedUnitsCount; ?></h3>
                    <p>Completed Units</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon purple" style="background:#f3e5f5; color:#7b1fa2;"><i class="fas fa-chart-line"></i></div>
                <div class="stat-info">
                    <h3><?php echo number_format($averageProgress, 0); ?>%</h3>
                    <p>Average Progress</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon <?php echo $isCleared ? 'emerald' : 'rose'; ?>"><i class="fas <?php echo $isCleared ? 'fa-wallet' : 'fa-exclamation-triangle'; ?>"></i></div>
                <div class="stat-info">
                    <h3 class="<?php echo $isCleared ? 'text-success' : 'text-danger'; ?>" style="font-size:1.15rem; word-break:break-all;">KES <?php echo number_format($feeBalance, 0); ?></h3>
                    <p>Ledger Balance</p>
                </div>
            </div>
        </div>
    </div>

    <!-- DUAL COLUMN WORKSPACE -->
    <div class="row g-4">
        
        <!-- LEFT COLUMN: CLASSROOM CARDS & QUICK ACTIONS -->
        <div class="col-lg-8">
            <!-- Quick Actions Panel -->
            <div class="premium-card p-4 mb-4">
                <h5 class="mb-3" style="font-weight: 700; color:#0f172a;"><i class="fas fa-bolt me-2 text-warning"></i>Quick Actions</h5>
                <div class="action-grid">
                    <a href="unit_registration.php" class="action-link-btn"><i class="fas fa-clipboard-list text-primary"></i>Register Units</a>
                    <a href="grades.php" class="action-link-btn"><i class="fas fa-chart-bar text-success"></i>My Grades</a>
                    
                    <!-- FIXED: Added explicit shortcut link to exam_results.php page -->
                    <a href="exam_results.php" class="action-link-btn"><i class="fas fa-poll text-info"></i>My Results</a>
                    
                    <a href="exam_card.php" class="action-link-btn"><i class="fas fa-id-card text-danger"></i>Exam Card</a>
                    <a href="transcript.php" class="action-link-btn"><i class="fas fa-file-contract text-warning"></i>Transcript</a>
                    <a href="forum.php" class="action-link-btn"><i class="fas fa-comments text-secondary"></i>Forums</a>
                </div>
            </div>

            <!-- Active Registered Units Cards -->
            <div class="premium-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 style="font-weight: 700; color:#0f172a;" class="mb-0"><i class="fas fa-book-reader me-2 text-indigo"></i>My Active Classrooms</h5>
                    <span class="text-muted small">Semester: <strong><?php echo htmlspecialchars($currentSemesterName); ?></strong></span>
                </div>
                <div class="row g-3">
                    <?php foreach ($activeEnrollments as $ae): ?>
                        <div class="col-md-6">
                            <div class="classroom-card">
                                <div>
                                    <span class="badge bg-light text-primary font-monospace mb-2" style="border: 1px solid #cbd5e1;"><?php echo htmlspecialchars($ae['unit_code']); ?></span>
                                    <h6 class="mb-1" style="font-weight: 700; color: #1e293b;"><?php echo htmlspecialchars($ae['unit_title']); ?></h6>
                                    <span class="text-muted d-block mb-3" style="font-size:0.75rem;"><i class="fas fa-user-md me-1"></i>Trainer: Dr. <?php echo htmlspecialchars($ae['instructor_name'] ?? 'Not Assigned'); ?></span>
                                </div>

                                <div class="mt-auto">
                                    <div class="d-flex justify-content-between align-items-center mb-1.5" style="font-size: 0.78rem;">
                                        <span class="text-muted">Class Progress</span>
                                        <strong class="text-success"><?php echo (int)$ae['progress_percentage']; ?>%</strong>
                                    </div>
                                    <div class="premium-progress-bar mb-3">
                                        <div class="premium-progress-fill bg-success" style="width: <?php echo (float)$ae['progress_percentage']; ?>%"></div>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <?php if ($ae['final_grade']): ?>
                                                <span class="badge bg-success" style="font-size:0.75rem; font-weight:700;">Grade: <?php echo htmlspecialchars($ae['final_grade']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <a href="course.php?id=<?php echo $ae['course_id']; ?>" class="btn btn-sm btn-primary px-3 rounded-pill" style="font-weight: 700; font-size: 0.75rem;">Enter Class</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (empty($activeEnrollments)): ?>
                        <div class="col-12 text-center text-muted py-5">
                            <i class="fas fa-calendar-times fa-3x mb-3" style="color: #cbd5e1;"></i>
                            <h5>No Active Registered Units</h5>
                            <p class="small">You have not registered for any active classes inside the current semester yet.</p>
                            <a href="unit_registration.php" class="btn btn-primary btn-sm mt-2 rounded-pill">Open Unit Registration</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: RECENT GRADED TASKS FEED -->
        <div class="col-lg-4">
            <div class="premium-card p-4 h-100">
                <h5 class="mb-3" style="font-weight: 700; color:#0f172a;"><i class="fas fa-chart-line me-2 text-success"></i>Recent Grades</h5>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentGrades as $g): ?>
                        <div class="list-group-item px-0 py-3 border-bottom border-light" style="background: transparent;">
                            <div class="d-flex justify-content-between align-items-baseline mb-1">
                                <span class="badge bg-light text-primary font-monospace" style="font-size: 0.65rem; border:1px solid #e2e8f0;"><?php echo htmlspecialchars($g['unit_code']); ?></span>
                                <span class="text-muted" style="font-size: 0.7rem;"><?php echo date('M d, Y', strtotime($g['graded_at'])); ?></span>
                            </div>
                            <h6 class="mb-2" style="font-weight: 700; color: #1e293b; font-size: 0.85rem;"><?php echo htmlspecialchars($g['item_name']); ?></h6>
                            
                            <div class="d-flex justify-content-between align-items-center" style="font-size: 0.78rem;">
                                <div>
                                    <span class="text-muted">Type:</span> 
                                    <span class="text-uppercase font-weight-bold text-secondary" style="font-size: 0.68rem;"><?php echo htmlspecialchars($g['item_type']); ?></span>
                                </div>
                                <div class="d-flex gap-1">
                                    <span class="badge bg-light text-success border font-weight-bold" style="font-size: 0.75rem;"><?php echo number_format($g['score'], 1); ?></span>
                                    <span class="badge bg-success px-2" style="font-weight:700; font-size: 0.75rem;"><?php echo htmlspecialchars($g['letter_grade']); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (empty($recentGrades)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-user-edit fa-2x mb-2" style="color: #cbd5e1;"></i>
                            <h6>No Evaluated Grades Yet</h6>
                            <p class="small">Your graded quiz papers and clinical reviews will appear here.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>