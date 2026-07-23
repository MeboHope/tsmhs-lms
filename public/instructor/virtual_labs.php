<?php
// ══════════════════════════════════════════════════════════════
//  instructor/virtual_labs.php  –  Virtual Clinical Labs Registry
//  - Displays, edits, and deletes virtual labs for active units
//  - Secure edit modal with complete CSRF and AJAX bindings
//  - Links directly to the dedicated add_virtual_labs.php page
//  - Strictly limits selections to instructor's assigned units
// ══════════════════════════════════════════════════════════════

$pageTitle = "Virtual Labs - TSMHS LMS";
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
//  DYNAMIC AJAX LISTENER: FETCH LAB DETAILS FOR EDIT BINDING
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] === 'get_lab_details') {
    header('Content-Type: application/json');
    try {
        $labId = isset($_GET['lab_id']) ? (int)$_GET['lab_id'] : 0;

        // Security check: Verify that this lab belongs to the instructor
        $chk = $db->prepare("
            SELECT COUNT(*) 
            FROM virtual_labs vl
            JOIN courses c ON c.id = vl.course_id
            WHERE vl.id = ? AND c.instructor_id = ?
        ");
        $chk->execute([$labId, $instructorId]);
        if ((int)$chk->fetchColumn() === 0) {
            throw new Exception("Unauthorized access.");
        }

        $stmt = $db->prepare("SELECT * FROM virtual_labs WHERE id = ? LIMIT 1");
        $stmt->execute([$labId]);
        $lab = $stmt->fetch(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'lab' => $lab]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: UPDATE & DELETE ACTIONS
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');

        // ──────────────────────────────────────────────────
        // Action 1: UPDATE VIRTUAL LAB
        // ──────────────────────────────────────────────────
        if ($action === 'update_lab') {
            $labId = isset($_POST['lab_id']) ? (int)$_POST['lab_id'] : 0;
            $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;
            $moduleId = isset($_POST['module_id']) && (int)$_POST['module_id'] > 0 ? (int)$_POST['module_id'] : null;
            $title = cleanStr($_POST['title'] ?? '');
            $description = cleanStr($_POST['description'] ?? '');
            $instructions = cleanStr($_POST['instructions'] ?? '');
            $labType = cleanStr($_POST['lab_type'] ?? 'simulation');
            $simulationUrl = cleanStr($_POST['simulation_url'] ?? '');
            
            // Re-serialize dynamic parameters
            $objectives = cleanStr($_POST['objectives'] ?? '');
            $procedure = cleanStr($_POST['procedure'] ?? '');
            $safety = cleanStr($_POST['safety_guidelines'] ?? '');
            
            $simDataArray = [
                'lab_type' => $labType,
                'objectives' => $objectives,
                'procedure' => $procedure,
                'expected_results' => cleanStr($_POST['expected_results'] ?? ''),
                'safety_guidelines' => $safety
            ];
            $simulationDataJson = json_encode($simDataArray);

            $requiredEquipment = cleanStr($_POST['required_equipment'] ?? '');
            $maxScore = isset($_POST['max_score']) ? (float)$_POST['max_score'] : 100.00;
            $passingScore = isset($_POST['passing_score']) ? (float)$_POST['passing_score'] : 50.00;
            $duration = isset($_POST['duration']) && (int)$_POST['duration'] > 0 ? (int)$_POST['duration'] : null;
            $maxAttempts = isset($_POST['max_attempts']) && (int)$_POST['max_attempts'] > 0 ? (int)$_POST['max_attempts'] : null;
            $isPublished = isset($_POST['is_published']) ? 1 : 0;

            if ($labId <= 0 || $courseId <= 0) {
                throw new Exception("Invalid parameters selected.");
            }
            if ($title === '') {
                throw new Exception("Virtual lab title cannot be empty.");
            }

            // Security check: Verify lab belongs to this instructor
            $checkLab = $db->prepare("
                SELECT COUNT(*) 
                FROM virtual_labs vl
                JOIN courses c ON c.id = vl.course_id
                WHERE vl.id = ? AND c.instructor_id = ?
            ");
            $checkLab->execute([$labId, $instructorId]);
            if ((int)$checkLab->fetchColumn() === 0) {
                throw new Exception("Access Denied: Lab not found or unauthorized access.");
            }

            // Security check: Verify course ownership
            $checkCourse = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
            $checkCourse->execute([$courseId, $instructorId]);
            if ((int)$checkCourse->fetchColumn() === 0) {
                throw new Exception("Access Denied: Unauthorized course selection.");
            }

            $sql = "
                UPDATE virtual_labs 
                SET course_id = ?, module_id = ?, title = ?, description = ?, instructions = ?, lab_type = ?,
                    simulation_url = ?, simulation_data = ?, required_equipment = ?, safety_guidelines = ?,
                    max_score = ?, passing_score = ?, duration = ?, max_attempts = ?, is_published = ?
                WHERE id = ?
                LIMIT 1
            ";
            $stmt = $db->prepare($sql);
            $stmt->execute([
                $courseId, $moduleId, $title, $description, $instructions, $labType,
                ($simulationUrl === '' ? null : $simulationUrl), $simulationDataJson, 
                ($requiredEquipment === '' ? null : $requiredEquipment), ($safety === '' ? null : $safety),
                $maxScore, $passingScore, $duration, $maxAttempts, $isPublished, $labId
            ]);

            $_SESSION['flash_msg'] = "Virtual Lab '$title' updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: virtual_labs.php");
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action 2: DELETE VIRTUAL LAB
        // ──────────────────────────────────────────────────
        elseif ($action === 'delete_lab') {
            $id = isset($_POST['lab_id']) ? (int)$_POST['lab_id'] : 0;

            // Security check: Verify lab ownership
            $checkLab = $db->prepare("
                SELECT COUNT(*) 
                FROM virtual_labs vl
                JOIN courses c ON c.id = vl.course_id
                WHERE vl.id = ? AND c.instructor_id = ?
            ");
            $checkLab->execute([$id, $instructorId]);
            if ((int)$checkLab->fetchColumn() === 0) {
                throw new Exception("Access Denied: Lab not found or unauthorized access.");
            }

            $stmt = $db->prepare("DELETE FROM virtual_labs WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);

            $_SESSION['flash_msg'] = "Virtual Lab purged successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: virtual_labs.php");
            exit();
        }
    } catch (Exception $e) {
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// Fetch dynamic Session Flash Messages
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH ALL LABS & ASSIGNED CLASSES
// ══════════════════════════════════════════════════════════════

// Fetch assigned units classes for selection dropdowns inside the Edit Modal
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

// Fetch virtual labs configured by this instructor
$sql = "
    SELECT 
      vl.id AS lab_id,
      vl.title,
      vl.description,
      vl.lab_type,
      vl.max_score,
      vl.passing_score,
      vl.duration,
      vl.is_published,
      vl.created_at,
      vl.course_id,
      u.code AS unit_code,
      u.title AS unit_title,
      (SELECT COUNT(*) FROM lab_attempts WHERE lab_id = vl.id AND status = 'completed') AS total_attempts
    FROM virtual_labs vl
    JOIN courses c ON c.id = vl.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC, vl.created_at DESC
";
$stmt = $db->prepare($sql);
$stmt->execute([$instructorId]);
$labs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-flask me-2"></i>My Virtual Clinical Labs</h5>
                <p class="text-muted small mb-0">Build interactive simulations, configure clinical task sheets, safety protocols, and track student completion runs</p>
            </div>
            <!-- FIXED: Direct, clean link pointing to the dedicated configuration page -->
            <a href="add_virtual_labs.php" class="btn btn-primary btn-sm">
                <i class="fas fa-plus me-1"></i> Configure Virtual Lab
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

            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Unit Target</th>
                            <th>Lab Title / Type</th>
                            <th>Max Score Threshold</th>
                            <th>Active Attempts</th>
                            <th>Status</th>
                            <th>Date Created</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($labs as $l): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($l['unit_code']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($l['unit_title']); ?></small>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($l['title']); ?></strong>
                                    <br><span class="badge bg-light text-dark border text-uppercase" style="font-size:0.65rem;"><?php echo htmlspecialchars($l['lab_type']); ?></span>
                                </td>
                                <td>
                                    <strong><?php echo number_format($l['max_score'], 1); ?> Marks</strong>
                                    <br><small class="text-muted">Pass: <?php echo number_format($l['passing_score'], 1); ?> marks</small>
                                </td>
                                <td>
                                    <?php if ($l['total_attempts'] > 0): ?>
                                        <span class="badge bg-light text-primary font-weight-bold border"><i class="fas fa-flask me-1"></i><?php echo (int)$l['total_attempts']; ?> runs</span>
                                    <?php else: ?>
                                        <span class="text-muted small">No completions</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($l['is_published']): ?>
                                        <span class="badge bg-success">Published</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Draft</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($l['created_at'])); ?></td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <!-- Edit Trigger Button (AJAX-fed dynamic modal) -->
                                        <button class="btn btn-sm btn-outline-primary edit-btn" data-id="<?php echo $l['lab_id']; ?>">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <!-- Delete Virtual Lab Button -->
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this virtual lab? All student completion reports, simulation logs, and scores will be purged. This action cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="delete_lab">
                                            <input type="hidden" name="lab_id" value="<?php echo $l['lab_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Virtual Lab">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($labs)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No active virtual labs found inside your catalog. Click "Configure Virtual Lab" to configure your first simulation.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  EDIT MODAL (Form bounds structurally unified)
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Edit Virtual Lab</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="max-height: 480px; overflow-y: auto;">
        <div id="modalAlertPlaceholder" class="small text-danger"></div>
        <form id="editForm" method="POST" action="virtual_labs.php">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="action" value="update_lab">
          <input type="hidden" name="lab_id" id="edit_lab_id">

          <!-- Section 1: Academic Scope -->
          <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;">Academic Mapping</h6>
          <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label font-weight-bold">Target Unit Class *</label>
                <select class="form-select" name="course_id" id="editCourseSelect" required>
                    <?php foreach ($myCourses as $mc): ?>
                        <option value="<?php echo $mc['course_id']; ?>">[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Course Module</label>
                <select class="form-select" name="module_id" id="editModuleSelect">
                    <!-- Loaded dynamically by JS -->
                </select>
            </div>
          </div>

          <!-- Section 2: Lab Parameters -->
          <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;">Lab Parameters</h6>
          <div class="row g-3 mb-4">
            <div class="col-md-8">
              <label class="form-label font-weight-bold">Lab Title *</label>
              <input class="form-control" name="title" id="edit_title" maxlength="255" required>
            </div>
            <div class="col-md-4">
              <label class="form-label font-weight-bold">Lab Type *</label>
              <select class="form-select" name="lab_type" id="edit_lab_type" required>
                <option value="simulation">Clinical Simulation</option>
                <option value="interactive">Interactive Guide</option>
                <option value="video_guided">Video-Guided</option>
                <option value="assessment">Practical Assessment</option>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label font-weight-bold">Max Score *</label>
              <input type="number" class="form-control font-weight-bold text-success" name="max_score" id="edit_max" min="1" required>
            </div>
            <div class="col-md-3">
              <label class="form-label font-weight-bold">Passing Score *</label>
              <input type="number" class="form-control" name="passing_score" id="edit_pass" min="0" required>
            </div>
            <div class="col-md-3">
              <label class="form-label">Duration (Mins)</label>
              <input type="number" class="form-control" name="duration" id="edit_duration" min="1">
            </div>
            <div class="col-md-3">
              <label class="form-label">Max Attempts</label>
              <input type="number" class="form-control" name="max_attempts" id="edit_attempts" min="1">
            </div>
            <div class="col-12">
              <label class="form-label">Lab Overview / Summary</label>
              <textarea class="form-control" name="description" id="edit_desc" rows="2"></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">Student Instructions</label>
              <textarea class="form-control" name="instructions" id="edit_instructions" rows="2"></textarea>
            </div>
          </div>

          <!-- Section 3: Simulation Framework -->
          <h6 class="text-primary border-bottom pb-2 mb-3" style="font-weight: 700;">Simulation Framework</h6>
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label">Simulation URL</label>
              <input class="form-control font-monospace" name="simulation_url" id="edit_sim_url">
            </div>
            <div class="col-md-6">
              <label class="form-label">Learning Objectives</label>
              <textarea class="form-control" name="objectives" id="edit_objectives" rows="3"></textarea>
            </div>
            <div class="col-md-6">
              <label class="form-label">Clinical Procedure Steps</label>
              <textarea class="form-control" name="procedure" id="edit_procedure" rows="3"></textarea>
            </div>
            <div class="col-md-6">
              <label class="form-label">Expected Results / Evaluation Benchmarks</label>
              <textarea class="form-control" name="expected_results" id="edit_expected_results" rows="2"></textarea>
            </div>
            <div class="col-md-6">
              <label class="form-label">Safety Guidelines & Sterile Protocols</label>
              <textarea class="form-control" name="safety_guidelines" id="edit_safety" rows="2"></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">Required Lab Equipment</label>
              <textarea class="form-control" name="required_equipment" id="edit_equipment" rows="2"></textarea>
            </div>
            <div class="col-12 pt-2">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_published" id="edit_published" value="1">
                    <label class="form-check-label font-weight-bold text-success" for="edit_published">Published</label>
                </div>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <!-- Linked using HTML5 forms standard -->
        <button type="submit" form="editForm" class="btn btn-primary">Save Changes</button>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL BINDING & DEPENDENT SELECTORS AJAX SCRIPTS
══════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    const editMax = document.getElementById("edit_max");
    const editPass = document.getElementById("edit_pass");

    // Dynamic slider limits check for edit modal
    editMax.addEventListener("change", function() {
        const maxVal = parseFloat(this.value) || 100;
        if (maxVal <= 0) this.value = 100;
        if (parseFloat(editPass.value) > maxVal) editPass.value = maxVal;
    });
    editPass.addEventListener("change", function() {
        const maxVal = parseFloat(editMax.value) || 100;
        const passVal = parseFloat(this.value) || 0;
        if (passVal < 0) this.value = 0;
        if (passVal > maxVal) this.value = maxVal;
    });

    // ──────────────────────────────────────────────────────────
    // DYNAMIC CASCADING MODULE SELECTORS (EDIT FORM)
    // ──────────────────────────────────────────────────────────
    const editCourseSelect = document.getElementById("editCourseSelect");
    const editModuleSelect = document.getElementById("editModuleSelect");

    editCourseSelect.addEventListener("change", function() {
        resolveModules(this.value, editModuleSelect);
    });

    function resolveModules(courseId, selectTarget, preselectedValue = null) {
        if (!courseId) {
            selectTarget.innerHTML = '<option value="">-- Select a unit first --</option>';
            selectTarget.disabled = true;
            return;
        }

        selectTarget.innerHTML = '<option value="">Loading Modules...</option>';
        selectTarget.disabled = true;

        fetch(`virtual_labs.php?action=get_modules&course_id=${courseId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    let html = '<option value="">-- Optional Module --</option>';
                    data.modules.forEach(m => {
                        const selected = (preselectedValue && parseInt(m.id) === parseInt(preselectedValue)) ? 'selected' : '';
                        html += `<option value="${m.id}" ${selected}>${escapeHtml(m.title)}</option>`;
                    });
                    selectTarget.innerHTML = html;
                    selectTarget.disabled = false;
                } else {
                    selectTarget.innerHTML = '<option value="">Could not load modules</option>';
                }
            })
            .catch(() => {
                selectTarget.innerHTML = '<option value="">Network error</option>';
            });
    }

    // ──────────────────────────────────────────────────────────
    // EDIT TRIGGER BINDER: FETCH LAB METRICS & UNPACK JSON DATA
    // ──────────────────────────────────────────────────────────
    document.querySelectorAll(".edit-btn").forEach(btn => {
        btn.addEventListener("click", function() {
            const labId = this.getAttribute("data-id");
            const alertPlaceholder = document.getElementById("modalAlertPlaceholder");
            alertPlaceholder.textContent = ""; // Clear errors

            fetch(`virtual_labs.php?action=get_lab_details&lab_id=${labId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const l = data.lab;
                        
                        // Parse JSON simulation data safely
                        let simData = {};
                        try {
                            simData = JSON.parse(l.simulation_data || '{}');
                        } catch (err) {
                            simData = {};
                        }

                        // Populate base parameters
                        document.getElementById("edit_lab_id").value = l.id;
                        document.getElementById("editCourseSelect").value = l.course_id;
                        document.getElementById("edit_title").value = l.title;
                        document.getElementById("edit_lab_type").value = l.lab_type;
                        document.getElementById("edit_max").value = l.max_score;
                        document.getElementById("edit_pass").value = l.passing_score;
                        document.getElementById("edit_duration").value = l.duration || "";
                        document.getElementById("edit_attempts").value = l.max_attempts || "";
                        document.getElementById("edit_desc").value = l.description || "";
                        document.getElementById("edit_instructions").value = l.instructions || "";

                        // Populate simulation parameters
                        document.getElementById("edit_sim_url").value = l.simulation_url || "";
                        document.getElementById("edit_objectives").value = simData.objectives || "";
                        document.getElementById("edit_procedure").value = simData.procedure || "";
                        document.getElementById("edit_expected_results").value = simData.expected_results || "";
                        document.getElementById("edit_safety").value = l.safety_guidelines || "";
                        document.getElementById("edit_equipment").value = l.required_equipment || "";

                        document.getElementById("edit_published").checked = (parseInt(l.is_published) === 1);

                        // Load and resolve modules dynamically for edit form
                        resolveModules(l.course_id, editModuleSelect, l.module_id);

                        // Launch Bootstrap Modal
                        const editModalEl = document.getElementById("editModal");
                        const modal = bootstrap.Modal.getOrCreateInstance(editModalEl);
                        modal.show();

                    } else {
                        alert("Could not load details: " + data.message);
                    }
                })
                .catch(() => {
                    alert("Network error while loading lab details.");
                });
        });
    });

    function escapeHtml(str) {
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>