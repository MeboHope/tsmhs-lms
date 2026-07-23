<?php
// ══════════════════════════════════════════════════════════════
//  instructor/add_case_study.php  –  Create New Clinical Case Study
//  - Dynamic AJAX cascading dropdowns for module catalog select
//  - Complete clinical diagnostics field mapping (History, Lab, Imaging)
//  - Secure parameter sanitization, routes, and CSRF token bounds
//  - Automatic JSON serialization of differential diagnoses list
//  - Restricts operations strictly to instructor's allocated units
// ══════════════════════════════════════════════════════════════

$pageTitle = "Add Case Study - TSMHS LMS";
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

// ══════════════════════════════════════════════════════════════
//  DYNAMIC AJAX LISTENER: FETCH MODULES ON UNIT SELECT
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] === 'get_modules') {
    header('Content-Type: application/json');
    try {
        $courseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

        // Security check: Verify that this course actually belongs to this instructor
        $chk = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $chk->execute([$courseId, $instructorId]);
        if ((int)$chk->fetchColumn() === 0) {
            throw new Exception("Unauthorized access.");
        }

        $stmt = $db->prepare("SELECT id, title FROM course_modules WHERE course_id = ? AND is_published = 1 ORDER BY sort_order ASC");
        $stmt->execute([$courseId]);
        $modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'modules' => $modules
        ]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS CASE STUDY INSERTION
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;
        $moduleId = isset($_POST['module_id']) && (int)$_POST['module_id'] > 0 ? (int)$_POST['module_id'] : null;
        $title = cleanStr($_POST['title'] ?? '');
        $description = cleanStr($_POST['description'] ?? '');
        $difficultyLevel = cleanStr($_POST['difficulty_level'] ?? 'intermediate');

        // Demographics
        $patientName = cleanStr($_POST['patient_name'] ?? '');
        $patientAge = isset($_POST['patient_age']) && $_POST['patient_age'] !== '' ? (int)$_POST['patient_age'] : null;
        $patientGender = cleanStr($_POST['patient_gender'] ?? 'other');

        // Clinical Evaluation fields
        $patientHistory = cleanStr($_POST['patient_history'] ?? '');
        $presentingSymptoms = cleanStr($_POST['presenting_symptoms'] ?? '');
        $physicalExamination = cleanStr($_POST['physical_examination'] ?? '');
        $labResults = cleanStr($_POST['lab_results'] ?? '');
        $imagingResults = cleanStr($_POST['imaging_results'] ?? '');
        $diagnosis = cleanStr($_POST['diagnosis'] ?? '');
        $treatment = cleanStr($_POST['treatment'] ?? '');
        $followUp = cleanStr($_POST['follow_up'] ?? '');
        $learningObjectives = cleanStr($_POST['learning_objectives'] ?? '');
        $references = cleanStr($_POST['references'] ?? '');

        // Differential Diagnoses (Exploded and JSON-Serialized to honor database comment)
        $diffInput = cleanStr($_POST['differential_diagnoses'] ?? '');
        $diffArray = ($diffInput !== '') ? array_map('cleanStr', explode(',', $diffInput)) : [];
        $differentialDiagnosesJson = !empty($diffArray) ? json_encode($diffArray) : null;

        // Scoring & Controls
        $maxScore = isset($_POST['max_score']) ? (float)$_POST['max_score'] : 100.00;
        $timeLimit = isset($_POST['time_limit']) && (int)$_POST['time_limit'] > 0 ? (int)$_POST['time_limit'] : null;
        $isPublished = isset($_POST['is_published']) ? 1 : 0;

        // Validation Checks
        if ($courseId <= 0) {
            throw new Exception("Please select an assigned class unit.");
        }
        if ($title === '') {
            throw new Exception("Case Study title is required.");
        }
        if ($maxScore <= 0) {
            throw new Exception("Maximum score must be greater than 0.");
        }
        if ($patientAge !== null && ($patientAge < 0 || $patientAge > 130)) {
            throw new Exception("Please enter a realistic patient age (0 - 130).");
        }

        // Security check: Verify that this course belongs to this instructor (Anti-IDOR)
        $checkCourse = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $checkCourse->execute([$courseId, $instructorId]);
        if ((int)$checkCourse->fetchColumn() === 0) {
            throw new Exception("Unauthorized unit selection.");
        }

        // Verify module ownership if selected
        if ($moduleId !== null) {
            $checkMod = $db->prepare("SELECT COUNT(*) FROM course_modules WHERE id = ? AND course_id = ?");
            $checkMod->execute([$moduleId, $courseId]);
            if ((int)$checkMod->fetchColumn() === 0) {
                throw new Exception("Invalid module selected.");
            }
        }

        // Execute Database Insertion
        $sql = "
            INSERT INTO case_studies (
                course_id, module_id, title, description, difficulty_level,
                patient_name, patient_age, patient_gender, patient_history, presenting_symptoms,
                physical_examination, lab_results, imaging_results, diagnosis, differential_diagnoses,
                treatment, follow_up, learning_objectives, `references`, max_score, time_limit, is_published
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $courseId, $moduleId, $title, $description, $difficultyLevel,
            ($patientName === '' ? null : $patientName), $patientAge, $patientGender, 
            ($patientHistory === '' ? null : $patientHistory), ($presentingSymptoms === '' ? null : $presentingSymptoms),
            ($physicalExamination === '' ? null : $physicalExamination), ($labResults === '' ? null : $labResults),
            ($imagingResults === '' ? null : $imagingResults), ($diagnosis === '' ? null : $diagnosis),
            $differentialDiagnosesJson, ($treatment === '' ? null : $treatment), ($followUp === '' ? null : $followUp),
            ($learningObjectives === '' ? null : $learningObjectives), ($references === '' ? null : $references),
            $maxScore, $timeLimit, $isPublished
        ]);

        $_SESSION['flash_msg'] = "Clinical Case Study '$title' added successfully!";
        $_SESSION['flash_type'] = "success";
        header("Location: case_studies.php");
        exit();

    } catch (Exception $e) {
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: ASSIGNED CLASSES
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT c.id AS course_id, c.title AS course_title, u.code AS unit_code
    FROM courses c
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC
");
$stmt->execute([$instructorId]);
$myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-plus-circle me-2"></i>Create Clinical Case Study</h5>
                <p class="text-muted small mb-0">Build an interactive patient care scenario, specify clinical charts, and assign medical evaluation criteria</p>
            </div>
            <a href="case_studies.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to Catalog
            </a>
        </div>
        <div class="card-body">
            
            <!-- Alert Banner System -->
            <?php if ($msg !== ''): ?>
                <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($msg); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Form Frame (Form bounds structurally unified) -->
            <form id="createCaseForm" method="POST" action="add_case_study.php">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <!-- SECTION 1: Academic Scope -->
                <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;"><i class="fas fa-graduation-cap me-2"></i>Classroom Mapping</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label font-weight-bold">Assigned Unit Class *</label>
                        <select class="form-select" name="course_id" id="courseSelect" required>
                            <option value="">-- Choose Unit --</option>
                            <?php foreach ($myCourses as $mc): ?>
                                <option value="<?php echo $mc['course_id']; ?>">[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Course Module</label>
                        <select class="form-select" name="module_id" id="moduleSelect" disabled>
                            <option value="">-- Select a unit first --</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label font-weight-bold">Difficulty Level *</label>
                        <select class="form-select" name="difficulty_level" required>
                            <option value="beginner">Beginner (Basic Diagnostics)</option>
                            <option value="intermediate" selected>Intermediate (Complex Assessments)</option>
                            <option value="advanced">Advanced (Critical Multi-Pathologies)</option>
                        </select>
                    </div>
                </div>

                <!-- SECTION 2: General Case Metadata -->
                <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;"><i class="fas fa-notes-medical me-2"></i>General Case Information</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-8">
                        <label class="form-label font-weight-bold">Case Study Title *</label>
                        <input class="form-control" name="title" maxlength="255" required placeholder="e.g. Type II Diabetes Mellitus with Ketoacidosis Presentation">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Max Score *</label>
                        <input type="number" class="form-control font-weight-bold text-success" name="max_score" min="1" step="0.5" value="100.00" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Time Limit (Mins)</label>
                        <input type="number" class="form-control" name="time_limit" min="1" placeholder="Untimed">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Case Study Overview / Learning Summary</label>
                        <textarea class="form-control" name="description" rows="2" placeholder="Brief executive summary of patient presentation and expected student diagnostic path..."></textarea>
                    </div>
                </div>

                <!-- SECTION 3: Patient Demographics -->
                <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;"><i class="fas fa-id-card-alt me-2"></i>Fictional Patient Demographics</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label">Patient Pseudonym / Alias</label>
                        <input class="form-control" name="patient_name" maxlength="100" placeholder="e.g. Patient John Doe">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Patient Age (Years)</label>
                        <input type="number" class="form-control" name="patient_age" min="0" max="130" placeholder="e.g. 54">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Patient Biological Gender</label>
                        <select class="form-select" name="patient_gender">
                            <option value="other">Not Disclosed</option>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                        </select>
                    </div>
                </div>

                <!-- SECTION 4: Clinical Charts Data -->
                <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;"><i class="fas fa-vials me-2"></i>Clinical Evaluation Charts</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label">Patient Presenting History</label>
                        <textarea class="form-control" name="patient_history" rows="3" placeholder="Primary presenting complaints, social background, prior medical histories..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Active Presenting Symptoms</label>
                        <textarea class="form-control" name="presenting_symptoms" rows="3" placeholder="Symptom list, severity thresholds, onset parameters..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Physical Examination Details</label>
                        <textarea class="form-control" name="physical_examination" rows="3" placeholder="Vitals, auscultation metrics, systemic exam outcomes..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Laboratory Diagnostic Results</label>
                        <textarea class="form-control" name="lab_results" rows="3" placeholder="e.g. Blood panel, urinalysis, serum chemistry values..."></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Imaging Diagnostic Results</label>
                        <textarea class="form-control" name="imaging_results" rows="2" placeholder="X-Ray, MRI, CT Scan, ultrasound reports if applicable..."></textarea>
                    </div>
                </div>

                <!-- SECTION 5: Resolution, Diagnostics & Learning Paths -->
                <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;"><i class="fas fa-stethoscope me-2"></i>Clinical Diagnostic Path & Resolution</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label font-weight-bold">Primary Target Diagnosis *</label>
                        <textarea class="form-control border-success" name="diagnosis" rows="2" placeholder="The core clinical diagnosis students must identify..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Differential Diagnoses (Comma-separated list) *</label>
                        <textarea class="form-control" name="differential_diagnoses" rows="2" placeholder="e.g., Diabetic Ketoacidosis, Hyperosmolar Nonketotic State, Hypoglycemia"></textarea>
                        <div class="form-text text-muted">A comma-separated list. This is automatically serialized to a JSON array on save.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Formulated Treatment Plan</label>
                        <textarea class="form-control" name="treatment" rows="2" placeholder="Therapeutics, dietary interventions, medication charts..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Follow-up Protocols & Prognosis</label>
                        <textarea class="form-control" name="follow_up" rows="2" placeholder="Outpatient tracking guidelines, monitoring intervals..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Case Study Learning Objectives</label>
                        <textarea class="form-control" name="learning_objectives" rows="2" placeholder="Objectives students will be assessed against..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Medical Literature References / Citations</label>
                        <textarea class="form-control" name="references" rows="2" placeholder="Citations from WHO, Lancet, JAMA, etc. supporting the clinical pathway..."></textarea>
                    </div>
                </div>

                <!-- Action Controls Row -->
                <div class="row g-3 pt-3 border-top align-items-center">
                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_published" id="is_published" checked value="1">
                            <label class="form-check-label font-weight-bold text-success" for="is_published">Publish Now (Draft if off)</label>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> Save Case Study</button>
                    </div>
                </div>
            </form>

        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CLIENT-SIDE INTERACTIVE DYNAMIC MODULES RESOLVER
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const courseSelect = document.getElementById("courseSelect");
    const moduleSelect = document.getElementById("moduleSelect");
    
    // --- DYNAMIC AJAX COURSE MODULES LOADER ---
    courseSelect.addEventListener("change", function () {
        const courseId = this.value;
        if (!courseId) {
            moduleSelect.innerHTML = '<option value="">-- Select a unit first --</option>';
            moduleSelect.disabled = true;
            return;
        }

        moduleSelect.innerHTML = '<option value="">Loading Modules...</option>';
        moduleSelect.disabled = true;

        fetch(`add_case_study.php?action=get_modules&course_id=${courseId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    let html = '<option value="">-- Optional Module --</option>';
                    data.modules.forEach(m => {
                        html += `<option value="${m.id}">${escapeHtml(m.title)}</option>`;
                    });
                    moduleSelect.innerHTML = html;
                    moduleSelect.disabled = false;
                } else {
                    moduleSelect.innerHTML = '<option value="">Could not load modules</option>';
                }
            })
            .catch(() => {
                moduleSelect.innerHTML = '<option value="">Network error</option>';
            });
    });

    // Helper to sanitize AJAX string outputs
    function escapeHtml(str) {
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>