<?php
// ══════════════════════════════════════════════════════════════
//  student/unit_registration.php  –  Automatic Unit Registration Portal (PREMIUM WIZARD)
//  - Automatically extracts and displays curriculum units based on selected Stage (e.g. 1.1, 2.1)
//  - Cross-references active unit offerings for the current semester
//  - Displays real-time registration status (Pending/Approved/Active)
//  - Fully secured against cross-user tampering & double registration
//  - Features the unified Academic Stage Notation (Year.Term)
// ══════════════════════════════════════════════════════════════

$pageTitle = "Unit Registration - TSMHS LMS";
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

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: RETRIEVE STUDENT PROFILE DETAILS
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT s.admission_no, s.current_year, p.id AS programme_id, p.title AS programme_title, p.code AS programme_code
    FROM students s
    JOIN programmes p ON p.id = s.programme_id
    WHERE s.user_id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$studentProfile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$studentProfile) {
    die("Error: Student academic profile mapping not found. Please contact the administrator.");
}

$programmeId = (int)$studentProfile['programme_id'];

// Retrieve Active Current Semester
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;

// Determine current academic stage (e.g. 1.1, 2.1)
$currentTerm = $currentSem ? (int)$currentSem['term'] : 1;
$studentCurrentStage = $studentProfile['current_year'] . '.' . $currentTerm;

