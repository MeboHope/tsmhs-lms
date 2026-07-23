<?php
// ══════════════════════════════════════════════════════════════
//  student/transcript.php  –  Official Academic Transcript (FINAL STAGES)
//  - Compiles all approved exam results chronologically by Year & Term
//  - Calculates Term GPA/Mean Averages and Cumulative Mean Score
//  - Displays academic semesters in the concise Stage X.Y format (Year.Term)
//  - Fully secured against cross-user data modifications (IDOR)
//  - Institutional Name: "THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES"
//  - High-end A4 printable template with specialized Print-CSS
//  - FIXED: Included programme_id in SELECT query to resolve PHP 8.x crashes
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Academic Transcript - TSMHS LMS";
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
//  DATA RESOLUTION: RETRIEVE DEMOGRAPHICS, LEDGER, & SCORES
// ══════════════════════════════════════════════════════════════

// 1. Fetch school logo
$logoStmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'site_logo' LIMIT 1");
$siteLogo = $logoStmt->fetchColumn() ?: '../assets/images/logo.png';

$siteName = "THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES";

// 2. Fetch Student academic profile (FIXED: Added s.programme_id to resolve undefined key error)
$stmt = $db->prepare("
    SELECT s.admission_no, s.current_year, s.programme_id, p.title AS programme_title, p.code AS programme_code, d.name AS department_name
    FROM students s
    JOIN programmes p ON p.id = s.programme_id
    JOIN departments d ON d.id = p.department_id
    WHERE s.user_id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$studentProfile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$studentProfile) {
    die("Error: Student academic mapping not found. Please contact the administrator.");
}

$displayName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
if ($displayName === '') {
    $displayName = $user['username'] ?? $user['email'] ?? 'Student Candidate';
}

