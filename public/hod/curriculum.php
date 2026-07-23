<?php
// ══════════════════════════════════════════════════════════════
//  hod/unit_offerings.php  –  Offer Units (from Curriculum) FINAL
// ══════════════════════════════════════════════════════════════

$pageTitle = "Unit Offerings - TSMHS LMS";
require_once '../database.php';

session_start();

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
//  ADDED: Robust Department Resolver (Guards Eunice's Access)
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

// Establish Connection & Authenticate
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

/* ── AJAX Actions ───────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        exit;
    }

    try {
        $action = $_POST['action'];

        // 1. Fetch details of a single curriculum entry (AJAX)
        if ($action === 'get') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $db->prepare("
                SELECT c.id, c.programme_id, c.unit_id, c.year_of_study, c.term, c.unit_type,
                       p.title AS programme_title,
                       u.code AS unit_code, u.title AS unit_title, u.credit_hours,
                       u.description AS unit_description, d.name AS department_name
                FROM curriculum c
                JOIN programmes p ON c.programme_id = p.id
                JOIN units u ON c.unit_id = u.id
                JOIN departments d ON u.department_id = d.id
                WHERE c.id = ? AND p.department_id = ?
            ");
            $stmt->execute([$id, $deptId]);
            $entry = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($entry) {
                echo json_encode(['success' => true, 'data' => $entry]);
            } else {
                throw new Exception("Curriculum entry not found or access denied.");
            }
            exit;
        }

        // 2. Add a new curriculum entry (AJAX)
        if ($action === 'add_to_curriculum') {
            $programmeId = (int)($_POST['programme_id'] ?? 0);
            $unitId      = (int)($_POST['unit_id'] ?? 0);
            $year        = (int)($_POST['year_of_study'] ?? 0);
            $term        = (int)($_POST['term'] ?? 0);
            $unit_type   = $_POST['unit_type'] ?? 'core'; // 'core', 'basic', 'common'

            if ($programmeId <= 0 || $unitId <= 0 || $year <= 0 || $term <= 0) {
                throw new Exception("Please fill all required fields");
            }
            if ($term < 1 || $term > 2) {
                throw new Exception("Term must be 1 or 2");
            }
            if ($year < 1 || $year > 6) {
                throw new Exception("Year must be between 1 and 6");
            }

            // Programme must belong to HoD department
            $st = $db->prepare("SELECT 1 FROM programmes WHERE id = ? AND department_id = ? LIMIT 1");
            $st->execute([$programmeId, $deptId]);
            if (!$st->fetchColumn()) {
                throw new Exception("Invalid programme (not in your department).");
            }

            // Unit must exist and be active
            $st = $db->prepare("SELECT 1 FROM units WHERE id = ? AND is_active = 1 LIMIT 1");
            $st->execute([$unitId]);
            if (!$st->fetchColumn()) {
                throw new Exception("Invalid unit (not found/inactive).");
            }

            // Rule: Unit only once per programme (prevents duplicate maps)
            $st = $db->prepare("SELECT 1 FROM curriculum WHERE programme_id = ? AND unit_id = ? LIMIT 1");
            $st->execute([$programmeId, $unitId]);
            if ($st->fetchColumn()) {
                throw new Exception("DUPLICATE: This unit is already mapped in this programme.");
            }

            $st = $db->prepare("INSERT INTO curriculum (programme_id, unit_id, year_of_study, term, unit_type) VALUES (?, ?, ?, ?, ?)");
            $st->execute([$programmeId, $unitId, $year, $term, $unit_type]);

            echo json_encode(['success' => true, 'message' => 'Successfully added to curriculum']);
            exit;
        }

        // 3. Check for duplicates in real-time (AJAX)
        if ($action === 'check_duplicate') {
            $programmeId = (int)($_POST['programme_id'] ?? 0);
            $unitId      = (int)($_POST['unit_id'] ?? 0);

            $st = $db->prepare("SELECT year_of_study, term FROM curriculum WHERE programme_id = ? AND unit_id = ? LIMIT 1");
            $st->execute([$programmeId, $unitId]);
            $ex = $st->fetch(PDO::FETCH_ASSOC);

            if ($ex) {
                echo json_encode(['exists' => true, 'details' => "Year {$ex['year_of_study']}, Term {$ex['term']}"]);
            } else {
                echo json_encode(['exists' => false]);
            }
            exit;
        }

        // 4. Edit an existing curriculum entry (AJAX)
        if ($action === 'update_curriculum') {
            $id           = (int)($_POST['curriculum_id'] ?? 0);
            $programme_id = (int)($_POST['programme_id'] ?? 0);
            $unit_id      = (int)($_POST['unit_id'] ?? 0);
            $year         = (int)($_POST['year_of_study'] ?? 0);
            $term         = (int)($_POST['term'] ?? 0);
            $unit_type    = $_POST['unit_type'] ?? 'core'; // 'core', 'basic', 'common'

            if ($id <= 0) throw new Exception("Invalid entry.");
            if ($programme_id <= 0 || $unit_id <= 0 || $year <= 0 || $term <= 0) {
                throw new Exception("Please fill all required fields.");
            }
            if ($term < 1 || $term > 2) throw new Exception("Term must be 1 or 2");
            if ($year < 1 || $year > 6) throw new Exception("Year must be between 1 and 6");

            // Ownership validation check on original record
            $st = $db->prepare("
                SELECT 1 FROM curriculum c
                JOIN programmes p ON p.id = c.programme_id
                WHERE c.id = ? AND p.department_id = ?
                LIMIT 1
            ");
            $st->execute([$id, $deptId]);
            if (!$st->fetch()) throw new Exception("Entry not found.");

            // Ownership check on the target programme
            $st = $db->prepare("SELECT 1 FROM programmes WHERE id = ? AND department_id = ? LIMIT 1");
            $st->execute([$programme_id, $deptId]);
            if (!$st->fetch()) throw new Exception("Unauthorised target programme selection.");

            // Active validation on target unit
            $st = $db->prepare("SELECT 1 FROM units WHERE id = ? AND is_active = 1 LIMIT 1");
            $st->execute([$unit_id]);
            if (!$st->fetch()) throw new Exception("Selected unit is inactive or invalid.");

            // Prevent duplicate mappings of programme + unit across other records
            $st = $db->prepare("SELECT 1 FROM curriculum WHERE programme_id = ? AND unit_id = ? AND id <> ? LIMIT 1");
            $st->execute([$programme_id, $unit_id, $id]);
            if ($st->fetchColumn()) {
                throw new Exception("Duplicate mapping detected: This unit is already mapped to this programme.");
            }

            $st = $db->prepare("UPDATE curriculum SET programme_id = ?, unit_id = ?, year_of_study = ?, term = ?, unit_type = ? WHERE id = ?");
            $st->execute([$programme_id, $unit_id, $year, $term, $unit_type, $id]);

            echo json_encode(['success' => true, 'message' => 'Curriculum updated successfully']);
            exit;
        }

        // 5. Delete curriculum entry (AJAX)
        if ($action === 'remove_from_curriculum') {
            $id = (int)($_POST['curriculum_id'] ?? 0);
            if ($id <= 0) throw new Exception("Invalid entry.");

            // Secure Check: Ensure target entry belongs to the HoD's department
            $st = $db->prepare("
                SELECT 1
                FROM curriculum c
                JOIN programmes p ON p.id = c.programme_id
                WHERE c.id = ? AND p.department_id = ?
                LIMIT 1
            ");
            $st->execute([$id, $deptId]);
            if (!$st->fetchColumn()) throw new Exception("Entry not found or access denied.");

            $st = $db->prepare("DELETE FROM curriculum WHERE id = ?");
            $st->execute([$id]);

            echo json_encode(['success' => true, 'message' => 'Removed from curriculum successfully']);
            exit;
        }

        throw new Exception("Unknown action dispatch event.");

    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

/* ── Fetch Data ─────────────────────────────────────────────── */
$programmes = $db->prepare("SELECT id, code, title, duration_years FROM programmes WHERE department_id=? AND status='active' ORDER BY code");
$programmes->execute([$deptId]);
$programmes = $programmes->fetchAll(PDO::FETCH_ASSOC);

