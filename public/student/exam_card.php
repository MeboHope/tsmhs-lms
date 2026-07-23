<?php
// ══════════════════════════════════════════════════════════════
//  student/exam_card.php  –  Official Candidate Exam Card Portal
//  - Checks financial ledger clearances from student_balances in real-time
//  - Displays student demographics, registration tracks, and scheduled units
//  - Enforces strict financial proctoring locks using structural watermarks
//  - Restored: Custom, high-end student layout (sidebar & topbar)
//  - Logo aligned to the far left with professional typography to its right
//  - Features the unified Academic Stage Notation (Year.Term)
//  - School Name: "THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES"
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Exam Card - TSMHS LMS";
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

// Enforce Access Control
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: RETRIEVE DEMOGRAPHICS, LEDGER, & EXAM CARDS
// ══════════════════════════════════════════════════════════════

// 1. Fetch school logo
$logoStmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'site_logo' LIMIT 1");
$siteLogo = $logoStmt->fetchColumn() ?: '../assets/images/logo.png';

$siteName = "THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES";

// 2. Fetch Student academic profile
$stmt = $db->prepare("
    SELECT s.admission_no, s.current_year, p.title AS programme_title, p.id AS programme_id, p.code AS programme_code
    FROM students s
    JOIN programmes p ON p.id = s.programme_id
    WHERE s.user_id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$studentProfile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$studentProfile) {
    die("Error: Student academic mapping not found. Please contact the administrator.");
}

// Resolved $displayName to prevent PHP 8.x warnings
$displayName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
if ($displayName === '') {
    $displayName = $user['username'] ?? $user['email'] ?? 'Student Candidate';
}

// 3. Fetch outstanding financial balance (Strict exam clearance check)
$stmt = $db->prepare("SELECT COALESCE(balance, 0.00) AS balance FROM student_balances WHERE student_id = ? LIMIT 1");
$stmt->execute([$studentId]);
$feeBalance = (float)($stmt->fetchColumn() ?: 0.00);
$isCleared = ($feeBalance <= 0);

// 4. Fetch registered exam units for the current active exam period
$examUnits = [];
$examPeriodName = 'Not Set';
$examStage = '1.1'; // Default

// Find the latest generated exam period for this student
$periodStmt = $db->prepare("SELECT exam_period, year_of_study FROM exam_cards WHERE student_id = ? ORDER BY card_generated_at DESC LIMIT 1");
$periodStmt->execute([$studentId]);
$resolvedCard = $periodStmt->fetch(PDO::FETCH_ASSOC);

