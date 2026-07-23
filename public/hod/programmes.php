<?php
// ══════════════════════════════════════════════════════════════
//  hod/programmes.php  –  Programme Management (HOD Dashboard)
//  Fully corrected for submit triggers, modern HTML5 forms,
//  and robust department isolation logic.
// ══════════════════════════════════════════════════════════════

$pageTitle = "Manage Programmes - TSMHS LMS";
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

// ══════════════════════════════════════════════════════════════
//  ROBUST DEPARTMENT RESOLVER
// ══════════════════════════════════════════════════════════════
function getHodDepartmentId(PDO $db, int $hodId): ?int {
    try {
        $s = $db->prepare("SELECT department_id FROM staff WHERE user_id = ? LIMIT 1");
        $s->execute([$hodId]);
        $d = $s->fetchColumn();
        if ($d) return (int)$d;
    } catch (Throwable $e) {}
    try {
        $s = $db->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
        $s->execute([$hodId]);
        $d = $s->fetchColumn();
        if ($d) return (int)$d;
    } catch (Throwable $e) {}
    return null;
}

// --- ACCESS CONTROL ---
requireRole('HoD');
$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$hodId = (int)$user['id'];

// Resolve Department ID safely
$deptId = getHodDepartmentId($db, $hodId);
if (!$deptId) {
    die("Error: HoD not assigned to any department. Please ask an administrator to assign your department mapping.");
}

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Navigation Parameter
$returnTo = trim((string)($_GET['return'] ?? ''));
if ($returnTo !== 'units') $returnTo = '';   // whitelist only

// --- DATA VALIDATION HELPERS ---
function cleanStr($v): string { return trim((string)$v); }

function validateCode(string $code): void {
    if ($code === '') throw new Exception("Programme code is required.");
    if (strlen($code) > 20) throw new Exception("Programme code too long (max 20).");
}

function validateTitle(string $title): void {
    if ($title === '') throw new Exception("Programme title is required.");
    if (strlen($title) > 255) throw new Exception("Programme title too long.");
}

function validateAdmissionPrefix(?string $prefix): void {
    if ($prefix === null || $prefix === '') return;
    if (strlen($prefix) > 10) throw new Exception("Admission prefix too long (max 10).");
}

function validateDuration(?int $years): void {
    if ($years === null || $years <= 0) throw new Exception("Duration years must be > 0.");
    if ($years > 10) throw new Exception("Duration years too large.");
}