// GLOBAL units list (cross-department)
$units = $db->query("
    SELECT u.id, u.code, u.title, d.name AS department_name
    FROM units u
    LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.is_active = 1
    ORDER BY d.name, u.code
")->fetchAll(PDO::FETCH_ASSOC);

// Filters
$gProgramme = isset($_GET['programme_id']) ? (int)$_GET['programme_id'] : 0;
$gYear      = isset($_GET['year']) ? (int)$_GET['year'] : 0;
$gTerm      = isset($_GET['term']) ? (int)$_GET['term'] : 0;

$where = "WHERE p.department_id = ?";
$params = [$deptId];
if ($gProgramme > 0) { $where .= " AND c.programme_id = ?"; $params[] = $gProgramme; }
if ($gYear > 0)       { $where .= " AND c.year_of_study = ?"; $params[] = $gYear; }
if ($gTerm > 0)       { $where .= " AND c.term = ?"; $params[] = $gTerm; }

$sql = "
SELECT
  c.*,
  p.code AS prog_code,
  p.title AS prog_title,
  p.duration_years,
  u.code AS unit_code,
  u.title AS unit_title,
  u.credit_hours,
  u.description AS unit_description,
  d.name AS unit_department_name
FROM curriculum c
JOIN programmes p ON p.id = c.programme_id
JOIN units u ON u.id = c.unit_id
LEFT JOIN departments d ON d.id = u.department_id
$where
ORDER BY p.code, c.year_of_study, c.term, u.code
";
$st = $db->prepare($sql);
$st->execute($params);
$curriculum = $st->fetchAll(PDO::FETCH_ASSOC);

// Stats mapped directly to unit_type instead of is_core
$st = $db->prepare("
SELECT
  COUNT(*) AS total,
  SUM(CASE WHEN c.unit_type = 'core' THEN 1 ELSE 0 END) AS core,
  SUM(CASE WHEN c.unit_type = 'basic' THEN 1 ELSE 0 END) AS basic,
  SUM(CASE WHEN c.unit_type = 'common' THEN 1 ELSE 0 END) AS common
FROM curriculum c
JOIN programmes p ON p.id = c.programme_id
$where
");
$st->execute($params);
$stats = $st->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'core' => 0, 'basic' => 0, 'common' => 0];

// Dynamic fallback for PDF Export button
$p = !empty($programmes) ? $programmes[0] : null;

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= $pageTitle ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .form-label { font-weight: bold; }
        .table th { background-color: #f8f9fa; }
        .action-btns .btn { padding: .25rem .5rem; font-size: .875rem; }
        .stat-card { border-left: 4px solid; }
    </style>
</head>
<body>
    <div class="container-fluid mt-4 px-4">

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h3><i class="fas fa-university me-2"></i>Department Curriculum Control</h3>
            <div>
                <?php if ($p): ?>
                    <a href="../admin/export_curriculum_pdf.php?programme_id=<?= htmlspecialchars($gProgramme > 0 ? $gProgramme : $p['id']) ?>" 
                       class="btn btn-sm btn-outline-primary"
                       target="_blank">
                        <i class="fas fa-download"></i> PDF Report
                    </a>
                <?php endif; ?>
                <a href="../dashboard.php" class="btn btn-secondary btn-sm ms-1"><i class="fas fa-arrow-left me-1"></i>Back</a>
            </div>
        </div>

        <!-- Dynamic Statistics Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card stat-card shadow-sm border-0 border-primary" style="border-left-width: 5px;">
                    <div class="card-body">
                        <small class="text-muted text-uppercase fw-bold">Total Mappings</small>
                        <h3 class="mb-0 text-primary"><?= (int)$stats['total'] ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card shadow-sm border-0 border-info" style="border-left-width: 5px;">
                    <div class="card-body">
                        <small class="text-muted text-uppercase fw-bold">Core Units</small>
                        <h3 class="mb-0 text-info"><?= (int)$stats['core'] ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card shadow-sm border-0 border-secondary" style="border-left-width: 5px;">
                    <div class="card-body">
                        <small class="text-muted text-uppercase fw-bold">Basic Units</small>
                        <h3 class="mb-0 text-secondary"><?= (int)$stats['basic'] ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card shadow-sm border-0 border-success" style="border-left-width: 5px;">
                    <div class="card-body">
                        <small class="text-muted text-uppercase fw-bold">Common Units</small>
                        <h3 class="mb-0 text-success"><?= (int)$stats['common'] ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notification Center -->
        <div id="alertBox"></div>

        <!-- Filters Form Card -->
        <div class="card mb-4">
            <div class="card-header bg-light">
                <h5><i class="fas fa-filter me-2"></i>Filter Curriculum</h5>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Programme</label>
                        <select name="programme_id" class="form-select">
                            <option value="">All Programmes</option>
                            <?php foreach ($programmes as $prog): ?>
                                <option value="<?= $prog['id'] ?>" <?= $gProgramme === (int)$prog['id'] ? 'selected' : '' ?>>
                                    [<?= htmlspecialchars($prog['code']) ?>] <?= htmlspecialchars($prog['title']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Year of Study</label>
                        <select name="year" class="form-select">
                            <option value="">All Years</option>
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                                <option value="<?= $i ?>" <?= $gYear === $i ? 'selected' : '' ?>>Year <?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Term</label>
                        <select name="term" class="form-select">
                            <option value="">All Terms</option>
                            <option value="1" <?= $gTerm === 1 ? 'selected' : '' ?>>Term 1</option>
                            <option value="2" <?= $gTerm === 2 ? 'selected' : '' ?>>Term 2</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end gap-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search me-1"></i>Filter</button>
                        <a href="curriculum.php" class="btn btn-outline-secondary w-100">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Add Curriculum Assignment Form -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5><i class="fas fa-plus-circle me-2"></i>Map Unit to Department Programme</h5>
            </div>
            <div class="card-body">
                <form id="addCurriculumForm">
                    <input type="hidden" name="action" value="add_to_curriculum">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Programme</label>
                            <select name="programme_id" id="add_programme_id" class="form-select" required>
                                <option value="">Select Department Programme</option>
                                <?php foreach ($programmes as $prog_opt): ?>
                                    <option value="<?= $prog_opt['id'] ?>">[<?= htmlspecialchars($prog_opt['code']) ?>] <?= htmlspecialchars($prog_opt['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Year of Study</label>
                            <select name="year_of_study" class="form-select" required>
                                <option value="">Select Year</option>
                                <option value="1">Year 1</option>
                                <option value="2">Year 2</option>
                                <option value="3">Year 3</option>
                                <option value="4">Year 4</option>
                                <option value="5">Year 5</option>
                                <option value="6">Year 6</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Term</label>
                            <select name="term" class="form-select" required>
                                <option value="">Select Term</option>
                                <option value="1">Term 1</option>
                                <option value="2">Term 2</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Unit</label>
                            <select name="unit_id" id="add_unit_id" class="form-select" required>
                                <option value="">Select Global Unit</option>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>">[<?= htmlspecialchars($u['code']) ?>] <?= htmlspecialchars($u['title']) ?> (<?= htmlspecialchars($u['department_name'] ?? 'Unassigned') ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Unit Type</label>
                            <select name="unit_type" class="form-select" required>
                                <option value="core" selected>Core</option>
                                <option value="basic">Basic</option>
                                <option value="common">Common</option>
                            </select>
                        </div>
                    </div>
                    <div id="duplicateWarning" class="alert alert-warning d-none mt-3">
                        <i class="fas fa-exclamation-triangle me-2"></i><span id="duplicateWarningMsg"></span>
                    </div>
                    <div class="mt-3">
                        <button type="submit" id="submitBtn" class="btn btn-success">Map Unit</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Assigned Curriculum Table -->
        <div class="card">
            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                <h5><i class="fas fa-list-ul me-2"></i>Active Curricula for <?= htmlspecialchars($user['department']) ?></h5>
                <span class="badge bg-secondary"><?= count($curriculum) ?> mappings found</span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle" id="curriculumTable">
                        <thead>
                            <tr>
                                <th>Programme</th>
                                <th>Year</th>
                                <th>Term</th>
                                <th>Unit Code & Title</th>
                                <th>Credit Hours</th>
                                <th>Type</th>
                                <th class="text-center" style="width: 150px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($curriculum)): ?>
                                <?php foreach ($curriculum as $c): ?>
                                <tr id="row_<?= $c['id'] ?>">
                                    <td><strong><?= htmlspecialchars($c['prog_code']) ?></strong> - <?= htmlspecialchars($c['prog_title']) ?></td>
                                    <td>Year <?= $c['year_of_study'] ?></td>
                                    <td>Term <?= $c['term'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($c['unit_code']) ?></strong><br>
                                        <?= htmlspecialchars($c['unit_title']) ?> <small class="text-muted">(<?= htmlspecialchars($c['unit_department_name'] ?? 'No Dept') ?>)</small>
                                    </td>
                                    <td><?= htmlspecialchars($c['credit_hours']) ?> Hours</td>
                                    <td>
                                        <?php if ($c['unit_type'] === 'core'): ?>
                                            <span class="badge bg-primary">Core</span>
                                        <?php elseif ($c['unit_type'] === 'common'): ?>
                                            <span class="badge bg-success">Common</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Basic</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center action-btns">
                                        <!-- View Trigger -->
                                        <button class="btn btn-sm btn-info text-white" onclick="viewDetails(<?= $c['id'] ?>)" title="View assignment">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <!-- Edit Trigger -->
                                        <button class="btn btn-sm btn-warning text-white ms-1" onclick="openEditModal(<?= $c['id'] ?>)" title="Modify mapping">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <!-- Delete Trigger -->
                                        <button class="btn btn-sm btn-danger ms-1" onclick="deleteEntry(<?= $c['id'] ?>)" title="Delete mapping">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr id="noEntriesRow">
                                    <td colspan="7" class="text-center text-muted">No curriculum mappings exist matching the filters.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- VIEW ASSIGNMENT DETAILS MODAL -->
    <div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-info-circle me-2"></i>Curriculum Record Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="table table-bordered">
                        <tr>
                            <th>Department Programme</th>
                            <td id="view_programme"></td>
                        </tr>
                        <tr>
                            <th>Academic Period</th>
                            <td id="view_period"></td>
                        </tr>
                        <tr>
                            <th>Assigned Unit</th>
                            <td id="view_unit"></td>
                        </tr>
                        <tr>
                            <th>Credit Hours</th>
                            <td id="view_hours"></td>
                        </tr>
                        <tr>
                            <th>Managing Department</th>
                            <td id="view_department"></td>
                        </tr>
                        <tr>
                            <th>Requirement Classification</th>
                            <td><span id="view_type" class="badge"></span></td>
                        </tr>
                        <tr>
                            <th colspan="2">Unit Description</th>
                        </tr>
                        <tr>
                            <td colspan="2" id="view_description" class="text-muted" style="white-space: pre-line;"></td>
                        </tr>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- EDIT CURRICULUM ASSIGNMENT MODAL -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-warning text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Modify Mapping</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editCurriculumForm">
                    <input type="hidden" name="action" value="update_curriculum">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="hidden" name="curriculum_id" id="edit_curriculum_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Programme</label>
                            <select name="programme_id" id="edit_programme_id" class="form-select" required>
                                <?php foreach ($programmes as $prog_opt): ?>
                                    <option value="<?= $prog_opt['id'] ?>">[<?= htmlspecialchars($prog_opt['code']) ?>] <?= htmlspecialchars($prog_opt['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Year of Study</label>
                                <select name="year_of_study" id="edit_year_of_study" class="form-select" required>
                                    <option value="1">Year 1</option>
                                    <option value="2">Year 2</option>
                                    <option value="3">Year 3</option>
                                    <option value="4">Year 4</option>
                                    <option value="5">Year 5</option>
                                    <option value="6">Year 6</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Term</label>
                                <select name="term" id="edit_term" class="form-select" required>
                                    <option value="1">Term 1</option>
                                    <option value="2">Term 2</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Unit</label>
                            <select name="unit_id" id="edit_unit_id" class="form-select" required>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>">[<?= htmlspecialchars($u['code']) ?>] <?= htmlspecialchars($u['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Unit Type</label>
                            <select name="unit_type" id="edit_unit_type" class="form-select" required>
                                <option value="core">Core</option>
                                <option value="basic">Basic</option>
                                <option value="common">Common</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning text-white">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    

    <!-- AJAX System Controller Scripts -->
    <script>
        const csrfToken = "<?= $csrf_token ?>";

        function displayNotification(message, isSuccess = true) {
            const classType = isSuccess ? 'alert-success' : 'alert-danger';
            const alertBox = document.getElementById('alertBox');
            alertBox.innerHTML = `
                <div class="alert ${classType} alert-dismissible fade show" role="alert">
                    <i class="fas ${isSuccess ? 'fa-check-circle' : 'fa-exclamation-triangle'} me-2"></i>${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        // Live Duplicate Check Event Handler
        const addProg = document.getElementById('add_programme_id');
        const addUnit = document.getElementById('add_unit_id');
        const dupWarning = document.getElementById('duplicateWarning');
        const dupMsg = document.getElementById('duplicateWarningMsg');
        const submitBtn = document.getElementById('submitBtn');

        function performDuplicateCheck() {
            const programmeId = addProg.value;
            const unitId = addUnit.value;

            if (programmeId && unitId) {
                const formData = new FormData();
                formData.append('action', 'check_duplicate');
                formData.append('programme_id', programmeId);
                formData.append('unit_id', unitId);
                formData.append('csrf_token', csrfToken);

                fetch('curriculum.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data.exists) {
                        dupMsg.innerText = `Warning: This unit is already assigned to this programme at ${data.details}. Submitting will result in a validation error.`;
                        dupWarning.classList.remove('d-none');
                        submitBtn.disabled = true;
                    } else {
                        dupWarning.classList.add('d-none');
                        submitBtn.disabled = false;
                    }
                });
            } else {
                dupWarning.classList.add('d-none');
                submitBtn.disabled = false;
            }
        }

        addProg.addEventListener('change', performDuplicateCheck);
        addUnit.addEventListener('change', performDuplicateCheck);

        // Handle Add Curriculum Submission
        document.getElementById('addCurriculumForm').addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(this);

            fetch('curriculum.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    displayNotification(data.message, true);
                    setTimeout(() => location.reload(), 1200);
                } else {
                    displayNotification(data.message, false);
                }
            })
            .catch(() => displayNotification("An error occurred. Check connection.", false));
        });

        // View dynamic details asynchronously
        function viewDetails(id) {
            const formData = new FormData();
            formData.append('action', 'get');
            formData.append('id', id);
            formData.append('csrf_token', csrfToken);

            fetch('curriculum.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(res => {
                if(res.success) {
                    const data = res.data;
                    document.getElementById('view_programme').innerText = data.programme_title;
                    document.getElementById('view_period').innerText = 'Year ' + data.year_of_study + ' | Term ' + data.term;
                    document.getElementById('view_unit').innerText = data.unit_code + ' - ' + data.unit_title;
                    document.getElementById('view_hours').innerText = data.credit_hours + ' Hours';
                    document.getElementById('view_department').innerText = data.department_name;
                    document.getElementById('view_description').innerText = data.unit_description || 'No description provided.';
                    
                    const badge = document.getElementById('view_type');
                    badge.innerText = data.unit_type.toUpperCase();
                    if(data.unit_type === 'core') badge.className = "badge bg-primary";
                    else if(data.unit_type === 'common') badge.className = "badge bg-success";
                    else badge.className = "badge bg-secondary";

                    const modal = new bootstrap.Modal(document.getElementById('viewModal'));
                    modal.show();
                } else {
                    alert(res.message);
                }
            });
        }

        // Open edit modal and load data asynchronously
        function openEditModal(id) {
            const formData = new FormData();
            formData.append('action', 'get');
            formData.append('id', id);
            formData.append('csrf_token', csrfToken);

            fetch('curriculum.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(res => {
                if(res.success) {
                    const data = res.data;
                    document.getElementById('edit_curriculum_id').value = data.id;
                    document.getElementById('edit_programme_id').value = data.programme_id;
                    document.getElementById('edit_year_of_study').value = data.year_of_study;
                    document.getElementById('edit_term').value = data.term;
                    document.getElementById('edit_unit_id').value = data.unit_id;
                    document.getElementById('edit_unit_type').value = data.unit_type;

                    const modal = new bootstrap.Modal(document.getElementById('editModal'));
                    modal.show();
                } else {
                    alert(res.message);
                }
            });
        }

        // Handle edit submission via AJAX
        document.getElementById('editCurriculumForm').addEventListener('submit', function (e) {
            e.preventDefault();
            const formData = new FormData(this);

            fetch('curriculum.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('editModal')).hide();
                    displayNotification(data.message, true);
                    setTimeout(() => location.reload(), 1200);
                } else {
                    displayNotification(data.message, false);
                }
            });
        });

        // Delete entry securely via AJAX
        function deleteEntry(id) {
            if(!confirm("Are you sure you want to completely remove this mapping from your curriculum?")) return;

            const formData = new FormData();
            formData.append('action', 'remove_from_curriculum');
            formData.append('curriculum_id', id);
            formData.append('csrf_token', csrfToken);

            fetch('curriculum.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    displayNotification(data.message, true);
                    const row = document.getElementById('row_' + id);
                    row.style.transition = "all 0.5s ease";
                    row.style.opacity = 0;
                    setTimeout(() => {
                        row.remove();
                        if (document.querySelectorAll('#curriculumTable tbody tr').length === 0) {
                            location.reload();
                        }
                    }, 500);
                } else {
                    displayNotification(data.message, false);
                }
            });
        }
    </script>

<?php include 'includes/footer.php'; ?>