if ($resolvedCard) {
    $examPeriodName = $resolvedCard['exam_period'];
    
    // Fetch active term to build Stage notation
    $currentSemStmt = $db->query("SELECT term FROM semesters WHERE is_current = 1 LIMIT 1");
    $currentTerm = $currentSemStmt->fetchColumn() ?: 1;
    $examStage = $resolvedCard['year_of_study'] . '.' . $currentTerm;
    
    // Fetch all courses assigned to this student for this exam period
    $stmt = $db->prepare("
        SELECT 
          ec.id AS card_id,
          ec.is_allowed_to_write,
          u.code AS unit_code,
          u.title AS unit_title,
          -- Resolve the invigilator's name or exam date if available in timetable
          (
              SELECT CONCAT(u_ins.first_name, ' ', u_ins.last_name) 
              FROM exam_timetable ett
              JOIN courses c ON c.id = ett.course_id
              JOIN users u_ins ON u_ins.id = ett.invigilator_id
              WHERE c.id = ec.course_id 
              LIMIT 1
          ) AS invigilator_name,
          (
              SELECT ett.exam_date 
              FROM exam_timetable ett
              JOIN courses c ON c.id = ett.course_id
              WHERE c.id = ec.course_id 
              LIMIT 1
          ) AS exam_date
        FROM exam_cards ec
        JOIN courses c ON c.id = ec.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        WHERE ec.student_id = ? 
          AND ec.exam_period = ?
        ORDER BY u.code ASC
    ");
    $stmt->execute([$studentId, $examPeriodName]);
    $examUnits = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Include local Student Layout Components (sidebar & topbar)
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-END DYNAMIC EXAM CARD CSS (Print & Interactive)
══════════════════════════════════════════════════════════════ -->
<style>
/* Dashboard Area Overrides */
.exam-card-area { background: #f4f6fb; min-height: 100vh; padding-bottom: 50px; }

/* Dynamic Exam Card Container */
.exam-card-box {
    background: #ffffff;
    border: 2px solid #cbd5e1;
    border-radius: 16px;
    padding: 30px;
    max-width: 800px;
    margin: 0 auto;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
    position: relative;
    overflow: hidden;
}

/* Watermark Overlay for Uncleared Balance Hold */
.card-hold-overlay {
    position: absolute;
    inset: 0;
    background: rgba(255, 255, 255, 0.92);
    z-index: 10;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 30px;
    backdrop-filter: blur(4px);
}

.card-hold-overlay i {
    font-size: 4rem;
    color: #ef4444;
    filter: drop-shadow(0 4px 10px rgba(239, 68, 68, 0.2));
    margin-bottom: 20px;
}

.card-hold-overlay h3 {
    font-weight: 800;
    color: #991b1b;
    margin-bottom: 10px;
}

/* Official Logo and Typography Headers - FOR FAR LEFT LOGO ALIGNMENT */
.card-header-logo {
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 2px solid #1a73e8;
    padding-bottom: 15px;
    margin-bottom: 25px;
    gap: 20px;
}

.card-header-left {
    display: flex;
    align-items: center;
    gap: 20px;
}

.card-header-left img {
    height: 80px;
    max-height: 80px;
    object-fit: contain;
}

.school-details h4 {
    font-weight: 800;
    color: #1e3a8a;
    font-size: 1.25rem;
    margin: 0 0 4px 0;
    text-transform: uppercase;
}

.school-details p {
    font-size: 0.75rem;
    color: #475569;
    margin: 0;
    font-weight: 600;
    letter-spacing: 0.5px;
}

/* Candidate Metadata Grid */
.candidate-details {
    display: grid;
    grid-template-columns: 1fr 140px;
    gap: 20px;
    margin-bottom: 25px;
    border-bottom: 1px dashed #cbd5e1;
    padding-bottom: 20px;
}

.meta-field-row {
    display: grid;
    grid-template-columns: 150px 1fr;
    gap: 10px;
    margin-bottom: 10px;
    font-size: 0.88rem;
}

.meta-field-row .field-label {
    color: #64748b;
    font-weight: 600;
}

.meta-field-row .field-value {
    color: #1e293b;
    font-weight: 700;
}

/* Photo Placeholder Box */
.candidate-photo-box {
    width: 140px;
    height: 160px;
    border: 2px solid #94a3b8;
    border-radius: 8px;
    background: #f8fafc;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    color: #94a3b8;
    font-size: 0.7rem;
    text-align: center;
    font-weight: 600;
    border-style: dashed;
}

.candidate-photo-box i {
    font-size: 2.2rem;
    margin-bottom: 10px;
}

/* Printable Signature Signoff Grid */
.signature-box-container {
    display: flex;
    justify-content: space-between;
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px dashed #cbd5e1;
}

.sig-box {
    text-align: center;
    width: 200px;
    font-size: 0.8rem;
}

.sig-box .sig-line {
    border-bottom: 1.5px solid #1e293b;
    height: 40px;
    margin-bottom: 8px;
}

.sig-box .sig-label {
    color: #64748b;
    font-weight: 600;
}

/* Barcode security mock */
.barcode-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    margin-top: 20px;
}

.barcode-box i {
    font-size: 2.5rem;
    color: #1e293b;
    letter-spacing: -1.5px;
}

.barcode-box span {
    font-size: 0.65rem;
    color: #64748b;
    font-family: monospace;
    margin-top: 4px;
}

/* Official Instructions */
.card-rules {
    background: #f8fafc;
    border-radius: 10px;
    padding: 15px;
    margin-top: 25px;
    border: 1px solid #e2e8f0;
}

.card-rules h6 {
    font-size: 0.8rem;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 8px;
}

.card-rules ul {
    margin: 0;
    padding-left: 20px;
}

.card-rules ul li {
    font-size: 0.72rem;
    color: #475569;
    margin-bottom: 4px;
    line-height: 1.4;
}

/* ─── PRINT MEDIA COMPRESSION ENGINE ─── */
@media print {
    body { background: #ffffff !important; color: #000000 !important; font-size: 11pt !important; }
    .sidebar, .top-navbar, .sidebar-toggle, .btn-print, #sidebarToggleBtn, #sidebarOverlay { display: none !important; }
    .main-content { margin-left: 0 !important; width: 100% !important; background: #ffffff !important; }
    .content-area { padding: 0 !important; width: 100% !important; }
    .exam-card-box { border: 2px solid #000000 !important; box-shadow: none !important; max-width: 100% !important; margin: 0 !important; page-break-inside: avoid !important; }
    .candidate-photo-box { border-color: #000000 !important; }
    .sig-box .sig-line { border-bottom-color: #000000 !important; }
    .card-rules { background: #ffffff !important; border-color: #000000 !important; }
}
</style>

<div class="exam-card-area content-area">

    <!-- PAGE ACTION HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 btn-print">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #1a202c;">Examinations Gate</h4>
            <p class="text-muted small mb-0">Retrieve, verify, and print your official proctored candidate exam card for active semester units</p>
        </div>
        
        <?php if ($isCleared && !empty($examUnits)): ?>
            <button onclick="window.print();" class="btn btn-primary d-flex align-items-center gap-2">
                <i class="fas fa-print"></i> Print Exam Card
            </button>
        <?php endif; ?>
    </div>

    <!-- MAIN CARD BOX -->
    <div class="exam-card-box">
        
        <!-- FINANCIAL HOLD SHIELD -->
        <?php if (!$isCleared): ?>
            <div class="card-hold-overlay">
                <i class="fas fa-lock"></i>
                <h3>FINANCIAL LEDGER LOCK</h3>
                <p class="text-muted small" style="max-width: 480px; font-weight:500;">
                    Your account currently has an outstanding fee balance of <strong>KES <?php echo number_format($feeBalance, 2); ?></strong>. 
                    Exam card generation is locked until full clearance is verified by the Accountant. Please settle your account to restore eligibility.
                </p>
                <a href="my_fees.php" class="btn btn-danger btn-sm mt-3 px-4 fw-bold">View Fee Ledger</a>
            </div>
        <?php endif; ?>

        <?php if (empty($examUnits) && $isCleared): ?>
            <div class="text-center text-muted py-5">
                <i class="fas fa-id-card fa-3x mb-3" style="color:#cbd5e1;"></i>
                <h5>No Exam Cards Generated</h5>
                <p class="small mb-0">The examinations office has not generated exam card slots for your registered units for the current period yet.</p>
            </div>
        <?php else: ?>
            
            <!-- CARD HEADER BRANDING - LOGO POSITIONED ON FURTHEST LEFT -->
            <div class="card-header-logo">
                <div class="card-header-left">
                    <img src="../<?php echo htmlspecialchars($siteLogo); ?>" alt="College Logo" onerror="this.src='../assets/images/logo.png';">
                    
                    <div class="school-details">
                        <h4><?php echo htmlspecialchars($siteName); ?></h4>
                        <p><i class="fas fa-clinic-medical me-1 text-primary"></i>College of Health Sciences & Technology</p>
                        <p><i class="fas fa-university me-1 text-primary"></i>Academic Registrar's Examinations Office</p>
                    </div>
                </div>
                <span class="badge bg-danger-light text-danger border border-danger-subtle font-weight-bold px-3 py-2 btn-print" style="font-size:0.75rem; background: #fff5f5;">OFFICIAL DOCUMENT</span>
            </div>

            <div class="text-center mb-4">
                <h5 class="mb-1" style="font-weight: 800; color: #1e293b; letter-spacing: 0.5px;">OFFICIAL CANDIDATE EXAM CARD</h5>
                <span class="badge bg-primary-light text-primary border" style="font-size:0.75rem; font-weight:700;">SESSION: <?php echo strtoupper(htmlspecialchars($examPeriodName)); ?></span>
            </div>

            <!-- CANDIDATE METADATA GRID -->
            <div class="candidate-details">
                <div class="metadata-rows">
                    <div class="meta-field-row">
                        <span class="field-label">Student Name:</span>
                        <span class="field-value"><?php echo htmlspecialchars($displayName); ?></span>
                    </div>
                    <div class="meta-field-row">
                        <span class="field-label">Admission No:</span>
                        <span class="field-value font-monospace" style="font-size:0.95rem;"><?php echo htmlspecialchars($studentProfile['admission_no']); ?></span>
                    </div>
                    <div class="meta-field-row">
                        <span class="field-label">Programme Code:</span>
                        <span class="field-value"><?php echo htmlspecialchars($studentProfile['programme_code'] . ' - ' . $studentProfile['programme_title']); ?></span>
                    </div>
                    <!-- FIXED: Candidate active stage represented in concise Stage Year.Term format -->
                    <div class="meta-field-row">
                        <span class="field-label">Academic Stage:</span>
                        <span class="field-value">Stage <?php echo htmlspecialchars($examStage); ?></span>
                    </div>
                    <div class="meta-field-row">
                        <span class="field-label">Finance Status:</span>
                        <span class="field-value text-success"><i class="fas fa-check-circle"></i> Cleared / Authorized</span>
                    </div>
                </div>

                <!-- Passport photo slot -->
                <div class="candidate-photo-box">
                    <i class="fas fa-user-circle"></i>
                    <span>Affix Passport<br>Photo Here</span>
                </div>
            </div>

            <!-- REGISTERED UNITS LISTING -->
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0" style="border-color:#cbd5e1 !important; font-size: 0.82rem;">
                    <thead class="bg-light" style="font-weight: 700;">
                        <tr>
                            <th class="text-center py-2" style="width: 50px;">S/No</th>
                            <th class="py-2" style="width: 120px;">Unit Code</th>
                            <th class="py-2">Unit Title / Course Assigned</th>
                            <th class="text-center py-2" style="width: 110px;">Exam Date</th>
                            <th class="text-center py-2" style="width: 120px;">Invigilator Sign</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($examUnits as $index => $u): ?>
                            <tr>
                                <td class="text-center py-2"><?php echo $index + 1; ?></td>
                                <td class="font-monospace py-2"><strong><?php echo htmlspecialchars($u['unit_code']); ?></strong></td>
                                <td class="py-2"><?php echo htmlspecialchars($u['unit_title']); ?></td>
                                <td class="text-center py-2">
                                    <?php if ($u['exam_date']): ?>
                                        <span class="font-weight-bold text-secondary"><?php echo date('M d, Y', strtotime($u['exam_date'])); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">Not Scheduled</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-2">
                                    <!-- Sign-off line for physical proctoring sign-off -->
                                    <div style="border-bottom: 1px dotted #94a3b8; height: 18px; width: 90%; margin: 0 auto;"></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- OFFICIAL RULES & CODES -->
            <div class="card-rules">
                <h6>Mandatory Candidate Instructions:</h6>
                <ul>
                    <li>Candidates must bring this original, signed Card to every examination session.</li>
                    <li>Arrive at the designated examination venue at least 20 minutes before the session starts.</li>
                    <li>No mobile phones, programmable calculators, smart watches, or unauthorized materials are allowed.</li>
                    <li>This card is only valid with an official registrar stamp and invigilator physical sign-offs.</li>
                </ul>
            </div>

            <!-- SIGN-OFFS & VERIFICATION SCANNER -->
            <div class="signature-box-container">
                <div class="sig-box">
                    <div class="sig-line"></div>
                    <span class="sig-label">Candidate Signature</span>
                </div>
                
                <!-- Security Barcode block -->
                <div class="barcode-box">
                    <i class="fas fa-barcode"></i>
                    <span>*<?php echo htmlspecialchars($studentProfile['admission_no']); ?>*</span>
                </div>

                <div class="sig-box">
                    <div class="sig-line" style="position:relative;">
                        <!-- Mock official stamp background watermark -->
                        <span style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-size:0.62rem; color:rgba(26,115,232,0.14); border:2px dashed rgba(26,115,232,0.18); border-radius:50%; width:50px; height:50px; margin:0 auto; transform:rotate(-15deg); font-weight:800; top:-12px;">TSMHS<br>STAMP</span>
                    </div>
                    <span class="sig-label">Registrar Stamp</span>
                </div>
            </div>

        <?php endif; ?>

    </div>

</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>