<?php
// ══════════════════════════════════════════════════════════════
//  student/profile.php  –  My Official Student Profile Portfolio
//  - Compiles personal, academic, and financial ledger details
//  - Displays active semester course registries and progress tracks
//  - Fully secured against cross-user data modifications (IDOR)
//  - Local includes mapping for student folder configurations
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Profile - TSMHS LMS";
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
//  DATA RESOLUTION: COMPILING THE STUDENT PORTFOLIO
// ══════════════════════════════════════════════════════════════

// 1. Fetch Student Biographical & Academic Programme Details
$stmt = $db->prepare("
    SELECT 
      u.first_name, 
      u.last_name, 
      u.email, 
      u.phone, 
      u.bio, 
      u.profile_picture, 
      u.created_at AS joined_date,
      s.admission_no, 
      s.current_year, 
      p.title AS programme_title, 
      p.code AS programme_code,
      d.name AS department_name
    FROM students s
    JOIN users u ON u.id = s.user_id
    JOIN programmes p ON p.id = s.programme_id
    JOIN departments d ON d.id = p.department_id
    WHERE s.user_id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    die("Error: Student profile mapping not found. Please contact the administrator.");
}

$displayName = htmlspecialchars(trim(($profile['first_name'] . ' ' . $profile['last_name'])));
$initials = strtoupper(substr($profile['first_name'] ?? 'S', 0, 1) . substr($profile['last_name'] ?? 'U', 0, 1));

// 2. Fetch Active Current Semester
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;