// ══════════════════════════════════════════════════════════════
//  DYNAMIC AJAX LISTENER: EXTRACT CURRICULUM UNITS BY STAGE
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] === 'get_curriculum_units') {
    header('Content-Type: application/json');
    try {
        $yearOfStudy = isset($_GET['year_of_study']) ? (int)$_GET['year_of_study'] : 1;
        $term = isset($_GET['term']) ? (int)$_GET['term'] : 1;

        if (!$currentSemesterId) {
            throw new Exception("There is no active academic semester set by the administration yet.");
        }

        // Auto-extract units assigned to student's programme curriculum for selected year & term
        // Cross-references with unit_offerings to check if they are currently offered this semester
        $sql = "
            SELECT 
              u.id AS unit_id,
              u.code AS unit_code,
              u.title AS unit_title,
              c.unit_type,
              uo.id AS unit_offering_id,
              uo.max_students,
              -- Check if already registered
              (SELECT status FROM registrations WHERE student_user_id = ? AND unit_offering_id = uo.id LIMIT 1) AS reg_status
            FROM curriculum c
            JOIN units u ON u.id = c.unit_id
            LEFT JOIN unit_offerings uo ON uo.unit_id = u.id AND uo.semester_id = ? AND uo.is_active = 1
            WHERE c.programme_id = ? 
              AND c.year_of_study = ? 
              AND c.term = ?
            ORDER BY u.code ASC
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$studentId, $currentSemesterId, $programmeId, $yearOfStudy, $term]);
        $units = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'units' => $units]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS UNIT REGISTRATION SUBMISSIONS
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        if (!$currentSemesterId) {
            throw new Exception("Registration is locked: No current semester set.");
        }

        $offerings = isset($_POST['unit_offerings']) ? (array)$_POST['unit_offerings'] : [];
        if (empty($offerings)) {
            throw new Exception("Please select at least one unit offering checkbox to register.");
        }

        $db->beginTransaction();

        $ins = $db->prepare("
            INSERT INTO registrations (student_user_id, unit_offering_id, status, registered_at)
            VALUES (?, ?, 'pending', CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE status = 'pending', registered_at = CURRENT_TIMESTAMP
        ");

        $registeredCount = 0;
        foreach ($offerings as $offId) {
            $offId = (int)$offId;
            if ($offId <= 0) continue;

            // Security check: Verify that this offering belongs to a unit inside the student's programme curriculum
            $chk = $db->prepare("
                SELECT COUNT(*) 
                FROM unit_offerings uo
                JOIN curriculum c ON c.unit_id = uo.unit_id
                WHERE uo.id = ? AND c.programme_id = ? AND uo.semester_id = ? AND uo.is_active = 1
            ");
            $chk->execute([$offId, $programmeId, $currentSemesterId]);
            if ((int)$chk->fetchColumn() === 0) {
                throw new Exception("Security Alert: Invalid unit selection detected.");
            }

            $ins->execute([$studentId, $offId]);
            $registeredCount++;
        }

        $db->commit();

        $_SESSION['flash_msg'] = "Unit registration submitted successfully! $registeredCount class registrations are currently pending HoD approval.";
        $_SESSION['flash_type'] = "success";
        header("Location: unit_registration.php");
        exit();

    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// Pull Session Flash Messages
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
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
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); overflow: hidden; }
.premium-card:hover { transform: translateY(-3px); box-shadow: 0 12px 24px rgba(0,0,0,0.03); }

/* Unified Selection Rows */
.curriculum-select-row { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 20px; display: flex; align-items: center; justify-content: space-between; transition: all 0.2s ease-in-out; }
.curriculum-select-row:hover { border-color: #4f46e5; box-shadow: 0 8px 16px rgba(79, 70, 229, 0.03); }
.curriculum-select-row.selected-row { border-color: #4f46e5; background: #fafbff; }

/* Custom Checkbox Design */
.premium-checkbox { width: 22px; height: 22px; border-radius: 6px; border: 2px solid #cbd5e1; cursor: pointer; transition: all 0.2s ease; }
.premium-checkbox:checked { background-color: #4f46e5; border-color: #4f46e5; }
</style>

<div class="student-portal-body content-area">

    <!-- PAGE ACTION HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #0f172a;"><i class="fas fa-clipboard-list me-2 text-indigo"></i>Semester Unit Registration</h4>
            <p class="text-muted small mb-0">Select your active academic stage. The system will automatically fetch your required curriculum classes on offer.</p>
        </div>
        <div class="text-end">
            <span class="badge bg-light text-primary font-monospace" style="font-size:0.85rem; border:1px solid #cbd5e1; font-weight:700; padding: 8px 16px; border-radius: 8px;">
                Active Semester: <?php echo $currentSem ? htmlspecialchars($currentSem['academic_year'] . ' - Term ' . $currentSem['term']) : 'Not Set'; ?>
            </span>
        </div>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show mb-4" role="alert" style="border-radius:12px;">
            <?php echo htmlspecialchars($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- LEFT COLUMN: STUDENT BIO CARD & FILTERS -->
        <div class="col-lg-4">
            <!-- Student Bio Card -->
            <div class="premium-card p-4 mb-4">
                <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color:#0f172a;"><i class="fas fa-id-card me-2 text-indigo"></i>My Academic Profile</h5>
                <div class="mb-3">
                    <span class="text-muted small d-block mb-0.5">Admission Number</span>
                    <strong class="font-monospace text-primary" style="font-size: 1.05rem;"><?php echo htmlspecialchars($studentProfile['admission_no']); ?></strong>
                </div>
                <div class="mb-3">
                    <span class="text-muted small d-block mb-0.5">Programme Curriculum</span>
                    <strong style="color: #2d3748;"><?php echo htmlspecialchars($studentProfile['programme_title']); ?></strong>
                    <span class="badge bg-light text-secondary border font-monospace ms-1" style="font-size:0.65rem;"><?php echo htmlspecialchars($studentProfile['programme_code']); ?></span>
                </div>
                <div>
                    <span class="text-muted small d-block mb-1">Current Academic Status</span>
                    <!-- FIXED: Student current academic stage represented using Year.Term notation -->
                    <span class="badge bg-success-light text-success font-weight-bold" style="background:#e0f5e9; border: 1px solid #a7f3d0; font-size:0.75rem; padding: 6px 12px; border-radius: 8px;">Stage <?php echo $studentCurrentStage; ?></span>
                </div>
            </div>

            <!-- Filters Panel - RE-ENGINEERED TO USE SINGLE STAGE SELECTOR -->
            <div class="premium-card p-4">
                <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color:#0f172a;"><i class="fas fa-filter me-2 text-warning"></i>Stage Selection</h5>
                <div class="mb-1">
                    <label class="form-label font-weight-bold">Academic Stage *</label>
                    <select class="form-select" id="stageFilter" style="border-radius:10px; padding:10px;">
                        <option value="1.1" <?php echo $studentCurrentStage === '1.1' ? 'selected' : ''; ?>>Stage 1.1 (Year 1 Sem 1)</option>
                        <option value="1.2" <?php echo $studentCurrentStage === '1.2' ? 'selected' : ''; ?>>Stage 1.2 (Year 1 Sem 2)</option>
                        <option value="1.3" <?php echo $studentCurrentStage === '1.3' ? 'selected' : ''; ?>>Stage 1.3 (Year 1 Sem 3)</option>
                        <option value="2.1" <?php echo $studentCurrentStage === '2.1' ? 'selected' : ''; ?>>Stage 2.1 (Year 2 Sem 1)</option>
                        <option value="2.2" <?php echo $studentCurrentStage === '2.2' ? 'selected' : ''; ?>>Stage 2.2 (Year 2 Sem 2)</option>
                        <option value="2.3" <?php echo $studentCurrentStage === '2.3' ? 'selected' : ''; ?>>Stage 2.3 (Year 2 Sem 3)</option>
                        <option value="3.1" <?php echo $studentCurrentStage === '3.1' ? 'selected' : ''; ?>>Stage 3.1 (Year 3 Sem 1)</option>
                        <option value="3.2" <?php echo $studentCurrentStage === '3.2' ? 'selected' : ''; ?>>Stage 3.2 (Year 3 Sem 2)</option>
                        <option value="3.3" <?php echo $studentCurrentStage === '3.3' ? 'selected' : ''; ?>>Stage 3.3 (Year 3 Sem 3)</option>
                        <option value="4.1" <?php echo $studentCurrentStage === '4.1' ? 'selected' : ''; ?>>Stage 4.1 (Year 4 Sem 1)</option>
                        <option value="4.2" <?php echo $studentCurrentStage === '4.2' ? 'selected' : ''; ?>>Stage 4.2 (Year 4 Sem 2)</option>
                        <option value="4.3" <?php echo $studentCurrentStage === '4.3' ? 'selected' : ''; ?>>Stage 4.3 (Year 4 Sem 3)</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: AUTO-EXTRACTED CURRICULUM CLASS ROSTER -->
        <div class="col-lg-8">
            <div class="premium-card p-4">
                <!-- FIXED: Dynamic title to reflect selected Stage -->
                <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color:#0f172a;"><i class="fas fa-list-check me-2 text-emerald"></i>Curriculum Units for Stage <span id="lblActiveStage">1.1</span></h5>
                
                <?php if (!$currentSemesterId): ?>
                    <div class="text-center text-muted py-5">
                        <i class="fas fa-lock fa-3x mb-2" style="color: #cbd5e1;"></i>
                        <h6>Registration is Closed</h6>
                        <p class="small">The administration has not opened registrations for the current academic semester yet.</p>
                    </div>
                <?php else: ?>
                    <form id="registrationForm" method="POST" action="unit_registration.php">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        
                        <!-- Extracted units container (dynamically filled) -->
                        <div id="extractedUnitsContainer">
                            <div class="text-center text-muted py-5">
                                <div class="spinner-border text-primary mb-2" role="status"></div>
                                <h6>Compiling curriculum units...</h6>
                            </div>
                        </div>

                        <!-- Submit Button Row -->
                        <div class="pt-3 border-top text-end" id="submitContainer" style="display:none;">
                            <button type="submit" class="btn btn-primary px-4 rounded-pill" style="font-weight:700;"><i class="fas fa-save me-1"></i> Submit Registration</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CLIENT-SIDE DYNAMIC EXTRACTION ENGINE
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const stageFilter = document.getElementById("stageFilter");
    const container = document.getElementById("extractedUnitsContainer");
    const submitBtn = document.getElementById("submitContainer");
    const lblActiveStage = document.getElementById("lblActiveStage");

    if (stageFilter) {
        // Run extraction on load
        extractCurriculumUnits();

        // Bind change listener to re-extract on stage change
        stageFilter.addEventListener("change", extractCurriculumUnits);
    }

    // ──────────────────────────────────────────────────────────
    // AJAX CURRICULUM EXTRACTION CONTROLLER (Splits Stage to Year & Term)
    // ──────────────────────────────────────────────────────────
    function extractCurriculumUnits() {
        const stageVal = stageFilter.value; // e.g. "2.1"
        const parts = stageVal.split('.');
        const year = parts[0];
        const term = parts[1];

        // Update dynamic text label on card header
        lblActiveStage.textContent = stageVal;

        container.innerHTML = `
            <div class="text-center text-muted py-5">
                <div class="spinner-border text-primary mb-2" role="status"></div>
                <h6>Extracting curriculum units...</h6>
            </div>`;
        submitBtn.style.display = "none";

        fetch(`unit_registration.php?action=get_curriculum_units&year_of_study=${year}&term=${term}`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const units = data.units;
                    
                    if (units.length === 0) {
                        container.innerHTML = `
                            <div class="text-center text-muted py-5">
                                <i class="fas fa-folder-open fa-3x mb-2" style="color:#cbd5e1;"></i>
                                <h6>No curriculum mapping found</h6>
                                <p class="small">There are no units mapped inside your programme's curriculum for Stage ${stageVal}.</p>
                            </div>`;
                        return;
                    }

                    let html = '<div class="row g-3 mb-4">';
                    let hasOfferingsToRegister = false;

                    units.forEach(u => {
                        const isOffered = (u.unit_offering_id !== null);
                        const status = u.reg_status; // 'pending', 'approved', etc.
                        
                        let badgeHtml = '';
                        let checkboxHtml = '';
                        let selectClass = '';

                        if (isOffered) {
                            if (status === 'approved') {
                                badgeHtml = '<span class="badge bg-success" style="padding: 6px 12px; border-radius:6px;"><i class="fas fa-check-circle me-1"></i>Registered & Active</span>';
                                checkboxHtml = `<input type="checkbox" class="form-check-input premium-checkbox" disabled checked>`;
                                selectClass = 'selected-row';
                            } else if (status === 'pending') {
                                badgeHtml = '<span class="badge bg-warning text-dark" style="padding: 6px 12px; border-radius:6px; color:#c05621 !important; background:#ffebaf;"><i class="fas fa-spinner fa-spin me-1"></i>Pending Approval</span>';
                                checkboxHtml = `<input type="checkbox" class="form-check-input premium-checkbox" disabled checked>`;
                                selectClass = 'selected-row';
                            } else if (status === 'rejected') {
                                badgeHtml = '<span class="badge bg-danger" style="padding: 6px 12px; border-radius:6px;"><i class="fas fa-times-circle me-1"></i>Rejected</span>';
                                checkboxHtml = `<input type="checkbox" class="form-check-input premium-checkbox" name="unit_offerings[]" value="${u.unit_offering_id}" onchange="toggleSelectRow(this)">`;
                                hasOfferingsToRegister = true;
                            } else {
                                // Not registered yet, available to select!
                                badgeHtml = '<span class="badge bg-light text-primary border border-primary-subtle" style="background:#e0f2fe; color:#0369a1; padding: 6px 12px; border-radius:6px;">Available Class</span>';
                                checkboxHtml = `<input type="checkbox" class="form-check-input premium-checkbox" name="unit_offerings[]" value="${u.unit_offering_id}" onchange="toggleSelectRow(this)">`;
                                hasOfferingsToRegister = true;
                            }
                        } else {
                            badgeHtml = '<span class="badge bg-light text-secondary border border-secondary-subtle" style="padding: 6px 12px; border-radius:6px;"><i class="fas fa-ban me-1"></i>Not Offered</span>';
                            checkboxHtml = `<input type="checkbox" class="form-check-input premium-checkbox" disabled>`;
                        }

                        html += `
                            <div class="col-12">
                                <div class="curriculum-select-row ${selectClass}">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="form-check" style="font-size:1.1rem; padding-left:1.5em; margin:0;">
                                            ${checkboxHtml}
                                        </div>
                                        <div>
                                            <span class="badge bg-light text-dark font-monospace mb-1" style="font-size:0.7rem; border:1px solid #e2e8f0; font-weight:700; padding:4px 8px;">STAGE ${stageVal} &bull; ${u.unit_code}</span>
                                            <h6 class="mb-0" style="font-weight:700; color:#1e293b; font-size:0.92rem;">${escapeHtml(u.unit_title)}</h6>
                                            <small class="text-muted text-uppercase" style="font-size:0.65rem; font-weight:600;">Type: ${u.unit_type}</small>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        ${badgeHtml}
                                    </div>
                                </div>
                            </div>`;
                    });

                    html += '</div>';
                    container.innerHTML = html;

                    if (hasOfferingsToRegister) {
                        submitBtn.style.display = "block";
                    }

                } else {
                    container.innerHTML = `
                        <div class="alert alert-danger" style="border-radius:12px;">
                            <i class="fas fa-exclamation-circle me-2"></i>Error: ${data.message}
                        </div>`;
                }
            })
            .catch(() => {
                container.innerHTML = `
                    <div class="alert alert-danger" style="border-radius:12px;">
                        <i class="fas fa-exclamation-circle me-2"></i>Network error while communicating with academic server.
                    </div>`;
            });
    }

    // Dynamic selector highlighting
    window.toggleSelectRow = function(checkbox) {
        const row = checkbox.closest('.curriculum-select-row');
        if (checkbox.checked) {
            row.classList.add('selected-row');
        } else {
            row.classList.remove('selected-row');
        }
    };

    function escapeHtml(str) {
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
});
</script>

<?php 
// Include local student layout footer
include 'includes/footer.php'; 
?>