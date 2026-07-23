<?php
// public/accounts/activity.php
$pageTitle = "Financial Audit Trail & Activity Log - TSMHS LMS";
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


// --- FILTERS ---
$filter_action = isset($_GET['action_type']) ? trim($_GET['action_type']) : '';
$filter_start  = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$filter_end    = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';

// Base query matching financial actions and entities
$where_clauses = ["(al.action IN ('payment_approved', 'payment_rejected', 'manual_payment_posted', 'login') OR al.model_type IN ('fee_payments', 'fee_structures', 'student_balances'))"];
$params = [];

if (!empty($filter_action)) {
    $where_clauses[] = "al.action = ?";
    $params[] = $filter_action;
}
if (!empty($filter_start)) {
    $where_clauses[] = "DATE(al.created_at) >= ?";
    $params[] = $filter_start;
}
if (!empty($filter_end)) {
    $where_clauses[] = "DATE(al.created_at) <= ?";
    $params[] = $filter_end;
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Fetch Audit Trail Logs
$log_stmt = $db->prepare("
    SELECT al.*, u.first_name, u.last_name, u.role AS user_role
    FROM activity_log al
    LEFT JOIN users u ON al.user_id = u.id
    $where_sql
    ORDER BY al.created_at DESC
");
$log_stmt->execute($params);
$logs = $log_stmt->fetchAll(PDO::FETCH_ASSOC);

// --- STATIC ACTIVITY COUNTS FOR WIDGETS (TODAY'S ACTIVITY) ---
$today_stmt = $db->query("
    SELECT 
        COUNT(CASE WHEN action = 'manual_payment_posted' THEN 1 END) AS manual_postings,
        COUNT(CASE WHEN action = 'payment_approved' THEN 1 END) AS approvals,
        COUNT(CASE WHEN action = 'payment_rejected' THEN 1 END) AS rejections
    FROM activity_log 
    WHERE DATE(created_at) = CURRENT_DATE()
");
$today_stats = $today_stmt->fetch(PDO::FETCH_ASSOC) ?: ['manual_postings' => 0, 'approvals' => 0, 'rejections' => 0];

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
        .table th { background-color: #f8f9fa; }
        .log-badge { font-size: 0.8rem; font-weight: bold; }
        
        @media print {
            body * { visibility: hidden; }
            #printableAuditTrail, #printableAuditTrail * { visibility: visible; }
            #printableAuditTrail {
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

    <!-- Right Column: Content Area -->
    <div id="page-content-wrapper">
        <!-- Topbar -->
        <?php if (!empty($topbarPath) && file_exists($topbarPath)) include_once $topbarPath; ?>

        <div class="container-fluid mt-4 px-4 pb-5" id="printableAuditTrail">
            
            <!-- Header section -->
            <div class="d-flex justify-content-between align-items-center mb-4 no-print">
                <h3><i class="fas fa-history me-2 text-primary"></i>Financial Audit Trail</h3>
                <div>
                    <button onclick="window.print()" class="btn btn-outline-primary btn-sm"><i class="fas fa-print me-1"></i> Print Log</button>
                    <a href="dashboard.php" class="btn btn-secondary btn-sm ms-1"><i class="fas fa-arrow-left me-1"></i>Dashboard</a>
                </div>
            </div>

            <!-- Print Header -->
            <div class="text-center d-none d-print-block mb-4">
                <h2 class="fw-bold text-primary mb-0">THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES</h2>
                <h5 class="text-muted">CONFIDENTIAL FINANCIAL AUDIT TRAIL STATEMENT</h5>
                <hr>
            </div>

            <!-- Today's Stats Cards -->
            <div class="row g-4 mb-4 no-print">
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm" style="border-left: 5px solid #10b981;">
                        <div class="card-body">
                            <small class="text-muted fw-bold text-uppercase">Today's Approvals</small>
                            <h3 class="mb-0 text-success fw-bold"><?= (int)$today_stats['approvals'] ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm" style="border-left: 5px solid #3b82f6;">
                        <div class="card-body">
                            <small class="text-muted fw-bold text-uppercase">Today's Manual Postings</small>
                            <h3 class="mb-0 text-primary fw-bold"><?= (int)$today_stats['manual_postings'] ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm" style="border-left: 5px solid #ef4444;">
                        <div class="card-body">
                            <small class="text-muted fw-bold text-uppercase">Today's Rejections</small>
                            <h3 class="mb-0 text-danger fw-bold"><?= (int)$today_stats['rejections'] ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="card border-0 shadow-sm mb-4 no-print">
                <div class="card-header bg-white">
                    <h5 class="mb-0 text-dark"><i class="fas fa-filter me-2 text-muted"></i>Filter Audit Trail</h5>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Action Type</label>
                            <select name="action_type" class="form-select">
                                <option value="">-- All Actions --</option>
                                <option value="manual_payment_posted" <?= $filter_action === 'manual_payment_posted' ? 'selected' : '' ?>>Manual Walk-in Posting</option>
                                <option value="payment_approved" <?= $filter_action === 'payment_approved' ? 'selected' : '' ?>>Online Payment Approval</option>
                                <option value="payment_rejected" <?= $filter_action === 'payment_rejected' ? 'selected' : '' ?>>Online Payment Rejection</option>
                                <option value="login" <?= $filter_action === 'login' ? 'selected' : '' ?>>Accountant Login Event</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Start Date</label>
                            <input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($filter_start) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">End Date</label>
                            <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($filter_end) ?>">
                        </div>
                        <div class="col-md-2 d-flex align-items-end gap-2">
                            <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Filter</button>
                            <a href="activity.php" class="btn btn-outline-secondary w-100">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Audit Logs List -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                    <h5 class="mb-0 text-dark"><i class="fas fa-list-ul me-2 text-muted"></i>Chronological Action Logs</h5>
                    <span class="badge bg-secondary"><?= count($logs) ?> logs recorded</span>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Timestamp</th>
                                    <th>Initiating Officer</th>
                                    <th>Action Category</th>
                                    <th>Event Description</th>
                                    <th class="no-print">IP Address</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($logs)): ?>
                                    <?php foreach ($logs as $log): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars(date('d-M-Y H:i:s', strtotime($log['created_at']))) ?></strong></td>
                                        <td>
                                            <strong><?= htmlspecialchars(($log['first_name'] ?? '') . ' ' . ($log['last_name'] ?? '')) ?></strong><br>
                                            <span class="badge bg-light text-dark border small" style="font-size: 0.7rem;"><?= htmlspecialchars($log['user_role'] ?? 'System Process') ?></span>
                                        </td>
                                        <td>
                                            <?php if ($log['action'] === 'payment_approved'): ?>
                                                <span class="badge bg-success log-badge">Approved Payment</span>
                                            <?php elseif ($log['action'] === 'payment_rejected'): ?>
                                                <span class="badge bg-danger log-badge">Rejected Payment</span>
                                            <?php elseif ($log['action'] === 'manual_payment_posted'): ?>
                                                <span class="badge bg-primary log-badge">Manual Posting</span>
                                            <?php elseif ($log['action'] === 'login'): ?>
                                                <span class="badge bg-info text-white log-badge">Session Login</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary log-badge"><?= strtoupper($log['action']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($log['description'] ?? '') ?></td>
                                        <td class="no-print"><code><?= htmlspecialchars($log['ip_address'] ?? '127.0.0.1') ?></code></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-5">
                                            <i class="fas fa-history fa-3x mb-3 text-secondary opacity-50"></i><br>
                                            No financial logs found matching your filters.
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