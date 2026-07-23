<?php
// admin/fee_structures.php
$pageTitle = "Fee Structures - TSMHS LMS";
require_once 'database.php';
session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: signin.php");
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: unauthorized.php");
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

requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

$message = '';
$error = '';
$import_logs = [];


// --- HANDLE ADD NEW FEE STRUCTURE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {
    $programme_id  = (int)$_POST['programme_id'];
    $year_of_study = (int)$_POST['year_of_study'];
    $term          = (int)$_POST['term'];
    $tuition_fee   = floatval($_POST['tuition_fee']);
    $exam_fee      = floatval($_POST['exam_fee']);
    $activity_fee  = floatval($_POST['activity_fee']);
    $total_amount  = $tuition_fee + $exam_fee + $activity_fee;

    try {
        $stmt = $db->prepare("
            INSERT INTO fee_structures (programme_id, year_of_study, term, tuition_fee, exam_fee, activity_fee, amount, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE 
                tuition_fee = VALUES(tuition_fee), 
                exam_fee = VALUES(exam_fee), 
                activity_fee = VALUES(activity_fee),
                amount = VALUES(amount)
        ");
        $stmt->execute([$programme_id, $year_of_study, $term, $tuition_fee, $exam_fee, $activity_fee, $total_amount]);
        $message = "Fee structure successfully added.";
    } catch (Exception $e) {
        $error = "Error adding fee structure. A record for this Programme, Year, and Term might already exist.";
    }
}

// --- HANDLE EDIT FEE STRUCTURE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit'])) {
    $id            = (int)$_POST['fee_structure_id'];
    $programme_id  = (int)$_POST['programme_id'];
    $year_of_study = (int)$_POST['year_of_study'];
    $term          = (int)$_POST['term'];
    $tuition_fee   = floatval($_POST['tuition_fee']);
    $exam_fee      = floatval($_POST['exam_fee']);
    $activity_fee  = floatval($_POST['activity_fee']);
    $total_amount  = $tuition_fee + $exam_fee + $activity_fee;

    try {
        $stmt = $db->prepare("
            UPDATE fee_structures 
            SET programme_id = ?, year_of_study = ?, term = ?, tuition_fee = ?, exam_fee = ?, activity_fee = ?, amount = ?
            WHERE id = ?
        ");
        $stmt->execute([$programme_id, $year_of_study, $term, $tuition_fee, $exam_fee, $activity_fee, $total_amount, $id]);
        $message = "Fee structure successfully updated.";
    } catch (Exception $e) {
        $error = "Error updating fee structure. Double check inputs.";
    }
}

// --- HANDLE DELETE ---
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    try {
        $stmt = $db->prepare("DELETE FROM fee_structures WHERE id = ?");
        $stmt->execute([$id]);
        $message = "Fee structure successfully deleted.";
    } catch (Exception $e) {
        $error = "Could not delete. The record might be referenced elsewhere.";
    }
}

// --- LOAD DATA ---
$programmes = $db->query("SELECT id, title FROM programmes ORDER BY title")->fetchAll(PDO::FETCH_ASSOC);

