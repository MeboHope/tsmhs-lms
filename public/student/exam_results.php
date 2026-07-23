<?php
// ══════════════════════════════════════════════════════════════
//  student/exam_results.php  –  My Exam Results Portal (PREMIUM THEME)
//  - Displays student graded papers, marks distributions, and performance averages
//  - Dynamically supports detailed breakdowns for KICD (Exam out of 60) and CBET
//  - Features dynamic KICD academic remarks (Distinction, Credit, etc.)
//  - Displays academic semesters in the concise Stage X.Y format (Year.Term)
//  - Fully secured against cross-user data modifications (IDOR)
//  - Fluid full-width student sidebar & topbar layout (Clears margins)
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Exam Results - TSMHS LMS";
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

// ──────────────────────────────────────────────────────────────
// DEFENSIVE UTILITY FALLBACKS (Prevents Fatal Undefined Crashes)
// ──────────────────────────────────────────────────────────────
if (!function_exists('h')) {
    function h($string) {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('normalizeCurriculum')) {
    function normalizeCurriculum($type) {
        $t = strtoupper(trim($type ?? 'KICD'));
        return ($t === 'CBET') ? 'CBET' : 'KICD';
    }
}

if (!function_exists('badgeForCbetLevel')) {
    function badgeForCbetLevel($level) {
        $lvl = strtolower(trim($level ?? ''));
        if (strpos($lvl, 'mastery') !== false || strpos($lvl, 'proficient') !== false) return 'success';
        if (strpos($lvl, 'competent') !== false) return 'primary';
        if (strpos($lvl, 'yet') !== false) return 'danger';
        return 'secondary';
    }
}

// KICD REMARK DEFINITIONS & COLOR ENGINE
if (!function_exists('getKicdRemark')) {
    function getKicdRemark(?string $grade): string {
        $g = strtoupper(trim($grade ?? ''));
        if ($g === '') return 'Incomplete';
        switch ($g) {
            case 'A': return 'Distinction';
            case 'B': return 'Credit';
            case 'C': return 'Satisfactory';
            case 'D': return 'Pass';
            case 'E':
            case 'F': return 'Fail';
            default: return 'Fail';
        }
    }
}

if (!function_exists('getRemarkBadgeClass')) {
    function getRemarkBadgeClass(string $remark): string {
        switch ($remark) {
            case 'Distinction': return 'bg-success';
            case 'Credit': return 'bg-primary';
            case 'Satisfactory': return 'bg-info text-dark';
            case 'Pass': return 'bg-warning text-dark';
            case 'Incomplete': return 'bg-secondary';
            case 'Fail':
            default: return 'bg-danger';
        }
    }
}

// Enforce Access Control
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH SECURED APPROVED EXAM RESULTS
// ══════════════════════════════════════════════════════════════
$results = [];
$totalUnits = 0;
$passed = 0;
$failed = 0;
$average = 0.00;
$msg = '';

try {
    // 1. Fetch Student Programme ID dynamically
    $progStmt = $db->prepare("SELECT programme_id FROM students WHERE user_id = ? LIMIT 1");
    $progStmt->execute([$studentId]);
    $programmeId = (int)$progStmt->fetchColumn();

    // 2. Fetch approved exam results (Dynamically resolves the chronological Year of Study)
    $stmt = $db->prepare("
        SELECT er.*,
               COALESCE(sem.academic_year, 'Archived Academic Load') AS academic_year,
               COALESCE(sem.term, 1) AS term,
               COALESCE(curr.year_of_study, 1) AS year_of_study,
               COALESCE(er.final_score, er.total_score, 0) AS display_score
        FROM exam_results er
        LEFT JOIN courses c ON c.id = er.course_id
        LEFT JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        LEFT JOIN semesters sem ON sem.id = uo.semester_id
        LEFT JOIN curriculum curr ON curr.unit_id = uo.unit_id AND curr.programme_id = ?
        WHERE er.student_id = ?
          AND er.approval_status = 'approved'
        ORDER BY sem.start_date DESC, er.course_code ASC
    ");
    $stmt->execute([$programmeId, $studentId]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalUnits = count($results);
    $sum = 0.00;

    foreach ($results as $r) {
        $sum += (float)$r['display_score'];

        if (strtoupper($r['pass_fail'] ?? '') === 'PASS') {
            $passed++;
        } else {
            $failed++;
        }
    }

    $average = $totalUnits > 0 ? round($sum / $totalUnits, 1) : 0.00;
} catch (Exception $e) {
    $msg = $e->getMessage();
}

// Include local Student Layout Components (sidebar & topbar)
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.student-portal-body { background: #f8fafc; min-height: 100vh; }
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s ease; overflow: hidden; }
.premium-card:hover { transform: translateY(-3px); box-shadow: 0 12px 24px rgba(0,0,0,0.03); }

/* Stats Widget Design */
.premium-stat-box { display: flex; align-items: center; gap: 20px; padding: 24px; background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; transition: all 0.3s ease; }
.premium-stat-box:hover { transform: translateY(-3px); box-shadow: 0 12px 20px rgba(0,0,0,0.03); }
.premium-stat-icon { width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
.premium-stat-icon.indigo { background: #e0e7ff; color: #4f46e5; }
.premium-stat-icon.emerald { background: #d1fae5; color: #10b981; }
.premium-stat-icon.amber { background: #fef3c7; color: #d97706; }
.premium-stat-icon.rose { background: #ffe4e6; color: #f43f5e; }
</style>

<div class="student-portal-body content-area">

    <!-- HEADER PANEL -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #0f172a;"><i class="fas fa-certificate me-2 text-indigo"></i>My Exam Results Portal</h4>
            <p class="text-muted small mb-0">Review verified academic grades, curriculum marks breakdowns, and official stage performance averages</p>
        </div>
        <div class="text-end">
            <a href="transcript.php" class="btn btn-primary d-flex align-items-center gap-2 rounded-pill font-weight-bold btn-sm px-4">
                <i class="fas fa-file-contract"></i> View Transcript Sheet
            </a>
        </div>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-danger mb-4" role="alert" style="border-radius:12px;">
            <i class="fas fa-exclamation-circle me-2"></i> Error loading academic sheets: <?php echo htmlspecialchars($msg); ?>
        </div>
    <?php endif; ?>

    <!-- PERFORMANCE STATS CARDS -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon indigo"><i class="fas fa-percentage"></i></div>
                <div class="stat-info">
                    <h3><?php echo number_format($average, 1); ?>%</h3>
                    <p>Average Score</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon emerald"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info">
                    <h3><?php echo $passed; ?></h3>
                    <p>Units Passed</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon rose"><i class="fas fa-times-circle"></i></div>
                <div class="stat-info">
                    <h3><?php echo $failed; ?></h3>
                    <p>Units Failed</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon amber" style="background:#f3e5f5; color:#7b1fa2;"><i class="fas fa-graduation-cap"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalUnits; ?></h3>
                    <p>Graded Units</p>
                </div>
            </div>
        </div>
    </div>

    <!-- MAIN GRADED UNITS LISTING CARD -->
    <div class="premium-card p-4">
        <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color:#0f172a;"><i class="fas fa-poll me-2 text-primary"></i>Verified Transcript Records</h5>
        
        <div class="alert alert-info py-2 px-3 mb-4" style="font-size:0.85rem; border-radius:10px; background-color: #f0f5ff; border-color: #d0e1fd; color: #1a73e8; font-weight:500;">
            <i class="fas fa-info-circle me-1"></i> Only academic results officially approved by the Exams Office are displayed inside this catalog.
        </div>

        <div class="table-responsive">
            <table class="table table-custom table-striped align-middle mb-0">
                <thead>
                    <tr>
                        <th>Academic Stage</th>
                        <th>Unit Details</th>
                        <th class="text-center">Curriculum</th>
                        <th>Continuous Assessments (CAT)</th>
                        <th>Final Written Exam</th>
                        <th>Weighted Score</th>
                        <th class="text-center">Grade</th>
                        <th class="text-center" style="width: 140px;">Status / Remark</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $r): 
                        $curr = normalizeCurriculum($r['curriculum_type'] ?? 'KICD');
                        $isKicd = ($curr === 'KICD');
                        $isPass = (strtoupper($r['pass_fail'] ?? '') === 'PASS');
                        
                        // Compile dynamic Stage X.Y Notation (Year.Term)
                        $stage = $r['year_of_study'] . '.' . $r['term'];
                    ?>
                        <tr>
                            <td><span class="badge bg-light text-primary border font-weight-bold" style="font-size:0.75rem; border-radius:6px; padding:6px 12px;">Stage <?php echo htmlspecialchars($stage); ?></span></td>
                            <td>
                                <strong><?php echo h($r['course_code'] ?? ''); ?></strong><br>
                                <small class="text-muted"><?php echo h($r['course_title'] ?? ''); ?></small>
                            </td>

                            <td class="text-center">
                                <span class="badge bg-<?php echo ($curr === 'CBET') ? 'info' : 'primary'; ?>">
                                    <?php echo h($curr); ?>
                                </span>
                            </td>

                            <!-- Continuous Assessments Breakdown Column (Total out of 40) -->
                            <td>
                                <?php if ($isKicd): ?>
                                    <div style="font-size: 0.8rem; line-height:1.4;">
                                        <span class="text-muted">Assignment:</span> <strong><?php echo number_format((float)$r['assignment_score'], 1); ?></strong>/10<br>
                                        <span class="text-muted">CAT:</span> <strong><?php echo number_format((float)$r['cat_1_score'], 1); ?></strong>/20<br>
                                        <span class="text-muted">Presentation:</span> <strong><?php echo number_format((float)$r['presentation_score'], 1); ?></strong>/10
                                    </div>
                                <?php else: ?>
                                    <!-- CBET CTA Breakdown details -->
                                    <div style="font-size: 0.8rem; line-height:1.4;">
                                        <span class="text-muted">CTA I:</span> <strong><?php echo number_format((float)$r['cta_1_score'], 1); ?></strong>/50<br>
                                        <span class="text-muted">CTA II:</span> <strong><?php echo number_format((float)$r['cta_2_score'], 1); ?></strong>/50
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Final Exam Column (Exam is out of 60) -->
                            <td>
                                <?php if ($isKicd): ?>
                                    <strong><?php echo number_format((float)$r['exam_score'], 1); ?></strong> / 60
                                <?php else: ?>
                                    <div style="font-size: 0.8rem; line-height:1.4;">
                                        <span class="text-muted">Theory:</span> <?php echo ($r['theory_score'] !== null) ? '<strong>'.number_format((float)$r['theory_score'], 1).'%</strong>' : '<span class="text-muted small">Pending</span>'; ?><br>
                                        <span class="text-muted">Practical:</span>
                                        <?php
                                            if (strtolower($r['unit_type'] ?? '') === 'core') {
                                                echo ($r['practical_percentage'] !== null)
                                                    ? '<strong>'.number_format((float)$r['practical_percentage'], 1).'%</strong>'
                                                    : '<span class="text-muted small">Pending</span>';
                                            } else {
                                                echo '<span class="text-muted small">N/A</span>';
                                            }
                                        ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Final Weighted Percentage -->
                            <td><strong style="font-size:1.05rem;" class="text-primary"><?php echo number_format((float)$r['display_score'], 1); ?>%</strong></td>

                            <!-- Letter Grade Badge -->
                            <td class="text-center">
                                <?php if ($curr === 'CBET'): ?>
                                    <span class="badge bg-<?php echo badgeForCbetLevel($r['grade'] ?? 'Not yet competent'); ?> text-uppercase px-2 py-1" style="font-size: 0.72rem; font-weight:700;">
                                        <?php echo h($r['grade'] ?? 'Not yet competent'); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-dark px-2 py-1" style="font-size: 0.8rem; font-weight:700; min-width:32px;"><?php echo h($r['grade'] ?? '-'); ?></span>
                                <?php endif; ?>
                            </td>

                            <!-- Status/Remark Column -->
                            <td class="text-center">
                                <?php if ($isKicd): 
                                    $remark = getKicdRemark($r['grade'] ?? '');
                                    $badgeClass = getRemarkBadgeClass($remark);
                                ?>
                                    <span class="badge <?php echo $badgeClass; ?> px-2 py-1" style="font-size: 0.75rem; font-weight: 700; min-width: 90px; display: inline-block;">
                                        <?php echo h($remark); ?>
                                    </span>
                                <?php else: ?>
                                    <!-- CBET status fallback -->
                                    <?php if ($isPass): ?>
                                        <span class="badge bg-success" style="min-width: 90px; display: inline-block;"><i class="fas fa-check-circle me-1"></i>COMPETENT</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger" style="min-width: 90px; display: inline-block;"><i class="fas fa-times-circle me-1"></i>NYC</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($results)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                No approved results are available inside your history yet.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php 
// Include shared layout footer (Deletes duplicate Bootstrap loads)
include 'includes/footer.php'; 
?>