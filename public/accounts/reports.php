<?php
// public/accounts/reports.php
$pageTitle = "Financial Reports - TSMHS LMS";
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


// --- 1. OVERALL COHORT SUMMARY ---
$summary_stmt = $db->query("
    SELECT 
        COALESCE(SUM(billed_amount), 0) AS total_billed,
        COALESCE(SUM(paid_amount), 0) AS total_collected,
        COALESCE(SUM(balance), 0) AS total_outstanding
    FROM student_balances
");
$cohort_summary = $summary_stmt->fetch(PDO::FETCH_ASSOC);

// --- 2. COLLECTIONS BY PAYMENT METHOD ---
$method_stmt = $db->query("
    SELECT payment_method, COUNT(*) AS transactions, SUM(amount) AS total_amount
    FROM fee_payments
    WHERE status = 'approved'
    GROUP BY payment_method
    ORDER BY total_amount DESC
");
$method_data = $method_stmt->fetchAll(PDO::FETCH_ASSOC);

// --- 3. REVENUE COLLECTION PROGRESS BY PROGRAMME ---
$prog_stmt = $db->query("
    SELECT 
        p.code AS programme_code,
        p.title AS programme_title,
        COUNT(sb.student_id) AS total_students,
        COALESCE(SUM(sb.billed_amount), 0) AS billed,
        COALESCE(SUM(sb.paid_amount), 0) AS collected,
        COALESCE(SUM(sb.balance), 0) AS balance
    FROM programmes p
    JOIN students s ON p.id = s.programme_id
    LEFT JOIN student_balances sb ON s.user_id = sb.student_id
    GROUP BY p.id
    ORDER BY collected DESC
");
$programme_reports = $prog_stmt->fetchAll(PDO::FETCH_ASSOC);

// --- 4. RECENT COLLECTIONS LOG (Last 10 Verified Payments) ---
$recent_stmt = $db->query("
    SELECT p.*, u.first_name, u.last_name, u.username AS student_no
    FROM fee_payments p
    JOIN users u ON p.student_id = u.id
    WHERE p.status = 'approved'
    ORDER BY p.paid_at DESC, p.id DESC
    LIMIT 10
");
$verified_payments = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);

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
        .report-card { border-left: 5px solid; }
        
        @media print {
            body * { visibility: hidden; }
            #printableReportArea, #printableReportArea * { visibility: visible; }
            #printableReportArea {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
            }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

    <!-- Left Column: Sidebar -->
    <?php if (!empty($sidebarPath) && file_exists($sidebarPath)) include_once $sidebarPath; ?>

    <!-- Right Column: Main Content -->
    <div id="page-content-wrapper">
        <!-- Topbar -->
        <?php if (!empty($topbarPath) && file_exists($topbarPath)) include_once $topbarPath; ?>

        <div class="container-fluid mt-4 px-4 pb-5" id="printableReportArea">
            
            <!-- Report Header -->
            <div class="d-flex justify-content-between align-items-center mb-4 no-print">
                <h3><i class="fas fa-chart-line me-2 text-primary"></i>Financial Statements & Reports</h3>
                <div>
                    <button onclick="window.print()" class="btn btn-outline-primary btn-sm"><i class="fas fa-print me-1"></i> Print Report</button>
                    <a href="dashboard.php" class="btn btn-secondary btn-sm ms-1"><i class="fas fa-arrow-left me-1"></i>Dashboard</a>
                </div>
            </div>

            <!-- Print Header -->
            <div class="text-center d-none d-print-block mb-4">
                <h2 class="fw-bold text-primary mb-0">TOM SIMBA MEMORIAL HIGH SCHOOL</h2>
                <h5 class="text-muted">OFFICIAL END OF TERM FINANCIAL REPORT - SYSTEM EXTRACTION</h5>
                <hr>
            </div>

            <!-- Summary KPI Grid -->
            <div class="row g-4 mb-4">
                <div class="col-md-4">
                    <div class="card report-card border-0 shadow-sm border-primary">
                        <div class="card-body">
                            <small class="text-muted fw-bold text-uppercase">Total Invoiced Billing</small>
                            <h3 class="mb-0 text-primary fw-bold">KES <?= number_format($cohort_summary['total_billed'] ?? 0, 2) ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card report-card border-0 shadow-sm border-success">
                        <div class="card-body">
                            <small class="text-muted fw-bold text-uppercase">Approved Collections</small>
                            <h3 class="mb-0 text-success fw-bold">KES <?= number_format($cohort_summary['total_collected'] ?? 0, 2) ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card report-card border-0 shadow-sm border-danger">
                        <div class="card-body">
                            <small class="text-muted fw-bold text-uppercase">Outstanding Deficits</small>
                            <h3 class="mb-0 text-danger fw-bold">KES <?= number_format($cohort_summary['total_outstanding'] ?? 0, 2) ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <!-- Left: Collection by Channels -->
                <div class="col-md-5">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white py-3">
                            <h5 class="mb-0 text-dark"><i class="fas fa-wallet me-2 text-muted"></i>Collection by Channel</h5>
                        </div>
                        <div class="card-body">
                            <table class="table table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Payment Channel</th>
                                        <th class="text-center">Transactions</th>
                                        <th class="text-end">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($method_data as $m): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($m['payment_method'] ?? '') ?></strong></td>
                                        <td class="text-center"><?= $m['transactions'] ?></td>
                                        <td class="text-end fw-bold">KES <?= number_format($m['total_amount'] ?? 0, 2) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right: Collections Progress per Program -->
                <div class="col-md-7">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white py-3">
                            <h5 class="mb-0 text-dark"><i class="fas fa-university me-2 text-muted"></i>Revenue per Programme</h5>
                        </div>
                        <div class="card-body">
                            <table class="table table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Programme</th>
                                        <th class="text-end">Billed</th>
                                        <th class="text-end">Collected</th>
                                        <th class="text-end">Deficit</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($programme_reports as $pr): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($pr['programme_code'] ?? '') ?></strong></td>
                                        <td class="text-end text-muted">KES <?= number_format($pr['billed'] ?? 0, 2) ?></td>
                                        <td class="text-end text-success fw-bold">KES <?= number_format($pr['collected'] ?? 0, 2) ?></td>
                                        <td class="text-end text-danger">KES <?= number_format($pr['balance'] ?? 0, 2) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Collection History Audit Log -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 text-dark"><i class="fas fa-history me-2 text-muted"></i>Verified Collections History Ledger</h5>
                </div>
                <div class="card-body">
                    <table class="table table-striped align-middle">
                        <thead>
                            <tr>
                                <th>Ref ID</th>
                                <th>Student</th>
                                <th>Adm No</th>
                                <th>Method</th>
                                <th>Paid Date</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($verified_payments as $vp): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($vp['reference_no'] ?? '') ?></code></td>
                                <td><strong><?= htmlspecialchars($vp['last_name'] . ' ' . $vp['first_name'] ?? '') ?></strong></td>
                                <td><?= htmlspecialchars($vp['student_no'] ?? '') ?></td>
                                <td><?= htmlspecialchars($vp['payment_method'] ?? '') ?></td>
                                <td><?= htmlspecialchars($vp['paid_at'] ?? '') ?></td>
                                <td class="text-end fw-bold text-success">KES <?= number_format($vp['amount'] ?? 0, 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div> <!-- End container-fluid -->
    </div> <!-- End page-content-wrapper -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>