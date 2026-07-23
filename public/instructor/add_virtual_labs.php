<?php
// ══════════════════════════════════════════════════════════════
//  instructor/add_virtual_labs.php  –  Configure Virtual Lab (Add Form)
//  - Fully corrected paths, secure file uploaders, and AJAX
//  - Strictly limits selections to instructor's assigned units
//  - Generates strict JSON serializations for clinical simulation data
// ══════════════════════════════════════════════════════════════

$pageTitle = "Add Virtual Lab - TSMHS LMS";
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

        // Security check: Verify that this course actually belongs to this instructor (Anti-IDOR)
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
//  POST CONTROLLER: PROCESS VIRTUAL LAB CONFIGURATION SAVE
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
        $instructions = cleanStr($_POST['instructions'] ?? '');
        $labType = cleanStr($_POST['lab_type'] ?? 'simulation');
        $simulationUrl = cleanStr($_POST['simulation_url'] ?? '');

        // Collect and serialize dynamic simulation parameters to match DB comments
        $objectives = cleanStr($_POST['objectives'] ?? '');
        $procedure = cleanStr($_POST['procedure'] ?? '');
        $expectedResults = cleanStr($_POST['expected_results'] ?? '');
        $safety = cleanStr($_POST['safety_guidelines'] ?? '');

        $simDataArray = [
            'lab_type'          => $labType,
            'objectives'        => $objectives,
            'procedure'         => $procedure,
            'expected_results'  => $expectedResults,
            'safety_guidelines' => $safety
        ];
        $simulationDataJson = json_encode($simDataArray);

        $requiredEquipment = cleanStr($_POST['required_equipment'] ?? '');
        $maxScore = isset($_POST['max_score']) ? (float)$_POST['max_score'] : 100.00;
        $passingScore = isset($_POST['passing_score']) ? (float)$_POST['passing_score'] : 50.00;
        $duration = isset($_POST['duration']) && (int)$_POST['duration'] > 0 ? (int)$_POST['duration'] : null;
        $maxAttempts = isset($_POST['max_attempts']) && (int)$_POST['max_attempts'] > 0 ? (int)$_POST['max_attempts'] : null;
        $isPublished = isset($_POST['is_published']) ? 1 : 0;

        // Validation checks
        if ($courseId <= 0) {
            throw new Exception("Please select an assigned class unit.");
        }
        if ($title === '') {
            throw new Exception("Virtual lab title is required.");
        }
        if ($maxScore <= 0) {
            throw new Exception("Maximum score must be greater than 0.");
        }
        if ($passingScore < 0 || $passingScore > $maxScore) {
            throw new Exception("Passing score must be between 0.00 and $maxScore.");
        }

        // Security check: Verify that this course belongs to this instructor
        $checkCourse = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $checkCourse->execute([$courseId, $instructorId]);
        if ((int)$checkCourse->fetchColumn() === 0) {
            throw new Exception("Unauthorized course selection.");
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
            INSERT INTO virtual_labs (
                course_id, module_id, title, description, instructions, lab_type,
                simulation_url, simulation_data, required_equipment, safety_guidelines,
                max_score, passing_score, duration, max_attempts, is_published
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $courseId, $moduleId, $title, $description, $instructions, $labType,
            ($simulationUrl === '' ? null : $simulationUrl), $simulationDataJson, 
            ($requiredEquipment === '' ? null : $requiredEquipment), ($safety === '' ? null : $safety),
            $maxScore, $passingScore, $duration, $maxAttempts, $isPublished
        ]);

        $_SESSION['flash_msg'] = "Virtual Lab '$title' configured successfully!";
        $_SESSION['flash_type'] = "success";
        header("Location: virtual_labs.php");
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
                <h5><i class="fas fa-plus-circle me-2"></i>Configure New Virtual Lab</h5>
                <p class="text-muted small mb-0">Assemble an interactive medical simulation workspace, define procedures, and set grading criteria</p>
            </div>
            <a href="virtual_labs.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to Virtual Labs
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
            <form id="createLabForm" method="POST" action="add_virtual_labs.php">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="action" value="create_lab">

                <!-- Section 1: Academic Scope -->
                <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;"><i class="fas fa-graduation-cap me-2"></i>Academic Mapping</h6>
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
                        <label class="form-label font-weight-bold">Simulation Type *</label>
                        <select class="form-select" name="lab_type" required>
                            <option value="simulation" selected>Clinical Simulation (Procedural)</option>
                            <option value="interactive">Interactive System Guide</option>
                            <option value="video_guided">Video-Guided Demonstration</option>
                            <option value="assessment">Practical Clinical Assessment</option>
                        </select>
                    </div>
                </div>

                <!-- Section 2: Core Parameters -->
                <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;"><i class="fas fa-sliders-h me-2"></i>Lab Configurations</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-8">
                        <label class="form-label font-weight-bold">Lab Title *</label>
                        <input class="form-control" name="title" maxlength="255" required placeholder="e.g., Aseptic Hand Prep & Surgical Scrubbing Simulation">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label font-weight-bold">Max Score *</label>
                        <input type="number" class="form-control font-weight-bold text-success" name="max_score" id="totalMarks" min="1" value="100.00" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label font-weight-bold">Passing Score *</label>
                        <input type="number" class="form-control" name="passing_score" id="passingMarks" min="0" value="50.00" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Estimated Duration (Minutes)</label>
                        <input type="number" class="form-control" name="duration" min="1" placeholder="e.g. 45 (Empty if untimed)">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Maximum Allowed Run Attempts</label>
                        <input type="number" class="form-control" name="max_attempts" min="1" placeholder="e.g. 3 (Empty if unlimited)">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Lab Overview / Clinical Background Summary</label>
                        <textarea class="form-control" name="description" rows="2" placeholder="Describe the background clinical scenario for this lab..."></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Student Instructions & Procedural Workflows</label>
                        <textarea class="form-control" name="instructions" rows="2" placeholder="List step-by-step instructions for the student to complete inside the simulator..."></textarea>
                    </div>
                </div>

                <!-- Section 3: Simulation Parameters -->
                <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;"><i class="fas fa-flask me-2"></i>Simulation Parameters</h6>
                <div class="row g-3 mb-4">
                    <div class="col-12">
                        <label class="form-label">Simulation URL (External simulator sandbox link)</label>
                        <input class="form-control font-monospace" name="simulation_url" placeholder="https://virtual-clinics.edu/sim/scrubbing-procedure">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Learning Objectives</label>
                        <textarea class="form-control" name="objectives" rows="3" placeholder="Objective 1: Achieve sterile surgical state...&#10;Objective 2: Master friction durations..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Clinical Procedure Steps</label>
                        <textarea class="form-control" name="procedure" rows="3" placeholder="Step 1: Open sterile brush pack...&#10;Step 2: Clean subungual areas with nail pick..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Expected Results & Evaluation Benchmarks</label>
                        <textarea class="form-control" name="expected_results" rows="2" placeholder="Detail the optimal sterile parameters expected upon completion..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Safety Guidelines & Sterile Protocols</label>
                        <textarea class="form-control" name="safety_guidelines" rows="2" placeholder="e.g., Hold hands above elbow level at all times to prevent sterile compromise..."></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Required Lab Equipment & Sterile Packs</label>
                        <textarea class="form-control" name="required_equipment" rows="2" placeholder="e.g., Chlorhexidine gluconate scrub brush, sterile drying towels, protective gown pack..."></textarea>
                    </div>
                </div>

                <!-- Action Controls Row -->
                <div class="row g-3 pt-3 border-top align-items-center">
                    <div class="col-md-6">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_published" id="is_published" checked value="1">
                            <label class="form-check-label font-weight-bold text-success" for="is_published">Publish Immediately (Draft if off)</label>
                        </div>
                    </div>
                    <div class="col-md-6 text-end">
                        <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> Save Lab Setup</button>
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
    const totalMarksInput = document.getElementById("totalMarks");
    const passingMarksInput = document.getElementById("passingMarks");
    
    // --- 1. DYNAMIC AJAX COURSE MODULES LOADER ---
    courseSelect.addEventListener("change", function () {
        const courseId = this.value;
        if (!courseId) {
            moduleSelect.innerHTML = '<option value="">-- Select a unit first --</option>';
            moduleSelect.disabled = true;
            return;
        }

        moduleSelect.innerHTML = '<option value="">Loading Modules...</option>';
        moduleSelect.disabled = true;

        fetch(`add_virtual_labs.php?action=get_modules&course_id=${courseId}`)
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

    // --- 2. DYNAMIC VALUE SANITY CHECKERS ---
    totalMarksInput.addEventListener("change", function() {
        const total = parseFloat(this.value) || 100;
        if (total <= 0) this.value = 100;
        if (parseFloat(passingMarksInput.value) > total) passingMarksInput.value = total;
    });

    passingMarksInput.addEventListener("change", function() {
        const total = parseFloat(totalMarksInput.value) || 100;
        const passing = parseFloat(this.value) || 0;
        if (passing < 0) this.value = 0;
        if (passing > total) this.value = total;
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