// Load existing structures with safe checks for PHP 8.3 compatibility
$fee_structures = $db->query("
    SELECT fs.*, p.title AS programme_title, p.code AS programme_code
    FROM fee_structures fs
    JOIN programmes p ON fs.programme_id = p.id
    ORDER BY p.title, fs.year_of_study, fs.term
")->fetchAll(PDO::FETCH_ASSOC);

// --- SAFE LAYOUT PATH INITIALIZATION ---
include 'sidebar.php';
include 'topbar.php';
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
        /* FORCE SIDE-BY-SIDE SIDEBAR LAYOUT */
        body {
            display: flex !important;
            flex-direction: row !important;
            width: 100% !important;
            min-height:80vh !important;
            margin-left: 260px;
            margin: 0 !important;
            padding: 0 !important;
            background-color: #f8f9fa;
        }
        /* Target and stabilize any sidebar elements */
        #sidebar, .sidebar, #sidebar-wrapper, .app-sidebar, .bg-light.border-right {
            min-width: 250px !important;
            width: 250px !important;
            flex-shrink: 0 !important;
        }
        /* Target and expand the main content window */
        #page-content-wrapper, .main-content, .app-content, #content-wrapper {
            flex-grow: 1 !important;
            min-width: 0 !important;
            display: flex !important;
            flex-direction: column !important;
        }
        .form-label { font-weight: bold; }
        .table th { background-color: #f8f9fa; }
        .action-btns .btn { padding: .25rem .5rem; font-size: .875rem; }
    </style>
</head>
<body>

        <!-- Main Body Grid Container -->
        <div class="container-fluid mt-4 px-4 pb-5">
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3><i class="fas fa-file-invoice-dollar me-2"></i>Manage Fee Structures</h3>
                <div>
                    <a href="import_fee_structures.php" class="btn btn-warning btn-sm">
                        <i class="fas fa-file-csv"></i> Bulk Import CSV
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

            <!-- Form Card: Add Fee Structure -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-plus me-2"></i>Create Fee Structure</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Programme</label>
                                <select name="programme_id" class="form-select" required>
                                    <option value="">Select Programme</option>
                                    <?php foreach ($programmes as $prog): ?>
                                        <option value="<?= $prog['id'] ?>"><?= htmlspecialchars($prog['title'] ?? '') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Year of Study</label>
                                <select name="year_of_study" class="form-select" required>
                                    <option value="1">Year 1</option>
                                    <option value="2">Year 2</option>
                                    <option value="3">Year 3</option>
                                    <option value="4">Year 4</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Term</label>
                                <select name="term" class="form-select" required>
                                    <option value="1">Term 1</option>
                                    <option value="2">Term 2</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Tuition Fee (KES)</label>
                                <input type="number" step="0.01" name="tuition_fee" class="form-control" required placeholder="0.00">
                            </div>
                            <div class="col-md-1.5 col-sm-6">
                                <label class="form-label">Exam Fee</label>
                                <input type="number" step="0.01" name="exam_fee" class="form-control" value="0.00">
                            </div>
                            <div class="col-md-1.5 col-sm-6">
                                <label class="form-label">Activity Fee</label>
                                <input type="number" step="0.01" name="activity_fee" class="form-control" value="0.00">
                            </div>
                        </div>
                        <button type="submit" name="add" class="btn btn-success mt-3">
                            <i class="fas fa-save me-1"></i> Save Fee Structure
                        </button>
                    </form>
                </div>
            </div>

            <!-- Fee Structures List Card -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-light">
                    <h5 class="mb-0"><i class="fas fa-table me-2"></i>Active Fee Structures</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Programme</th>
                                    <th>Period</th>
                                    <th>Tuition Fee</th>
                                    <th>Exam Fee</th>
                                    <th>Activity Fee</th>
                                    <th>Total (Amount)</th>
                                    <th class="text-center" style="width: 150px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($fee_structures)): ?>
                                    <?php foreach ($fee_structures as $fs): ?>
                                    <tr>
                                        <td>
                                            <strong>[<?= htmlspecialchars($fs['programme_code'] ?? '') ?>]</strong> 
                                            <?= htmlspecialchars($fs['programme_title'] ?? '') ?>
                                        </td>
                                        <td>Year <?= htmlspecialchars($fs['year_of_study'] ?? '') ?>, Term <?= htmlspecialchars($fs['term'] ?? '') ?></td>
                                        <td>KES <?= number_format($fs['tuition_fee'] ?? 0, 2) ?></td>
                                        <td>KES <?= number_format($fs['exam_fee'] ?? 0, 2) ?></td>
                                        <td>KES <?= number_format($fs['activity_fee'] ?? 0, 2) ?></td>
                                        <td><strong>KES <?= number_format($fs['amount'] ?? 0, 2) ?></strong></td>
                                        <td class="text-center action-btns">
                                            <!-- VIEW -->
                                            <button class="btn btn-sm btn-info text-white" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#viewModal"
                                                    data-programme="[<?= htmlspecialchars($fs['programme_code'] ?? '') ?>] <?= htmlspecialchars($fs['programme_title'] ?? '') ?>"
                                                    data-period="Year <?= $fs['year_of_study'] ?>, Term <?= $fs['term'] ?>"
                                                    data-tuition="<?= number_format($fs['tuition_fee'], 2) ?>"
                                                    data-exam="<?= number_format($fs['exam_fee'], 2) ?>"
                                                    data-activity="<?= number_format($fs['activity_fee'], 2) ?>"
                                                    data-total="<?= number_format($fs['amount'], 2) ?>"
                                                    title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>

                                            <!-- EDIT -->
                                            <button class="btn btn-sm btn-warning text-white ms-1" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#editModal"
                                                    data-id="<?= $fs['id'] ?>"
                                                    data-programme="<?= $fs['programme_id'] ?>"
                                                    data-year="<?= $fs['year_of_study'] ?>"
                                                    data-term="<?= $fs['term'] ?>"
                                                    data-tuition="<?= $fs['tuition_fee'] ?>"
                                                    data-exam="<?= $fs['exam_fee'] ?>"
                                                    data-activity="<?= $fs['activity_fee'] ?>"
                                                    title="Edit Details">
                                                <i class="fas fa-edit"></i>
                                            </button>

                                            <!-- DELETE -->
                                            <a href="?delete=<?= $fs['id'] ?>" 
                                               class="btn btn-sm btn-danger ms-1"
                                               onclick="return confirm('Are you sure you want to permanently delete this fee structure?');"
                                               title="Delete Record">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">No active fee structures found. Try bulk importing or creating one above.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div> <!-- End container-fluid -->
    </div> <!-- End page-content-wrapper -->

    <!-- VIEW MODAL -->
    <div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-info-circle me-2"></i>Fee Structure Breakdown</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="table table-bordered align-middle">
                        <tr>
                            <th class="w-40">Programme</th>
                            <td id="view_programme"></td>
                        </tr>
                        <tr>
                            <th>Academic Period</th>
                            <td id="view_period"></td>
                        </tr>
                        <tr>
                            <th>Tuition Cost</th>
                            <td>KES <span id="view_tuition"></span></td>
                        </tr>
                        <tr>
                            <th>Exam Cost</th>
                            <td>KES <span id="view_exam"></span></td>
                        </tr>
                        <tr>
                            <th>Activity Cost</th>
                            <td>KES <span id="view_activity"></span></td>
                        </tr>
                        <tr class="table-light">
                            <th>Total Invoiced Amount</th>
                            <th class="text-primary">KES <span id="view_total"></span></th>
                        </tr>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- EDIT MODAL -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-warning text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Modify Fee Structure</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="fee_structure_id" id="edit_fee_structure_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Programme</label>
                            <select name="programme_id" id="edit_programme_id" class="form-select" required>
                                <?php foreach ($programmes as $prog): ?>
                                    <option value="<?= $prog['id'] ?>"><?= htmlspecialchars($prog['title'] ?? '') ?></option>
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
                            <label class="form-label">Tuition Fee (KES)</label>
                            <input type="number" step="0.01" name="tuition_fee" id="edit_tuition_fee" class="form-control" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Exam Fee (KES)</label>
                                <input type="number" step="0.01" name="exam_fee" id="edit_exam_fee" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Activity Fee (KES)</label>
                                <input type="number" step="0.01" name="activity_fee" id="edit_activity_fee" class="form-control" required>
                            </div>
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

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Modal Data Binder Scripts -->
    <script>
        // VIEW MODAL BINDER
        const viewModal = document.getElementById('viewModal');
        viewModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            document.getElementById('view_programme').innerText = button.getAttribute('data-programme');
            document.getElementById('view_period').innerText = button.getAttribute('data-period');
            document.getElementById('view_tuition').innerText = button.getAttribute('data-tuition');
            document.getElementById('view_exam').innerText = button.getAttribute('data-exam');
            document.getElementById('view_activity').innerText = button.getAttribute('data-activity');
            document.getElementById('view_total').innerText = button.getAttribute('data-total');
        });

        // EDIT MODAL BINDER
        const editModal = document.getElementById('editModal');
        editModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            document.getElementById('edit_fee_structure_id').value = button.getAttribute('data-id');
            document.getElementById('edit_programme_id').value = button.getAttribute('data-programme');
            document.getElementById('edit_year_of_study').value = button.getAttribute('data-year');
            document.getElementById('edit_term').value = button.getAttribute('data-term');
            document.getElementById('edit_tuition_fee').value = button.getAttribute('data-tuition');
            document.getElementById('edit_exam_fee').value = button.getAttribute('data-exam');
            document.getElementById('edit_activity_fee').value = button.getAttribute('data-activity');
        });
    </script>
</body>
</html>