// 3. Fetch Outstanding Financial Ledger Summary
$stmt = $db->prepare("
    SELECT 
      COALESCE(billed_amount, 0.00) AS billed, 
      COALESCE(paid_amount, 0.00) AS paid, 
      COALESCE(balance, 0.00) AS balance 
    FROM student_balances 
    WHERE student_id = ? 
    LIMIT 1
");
$stmt->execute([$studentId]);
$ledger = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['billed' => 0.00, 'paid' => 0.00, 'balance' => 0.00];

// 4. Fetch Active Enrolled Units (Current Semester)
$activeUnits = [];
if ($currentSemesterId) {
    $stmt = $db->prepare("
        SELECT 
          u.code AS unit_code, 
          u.title AS unit_title, 
          e.progress_percentage,
          CONCAT(ins.first_name, ' ', ins.last_name) AS instructor_name
        FROM enrollments e
        JOIN courses c ON c.id = e.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        LEFT JOIN users ins ON ins.id = uo.instructor_id
        WHERE e.student_id = ? 
          AND uo.semester_id = ? 
          AND e.status = 'active'
        ORDER BY u.code ASC
    ");
    $stmt->execute([$studentId, $currentSemesterId]);
    $activeUnits = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Include Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- COVER PROFILE CARD -->
    <div class="content-card mb-4 overflow-hidden" style="border: none; box-shadow: 0 4px 20px rgba(0,0,0,0.05);">
        <!-- Gradient Banner Background -->
        <div style="height: 120px; background: linear-gradient(90deg, #0f2027 0%, #203a43 50%, #2c5364 100%);"></div>
        <div class="card-body px-4 pb-4 pt-0 position-relative" style="margin-top: -50px;">
            <div class="d-flex align-items-end justify-content-between flex-wrap gap-3">
                <div class="d-flex align-items-end gap-3 flex-wrap">
                    <!-- Profile Picture or Initials Avatar -->
                    <?php if ($profile['profile_picture'] && file_exists('../' . $profile['profile_picture'])): ?>
                        <img src="../<?php echo htmlspecialchars($profile['profile_picture']); ?>" alt="Profile Picture" class="rounded-circle border border-4 border-white" style="width: 100px; height: 100px; object-fit: cover; box-shadow: 0 4px 12px rgba(0,0,0,0.15);">
                    <?php else: ?>
                        <div class="rounded-circle border border-4 border-white bg-primary text-white d-flex align-items-center justify-content-center" style="width: 100px; height: 100px; font-size: 2.2rem; font-weight: 700; box-shadow: 0 4px 12px rgba(0,0,0,0.15); background: linear-gradient(135deg, #4fc3f7 0%, #1565c0 100%);">
                            <?php echo $initials; ?>
                        </div>
                    <?php endif; ?>

                    <div>
                        <h4 class="mb-1" style="font-weight: 800; color: #1a202c;"><?php echo $displayName; ?></h4>
                        <span class="badge bg-primary-light text-primary border" style="font-size: 0.78rem; font-weight: 700;"><?php echo htmlspecialchars($profile['programme_code']); ?> Course Track</span>
                        <span class="text-muted small ms-2"><i class="fas fa-university me-1"></i><?php echo htmlspecialchars($profile['department_name']); ?></span>
                    </div>
                </div>

                <div class="text-md-end">
                    <a href="settings.php" class="btn btn-sm btn-outline-primary px-3 fw-bold"><i class="fas fa-user-edit me-1"></i>Edit Profile</a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- LEFT COLUMN: BIOGRAPHIC & ACADEMIC DOSSIERS -->
        <div class="col-lg-8">
            <!-- Academic Dossier -->
            <div class="content-card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-graduation-cap me-2"></i>Academic Dossier</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6 border-bottom pb-2">
                            <span class="text-muted small d-block">Admission Number</span>
                            <strong class="font-monospace text-primary" style="font-size: 1.05rem;"><?php echo htmlspecialchars($profile['admission_no']); ?></strong>
                        </div>
                        <div class="col-md-6 border-bottom pb-2">
                            <span class="text-muted small d-block">Programme Curriculum</span>
                            <strong style="color: #2d3748;"><?php echo htmlspecialchars($profile['programme_title']); ?></strong>
                        </div>
                        <div class="col-md-6 border-bottom pb-2">
                            <span class="text-muted small d-block">Department Division</span>
                            <strong style="color: #2d3748;"><?php echo htmlspecialchars($profile['department_name']); ?></strong>
                        </div>
                        <div class="col-md-6 border-bottom pb-2">
                            <span class="text-muted small d-block">Current Year of Study</span>
                            <span class="badge bg-success">Year <?php echo (int)$profile['current_year']; ?> Student</span>
                        </div>
                        <div class="col-md-6">
                            <span class="text-muted small d-block">Date of Registration</span>
                            <strong style="color: #2d3748;"><?php echo date('F d, Y', strtotime($profile['joined_date'])); ?></strong>
                        </div>
                        <div class="col-md-6">
                            <span class="text-muted small d-block">Student Portal Account State</span>
                            <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Active / Verified</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Biographical Notes -->
            <div class="content-card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-id-card me-2"></i>Biographical Notes</h5>
                </div>
                <div class="card-body">
                    <?php if ($profile['bio']): ?>
                        <p class="text-muted mb-0" style="line-height: 1.6; white-space: pre-line;"><?php echo htmlspecialchars($profile['bio']); ?></p>
                    <?php else: ?>
                        <p class="text-muted mb-0 small text-center py-3"><i class="fas fa-info-circle me-1"></i>No biography details provided. Edit settings to add a bio.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Active Unit Enrollments -->
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-book me-2"></i>Active Registered Units This Semester</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Unit Code</th>
                                    <th>Unit Title</th>
                                    <th>Course Instructor</th>
                                    <th>Unit Progress</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activeUnits as $au): ?>
                                    <tr>
                                        <td><span class="badge bg-light text-primary border font-monospace"><?php echo htmlspecialchars($au['unit_code']); ?></span></td>
                                        <td><strong><?php echo htmlspecialchars($au['unit_title']); ?></strong></td>
                                        <td><span class="small text-muted"><i class="fas fa-user-md me-1"></i>Dr. <?php echo htmlspecialchars($au['instructor_name'] ?? 'Not Assigned'); ?></span></td>
                                        <td style="width: 150px;">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress" style="height: 5px; flex-grow: 1; background:#edf2f7; border-radius:10px; overflow:hidden;">
                                                    <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo (float)$au['progress_percentage']; ?>%"></div>
                                                </div>
                                                <span class="small font-weight-bold text-muted"><?php echo (int)$au['progress_percentage']; ?>%</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($activeUnits)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-4">No active unit registrations found for this semester.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: FINANCIAL HEALTH LEDGER -->
        <div class="col-lg-4">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-wallet me-2"></i>My Financial Health Card</h5>
                </div>
                <div class="card-body">
                    
                    <!-- Financial Clearance Badge -->
                    <div class="text-center mb-4 p-3 rounded" style="<?php echo (float)$ledger['balance'] <= 0 ? 'background: #f0fdf4; border: 1px solid #bbf7d0;' : 'background: #fff5f5; border: 1px solid #fed7d7;'; ?>">
                        <span class="text-muted small d-block mb-1">EXAM ELIGIBILITY STATUS</span>
                        <?php if ((float)$ledger['balance'] <= 0): ?>
                            <span class="badge bg-success" style="font-size: 0.9rem; font-weight:700;"><i class="fas fa-check-circle me-1"></i>CLEARED FOR EXAMS</span>
                        <?php else: ?>
                            <span class="badge bg-danger" style="font-size: 0.9rem; font-weight:700;"><i class="fas fa-exclamation-triangle me-1"></i>FINANCIAL HOLD</span>
                        <?php endif; ?>
                    </div>

                    <!-- Ledger breakdown items -->
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="text-muted small">Total Tuition Billed</span>
                        <strong style="color: #475569;">KES <?php echo number_format($ledger['billed'], 2); ?></strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="text-muted small">Total Payments Made</span>
                        <strong class="text-success">KES <?php echo number_format($ledger['paid'], 2); ?></strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-3">
                        <span class="text-muted small font-weight-bold">Outstanding Ledger Balance</span>
                        <?php if ((float)$ledger['balance'] > 0): ?>
                            <strong class="text-danger" style="font-size:1.15rem; font-weight:800;">KES <?php echo number_format($ledger['balance'], 2); ?></strong>
                        <?php else: ?>
                            <strong class="text-success" style="font-size:1.15rem; font-weight:800;">Cleared</strong>
                        <?php endif; ?>
                    </div>

                    <a href="my_fees.php" class="btn btn-outline-primary btn-sm w-100 mt-3" style="font-weight: 700;">View Full Tuition Ledger</a>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>