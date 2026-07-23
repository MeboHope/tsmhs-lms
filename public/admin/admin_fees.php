<?php
// admin/admin_fees.php
$pageTitle = "Fee Management - TSMHS LMS";
include '../database.php';
session_start();

function isLoggedIn() { return isset($_SESSION['user_id']); }
function requireLogin() { if (!isLoggedIn()) { header("Location: signin.php"); exit(); } }
function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) { header("Location: unauthorized.php"); exit(); }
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

// Check which columns exist in fees table
$feeColumns = [];
$colResult = $db->query("SHOW COLUMNS FROM fee_payments");
foreach ($colResult->fetchAll(PDO::FETCH_ASSOC) as $col) {
    $feeColumns[] = $col['Field'];
}

$hasVerifiedBy      = in_array('verified_by', $feeColumns);
$hasPaymentMethod   = in_array('payment_method', $feeColumns);
$hasTransactionId   = in_array('transaction_id', $feeColumns);
$hasReferenceNumber = in_array('reference_number', $feeColumns);
$hasPaymentProof    = in_array('payment_proof', $feeColumns);
$hasRejectionReason = in_array('rejection_reason', $feeColumns);
$hasSubmittedAt     = in_array('submitted_at', $feeColumns);
$hasPaymentDate     = in_array('payment_date', $feeColumns);

// ═══════════════════════════════════════════════════
// HANDLE POST ACTIONS — Safe Version
// ═══════════════════════════════════════════════════
$message  = '';
$msg_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    switch ($_POST['action']) {

        // ── Add Single Fee ──────────────────────────
        case 'add_fee':
            try {
                $stmt = $db->prepare("
                    INSERT INTO fee_payments 
                        (student_id, fee_type, amount, due_date, description, 
                         academic_year, semester, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'unpaid', NOW())
                ");
                $stmt->execute([
                    intval($_POST['student_id']),
                    trim($_POST['fee_type']),
                    floatval($_POST['amount']),
                    $_POST['due_date'],
                    trim($_POST['description'] ?? ''),
                    $_POST['academic_year'],
                    $_POST['semester']
                ]);
                $message  = "Fee record added successfully.";
                $msg_type = "success";
            } catch (PDOException $e) {
                $message  = "Error adding fee: " . $e->getMessage();
                $msg_type = "danger";
            }
            break;

        // ── Bulk Assign ─────────────────────────────
        case 'bulk_add':
            try {
                $where_clause = "WHERE role = 'student'";
                $params = [];

                if (!empty($_POST['target_year'])) {
                    $where_clause .= " AND year_level = ?";
                    $params[] = $_POST['target_year'];
                }
                if (!empty($_POST['target_program'])) {
                    $where_clause .= " AND program = ?";
                    $params[] = $_POST['target_program'];
                }

                $stmt = $db->prepare("SELECT id FROM users $where_clause");
                $stmt->execute($params);
                $target_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $insert = $db->prepare("
                    INSERT INTO fees 
                        (student_id, fee_type, amount, due_date, description,
                         academic_year, semester, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'unpaid', NOW())
                ");

                $count = 0;
                foreach ($target_students as $s) {
                    $insert->execute([
                        $s['id'],
                        trim($_POST['fee_type']),
                        floatval($_POST['amount']),
                        $_POST['due_date'],
                        trim($_POST['description'] ?? ''),
                        $_POST['academic_year'],
                        $_POST['semester']
                    ]);
                    $count++;
                }
                $message  = "Fee assigned to $count student(s) successfully.";
                $msg_type = "success";
            } catch (PDOException $e) {
                $message  = "Error in bulk assign: " . $e->getMessage();
                $msg_type = "danger";
            }
            break;

        // ── Verify Payment ──────────────────────────
        case 'verify_payment':
            try {
                // Build query based on available columns
                if ($hasVerifiedBy && $hasTransactionId && $hasPaymentDate) {
                    $stmt = $db->prepare("
                        UPDATE fees 
                        SET status       = 'paid',
                            transaction_id = ?,
                            payment_date   = NOW(),
                            verified_by    = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        trim($_POST['transaction_id'] ?? ''),
                        $user['id'],
                        intval($_POST['fee_id'])
                    ]);
                } elseif ($hasPaymentDate) {
                    $stmt = $db->prepare("
                        UPDATE fees 
                        SET status = 'paid', payment_date = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([intval($_POST['fee_id'])]);
                } else {
                    $stmt = $db->prepare("UPDATE fees SET status = 'paid' WHERE id = ?");
                    $stmt->execute([intval($_POST['fee_id'])]);
                }
                $message  = "Payment verified and confirmed successfully.";
                $msg_type = "success";
            } catch (PDOException $e) {
                $message  = "Error verifying payment: " . $e->getMessage();
                $msg_type = "danger";
            }
            break;

        // ── Reject Payment ──────────────────────────
        case 'reject_payment':
            try {
                if ($hasRejectionReason && $hasPaymentProof) {
                    $stmt = $db->prepare("
                        UPDATE fees 
                        SET status           = 'unpaid',
                            rejection_reason = ?,
                            payment_proof    = NULL
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        trim($_POST['reject_reason'] ?? ''),
                        intval($_POST['fee_id'])
                    ]);
                } elseif ($hasRejectionReason) {
                    $stmt = $db->prepare("
                        UPDATE fees 
                        SET status = 'unpaid', rejection_reason = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        trim($_POST['reject_reason'] ?? ''),
                        intval($_POST['fee_id'])
                    ]);
                } else {
                    $stmt = $db->prepare("UPDATE fees SET status = 'unpaid' WHERE id = ?");
                    $stmt->execute([intval($_POST['fee_id'])]);
                }
                $message  = "Payment rejected. Student will be notified.";
                $msg_type = "warning";
            } catch (PDOException $e) {
                $message  = "Error rejecting payment: " . $e->getMessage();
                $msg_type = "danger";
            }
            break;

        // ── Mark Paid (Manual) ──────────────────────
        case 'mark_paid':
            try {
                // Build SET clause based on available columns
                $setClauses = ["status = 'paid'"];
                $params     = [];

                if ($hasPaymentMethod) {
                    $setClauses[] = "payment_method = ?";
                    $params[]     = $_POST['payment_method'] ?? 'Cash';
                }
                if ($hasTransactionId) {
                    $setClauses[] = "transaction_id = ?";
                    $params[]     = trim($_POST['transaction_id'] ?? '');
                }
                if ($hasPaymentDate) {
                    $setClauses[] = "payment_date = NOW()";
                }
                if ($hasVerifiedBy) {
                    $setClauses[] = "verified_by = ?";
                    $params[]     = $user['id'];
                }

                $params[] = intval($_POST['fee_id']);
                $setSQL   = implode(', ', $setClauses);

                $stmt = $db->prepare("UPDATE fees SET $setSQL WHERE id = ?");
                $stmt->execute($params);

                $message  = "Payment recorded successfully.";
                $msg_type = "success";
            } catch (PDOException $e) {
                $message  = "Error recording payment: " . $e->getMessage();
                $msg_type = "danger";
            }
            break;

        // ── Waive Fee ───────────────────────────────
        case 'waive_fee':
            try {
                $waive_reason = trim($_POST['waive_reason'] ?? 'Administrative decision');

                // Build SET clause based on available columns
                $setClauses = ["status = 'waived'"];
                $params     = [];

                // Always update description with waiver reason
                $setClauses[] = "description = CONCAT(IFNULL(description, ''), ' | WAIVED: ', ?)";
                $params[]     = $waive_reason;

                if ($hasVerifiedBy) {
                    $setClauses[] = "verified_by = ?";
                    $params[]     = $user['id'];
                }

                $params[] = intval($_POST['fee_id']);
                $setSQL   = implode(', ', $setClauses);

                $stmt = $db->prepare("UPDATE fees SET $setSQL WHERE id = ?");
                $stmt->execute($params);

                $message  = "Fee has been waived successfully.";
                $msg_type = "success";
            } catch (PDOException $e) {
                $message  = "Error waiving fee: " . $e->getMessage();
                $msg_type = "danger";
            }
            break;

        // ── Delete Fee ──────────────────────────────
        case 'delete_fee':
            try {
                $stmt = $db->prepare("DELETE FROM fees WHERE id = ?");
                $stmt->execute([intval($_POST['fee_id'])]);
                $message  = "Fee record deleted successfully.";
                $msg_type = "warning";
            } catch (PDOException $e) {
                $message  = "Error deleting fee: " . $e->getMessage();
                $msg_type = "danger";
            }
            break;

        default:
            $message  = "Unknown action.";
            $msg_type = "danger";
    }
}

