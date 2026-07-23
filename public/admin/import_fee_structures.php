<?php
// public/admin/import_fee_structures.php
$pageTitle = "Bulk Import Fee Structures - TSMHS LMS";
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
// --- BULLETPROOF LAYOUT PATH INITIALIZATION ---
$sidebarPath = '';
if (file_exists(__DIR__ . 'sidebar.php')) {
    $sidebarPath = __DIR__ . 'sidebar.php';
} elseif (file_exists(__DIR__ . 'sidebar.php')) {
    $sidebarPath = __DIR__ . 'sidebar.php';
}

$topbarPath = '';
if (file_exists(__DIR__ . 'topbar.php')) {
    $topbarPath = __DIR__ . 'topbar.php';
} elseif (file_exists(__DIR__ . 'topbar.php')) {
    $topbarPath = __DIR__ . 'topbar.php';
}

// Only allow admin access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: unauthorized.php");
    exit();
}


$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

$message = '';
$error = '';
$import_logs = [];

// --- HANDLE CSV FILE IMPORT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_csv'])) {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['csv_file']['tmp_name'];
        
        if (($handle = fopen($file, "r")) !== FALSE) {
            // Read and skip the header row
            $header = fgetcsv($handle, 1000, ",");
            
            $row_count = 0;
            $success_count = 0;
            $skipped_count = 0;

            $db->beginTransaction();
            try {
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    $row_count++;
                    
                    // Expected columns: Programme Code, Year of Study, Term, Tuition Fee, Exam Fee, Activity Fee
                    if (count($data) < 6) {
                        $import_logs[] = "Row {$row_count}: Skipped - Insufficient columns. Expected 6 fields.";
                        $skipped_count++;
                        continue;
                    }

                    $prog_code     = trim($data[0]);
                    $year_of_study = (int)$data[1];
                    $term          = (int)$data[2];
                    $tuition       = floatval($data[3]);
                    $exam          = floatval($data[4]);
                    $activity      = floatval($data[5]);
                    $total         = $tuition + $exam + $activity;

                    // Validate inputs
                    if (empty($prog_code) || $year_of_study <= 0 || $term <= 0) {
                        $import_logs[] = "Row {$row_count}: Skipped - Invalid Year, Term or Programme Code.";
                        $skipped_count++;
                        continue;
                    }

                    // 1. Map Programme Code to Programme ID
                    $prog_stmt = $db->prepare("SELECT id FROM programmes WHERE code = ? LIMIT 1");
                    $prog_stmt->execute([$prog_code]);
                    $prog_id = $prog_stmt->fetchColumn();

                    if (!$prog_id) {
                        $import_logs[] = "Row {$row_count}: Skipped - Programme Code '{$prog_code}' does not exist in the database.";
                        $skipped_count++;
                        continue;
                    }

                    // 2. Insert or update the database record
                    // Writes to both 'amount' (Option A compatibility) and split fee columns
                    $stmt = $db->prepare("
                        INSERT INTO fee_structures (programme_id, year_of_study, term, tuition_fee, exam_fee, activity_fee, amount, is_active)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                        ON DUPLICATE KEY UPDATE 
                            tuition_fee  = VALUES(tuition_fee),
                            exam_fee     = VALUES(exam_fee),
                            activity_fee = VALUES(activity_fee),
                            amount       = VALUES(amount)
                    ");
                    $stmt->execute([$prog_id, $year_of_study, $term, $tuition, $exam, $activity, $total]);
                    $success_count++;
                }
                
                fclose($handle);
                $db->commit();
                
                $message = "Import completed! Successfully imported/updated <strong>{$success_count}</strong> fee structures. (Skipped: {$skipped_count})";
            } catch (Exception $e) {
                $db->rollBack();
                $error = "Database Error during import: " . $e->getMessage();
            }
        } else {
            $error = "Error opening the uploaded file.";
        }
    } else {
        $error = "Please upload a valid CSV file.";
    }
}