// 3. Fetch approved exam results
$stmt = $db->prepare("
    SELECT 
      er.*, 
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
    ORDER BY sem.start_date ASC, er.course_code ASC
");
$stmt->execute([$studentProfile['programme_id'], $studentId]);
$rawResults = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 4. Group results in memory by [Academic Year][Stage]
$groupedResults = [];
$cumulativeSum = 0.00;
$cumulativeCount = 0;
$totalPassed = 0;

foreach ($rawResults as $r) {
    $year = $r['academic_year'];
    
    // Compile exact Stage Notation (Year.Term)
    $stage = $r['year_of_study'] . '.' . $r['term'];
    
    $groupedResults[$year][$stage][] = $r;
    
    $cumulativeSum += (float)$r['display_score'];
    $cumulativeCount++;
    if (strtoupper($r['pass_fail'] ?? '') === 'PASS') {
        $totalPassed++;
    }
}

$cumulativeAverage = $cumulativeCount > 0 ? ($cumulativeSum / $cumulativeCount) : 0.00;

// Resolve current active stage
$currentSemStmt = $db->query("SELECT term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentTerm = $currentSemStmt->fetchColumn() ?: 1;
$currentStageName = $studentProfile['current_year'] . '.' . $currentTerm;

// Include local Student Layout Components (sidebar & topbar)
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-END OFFICIAL TRANSCRIPT CSS (Print & Interactive)
══════════════════════════════════════════════════════════════ -->
<style>
.transcript-area { background: #f4f6fb; min-height: 100vh; padding-bottom: 50px; }

/* Dynamic Transcript Card Container */
.transcript-box {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 40px;
    max-width: 900px;
    margin: 0 auto;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
    position: relative;
}

/* Card Header Branding */
.transcript-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 3px double #1e3a8a;
    padding-bottom: 20px;
    margin-bottom: 30px;
}

.transcript-header img {
    height: 80px;
    max-height: 80px;
    object-fit: contain;
}

.school-title-box h3 {
    font-weight: 800;
    color: #1e3a8a;
    font-size: 1.35rem;
    margin: 0 0 6px 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.school-title-box p {
    font-size: 0.78rem;
    color: #475569;
    margin: 0;
    font-weight: 600;
    line-height: 1.4;
}

/* Student Bio Grid */
.student-bio-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 30px;
}

.bio-item {
    font-size: 0.88rem;
    line-height: 1.5;
}

.bio-item strong {
    color: #64748b;
    font-weight: 600;
    display: inline-block;
    width: 140px;
}

.bio-item span {
    color: #1e293b;
    font-weight: 700;
}

/* Term Dividers & Headers */
.semester-divider {
    background: #1e3a8a;
    color: #ffffff;
    padding: 8px 16px;
    font-size: 0.85rem;
    font-weight: 700;
    border-radius: 6px;
    margin-top: 30px;
    margin-bottom: 15px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Cumulative Mean Summary */
.cumulative-summary {
    background: #f1f5f9;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    padding: 15px 25px;
    margin-top: 35px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-weight: 700;
    color: #1e293b;
}

.cumulative-summary .average-badge {
    font-size: 1.4rem;
    color: #1a73e8;
}

/* Signatures & Seal Box */
.transcript-seals-grid {
    display: flex;
    justify-content: space-between;
    margin-top: 50px;
    padding-top: 30px;
    border-top: 1px dashed #cbd5e1;
}

.seal-box {
    text-align: center;
    width: 220px;
    font-size: 0.82rem;
}

.seal-box .sign-line {
    border-bottom: 1.5px solid #1e293b;
    height: 45px;
    margin-bottom: 8px;
    position: relative;
}

.seal-box .sign-label {
    color: #64748b;
    font-weight: 600;
}

/* ─── PRINT-ONLY OVERRIDES ─── */
@media print {
    body { background: #ffffff !important; color: #000000 !important; font-size: 11pt !important; }
    .sidebar, .top-navbar, .sidebar-toggle, .btn-print, #sidebarToggleBtn, #sidebarOverlay { display: none !important; }
    .main-content { margin-left: 0 !important; width: 100% !important; background: #ffffff !important; }
    .content-area { padding: 0 !important; width: 100% !important; }
    .transcript-box { border: none !important; box-shadow: none !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; }
    .student-bio-grid { background: #ffffff !important; border-color: #000000 !important; }
    .semester-divider { background: #000000 !important; color: #ffffff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .cumulative-summary { background: #ffffff !important; border-color: #000000 !important; }
    .seal-box .sign-line { border-bottom-color: #000000 !important; }
    .table-custom thead th { background: #f1f5f9 !important; border-bottom: 2px solid #000000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .table-custom td { border-bottom: 1px solid #e2e8f0 !important; }
}
</style>

<div class="transcript-area content-area">

    <!-- PAGE ACTION HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 btn-print">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #1a202c;">Official Transcript</h4>
            <p class="text-muted small mb-0">Retrieve and print your official academic transcripts detailing comprehensive termly marks distributions</p>
        </div>
        <button onclick="window.print();" class="btn btn-primary d-flex align-items-center gap-2">
            <i class="fas fa-print"></i> Print Transcript
        </button>
    </div>

    <!-- MAIN TRANSCRIPT CONTAINER -->
    <div class="transcript-box">
        
        <!-- CARD HEADER BRANDING (LOGO FAR LEFT) -->
        <div class="transcript-header">
            <div class="d-flex align-items-center gap-3">
                <img src="../<?php echo htmlspecialchars($siteLogo); ?>" alt="College Logo" onerror="this.src='../assets/images/logo.png';">
                <div class="school-title-box">
                    <h3><?php echo htmlspecialchars($siteName); ?></h3>
                    <p><i class="fas fa-clinic-medical me-1 text-primary"></i>College of Health Sciences & Technology</p>
                    <p><i class="fas fa-map-marker-alt me-1 text-primary"></i>Main Campus &bull; Academic Registrar's Registry Office</p>
                </div>
            </div>
            <!-- Security Tag on far right -->
            <span class="badge bg-danger-light text-danger border border-danger-subtle font-weight-bold px-3 py-2 btn-print" style="font-size:0.75rem; background: #fff5f5;">OFFICIAL TRANSCRIPT</span>
        </div>

        <!-- CANDIDATE BIOGRAPHICAL DETAILS -->
        <div class="student-bio-grid">
            <div class="bio-item"><strong>Student Name:</strong> <span><?php echo $displayName; ?></span></div>
            <div class="bio-item"><strong>Admission No:</strong> <span class="font-monospace"><?php echo htmlspecialchars($studentProfile['admission_no']); ?></span></div>
            <div class="bio-item"><strong>Programme Major:</strong> <span><?php echo htmlspecialchars($studentProfile['programme_title']); ?> (<?php echo htmlspecialchars($studentProfile['programme_code']); ?>)</span></div>
            <div class="bio-item"><strong>Department:</strong> <span><?php echo htmlspecialchars($studentProfile['department_name']); ?></span></div>
            <div class="bio-item"><strong>Current Stage:</strong> <span class="badge bg-success-light text-success fw-bold" style="font-size: 0.75rem; background: #e0f5e9; border: 1px solid #a7f3d0; padding: 3px 8px;">Stage <?php echo $currentStageName; ?></span></div>
            <div class="bio-item"><strong>Date of Issue:</strong> <span><?php echo date('F d, Y'); ?></span></div>
        </div>

        <?php if (empty($groupedResults)): ?>
            <div class="text-center text-muted py-5 border rounded" style="border-style: dashed !important; background: #f8fafc;">
                <i class="fas fa-file-contract fa-3x mb-3" style="color: #cbd5e1;"></i>
                <h5>No Transcript Records Found</h5>
                <p class="small mb-0">The Registrar has not approved or released any transcript grades for your account yet.</p>
            </div>
        <?php else: ?>
            
            <!-- LOOP THROUGH ACADEMIC YEARS -->
            <?php foreach ($groupedResults as $year => $stages): ?>
                <?php foreach ($stages as $stage => $rows): 
                    $termSum = 0.00;
                    $termCount = count($rows);
                    $termPassed = 0;
                ?>
                    <!-- Term Header Separator -->
                    <div class="semester-divider">
                        <?php echo htmlspecialchars($year); ?> &bull; STAGE <?php echo htmlspecialchars($stage); ?>
                    </div>

                    <!-- Term Grid Table -->
                    <div class="table-responsive">
                        <table class="table table-custom table-bordered align-middle mb-0" style="border-color:#e2e8f0 !important; font-size: 0.85rem;">
                            <thead class="bg-light" style="font-weight: 700;">
                                <tr>
                                    <th style="width: 130px; padding: 10px;">Unit Code</th>
                                    <th>Unit Title</th>
                                    <th class="text-center" style="width: 140px;">Curriculum Standard</th>
                                    <th class="text-center" style="width: 130px;">Weighted Score</th>
                                    <th class="text-center" style="width: 100px;">Letter Grade</th>
                                    <th class="text-center" style="width: 140px;">Status / Remark</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $r): 
                                    $score = (float)$r['display_score'];
                                    $termSum += $score;
                                    $curr = normalizeCurriculum($r['curriculum_type'] ?? 'KICD');
                                    $isKicd = ($curr === 'KICD');
                                    $isPass = (strtoupper($r['pass_fail'] ?? '') === 'PASS');
                                    if ($isPass) $termPassed++;
                                ?>
                                    <tr>
                                        <td class="font-monospace" style="padding: 10px;"><strong><?php echo htmlspecialchars($r['course_code']); ?></strong></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($r['course_title']); ?></strong>
                                            <br><small class="text-muted text-uppercase" style="font-size:0.65rem; font-weight:700;">Type: <?php echo htmlspecialchars($r['unit_type'] ?? 'Core'); ?></small>
                                        </td>
                                        <td class="text-center"><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($r['curriculum_type'] ?? 'KICD'); ?></span></td>
                                        <td class="text-center"><strong class="text-primary"><?php echo number_format($score, 1); ?>%</strong></td>
                                        
                                        <!-- Letter Grade Column -->
                                        <td class="text-center">
                                            <?php if (!$isKicd): ?>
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
                                                <span class="badge <?php echo $badgeClass; ?> px-2 py-1" style="font-size: 0.75rem; font-weight: 700;">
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
                            </tbody>
                            <tfoot class="bg-light" style="font-weight: 700; border-top: 1.5px solid #cbd5e1;">
                                <tr>
                                    <td colspan="3" class="text-end" style="padding: 10px;">Stage Summary Metrics:</td>
                                    <td class="text-center text-primary" style="font-size:0.95rem;"><?php echo number_format(($termSum / $termCount), 2); ?>% Avg</td>
                                    <td colspan="2" class="text-center">
                                        <span class="text-muted small">Cleared:</span> <?php echo $termPassed; ?> / <?php echo $termCount; ?> Units
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>

            <!-- CUMULATIVE TRANSCRIPT SUMMARY -->
            <div class="cumulative-summary">
                <div>
                    <span class="text-muted small d-block mb-1">CUMULATIVE ACADEMIC METRICS</span>
                    <span>Total Evaluated Units: <strong><?php echo $cumulativeCount; ?></strong> &bull; Cleared Units: <strong class="text-success"><?php echo $totalPassed; ?></strong> / <?php echo $cumulativeCount; ?></span>
                </div>
                <div class="text-end">
                    <span class="text-muted small d-block mb-1">CUMULATIVE MEAN SCORE</span>
                    <strong class="average-badge"><?php echo number_format($cumulativeAverage, 2); ?>%</strong>
                </div>
            </div>

            <!-- REGISTRAR SEALS & SIGN-OFF BLOCKS -->
            <div class="transcript-seals-grid">
                <div class="seal-box">
                    <div class="sign-line"></div>
                    <span class="sig-label">Candidate Signature</span>
                </div>
                
                <!-- Mock stamp overlay -->
                <div class="seal-box">
                    <div class="sign-line" style="border-bottom:none;">
                        <span style="display:inline-flex; align-items:center; justify-content:center; border:2px dashed rgba(26,115,232,0.18); border-radius:50%; width:60px; height:60px; font-weight:800; color:rgba(26,115,232,0.15); font-size:0.6rem; transform:rotate(-15deg); margin-top:-10px;">OFFICIAL<br>SEAL</span>
                    </div>
                    <span class="sig-label">College Seal</span>
                </div>

                <div class="seal-box">
                    <div class="sign-line" style="position:relative;">
                        <!-- Registrar sign mockup stamp -->
                        <span style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-size:0.62rem; color:rgba(26,115,232,0.15); border:2px dashed rgba(26,115,232,0.15); border-radius:50%; width:50px; height:50px; margin:0 auto; transform:rotate(-15deg); font-weight:800; top:-12px;">TSMHS<br>REGISTRAR</span>
                    </div>
                    <span class="sig-label">Academic Registrar</span>
                </div>
            </div>

        <?php endif; ?>

    </div>

</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>