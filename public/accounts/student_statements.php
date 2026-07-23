<?php
// public/accounts/student_statements.php
$pageTitle = "Fee Statements & Arrears Directory - TSMHS LMS";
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



// Restrict access strictly to Accountants
requireRole('Accounts');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();


$selected_student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$filter_programme = isset($_GET['programme_id']) ? (int)$_GET['programme_id'] : 0;

$student_profile = null;
$ledger_entries = [];

// ─── IF A SPECIFIC STUDENT STATEMENT IS REQUESTED ───
if ($selected_student_id > 0) {
    // 1. Fetch Student Profile with Program details
    $profile_stmt = $db->prepare("
        SELECT u.id, u.username AS student_no, u.first_name, u.last_name, u.email,
               p.title AS programme_title, p.code AS programme_code,
               sb.billed_amount, sb.paid_amount, sb.balance
        FROM users u
        LEFT JOIN student_balances sb ON u.id = sb.student_id
        LEFT JOIN students s ON u.id = s.user_id
        LEFT JOIN programmes p ON s.programme_id = p.id
        WHERE u.id = ? AND u.role = 'student'
    ");
    $profile_stmt->execute([$selected_student_id]);
    $student_profile = $profile_stmt->fetch(PDO::FETCH_ASSOC);

    if ($student_profile) {
        // 2. Fetch payments as Credits
        $pay_stmt = $db->prepare("
            SELECT paid_at AS entry_date, reference_no AS doc_no, 
                   CONCAT('Fee Payment [', payment_method, ']') AS description, 
                   0.00 AS debit, amount AS credit 
            FROM fee_payments 
            WHERE student_id = ? AND status = 'approved'
        ");
        $pay_stmt->execute([$selected_student_id]);
        $credits = $pay_stmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Synthesize Invoiced Billings as Debits from assigned Fee Structures
        $bill_stmt = $db->prepare("
            SELECT fs.created_at AS entry_date, 'INVOICE' AS doc_no,
                   CONCAT('Term Invoicing - Year ', fs.year_of_study, ', Term ', fs.term) AS description,
                   fs.amount AS debit, 0.00 AS credit
            FROM fee_structures fs
            JOIN students s ON fs.programme_id = s.programme_id
            WHERE s.user_id = ?
        ");
        $bill_stmt->execute([$selected_student_id]);
        $debits = $bill_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Combine and sort ledger entries chronologically
        $ledger_entries = array_merge($debits, $credits);
        usort($ledger_entries, function($a, $b) {
            return strtotime($a['entry_date']) - strtotime($b['entry_date']);
        });
    }
}

// ─── LOAD ARREARS DIRECTORY (DEFAULTERS LIST) ───
$where_clauses = ["u.role = 'student' AND u.is_active = 1 AND sb.balance > 0"];
$params = [];

if ($filter_programme > 0) {
    $where_clauses[] = "s.programme_id = ?";
    $params[] = $filter_programme;
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

$defaulters_stmt = $db->prepare("
    SELECT u.id, u.username AS student_no, u.first_name, u.last_name, u.phone,
           p.code AS programme_code, sb.billed_amount, sb.paid_amount, sb.balance
    FROM users u
    JOIN student_balances sb ON u.id = sb.student_id
    LEFT JOIN students s ON u.id = s.user_id
    LEFT JOIN programmes p ON s.programme_id = p.id
    $where_sql
    ORDER BY sb.balance DESC
");
$defaulters_stmt->execute($params);
$defaulters = $defaulters_stmt->fetchAll(PDO::FETCH_ASSOC);

// Load Programmes for Filters
$programmes = $db->query("SELECT id, title, code FROM programmes ORDER BY code")->fetchAll(PDO::FETCH_ASSOC);

// Load All Active Students for Search Dropdown
$all_students = $db->query("SELECT id, username, first_name, last_name FROM users WHERE role = 'student' AND is_active = 1 ORDER BY last_name, first_name")->fetchAll(PDO::FETCH_ASSOC);

// --- SAFE LAYOUT PATH INITIALIZATION ---
$sidebarPath = '';
if (file_exists(__DIR__ . '/includes/sidebar.php')) {
    $sidebarPath = __DIR__ . '/includes/sidebar.php';
} elseif (file_exists(__DIR__ . '/../includes/sidebar.php')) {
    $sidebarPath = __DIR__ . '/../includes/sidebar.php';
}

$topbarPath = '';
if (file_exists(__DIR__ . '/includes/topbar.php')) {
    $topbarPath = __DIR__ . '/includes/topbar.php';
} elseif (file_exists(__DIR__ . '/../includes/topbar.php')) {
    $topbarPath = __DIR__ . '/../includes/topbar.php';
}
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
        body {
            display: flex !important;
            flex-direction: row !important;
            width: 100% !important;
            min-height: 100vh !important;
            margin: 0 !important;
            padding: 0 !important;
            background-color: #f8f9fa;
        }
        #sidebar, .sidebar, #sidebar-wrapper, .app-sidebar, .bg-light.border-right {
            min-width: 250px !important;
            width: 250px !important;
            flex-shrink: 0 !important;
        }
        #page-content-wrapper {
            flex-grow: 1 !important;
            min-width: 0 !important;
            display: flex !important;
            flex-direction: column !important;
        }
        .form-label { font-weight: bold; }
        .table th { background-color: #f8f9fa; }
        
        /* PRINT SPECIFIC STYLES FOR THE STATEMENT */
        @media print {
            body * { visibility: hidden; }
            #statement_print_area, #statement_print_area * { visibility: visible; }
            #statement_print_area {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                border: none !important;
            }
            .modal-footer, .btn-close, .btn-print-hidden { display: none !important; }
        }
    </style>
</head>
<body>

    <!-- 1. Left Column: Sidebar -->
    <?php if (!empty($sidebarPath) && file_exists($sidebarPath)) include_once $sidebarPath; ?>

    <!-- 2. Right Column: Content -->
    <div id="page-content-wrapper">
        <!-- Topbar -->
        <?php if (!empty($topbarPath) && file_exists($topbarPath)) include_once $topbarPath; ?>

        <div class="container-fluid mt-4 px-4 pb-5">
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3><i class="fas fa-file-invoice-dollar me-2 text-primary"></i>Fee Statements & Arrears Directory</h3>
                <a href="dashboard.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Dashboard</a>
            </div>

            <!-- SECTION 1: SEARCH & GENERATE INDIVIDUAL STATEMENT -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-primary text-white py-3">
                    <h5 class="mb-0"><i class="fas fa-search me-2"></i>Generate Student Fee Statement</h5>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label">Select Student</label>
                            <select name="student_id" class="form-select" required>
                                <option value="">-- Search Student by Name or Adm No. --</option>
                                <?php foreach ($all_students as $student): ?>
                                    <option value="<?= $student['id'] ?>" <?= $selected_student_id === (int)$student['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($student['last_name'] . ' ' . $student['first_name'] ?? '') ?> (<?= htmlspecialchars($student['username'] ?? '') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-dark w-100"><i class="fas fa-file-invoice me-1"></i> Pull Fee Statement</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- SECTION 2: INDIVIDUAL STATEMENT VIEW -->
            <?php if ($student_profile): ?>
                <div class="card border-0 shadow-sm mb-4" id="statement_print_area">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center btn-print-hidden">
                        <h5 class="mb-0 text-dark"><i class="fas fa-file-alt me-2 text-muted"></i>Fee Ledger Statement</h5>
                        <button onclick="window.print()" class="btn btn-sm btn-outline-primary"><i class="fas fa-print me-1"></i> Print Statement</button>
                    </div>
                    <div class="card-body p-4">
                        <!-- School Header for Print -->
                        <div class="text-center mb-4">
                            <h3 class="fw-bold text-primary mb-0">THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES</h3>
                            <p class="text-muted small">P.O. Box 429-01000 MOMBASA, KENYA | Email: tsmhs.mombasa@ac.ke</p>
                            <h5 class="text-dark fw-bold border-bottom border-top py-2">OFFICIAL STUDENT FEE STATEMENT</h5>
                        </div>

                        <!-- Student Metadata Grid -->
                        <div class="row g-3 mb-4">
                            <div class="col-sm-6">
                                <span class="text-muted small d-block">Student Name</span>
                                <strong><?= htmlspecialchars($student_profile['last_name'] . ' ' . $student_profile['first_name'] ?? '') ?></strong>
                            </div>
                            <div class="col-sm-6">
                                <span class="text-muted small d-block">Admission No</span>
                                <strong><?= htmlspecialchars($student_profile['student_no'] ?? '') ?></strong>
                            </div>
                            <div class="col-sm-6">
                                <span class="text-muted small d-block">Registered Programme</span>
                                <strong>[<?= htmlspecialchars($student_profile['programme_code'] ?? '') ?>] <?= htmlspecialchars($student_profile['programme_title'] ?? 'Unassigned') ?></strong>
                            </div>
                            <div class="col-sm-6">
                                <span class="text-muted small d-block">Ledger Status</span>
                                <span class="badge bg-<?= $student_profile['balance'] > 0 ? 'danger' : 'success' ?>">
                                    <?= $student_profile['balance'] > 0 ? 'Arrears Outstanding' : 'Cleared' ?>
                                </span>
                            </div>
                        </div>

                        <!-- Statement Table -->
                        <table class="table table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Doc Ref</th>
                                    <th>Transaction Description</th>
                                    <th class="text-end">Debit (Charges)</th>
                                    <th class="text-end">Credit (Payments)</th>
                                    <th class="text-end">Running Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $running_balance = 0.00;
                                foreach($ledger_entries as $entry): 
                                    $running_balance += (float)$entry['debit'] - (float)$entry['credit'];
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars(date('d-M-Y', strtotime($entry['entry_date']))) ?></td>
                                    <td><code><?= htmlspecialchars($entry['doc_no'] ?? '') ?></code></td>
                                    <td><?= htmlspecialchars($entry['description'] ?? '') ?></td>
                                    <td class="text-end text-danger"><?= $entry['debit'] > 0 ? 'KES ' . number_format($entry['debit'], 2) : '-' ?></td>
                                    <td class="text-end text-success"><?= $entry['credit'] > 0 ? 'KES ' . number_format($entry['credit'], 2) : '-' ?></td>
                                    <td class="text-end fw-bold">KES <?= number_format($running_balance, 2) ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <tr class="table-light">
                                    <th colspan="3" class="text-end text-uppercase">Summary Balances</th>
                                    <th class="text-end text-danger">Billed: KES <?= number_format($student_profile['billed_amount'] ?? 0, 2) ?></th>
                                    <th class="text-end text-success">Paid: KES <?= number_format($student_profile['paid_amount'] ?? 0, 2) ?></th>
                                    <th class="text-end bg-dark text-white">Owed: KES <?= number_format($student_profile['balance'] ?? 0, 2) ?></th>
                                </tr>
                            </tbody>
                        </table>
                        <p class="text-muted small mt-4 text-center">This statement is generated dynamically by the finance system and is valid without an official seal.</p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- SECTION 3: ARREARS / DEFAULTERS DIRECTORY -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3">
                    <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2 text-warning"></i>Active Arrears Directory (Defaulters List)</h5>
                    <span class="badge bg-danger"><?= count($defaulters) ?> Students with Pending Arrears</span>
                </div>
                <div class="card-body">
                    <!-- Directory Filters -->
                    <form method="GET" class="row g-3 mb-4 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label">Filter by Programme</label>
                            <select name="programme_id" class="form-select">
                                <option value="">-- All Programmes --</option>
                                <?php foreach ($programmes as $prog): ?>
                                    <option value="<?= $prog['id'] ?>" <?= $filter_programme === (int)$prog['id'] ? 'selected' : '' ?>>
                                        [<?= htmlspecialchars($prog['code']) ?>] <?= htmlspecialchars($prog['title'] ?? '') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter me-1"></i> Filter Defaulters</button>
                        </div>
                    </form>

                    <!-- Defaulters Table -->
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Adm No</th>
                                    <th>Student Name</th>
                                    <th>Programme</th>
                                    <th>Contact</th>
                                    <th>Billed</th>
                                    <th>Paid</th>
                                    <th class="text-danger">Balance Due</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($defaulters)): ?>
                                    <?php foreach ($defaulters as $d): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($d['student_no'] ?? '') ?></strong></td>
                                        <td><?= htmlspecialchars($d['last_name'] . ' ' . $d['first_name'] ?? '') ?></td>
                                        <td><span class="badge bg-secondary"><?= htmlspecialchars($d['programme_code'] ?? 'N/A') ?></span></td>
                                        <td><?= htmlspecialchars($d['phone'] ?? 'No Phone') ?></td>
                                        <td>KES <?= number_format($d['billed_amount'], 2) ?></td>
                                        <td>KES <?= number_format($d['paid_amount'], 2) ?></td>
                                        <td class="text-danger fw-bold">KES <?= number_format($d['balance'], 2) ?></td>
                                        <td class="text-center">
                                            <a href="?student_id=<?= $d['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-file-invoice-dollar me-1"></i> Ledger Statement
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-5">
                                            <i class="fas fa-check-circle fa-3x mb-3 text-success"></i><br>
                                            Incredible! No students found with outstanding fee balances under this filter.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div> <!-- End container-fluid -->
    </div> <!-- End page-content-wrapper -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>