// --- SAFE LAYOUT INCLUDE RESOLVER ---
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
        .form-label { font-weight: bold; }
        /* Smooth layout styling */
        #wrapper { min-height: 100vh; display: flex; width: 100%; }
        #page-content-wrapper { flex-grow: 1; min-width: 0; display: flex; flex-direction: column; }
    </style>
</head>
<body class="bg-light">

    <div id="wrapper">
        

        <!-- 2. MAIN CONTENT AREA -->
        <div id="page-content-wrapper" class="d-flex flex-column">
           
            <div class="container-fluid mt-4 px-4 pb-5">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3><i class="fas fa-file-import me-2"></i>Bulk Import Fee Structures</h3>
                    <a href="fee_structures.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Back</a>
                </div>

                <!-- Status Messages -->
                <?php if ($message): ?>
                    <div class="alert alert-success"><?= $message ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>

                <div class="row g-4">
                    <!-- Left: Upload Card -->
                    <div class="col-lg-5">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-upload me-2"></i>Upload CSV File</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="mb-4">
                                        <label class="form-label">Select CSV File</label>
                                        <input type="file" name="csv_file" class="form-control" accept=".csv" required>
                                        <small class="text-muted d-block mt-2">Only <strong>.csv</strong> files exported from Excel are supported.</small>
                                    </div>
                                    <button type="submit" name="import_csv" class="btn btn-success w-100">
                                        <i class="fas fa-file-excel me-1"></i> Run Bulk Import
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Template Helper Download Card -->
                        <div class="card border-0 shadow-sm mt-4">
                            <div class="card-header bg-dark text-white">
                                <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Excel Template Guide</h5>
                            </div>
                            <div class="card-body">
                                <p>To ensure a flawless import, arrange your Excel columns exactly like this before exporting to CSV:</p>
                                <table class="table table-bordered table-sm font-monospace" style="font-size: 0.85rem;">
                                    <thead class="table-light">
                                        <tr>
                                            <th>ProgCode</th>
                                            <th>Year</th>
                                            <th>Term</th>
                                            <th>Tuition</th>
                                            <th>Exam</th>
                                            <th>Activity</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td>DHRIT</td>
                                            <td>1</td>
                                            <td>1</td>
                                            <td>25000</td>
                                            <td>3000</td>
                                            <td>1500</td>
                                        </tr>
                                        <tr>
                                            <td>CHRIT</td>
                                            <td>1</td>
                                            <td>2</td>
                                            <td>20000</td>
                                            <td>2500</td>
                                            <td>1000</td>
                                        </tr>
                                    </tbody>
                                </table>
                                <a href="data:text/csv;charset=utf-8,ProgrammeCode,YearOfStudy,Term,TuitionFee,ExamFee,ActivityFee%0ADHRIT,1,1,25000,3000,1500%0ACHRIT,1,2,20000,2500,1000" 
                                   download="fee_structure_template.csv" 
                                   class="btn btn-outline-primary btn-sm w-100">
                                    <i class="fas fa-download me-1"></i> Download CSV Template
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Live Import Log Terminal -->
                    <div class="col-lg-7">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white">
                                <h5 class="mb-0"><i class="fas fa-terminal me-2"></i>Import Logs / System Output</h5>
                            </div>
                            <div class="card-body bg-dark text-light font-monospace" style="min-height: 250px; max-height: 500px; overflow-y: auto; font-size: 0.9rem;">
                                <?php if (!empty($import_logs)): ?>
                                    <?php foreach ($import_logs as $log): ?>
                                        <div class="mb-1 text-warning">> <?= htmlspecialchars($log) ?></div>
                                    <?php endforeach; ?>
                                    <div class="text-success mt-3">> Process finished successfully.</div>
                                <?php else: ?>
                                    <div class="text-muted">> Waiting for file upload...</div>
                                    <div class="text-muted">> System ready.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

            </div> <!-- End container-fluid -->
        </div> <!-- End page-content-wrapper -->
    </div> <!-- End wrapper -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>