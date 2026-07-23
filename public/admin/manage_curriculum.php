<?php
// admin/manage_curriculum.php
$pageTitle = "Manage Curriculum - TSMHS LMS";
require_once '../database.php';

session_start();

// Only allow admin access
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && !in_array($_SESSION['role'], ['HoD', 'Exams']))) {
    header("Location: ../auth/unauthorized.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

// --- Handle Add Curriculum Entry ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {
    $programme_id = (int)$_POST['programme_id'];
    $year_of_study = (int)$_POST['year_of_study'];
    $term = (int)$_POST['term'];
    $unit_id = (int)$_POST['unit_id'];
    $unit_type = $_POST['unit_type']; // 'core', 'basic', 'common'

    try {
        $stmt = $db->prepare("
            INSERT INTO curriculum (programme_id, year_of_study, term, unit_id, unit_type)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE unit_type = VALUES(unit_type)
        ");
        $stmt->execute([$programme_id, $year_of_study, $term, $unit_id, $unit_type]);
        $message = "Unit successfully added to curriculum.";
    } catch (Exception $e) {
        $error = "Error adding unit. Please try again.";
    }
}

// --- Handle Edit Curriculum Entry ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit'])) {
    $curriculum_id = (int)$_POST['curriculum_id'];
    $programme_id = (int)$_POST['programme_id'];
    $year_of_study = (int)$_POST['year_of_study'];
    $term = (int)$_POST['term'];
    $unit_id = (int)$_POST['unit_id'];
    $unit_type = $_POST['unit_type']; // 'core', 'basic', 'common'

    try {
        $stmt = $db->prepare("
            UPDATE curriculum 
            SET programme_id = ?, year_of_study = ?, term = ?, unit_id = ?, unit_type = ?
            WHERE id = ?
        ");
        $stmt->execute([$programme_id, $year_of_study, $term, $unit_id, $unit_type, $curriculum_id]);
        $message = "Curriculum entry updated successfully.";
    } catch (Exception $e) {
        $error = "Error updating curriculum entry. Please try again.";
    }
}

// --- Handle Delete ---
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    try {
        $stmt = $db->prepare("DELETE FROM curriculum WHERE id = ?");
        $stmt->execute([$id]);
        $message = "Curriculum entry removed.";
    } catch (Exception $e) {
        $error = "Could not delete. It may be linked elsewhere.";
    }
}

// --- Load Data ---
$programmes = $db->query("SELECT id, title FROM programmes ORDER BY title")->fetchAll(PDO::FETCH_ASSOC);
$units = $db->query("SELECT id, code, title FROM units ORDER BY title")->fetchAll(PDO::FETCH_ASSOC);

// Define $p safely here so header can access it before form loop starts
$p = !empty($programmes) ? $programmes[0] : null;

// Grouped list of curriculum entries with detailed unit descriptions & credit hours
$curriculum_list = $db->query("
    SELECT c.id, c.programme_id, c.unit_id, c.year_of_study, c.term, c.unit_type,
           p.title AS programme_title,
           u.code AS unit_code,
           u.title AS unit_title,
           u.credit_hours,
           u.description AS unit_description,
           d.name AS department_name
    FROM curriculum c
    JOIN programmes p ON c.programme_id = p.id
    JOIN units u ON c.unit_id = u.id
    JOIN departments d ON u.department_id = d.id
    ORDER BY p.title, c.year_of_study, c.term, c.unit_type DESC
")->fetchAll(PDO::FETCH_ASSOC);
include 'sidebar.php';
include 'topbar.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= $pageTitle ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .form-label { font-weight: bold; }
        .table th { background-color: #f8f9fa; }
        .action-btns .btn { padding: .25rem .5rem; font-size: .875rem; }
        .form-label { font-weight: bold; }
        .table th { background-color: #f8f9fa; }
        .action-btns .btn { padding: .25rem .5rem; font-size: .875rem; }
        /* Smooth layout styling */
        #wrapper { min-height: 100vh; display: flex; width: 100%; }
        #page-content-wrapper { flex-grow: 1; min-width: 0; display: flex; flex-column: column; }
         /* ✅ SIDEBAR - Fixed on left */
    .sidebar {
        position: fixed;
        top: 0;
        left: 0;
        width: 250px;
        height: 100vh;
        background-color: #343a40;
        padding-top: 15px;
        z-index: 1000;
    }

    /* ✅ MAIN CONTENT - Starts right of sidebar */
    .main-content {
        margin-left: 250px; /* Same as sidebar width */
        padding: 20px;
        min-height: 100vh;
    }

    /* Optional: If you have a topbar above sidebar */
    .topbar {
        position: fixed;
        top: 0;
        left: 260px; /* Start where sidebar ends */
        right: 0;
        height: 40px;
        background-color: #1a73e8;
        z-index: 900;
    }

    /* If using topbar, add this to push content down */
    .main-content.with-topbar {
        margin-top: 50px; /* Height of topbar */
    }
    </style>
</head>
<body>
    <div class="container-fluid mt-4 px-4">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <h3><i class="fas fa-cogs me-2"></i>Manage Curriculum</h3>
            <div>
                <a href="export_curriculum_pdf.php?programme_id=<?= htmlspecialchars($p['id'] ?? '') ?>" 
                   class="btn btn-sm btn-outline-primary"
                   target="_blank">
                    <i class="fas fa-download"></i> PDF
                </a>
                <a href="import_curriculum.php" class="btn btn-warning btn-sm ms-1">
                    <i class="fas fa-file-csv"></i> Import CSV
                </a>
                <a href="export_curriculum_pdf.php?programme_id=1" class="btn btn-outline-primary btn-sm ms-1" target="_blank">
                    <i class="fas fa-download"></i> Export PDF
                </a>
                <a href="../dashboard.php" class="btn btn-secondary btn-sm ms-1"><i class="fas fa-arrow-left me-1"></i>Back</a>
            </div>
        </div>

        <!-- Status Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success"><?= $message ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
        <?php endif; ?>

        <!-- Add New Entry Form -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5><i class="fas fa-plus me-2"></i>Add Unit to Curriculum</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Programme</label>
                            <select name="programme_id" class="form-select" required>
                                <option value="">Select Programme</option>
                                <?php foreach ($programmes as $prog_opt): ?>
                                    <option value="<?= $prog_opt['id'] ?>"><?= htmlspecialchars($prog_opt['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Year of Study</label>
                            <select name="year_of_study" class="form-select" required>
                                <option value="1">Year 1</option>
                                <option value="2">Year 2</option>
                                <option value="3">Year 3</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Term</label>
                            <select name="term" class="form-select" required>
                                <option value="1">Term 1</option>
                                <option value="2">Term 2</option>
                                <option value="3">Term 3</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Unit</label>
                            <select name="unit_id" class="form-select" required>
                                <option value="">Select Unit</option>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['code']) ?> - <?= htmlspecialchars($u['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <!-- Updated Unit Type Selection Dropdown -->
                        <div class="col-md-2">
                            <label class="form-label">Unit Type</label>
                            <select name="unit_type" class="form-select" required>
                                <option value="core" selected>Core</option>
                                <option value="basic">Basic</option>
                                <option value="common">Common</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-3">
                        <button type="submit" name="add" class="btn btn-success">Add to Curriculum</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Curriculum List -->
        <div class="card">
            <div class="card-header bg-light">
                <h5><i class="fas fa-list-ul me-2"></i>Current Curriculum Assignments</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Programme</th>
                                <th>Year</th>
                                <th>Term</th>
                                <th>Unit</th>
                                <th>Department</th>
                                <th>Type</th>
                                <th class="text-center" style="width: 150px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($curriculum_list)): ?>
                                <?php foreach ($curriculum_list as $c): ?>
                                <tr>
                                    <td><?= htmlspecialchars($c['programme_title']) ?></td>
                                    <td>Year <?= $c['year_of_study'] ?></td>
                                    <td>Term <?= $c['term'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($c['unit_code']) ?></strong><br>
                                        <?= htmlspecialchars($c['unit_title']) ?>
                                    </td>
                                    <td><?= htmlspecialchars($c['department_name']) ?></td>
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
                                        <!-- VIEW BUTTON -->
                                        <button class="btn btn-sm btn-info text-white" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#viewModal"
                                                data-programme="<?= htmlspecialchars($c['programme_title']) ?>"
                                                data-year="<?= $c['year_of_study'] ?>"
                                                data-term="<?= $c['term'] ?>"
                                                data-unit-code="<?= htmlspecialchars($c['unit_code']) ?>"
                                                data-unit-title="<?= htmlspecialchars($c['unit_title']) ?>"
                                                data-department="<?= htmlspecialchars($c['department_name']) ?>"
                                                data-hours="<?= $c['credit_hours'] ?>"
                                                data-type="<?= htmlspecialchars($c['unit_type']) ?>"
                                                data-desc="<?= htmlspecialchars($c['unit_description'] ?? 'No description provided.') ?>"
                                                title="View details">
                                            <i class="fas fa-eye"></i>
                                        </button>

                                        <!-- EDIT BUTTON -->
                                        <button class="btn btn-sm btn-warning text-white ms-1" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#editModal"
                                                data-id="<?= $c['id'] ?>"
                                                data-programme="<?= $c['programme_id'] ?>"
                                                data-year="<?= $c['year_of_study'] ?>"
                                                data-term="<?= $c['term'] ?>"
                                                data-unit="<?= $c['unit_id'] ?>"
                                                data-type="<?= htmlspecialchars($c['unit_type']) ?>"
                                                title="Edit Entry">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <!-- DELETE BUTTON -->
                                        <a href="?delete=<?= $c['id'] ?>" 
                                           class="btn btn-sm btn-danger ms-1"
                                           onclick="return confirm('Are you sure you want to remove this unit from the curriculum?');"
                                           title="Delete Entry">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted">No curriculum entries found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- VIEW CURRICULUM MODAL -->
    <div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-info-circle me-2"></i>Curriculum Assignment Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="table table-bordered">
                        <tr>
                            <th>Programme</th>
                            <td id="view_programme"></td>
                        </tr>
                        <tr>
                            <th>Academic Period</th>
                            <td id="view_period"></td>
                        </tr>
                        <tr>
                            <th>Unit Assigned</th>
                            <td id="view_unit"></td>
                        </tr>
                        <tr>
                            <th>Credit Hours</th>
                            <td id="view_hours"></td>
                        </tr>
                        <tr>
                            <th>Offering Department</th>
                            <td id="view_department"></td>
                        </tr>
                        <tr>
                            <th>Requirement Type</th>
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

    <!-- EDIT CURRICULUM MODAL -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-warning text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Curriculum Entry</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <!-- Hidden Field holding entry ID -->
                        <input type="hidden" name="curriculum_id" id="edit_curriculum_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Programme</label>
                            <select name="programme_id" id="edit_programme_id" class="form-select" required>
                                <?php foreach ($programmes as $prog_opt): ?>
                                    <option value="<?= $prog_opt['id'] ?>"><?= htmlspecialchars($prog_opt['title']) ?></option>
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
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Term</label>
                                <select name="term" id="edit_term" class="form-select" required>
                                    <option value="1">Term 1</option>
                                    <option value="2">Term 2</option>
                                    <option value="3">Term 3</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Unit</label>
                            <select name="unit_id" id="edit_unit_id" class="form-select" required>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['code']) ?> - <?= htmlspecialchars($u['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Dropdown Selection for ENUM unit_type inside EDIT modal -->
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
                        <button type="submit" name="edit" class="btn btn-warning text-white">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JavaScript Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Inline JavaScript Handling Dynamic Data Binding to Modals -->
    <script>
        // Bind dynamic values to VIEW Modal
        const viewModal = document.getElementById('viewModal');
        viewModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            
            document.getElementById('view_programme').innerText = button.getAttribute('data-programme');
            document.getElementById('view_period').innerText = 'Year ' + button.getAttribute('data-year') + ' | Term ' + button.getAttribute('data-term');
            document.getElementById('view_unit').innerText = button.getAttribute('data-unit-code') + ' : ' + button.getAttribute('data-unit-title');
            document.getElementById('view_hours').innerText = button.getAttribute('data-hours') + ' Hours';
            document.getElementById('view_department').innerText = button.getAttribute('data-department');
            document.getElementById('view_description').innerText = button.getAttribute('data-desc');
            
            const typeVal = button.getAttribute('data-type');
            const typeBadge = document.getElementById('view_type');
            
            if(typeVal === 'core') {
                typeBadge.innerText = 'Core';
                typeBadge.className = 'badge bg-primary';
            } else if (typeVal === 'common') {
                typeBadge.innerText = 'Common';
                typeBadge.className = 'badge bg-success';
            } else {
                typeBadge.innerText = 'Basic';
                typeBadge.className = 'badge bg-secondary';
            }
        });

        // Bind dynamic values to EDIT Modal
        const editModal = document.getElementById('editModal');
        editModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            
            document.getElementById('edit_curriculum_id').value = button.getAttribute('data-id');
            document.getElementById('edit_programme_id').value = button.getAttribute('data-programme');
            document.getElementById('edit_year_of_study').value = button.getAttribute('data-year');
            document.getElementById('edit_term').value = button.getAttribute('data-term');
            document.getElementById('edit_unit_id').value = button.getAttribute('data-unit');
            document.getElementById('edit_unit_type').value = button.getAttribute('data-type');
        });
    </script>
</body>
</html>