function programmeUsed(PDO $db, int $programmeId): bool {
    $st = $db->prepare("SELECT 1 FROM units WHERE programme_id=? LIMIT 1");
    $st->execute([$programmeId]);
    if ($st->fetchColumn()) return true;

    $st = $db->prepare("SELECT 1 FROM curriculum WHERE programme_id=? LIMIT 1");
    $st->execute([$programmeId]);
    if ($st->fetchColumn()) return true;

    $st = $db->prepare("SELECT 1 FROM unit_offerings WHERE programme_id=? LIMIT 1");
    $st->execute([$programmeId]);
    if ($st->fetchColumn()) return true;

    $st = $db->prepare("SELECT 1 FROM students WHERE programme_id=? LIMIT 1");
    $st->execute([$programmeId]);
    if ($st->fetchColumn()) return true;

    return false;
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: WRITE / UPDATE PROCESSING
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger'; // 'danger' or 'success'

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // CSRF Verification
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF token verification failed.");
        }

        $action = cleanStr($_POST['action'] ?? '');

        // ──────────────────────────────────────────────────
        // Action: CREATE PROGRAMME
        // ──────────────────────────────────────────────────
        if ($action === 'create_programme') {
            $code = strtoupper(cleanStr($_POST['code'] ?? ''));
            $title = cleanStr($_POST['title'] ?? '');
            $prefix = strtoupper(cleanStr($_POST['admission_prefix'] ?? ''));
            $duration = isset($_POST['duration_years']) ? (int)$_POST['duration_years'] : null;
            $status = cleanStr($_POST['status'] ?? 'active');
            $desc = cleanStr($_POST['description'] ?? '');

            // Server-side validation
            validateCode($code);
            validateTitle($title);
            validateAdmissionPrefix($prefix);
            validateDuration($duration);

            // Check for existing code (unique constraint)
            $chk = $db->prepare("SELECT COUNT(*) FROM programmes WHERE code = ?");
            $chk->execute([$code]);
            if ((int)$chk->fetchColumn() > 0) {
                throw new Exception("A programme with code '$code' already exists.");
            }

            // Check for existing prefix if provided
            if ($prefix !== '') {
                $chk = $db->prepare("SELECT COUNT(*) FROM programmes WHERE admission_prefix = ?");
                $chk->execute([$prefix]);
                if ((int)$chk->fetchColumn() > 0) {
                    throw new Exception("Admission prefix '$prefix' is already assigned to another programme.");
                }
            }

            // Insert matching columns
            $sql = "INSERT INTO programmes (department_id, code, title, description, admission_prefix, duration_years, status, curriculum_type) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'KICD')";
            $stmt = $db->prepare($sql);
            $stmt->execute([$deptId, $code, $title, $desc, ($prefix === '' ? null : $prefix), $duration, $status]);

            $_SESSION['flash_msg'] = "Programme '$title' created successfully!";
            $_SESSION['flash_type'] = "success";
            header("Location: programmes.php" . ($returnTo ? "?return=units" : ""));
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action: UPDATE PROGRAMME
        // ──────────────────────────────────────────────────
        elseif ($action === 'update_programme') {
            $id = isset($_POST['programme_id']) ? (int)$_POST['programme_id'] : 0;
            $code = strtoupper(cleanStr($_POST['code'] ?? ''));
            $title = cleanStr($_POST['title'] ?? '');
            $prefix = strtoupper(cleanStr($_POST['admission_prefix'] ?? ''));
            $duration = isset($_POST['duration_years']) ? (int)$_POST['duration_years'] : null;
            $status = cleanStr($_POST['status'] ?? 'active');
            $desc = cleanStr($_POST['description'] ?? '');

            // Validate existing programme existence
            $checkProg = $db->prepare("SELECT * FROM programmes WHERE id = ? AND department_id = ?");
            $checkProg->execute([$id, $deptId]);
            $existing = $checkProg->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                throw new Exception("Programme not found or access denied.");
            }

            validateTitle($title);
            validateDuration($duration);

            $isLocked = programmeUsed($db, $id);

            // If locked, reject any tampering attempts with Code/Prefix
            if ($isLocked) {
                $code = $existing['code'];
                $prefix = $existing['admission_prefix'];
            } else {
                validateCode($code);
                validateAdmissionPrefix($prefix);

                // Code uniqueness validation
                $chk = $db->prepare("SELECT COUNT(*) FROM programmes WHERE code = ? AND id != ?");
                $chk->execute([$code, $id]);
                if ((int)$chk->fetchColumn() > 0) {
                    throw new Exception("A programme with code '$code' already exists.");
                }

                // Prefix uniqueness validation
                if ($prefix !== '') {
                    $chk = $db->prepare("SELECT COUNT(*) FROM programmes WHERE admission_prefix = ? AND id != ?");
                    $chk->execute([$prefix, $id]);
                    if ((int)$chk->fetchColumn() > 0) {
                        throw new Exception("Admission prefix '$prefix' is already assigned to another programme.");
                    }
                }
            }

            // Perform execution
            $sql = "UPDATE programmes 
                    SET code = ?, title = ?, admission_prefix = ?, duration_years = ?, status = ?, description = ? 
                    WHERE id = ?";
            $stmt = $db->prepare($sql);
            $stmt->execute([$code, $title, ($prefix === '' ? null : $prefix), $duration, $status, $desc, $id]);

            $_SESSION['flash_msg'] = "Programme '$title' updated successfully!";
            $_SESSION['flash_type'] = "success";
            header("Location: programmes.php" . ($returnTo ? "?return=units" : ""));
            exit();
        }
    } catch (Exception $e) {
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

// --- DATA FETCHING ---
// Load all programmes belonging to this HoD's department
$stmt = $db->prepare("SELECT * FROM programmes WHERE department_id = ? ORDER BY code ASC");
$stmt->execute([$deptId]);
$programmes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Shared Layout
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-sitemap me-2"></i>Departmental Programmes</h5>
                <p class="text-muted small mb-0">Manage courses and curriculum mappings under your department</p>
            </div>
            <div>
                <?php if ($returnTo === 'units'): ?>
                    <a href="units.php" class="btn btn-outline-secondary btn-sm me-2">
                        <i class="fas fa-arrow-left me-1"></i>Back to Units
                    </a>
                <?php endif; ?>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createModal">
                    <i class="fas fa-plus me-1"></i>Create Programme
                </button>
            </div>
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
                            <th>Code</th>
                            <th>Title</th>
                            <th>Prefix</th>
                            <th>Duration</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($programmes as $p): 
                            $locked = programmeUsed($db, $p['id']);
                        ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($p['code']); ?></strong></td>
                                <td><?php echo htmlspecialchars($p['title']); ?></td>
                                <td>
                                    <?php if ($p['admission_prefix']): ?>
                                        <span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($p['admission_prefix']); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">None</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo (int)$p['duration_years']; ?> Years</td>
                                <td>
                                    <?php if ($p['status'] === 'active'): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary edit-btn"
                                            data-id="<?php echo $p['id']; ?>"
                                            data-code="<?php echo htmlspecialchars($p['code']); ?>"
                                            data-title="<?php echo htmlspecialchars($p['title']); ?>"
                                            data-prefix="<?php echo htmlspecialchars($p['admission_prefix'] ?? ''); ?>"
                                            data-duration="<?php echo (int)$p['duration_years']; ?>"
                                            data-status="<?php echo htmlspecialchars($p['status']); ?>"
                                            data-description="<?php echo htmlspecialchars($p['description'] ?? ''); ?>"
                                            data-locked="<?php echo $locked ? '1' : '0'; ?>">
                                        <i class="fas fa-edit me-1"></i>Edit
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($programmes)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No programmes found inside your department. Click Create to add one.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CREATE MODAL (Form bounds structurally unified)
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="createModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Create Programme</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="createForm" method="POST" action="programmes.php<?php echo $returnTo ? '?return=units' : ''; ?>">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="action" value="create_programme">

          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Code *</label>
              <input class="form-control" name="code" style="text-transform: uppercase;" maxlength="20" required>
            </div>
            <div class="col-md-8">
              <label class="form-label">Title *</label>
              <input class="form-control" name="title" maxlength="255" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Admission Prefix</label>
              <input class="form-control" name="admission_prefix" style="text-transform: uppercase;" maxlength="10" placeholder="e.g. DHRIT">
            </div>
            <div class="col-md-4">
              <label class="form-label">Duration (Years) *</label>
              <input type="number" class="form-control" name="duration_years" min="1" max="10" value="2" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Status</label>
              <select class="form-select" name="status">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea class="form-control" name="description" rows="3"></textarea>
            </div>
          </div>
        </form>
        <div id="createMsg" class="small text-danger mt-2"></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <!-- Linked using modern HTML5 form attribute, completely bypassing positioning deadlocks -->
        <button type="submit" form="createForm" class="btn btn-primary" id="createSubmit">Save</button>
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
        <h5 class="modal-title">Edit Programme</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="editForm" method="POST" action="programmes.php<?php echo $returnTo ? '?return=units' : ''; ?>">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="action" value="update_programme">
          <input type="hidden" name="programme_id" id="edit_programme_id">

          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Code *</label>
              <input class="form-control" name="code" id="edit_code" style="text-transform: uppercase;" maxlength="20" required>
              <div class="form-text" id="editLockHint" style="display:none; color: #c53030; font-weight: 600;">
                Code/Prefix locked because curriculum units are allocated.
              </div>
            </div>
            <div class="col-md-8">
              <label class="form-label">Title *</label>
              <input class="form-control" name="title" id="edit_title" maxlength="255" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Admission Prefix</label>
              <input class="form-control" name="admission_prefix" id="edit_prefix" style="text-transform: uppercase;" maxlength="10">
            </div>
            <div class="col-md-4">
              <label class="form-label">Duration (Years) *</label>
              <input type="number" class="form-control" name="duration_years" id="edit_duration" min="1" max="10" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Status</label>
              <select class="form-select" name="status" id="edit_status">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea class="form-control" name="description" id="edit_desc" rows="3"></textarea>
            </div>
          </div>
        </form>
        <div id="editMsg" class="small text-danger mt-2"></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <!-- Linked using modern HTML5 form attribute, completely bypassing positioning deadlocks -->
        <button type="submit" form="editForm" class="btn btn-primary" id="editSubmit">Save Changes</button>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL BINDING SCRIPTS AND AUTO-CAPITALIZATION
══════════════════════════════════════════════════════════════ -->

<script>
document.addEventListener("DOMContentLoaded", function() {
    // Select Edit row triggers
    const editButtons = document.querySelectorAll(".edit-btn");
    
    editButtons.forEach(button => {
        button.addEventListener("click", function() {
            // Read target row attributes
            const id = this.getAttribute("data-id");
            const code = this.getAttribute("data-code");
            const title = this.getAttribute("data-title");
            const prefix = this.getAttribute("data-prefix");
            const duration = this.getAttribute("data-duration");
            const status = this.getAttribute("data-status");
            const description = this.getAttribute("data-description");
            const isLocked = this.getAttribute("data-locked") === "1";

            // Bind values directly into Edit Modal inputs
            document.getElementById("edit_programme_id").value = id;
            document.getElementById("edit_code").value = code;
            document.getElementById("edit_title").value = title;
            document.getElementById("edit_prefix").value = prefix || "";
            document.getElementById("edit_duration").value = duration;
            document.getElementById("edit_status").value = status;
            document.getElementById("edit_desc").value = description || "";

            // Toggle element locks safely on structural locks
            const codeInput = document.getElementById("edit_code");
            const prefixInput = document.getElementById("edit_prefix");
            const lockHint = document.getElementById("editLockHint");

            if (isLocked) {
                codeInput.setAttribute("readonly", "readonly");
                prefixInput.setAttribute("readonly", "readonly");
                lockHint.style.display = "block";
            } else {
                codeInput.removeAttribute("readonly");
                prefixInput.removeAttribute("readonly");
                lockHint.style.display = "none";
            }

            // Launch Bootstrap Modal instance
            const editModalEl = document.getElementById("editModal");
            const modal = bootstrap.Modal.getOrCreateInstance(editModalEl);
            modal.show();
        });
    });
});
</script>

<?php 
// Include the shared page footer
include 'includes/footer.php'; 
?>