// ═══════════════════════════════════════════════════
// AUTO-UPDATE OVERDUE
// ═══════════════════════════════════════════════════
$db->query("UPDATE fee_payments SET status = 'overdue' WHERE status = 'unpaid' AND due_date < CURDATE()");

// ═══════════════════════════════════════════════════
// FETCH STATISTICS
// ═══════════════════════════════════════════════════
$stmt = $db->query("
    SELECT
        COUNT(*) AS total_records,
        COALESCE(SUM(amount), 0) AS total_amount,
        COALESCE(SUM(CASE WHEN status='paid' THEN amount END), 0) AS collected,
        COALESCE(SUM(CASE WHEN status='unpaid' THEN amount END), 0) AS pending,
        COALESCE(SUM(CASE WHEN status='overdue' THEN amount END), 0) AS overdue_amount,
        COALESCE(SUM(CASE WHEN status='pending_verification' THEN amount END), 0) AS verifying,
        COUNT(CASE WHEN status='pending_verification' THEN 1 END) AS verify_count,
        COUNT(CASE WHEN status='overdue' THEN 1 END) AS overdue_count,
        COUNT(CASE WHEN status='paid' THEN 1 END) AS paid_count,
        COUNT(CASE WHEN status='waived' THEN 1 END) AS waived_count
    FROM fee_payments
");
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
$pending_fee_count = $stats['verify_count'];
$collectionRate = $stats['total_amount'] > 0 ? round(($stats['collected'] / $stats['total_amount']) * 100, 1) : 0;
// ═══════════════════════════════════════════════════
// FETCH STUDENTS LIST (Safe version)
// ═══════════════════════════════════════════════════

// First, check which columns exist
$existingColumns = [];
$colCheck = $db->query("SHOW COLUMNS FROM users");
foreach ($colCheck->fetchAll(PDO::FETCH_ASSOC) as $col) {
    $existingColumns[] = $col['Field'];
}

// Build SELECT dynamically based on available columns
$selectParts = ['id', "CONCAT(first_name,' ',last_name) AS full_name"];
if (in_array('student_id_number', $existingColumns)) $selectParts[] = 'student_id_number';
else $selectParts[] = "NULL AS student_id_number";

if (in_array('program', $existingColumns)) $selectParts[] = 'program';
else $selectParts[] = "NULL AS program";

if (in_array('year_level', $existingColumns)) $selectParts[] = 'year_level';
else $selectParts[] = "NULL AS year_level";

$selectSQL = implode(', ', $selectParts);
$stmt = $db->query("SELECT $selectSQL FROM users WHERE role='student' ORDER BY last_name");
$students_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
// ═══════════════════════════════════════════════════
// FETCH STUDENTS LIST
// ═══════════════════════════════════════════════════
$stmt = $db->query("SELECT id, CONCAT(first_name,' ',last_name) AS full_name, 
                     admission_no, programmes, year_level 
                     FROM users WHERE role='student' ORDER BY last_name");
$students_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ═══════════════════════════════════════════════════
// FETCH FEE RECORDS (Safe version)
// ═══════════════════════════════════════════════════

// Build safe column list for users join
$userJoinCols = "CONCAT(u.first_name,' ',u.last_name) AS student_name, u.email";
if (in_array('student_id_number', $existingColumns)) $userJoinCols .= ", u.student_id_number";
else $userJoinCols .= ", NULL AS student_id_number";
if (in_array('program', $existingColumns)) $userJoinCols .= ", u.program";
else $userJoinCols .= ", NULL AS program";
if (in_array('year_level', $existingColumns)) $userJoinCols .= ", u.year_level";
else $userJoinCols .= ", NULL AS year_level";

$f_status = $_GET['status'] ?? '';
$f_year   = $_GET['year'] ?? '';
$f_sem    = $_GET['semester'] ?? '';
$search   = $_GET['search'] ?? '';

$where = "WHERE 1=1";
$params = [];

if ($f_status) { $where .= " AND f.status = ?"; $params[] = $f_status; }
if ($f_year)   { $where .= " AND f.academic_year = ?"; $params[] = $f_year; }
if ($f_sem)    { $where .= " AND f.semester = ?"; $params[] = $f_sem; }
if ($search) {
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    // Only search student_id_number if column exists
    if (in_array('student_id_number', $existingColumns)) {
        $where .= " OR u.student_id_number LIKE ?";
        $params[] = "%$search%";
    }
}

$stmt = $db->prepare("
    SELECT f.*, $userJoinCols
    FROM fees f
    JOIN users u ON f.student_id = u.id
    $where
    ORDER BY FIELD(f.status,'pending_verification','overdue','unpaid','paid','waived'), 
             f.due_date ASC
");
$stmt->execute($params);
$fees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ═══════════════════════════════════════════════════
// CONSTANTS
// ═══════════════════════════════════════════════════
$academic_years  = ['2022-2023','2023-2024','2024-2025','2025-2026'];
$semesters       = ['1st Semester','2nd Semester','Summer'];
$fee_types       = ['Tuition Fee','Laboratory Fee','Miscellaneous Fee','Library Fee',
                    'Student Activity Fee','Clinical Rotation Fee','Medical Examination Fee',
                    'Graduation Fee','ID Card Fee','Insurance Fee','Other'];
$payment_methods = ['Cash','Bank Transfer','M-Pesa','Airtel Money','Check','Online Banking'];

function statusBadge($status) {
    $map = [
        'paid'                 => ['bg'=>'success', 'icon'=>'check-circle',       'text'=>'Paid'],
        'unpaid'               => ['bg'=>'danger',  'icon'=>'times-circle',       'text'=>'Unpaid'],
        'pending_verification' => ['bg'=>'warning', 'icon'=>'hourglass-half',     'text'=>'Pending'],
        'overdue'              => ['bg'=>'dark',    'icon'=>'exclamation-triangle','text'=>'Overdue'],
        'waived'               => ['bg'=>'info',    'icon'=>'gift',               'text'=>'Waived'],
    ];
    $s = $map[$status] ?? ['bg'=>'secondary','icon'=>'question','text'=>ucfirst($status)];
    return '<span class="badge bg-'.$s['bg'].'"><i class="fas fa-'.$s['icon'].' me-1"></i>'.$s['text'].'</span>';
}

// Active tab from URL
$activeTab = $_GET['tab'] ?? 'all';
// Open add modal if requested
$openAddModal = isset($_GET['action']) && $_GET['action'] === 'add';
?>

<?php include 'sidebar.php'; ?>
<?php include 'topbar.php'; ?>

<!-- Main Content -->
<div class="main-content">
    <!-- Top Navbar -->
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-money-bill-wave me-2"></i>Fee Management</h5>
            <span><i class="fas fa-calendar-alt me-1"></i> <?php echo date('l, F j, Y'); ?></span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <div class="dropdown">
                <button class="btn btn-light position-relative" data-bs-toggle="dropdown">
                    <i class="fas fa-bell"></i>
                    <?php if($pending_fee_count > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                        <?php echo $pending_fee_count; ?>
                    </span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end p-3" style="width:300px;">
                    <h6 class="mb-3">Fee Alerts</h6>
                    <?php if ($pending_fee_count > 0): ?>
                    <div class="notification-item unread">
                        <strong><i class="fas fa-clock text-warning me-1"></i> <?php echo $pending_fee_count; ?> payment(s) need verification</strong>
                    </div>
                    <?php endif; ?>
                    <?php if ($stats['overdue_count'] > 0): ?>
                    <div class="notification-item unread">
                        <strong><i class="fas fa-exclamation-triangle text-danger me-1"></i> <?php echo $stats['overdue_count']; ?> overdue fee(s)</strong>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="dropdown">
                <button class="btn btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                    <div class="avatar"><?php echo strtoupper(substr($user['first_name'], 0, 1)); ?></div>
                    <span><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></span>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a>
                    <a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a>
                    <hr class="dropdown-divider">
                    <a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $msg_type === 'success' ? 'success' : ($msg_type === 'warning' ? 'warning' : 'danger'); ?> alert-dismissible fade show" role="alert">
        <i class="fas fa-<?php echo $msg_type === 'success' ? 'check-circle' : ($msg_type === 'warning' ? 'exclamation-triangle' : 'times-circle'); ?> me-2"></i>
        <?php echo htmlspecialchars($message); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Stats Cards -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left: 4px solid #27ae60;">
                <div class="icon" style="background:rgba(39,174,96,.1);color:#27ae60;">
                    <i class="fas fa-check-double"></i>
                </div>
                <h3>KSh <?php echo number_format($stats['collected'], 0); ?></h3>
                <p>Total Collected</p>
                <small class="text-muted"><?php echo $stats['paid_count']; ?> payments</small>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left: 4px solid #e74c3c;">
                <div class="icon" style="background:rgba(231,76,60,.1);color:#e74c3c;">
                    <i class="fas fa-clock"></i>
                </div>
                <h3>KSh <?php echo number_format($stats['pending'], 0); ?></h3>
                <p>Pending Payment</p>
                <small class="text-muted">Awaiting payment</small>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left: 4px solid #f39c12;">
                <div class="icon" style="background:rgba(243,156,18,.1);color:#f39c12;">
                    <i class="fas fa-search-dollar"></i>
                </div>
                <h3>KSh <?php echo number_format($stats['verifying'], 0); ?></h3>
                <p>Pending Verification</p>
                <small class="text-muted"><?php echo $stats['verify_count']; ?> need review</small>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left: 4px solid #2c3e50;">
                <div class="icon" style="background:rgba(44,62,80,.1);color:#2c3e50;">
                    <i class="fas fa-exclamation-triangle"></i>
                </div>
                <h3>KSh <?php echo number_format($stats['overdue_amount'], 0); ?></h3>
                <p>Overdue</p>
                <small class="text-danger"><?php echo $stats['overdue_count']; ?> students overdue</small>
            </div>
        </div>
    </div>

    <!-- Collection Progress -->
    <div class="content-card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5><i class="fas fa-chart-line me-2"></i>Collection Progress</h5>
            <div class="d-flex gap-2">
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addFeeModal">
                    <i class="fas fa-plus-circle me-1"></i>Add Fee
                </button>
                <button class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#bulkFeeModal">
                    <i class="fas fa-users me-1"></i>Bulk Assign
                </button>
                <a href="fee_export.php?<?php echo http_build_query($_GET); ?>" class="btn btn-success btn-sm">
                    <i class="fas fa-file-excel me-1"></i>Export
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="d-flex justify-content-between mb-2">
                <span class="text-muted">Overall Collection Rate</span>
                <strong style="font-size:1.2rem;color:#27ae60"><?php echo $collectionRate; ?>%</strong>
            </div>
            <div class="progress mb-3" style="height:12px;border-radius:6px;">
                <div class="progress-bar bg-success" style="width:<?php echo $collectionRate; ?>%;border-radius:6px;"></div>
            </div>
            <div class="d-flex flex-wrap gap-4">
                <small><span style="display:inline-block;width:10px;height:10px;background:#27ae60;border-radius:50%;margin-right:5px"></span>Collected: <strong>KSh <?php echo number_format($stats['collected'], 2); ?></strong></small>
                <small><span style="display:inline-block;width:10px;height:10px;background:#e74c3c;border-radius:50%;margin-right:5px"></span>Pending: <strong>KSh <?php echo number_format($stats['pending'], 2); ?></strong></small>
                <small><span style="display:inline-block;width:10px;height:10px;background:#f39c12;border-radius:50%;margin-right:5px"></span>Verifying: <strong><?php echo $stats['verify_count']; ?></strong></small>
                <small><span style="display:inline-block;width:10px;height:10px;background:#2c3e50;border-radius:50%;margin-right:5px"></span>Overdue: <strong><?php echo $stats['overdue_count']; ?></strong></small>
                <small><span style="display:inline-block;width:10px;height:10px;background:#9b59b6;border-radius:50%;margin-right:5px"></span>Waived: <strong><?php echo $stats['waived_count']; ?></strong></small>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-0" id="feeTabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?php echo $activeTab === 'all' ? 'active' : ''; ?>" id="all-tab" data-bs-toggle="tab" href="#allFees" role="tab">
                <i class="fas fa-list me-1"></i> All Records
                <span class="badge bg-primary ms-1"><?php echo count($fees); ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $activeTab === 'pending' ? 'active' : ''; ?>" id="pending-tab" data-bs-toggle="tab" href="#pendingFees" role="tab">
                <i class="fas fa-hourglass-half me-1"></i> Pending Verification
                <?php if ($stats['verify_count'] > 0): ?>
                <span class="badge bg-danger ms-1"><?php echo $stats['verify_count']; ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $activeTab === 'overdue' ? 'active' : ''; ?>" id="overdue-tab" data-bs-toggle="tab" href="#overdueFees" role="tab">
                <i class="fas fa-exclamation-triangle me-1"></i> Overdue
                <?php if ($stats['overdue_count'] > 0): ?>
                <span class="badge bg-dark ms-1"><?php echo $stats['overdue_count']; ?></span>
                <?php endif; ?>
            </a>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Tab: All Records -->
        <div class="tab-pane fade <?php echo $activeTab === 'all' ? 'show active' : ''; ?>" id="allFees" role="tabpanel">
            <div class="content-card" style="border-radius: 0 0 10px 10px;">
                <!-- Filter Bar -->
                <div class="card-body" style="background:#f8f9fa;border-bottom:1px solid #e9ecef;">
                    <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
                        <div class="input-group" style="max-width:250px">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="text" name="search" class="form-control form-control-sm" 
                                   placeholder="Search student..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <select name="status" class="form-select form-select-sm" style="max-width:180px">
                            <option value="">All Statuses</option>
                            <option value="unpaid" <?php echo $f_status==='unpaid'?'selected':''; ?>>Unpaid</option>
                            <option value="paid" <?php echo $f_status==='paid'?'selected':''; ?>>Paid</option>
                            <option value="pending_verification" <?php echo $f_status==='pending_verification'?'selected':''; ?>>Pending</option>
                            <option value="overdue" <?php echo $f_status==='overdue'?'selected':''; ?>>Overdue</option>
                            <option value="waived" <?php echo $f_status==='waived'?'selected':''; ?>>Waived</option>
                        </select>
                        <select name="year" class="form-select form-select-sm" style="max-width:160px">
                            <option value="">All Years</option>
                            <?php foreach ($academic_years as $y): ?>
                            <option value="<?php echo $y; ?>" <?php echo $f_year===$y?'selected':''; ?>><?php echo $y; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="semester" class="form-select form-select-sm" style="max-width:160px">
                            <option value="">All Semesters</option>
                            <?php foreach ($semesters as $sem): ?>
                            <option value="<?php echo $sem; ?>" <?php echo $f_sem===$sem?'selected':''; ?>><?php echo $sem; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter me-1"></i>Filter</button>
                        <a href="admin_fees.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-times"></i></a>
                    </form>
                </div>

                <!-- Fee Table -->
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-hover mb-0" id="feeTable">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Program</th>
                                    <th>Fee Type</th>
                                    <th>Semester / Year</th>
                                    <th>Amount</th>
                                    <th>Due Date</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($fees)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5">
                                        <i class="fas fa-inbox" style="font-size:2rem;color:#ddd;display:block;margin-bottom:10px"></i>
                                        <p class="text-muted mb-0">No fee records found. Try adjusting your filters.</p>
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($fees as $fee): ?>
                                <tr class="<?php echo $fee['status']==='overdue' ? 'table-danger' : ($fee['status']==='pending_verification' ? 'table-warning' : ''); ?>" 
                                    style="<?php echo $fee['status']==='overdue' ? 'background:rgba(231,76,60,.05)' : ''; ?>">
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="avatar" style="width:35px;height:35px;font-size:14px;">
                                                <?php echo strtoupper(substr($fee['student_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($fee['student_name']); ?></strong>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($fee['student_id_number'] ?? ''); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark"><?php echo htmlspecialchars($fee['program'] ?? 'N/A'); ?></span>
                                        <br><small class="text-muted">Year <?php echo htmlspecialchars($fee['year_level'] ?? '-'); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($fee['fee_type']); ?></td>
                                    <td>
                                        <small><?php echo htmlspecialchars($fee['semester']); ?></small>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($fee['academic_year']); ?></small>
                                    </td>
                                    <td><strong>KSh <?php echo number_format($fee['amount'], 2); ?></strong></td>
                                    <td>
                                        <?php echo date('M d, Y', strtotime($fee['due_date'])); ?>
                                        <?php 
                                        $days_left = (strtotime($fee['due_date']) - time()) / 86400;
                                        if (!in_array($fee['status'], ['paid','waived'])):
                                            if ($days_left < 0): ?>
                                                <br><span class="badge bg-danger" style="font-size:.65rem"><?php echo abs(floor($days_left)); ?> days overdue</span>
                                            <?php elseif ($days_left <= 7): ?>
                                                <br><span class="badge bg-warning text-dark" style="font-size:.65rem"><?php echo ceil($days_left); ?> days left</span>
                                        <?php endif; endif; ?>
                                    </td>
                                    <td><?php echo statusBadge($fee['status']); ?></td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <button class="btn btn-sm btn-outline-info" title="View Details"
                                                    onclick='viewFee(<?php echo json_encode($fee); ?>)'>
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if ($fee['status'] === 'pending_verification'): ?>
                                            <button class="btn btn-sm btn-outline-success" title="Verify" 
                                                    onclick='verifyPayment(<?php echo json_encode($fee); ?>)'>
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger" title="Reject"
                                                    onclick='rejectPayment(<?php echo $fee["id"]; ?>)'>
                                                <i class="fas fa-times"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if (in_array($fee['status'], ['unpaid', 'overdue'])): ?>
                                            <button class="btn btn-sm btn-outline-success" title="Mark Paid"
                                                    onclick='markPaid(<?php echo $fee["id"]; ?>)'>
                                                <i class="fas fa-dollar-sign"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-secondary" title="Waive"
                                                    onclick='waiveFee(<?php echo $fee["id"]; ?>)'>
                                                <i class="fas fa-gift"></i>
                                            </button>
                                            <?php endif; ?>
                                            <form method="POST" style="display:inline" onsubmit="return confirm('Delete this fee record?')">
                                                <input type="hidden" name="action" value="delete_fee">
                                                <input type="hidden" name="fee_id" value="<?php echo $fee['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab: Pending Verification -->
        <div class="tab-pane fade <?php echo $activeTab === 'pending' ? 'show active' : ''; ?>" id="pendingFees" role="tabpanel">
            <div class="content-card" style="border-radius: 0 0 10px 10px;">
                <div class="card-body">
                    <div class="row g-3">
                        <?php
                        $has_pending = false;
                        foreach ($fees as $fee):
                            if ($fee['status'] !== 'pending_verification') continue;
                            $has_pending = true;
                        ?>
                        <div class="col-lg-6 col-xl-4">
                            <div class="card border-warning h-100">
                                <div class="card-header bg-warning bg-opacity-10 d-flex justify-content-between align-items-center">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar" style="width:32px;height:32px;font-size:12px;background:linear-gradient(135deg,#f39c12,#e67e22);color:#fff;">
                                            <?php echo strtoupper(substr($fee['student_name'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <strong style="font-size:.85rem"><?php echo htmlspecialchars($fee['student_name']); ?></strong>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($fee['student_id_number'] ?? ''); ?></small>
                                        </div>
                                    </div>
                                    <span class="badge bg-warning text-dark"><i class="fas fa-hourglass-half me-1"></i>Review</span>
                                </div>
                                <div class="card-body">
                                    <div class="d-flex justify-content-between mb-2">
                                        <small class="text-muted">Fee Type</small>
                                        <strong style="font-size:.85rem"><?php echo htmlspecialchars($fee['fee_type']); ?></strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <small class="text-muted">Amount</small>
                                        <strong style="color:#e67e22">KSh <?php echo number_format($fee['amount'], 2); ?></strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <small class="text-muted">Method</small>
                                        <strong style="font-size:.85rem"><?php echo htmlspecialchars($fee['payment_method'] ?? 'N/A'); ?></strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <small class="text-muted">Reference</small>
                                        <strong style="font-size:.85rem;font-family:monospace"><?php echo htmlspecialchars($fee['reference_number'] ?? 'N/A'); ?></strong>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <small class="text-muted">Submitted</small>
                                        <small><?php echo $fee['submitted_at'] ? date('M d, Y g:i A', strtotime($fee['submitted_at'])) : 'N/A'; ?></small>
                                    </div>
                                    <?php if (!empty($fee['payment_proof'])): ?>
                                    <a href="<?php echo htmlspecialchars($fee['payment_proof']); ?>" target="_blank" 
                                       class="btn btn-sm btn-outline-info w-100 mt-2">
                                        <i class="fas fa-file-image me-1"></i> View Payment Proof
                                    </a>
                                    <?php endif; ?>
                                </div>
                                <div class="card-footer d-flex gap-2">
                                    <form method="POST" class="flex-fill">
                                        <input type="hidden" name="action" value="verify_payment">
                                        <input type="hidden" name="fee_id" value="<?php echo $fee['id']; ?>">
                                        <input type="hidden" name="transaction_id" value="<?php echo htmlspecialchars($fee['reference_number'] ?? ''); ?>">
                                        <button type="submit" class="btn btn-success btn-sm w-100">
                                            <i class="fas fa-check me-1"></i>Approve
                                        </button>
                                    </form>
                                    <button class="btn btn-danger btn-sm flex-fill" onclick="rejectPayment(<?php echo $fee['id']; ?>)">
                                        <i class="fas fa-times me-1"></i>Reject
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>

                        <?php if (!$has_pending): ?>
                        <div class="col-12 text-center py-5">
                            <i class="fas fa-check-circle" style="font-size:3rem;color:#27ae60;opacity:.4"></i>
                            <h5 class="mt-3 text-muted">All Caught Up!</h5>
                            <p class="text-muted">No pending payment verifications at the moment.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab: Overdue -->
        <div class="tab-pane fade <?php echo $activeTab === 'overdue' ? 'show active' : ''; ?>" id="overdueFees" role="tabpanel">
            <div class="content-card" style="border-radius: 0 0 10px 10px;">
                <div class="card-body">
                    <?php
                    $has_overdue = false;
                    foreach ($fees as $fee):
                        if ($fee['status'] !== 'overdue') continue;
                        $has_overdue = true;
                        $days_over = floor((time() - strtotime($fee['due_date'])) / 86400);
                        $severity_class = $days_over > 30 ? 'danger' : ($days_over > 14 ? 'warning' : 'info');
                    ?>
                    <div class="d-flex justify-content-between align-items-center p-3 mb-2 rounded-3" 
                         style="background:rgba(231,76,60,.05);border-left:4px solid <?php echo $days_over>30?'#c0392b':($days_over>14?'#e67e22':'#f39c12'); ?>">
                        <div class="d-flex align-items-center gap-3">
                            <div class="avatar" style="width:40px;height:40px;font-size:14px;background:linear-gradient(135deg,#e74c3c,#c0392b);color:#fff;">
                                <?php echo strtoupper(substr($fee['student_name'], 0, 1)); ?>
                            </div>
                            <div>
                                <strong><?php echo htmlspecialchars($fee['student_name']); ?></strong>
                                <br><small class="text-muted"><?php echo htmlspecialchars($fee['student_id_number'] ?? ''); ?> · <?php echo htmlspecialchars($fee['email'] ?? ''); ?></small>
                            </div>
                        </div>
                        <div class="text-end">
                            <small class="text-muted"><?php echo htmlspecialchars($fee['fee_type']); ?></small>
                            <br><strong>KSh <?php echo number_format($fee['amount'], 2); ?></strong>
                        </div>
                        <div class="text-center" style="min-width:70px">
                            <strong style="font-size:1.5rem;color:#e74c3c"><?php echo $days_over; ?></strong>
                            <br><small class="text-muted">days</small>
                        </div>
                        <div class="d-flex gap-1">
                            <button class="btn btn-sm btn-success" onclick="markPaid(<?php echo $fee['id']; ?>)" title="Record Payment">
                                <i class="fas fa-check"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-primary" title="Send Reminder">
                                <i class="fas fa-envelope"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-secondary" onclick="waiveFee(<?php echo $fee['id']; ?>)" title="Waive">
                                <i class="fas fa-gift"></i>
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <?php if (!$has_overdue): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-smile-beam" style="font-size:3rem;color:#27ae60;opacity:.4"></i>
                        <h5 class="mt-3 text-muted">No Overdue Fees</h5>
                        <p class="text-muted">All students are up to date with their payments!</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODALS
     ═══════════════════════════════════════════════════════════ -->

<!-- Add Fee Modal -->
<div class="modal fade" id="addFeeModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Fee Record</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_fee">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Student</label>
                            <select name="student_id" required class="form-select">
                                <option value="">— Select Student —</option>
                                <?php foreach ($students_list as $s): ?>
                                <option value="<?php echo $s['id']; ?>">
                                    <?php echo htmlspecialchars($s['full_name']); ?> 
                                    (<?php echo $s['student_id_number'] ?? 'N/A'; ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Fee Type</label>
                            <select name="fee_type" required class="form-select">
                                <?php foreach ($fee_types as $ft): ?>
                                <option value="<?php echo $ft; ?>"><?php echo $ft; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Amount (KSh)</label>
                            <input type="number" name="amount" step="0.01" min="0" required class="form-control" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Due Date</label>
                            <input type="date" name="due_date" required class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Academic Year</label>
                            <select name="academic_year" required class="form-select">
                                <?php foreach ($academic_years as $y): ?>
                                <option value="<?php echo $y; ?>" <?php echo $y==='2024-2025'?'selected':''; ?>><?php echo $y; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Semester</label>
                            <select name="semester" required class="form-select">
                                <?php foreach ($semesters as $sem): ?>
                                <option value="<?php echo $sem; ?>"><?php echo $sem; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Description</label>
                            <input type="text" name="description" class="form-control" placeholder="Optional notes">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save Record</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Assign Modal -->
<div class="modal fade" id="bulkFeeModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="fas fa-users me-2"></i>Bulk Fee Assignment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="bulk_add">
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-1"></i>
                        This will assign the fee to <strong>all students</strong> matching the selected criteria.
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Target Program</label>
                            <select name="target_program" class="form-select">
                                <option value="">All Programs</option>
                                <option value="MBBS">MBBS</option>
                                <option value="BDS">BDS</option>
                                <option value="BSN">Nursing (BSN)</option>
                                <option value="BPharm">Pharmacy (BPharm)</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Target Year Level</label>
                            <select name="target_year" class="form-select">
                                <option value="">All Years</option>
                                <?php for ($y = 1; $y <= 6; $y++): ?>
                                <option value="<?php echo $y; ?>">Year <?php echo $y; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Fee Type</label>
                            <select name="fee_type" required class="form-select">
                                <?php foreach ($fee_types as $ft): ?>
                                <option value="<?php echo $ft; ?>"><?php echo $ft; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Amount (KSh)</label>
                            <input type="number" name="amount" step="0.01" min="0" required class="form-control" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Due Date</label>
                            <input type="date" name="due_date" required class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Academic Year</label>
                            <select name="academic_year" required class="form-select">
                                <?php foreach ($academic_years as $y): ?>
                                <option value="<?php echo $y; ?>"><?php echo $y; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Semester</label>
                            <select name="semester" required class="form-select">
                                <?php foreach ($semesters as $sem): ?>
                                <option value="<?php echo $sem; ?>"><?php echo $sem; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Description</label>
                            <input type="text" name="description" class="form-control" placeholder="Optional note">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info text-white" onclick="return confirm('Assign this fee to all matching students?')">
                        <i class="fas fa-paper-plane me-1"></i>Assign to Students
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Details Modal -->
<div class="modal fade" id="viewFeeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-eye me-2"></i>Fee Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewFeeBody"></div>
        </div>
    </div>
</div>

<!-- Mark Paid Modal -->
<div class="modal fade" id="markPaidModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Record Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="mark_paid">
                <input type="hidden" name="fee_id" id="markPaidFeeId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Payment Method</label>
                        <select name="payment_method" required class="form-select">
                            <?php foreach ($payment_methods as $pm): ?>
                            <option value="<?php echo $pm; ?>"><?php echo $pm; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Transaction / Reference ID</label>
                        <input type="text" name="transaction_id" class="form-control" placeholder="e.g. TXN-20240101-001">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check me-1"></i>Confirm Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-times-circle me-2"></i>Reject Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="reject_payment">
                <input type="hidden" name="fee_id" id="rejectFeeId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Reason for Rejection</label>
                        <textarea name="reject_reason" required class="form-control" rows="3"
                                  placeholder="Explain why this payment is being rejected..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-times me-1"></i>Reject</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Waive Modal -->
<div class="modal fade" id="waiveModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#8e44ad,#9b59b6);color:#fff;">
                <h5 class="modal-title"><i class="fas fa-gift me-2"></i>Waive Fee</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="waive_fee">
                <input type="hidden" name="fee_id" id="waiveFeeId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Reason for Waiver</label>
                        <textarea name="waive_reason" required class="form-control" rows="3"
                                  placeholder="Scholarship, financial hardship, administrative decision..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-gift me-1"></i>Waive Fee</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ═══════════════════════════════════════════════════
// FEE MANAGEMENT JAVASCRIPT
// ═══════════════════════════════════════════════════

// View Fee Details
function viewFee(fee) {
    const statusMap = {
        paid:   '<span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Paid</span>',
        unpaid: '<span class="badge bg-danger"><i class="fas fa-times-circle me-1"></i>Unpaid</span>',
        pending_verification: '<span class="badge bg-warning text-dark"><i class="fas fa-hourglass-half me-1"></i>Pending</span>',
        overdue:'<span class="badge bg-dark"><i class="fas fa-exclamation-triangle me-1"></i>Overdue</span>',
        waived: '<span class="badge bg-info"><i class="fas fa-gift me-1"></i>Waived</span>'
    };
    const amt = parseFloat(fee.amount).toLocaleString('en-KE', {minimumFractionDigits: 2});
    const dueDate = new Date(fee.due_date).toLocaleDateString('en-KE', {year:'numeric', month:'long', day:'numeric'});

    document.getElementById('viewFeeBody').innerHTML = `
        <div class="d-flex justify-content-between align-items-center pb-3 mb-3 border-bottom">
            <div class="d-flex align-items-center gap-2">
                <div class="avatar" style="width:45px;height:45px">${(fee.student_name||'?')[0].toUpperCase()}</div>
                <div>
                    <strong>${fee.student_name || '—'}</strong>
                    <br><small class="text-muted">${fee.student_id_number || ''} · ${fee.program || 'N/A'} · Year ${fee.year_level || '-'}</small>
                </div>
            </div>
            ${statusMap[fee.status] || fee.status}
        </div>
        <table class="table table-borderless mb-0">
            <tr><td class="text-muted" style="width:40%">Fee Type</td><td><strong>${fee.fee_type}</strong></td></tr>
            <tr><td class="text-muted">Amount</td><td><strong style="color:#2e86c1;font-size:1.1rem">KSh ${amt}</strong></td></tr>
            <tr><td class="text-muted">Due Date</td><td>${dueDate}</td></tr>
            <tr><td class="text-muted">Academic Year</td><td>${fee.academic_year}</td></tr>
            <tr><td class="text-muted">Semester</td><td>${fee.semester}</td></tr>
            ${fee.payment_date ? `<tr><td class="text-muted">Payment Date</td><td>${fee.payment_date}</td></tr>` : ''}
            ${fee.payment_method ? `<tr><td class="text-muted">Payment Method</td><td>${fee.payment_method}</td></tr>` : ''}
            ${fee.transaction_id ? `<tr><td class="text-muted">Transaction ID</td><td><code>${fee.transaction_id}</code></td></tr>` : ''}
            ${fee.reference_number ? `<tr><td class="text-muted">Reference No.</td><td><code>${fee.reference_number}</code></td></tr>` : ''}
            ${fee.description ? `<tr><td class="text-muted">Notes</td><td>${fee.description}</td></tr>` : ''}
        </table>
    `;
    new bootstrap.Modal(document.getElementById('viewFeeModal')).show();
}

// Verify Payment
function verifyPayment(fee) {
    if (confirm(`Verify payment of KSh ${parseFloat(fee.amount).toLocaleString()} from ${fee.student_name}?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="verify_payment">
            <input type="hidden" name="fee_id" value="${fee.id}">
            <input type="hidden" name="transaction_id" value="${fee.reference_number || ''}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Mark Paid
function markPaid(feeId) {
    document.getElementById('markPaidFeeId').value = feeId;
    new bootstrap.Modal(document.getElementById('markPaidModal')).show();
}

// Reject Payment
function rejectPayment(feeId) {
    document.getElementById('rejectFeeId').value = feeId;
    new bootstrap.Modal(document.getElementById('rejectModal')).show();
}

// Waive Fee
function waiveFee(feeId) {
    document.getElementById('waiveFeeId').value = feeId;
    new bootstrap.Modal(document.getElementById('waiveModal')).show();
}

// Auto-open add modal if requested via URL
<?php if ($openAddModal): ?>
document.addEventListener('DOMContentLoaded', function() {
    new bootstrap.Modal(document.getElementById('addFeeModal')).show();
});
<?php endif; ?>

// Auto-dismiss alerts
setTimeout(() => {
    document.querySelectorAll('.alert-dismissible').forEach(el => {
        bootstrap.Alert.getOrCreateInstance(el).close();
    });
}, 6000);
</script>
</body>
</html>

<?php include 'footer.php'; ?>