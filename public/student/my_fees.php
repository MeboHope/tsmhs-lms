<?php
// ══════════════════════════════════════════════════════════════
//  student/my_fees.php  –  My Tuition Ledger & Payments Portal (PREMIUM THEME)
//  - Displays student outstanding invoices, transactional receipts, and balances
//  - Fully secured against cross-user data modifications (IDOR)
//  - High-end A4 printable statement template with custom @media print rules
//  - FIXED: Replaced modal pop-up with a direct, high-end redirect link to pay_fees.php
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Fees Ledger - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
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
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Pull Session Flash Messages (For handling payments made via pay_fees.php)
$msg = '';
$msgType = 'success';
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: RETRIEVE COMPREHENSIVE LEDGER RECORDS
// ══════════════════════════════════════════════════════════════

// 1. Fetch Student Biographical & Programme details
$stmt = $db->prepare("
    SELECT s.admission_no, s.current_year, p.title AS programme_title, p.code AS programme_code
    FROM students s
    JOIN programmes p ON p.id = s.programme_id
    WHERE s.user_id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$studentProfile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$studentProfile) {
    die("Error: Student profile mapping not found. Please contact the administrator.");
}

// 2. Fetch Student outstanding balance summary
$stmt = $db->prepare("
    SELECT 
      COALESCE(billed_amount, 0.00) AS billed, 
      COALESCE(paid_amount, 0.00) AS paid, 
      COALESCE(balance, 0.00) AS balance 
    FROM student_balances 
    WHERE student_id = ? 
    LIMIT 1
");
$stmt->execute([$studentId]);
$ledgerSummary = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['billed' => 0.00, 'paid' => 0.00, 'balance' => 0.00];

// Compute progress percentage
$paymentProgress = 0;
if ((float)$ledgerSummary['billed'] > 0) {
    $paymentProgress = round(((float)$ledgerSummary['paid'] / (float)$ledgerSummary['billed']) * 100);
}

// 3. Fetch Student Invoices Log
$stmt = $db->prepare("SELECT * FROM invoices WHERE student_id = ? ORDER BY created_at DESC");
$stmt->execute([$studentId]);
$invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 4. Fetch Student Receipts Logs (fee_payments)
$stmt = $db->prepare("SELECT * FROM fee_payments WHERE student_id = ? ORDER BY paid_at DESC, id DESC");
$stmt->execute([$studentId]);
$receipts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Student Layout Components (sidebar & topbar)
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.student-portal-body { background: #f8fafc; min-height: 100vh; }
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s ease; overflow: hidden; }
.premium-card:hover { transform: translateY(-3px); box-shadow: 0 12px 24px rgba(0,0,0,0.03); }

/* Stats Widget Design */
.premium-stat-box { display: flex; align-items: center; gap: 20px; padding: 24px; background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; transition: all 0.3s ease; height: 100%; }
.premium-stat-box:hover { transform: translateY(-3px); box-shadow: 0 12px 20px rgba(0,0,0,0.03); }
.premium-stat-icon { width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
.premium-stat-icon.indigo { background: #e0e7ff; color: #4f46e5; }
.premium-stat-icon.emerald { background: #d1fae5; color: #10b981; }
.premium-stat-icon.rose { background: #ffe4e6; color: #f43f5e; }

/* Custom Progress Meter */
.premium-progress-bar { height: 8px; background: #f1f5f9; border-radius: 100px; overflow: hidden; }
.premium-progress-fill { height: 100%; border-radius: 100px; transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1); }

/* ─── PRINT-ONLY REPORT STYLING ─── */
@media print {
    body { background: #ffffff !important; color: #000000 !important; font-size: 11pt !important; }
    .sidebar, .top-navbar, .sidebar-toggle, .btn-print, #sidebarToggleBtn, #sidebarOverlay { display: none !important; }
    .main-content { margin-left: 0 !important; width: 100% !important; background: #fff !important; }
    .content-area { padding: 0 !important; width: 100% !important; }
    .premium-card, .premium-stat-box { border: 1px solid #000000 !important; box-shadow: none !important; margin-bottom: 25px !important; border-radius: 10px !important; }
    .table-responsive { overflow: visible !important; }
    .table-custom { min-width: 100% !important; }
}
</style>

<div class="student-portal-body content-area">

    <!-- PAGE ACTION HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 btn-print">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #0f172a;"><i class="fas fa-wallet me-2 text-indigo"></i>My Tuition Fees Ledger</h4>
            <p class="text-muted small mb-0">Review active outstanding tuition invoices, verify completed payment receipts, and submit transaction slips</p>
        </div>
        <div class="d-flex gap-2">
            <button onclick="window.print();" class="btn btn-outline-secondary d-flex align-items-center gap-2 rounded-pill font-weight-bold btn-sm px-3">
                <i class="fas fa-print"></i> Print Statement
            </button>
            
            <!-- FIXED: Redirect link pointing directly to the high-end payment uploader -->
            <a href="pay_fees.php" class="btn btn-primary d-flex align-items-center gap-2 rounded-pill font-weight-bold btn-sm px-4">
                <i class="fas fa-credit-card"></i> Pay Fees / Submit Slip
            </a>
        </div>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show mb-4" role="alert" style="border-radius:12px;">
            <?php echo htmlspecialchars($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- LEDGER LOCK ALERTS -->
    <?php if ((float)$ledgerSummary['balance'] > 0): ?>
        <!-- FIXED: Direct "Pay Fees Now" link inside the active outstanding balance warning card -->
        <div class="alert alert-danger mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" style="border-radius: 12px; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.08);">
            <div class="d-flex align-items-center gap-3">
                <div class="p-2 rounded bg-danger text-white"><i class="fas fa-exclamation-triangle"></i></div>
                <div>
                    <h6 class="mb-0 font-weight-bold" style="color: #c53030;">Outstanding Fee Balance: KES <?php echo number_format($ledgerSummary['balance'], 2); ?></h6>
                    <small class="text-muted d-block">Your proctored exam card is currently on lock due to outstanding balances. Settle your account to restore eligibility.</small>
                </div>
            </div>
            <a href="pay_fees.php" class="btn btn-danger btn-sm px-4 rounded-pill font-weight-bold" style="font-size: 0.8rem;"><i class="fas fa-credit-card me-1"></i> Pay Fees Now</a>
        </div>
    <?php else: ?>
        <div class="alert alert-success mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" style="border-radius: 12px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.08);">
            <div class="d-flex align-items-center gap-3">
                <div class="p-2 rounded bg-success text-white"><i class="fas fa-check-circle"></i></div>
                <div>
                    <h6 class="mb-0 font-weight-bold" style="color: #2f855a;">Account Cleared & Exam Eligible</h6>
                    <small class="text-muted d-block">Your fees are completely cleared. Your proctored exam cards are now active and ready.</small>
                </div>
            </div>
            <a href="exam_card.php" class="btn btn-success btn-sm px-4 rounded-pill font-weight-bold" style="font-size: 0.8rem;"><i class="fas fa-id-card me-1"></i> Print Exam Cards</a>
        </div>
    <?php endif; ?>

    <!-- FINANCIAL LEDGER SUMMARY CARDS -->
    <div class="row g-4 mb-4">
        <div class="col-lg-4">
            <div class="premium-stat-box">
                <div class="premium-stat-icon indigo"><i class="fas fa-file-invoice-dollar"></i></div>
                <div class="stat-info">
                    <h3 style="color: #1e293b;">KES <?php echo number_format($ledgerSummary['billed'], 2); ?></h3>
                    <p>Total Billed Tuition</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="premium-stat-box">
                <div class="premium-stat-icon emerald"><i class="fas fa-receipt"></i></div>
                <div class="stat-info">
                    <h3 class="text-success">KES <?php echo number_format($ledgerSummary['paid'], 2); ?></h3>
                    <p>Total Payments Verified</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="premium-stat-box">
                <div class="premium-stat-icon rose"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="stat-info">
                    <?php if ((float)$ledgerSummary['balance'] > 0): ?>
                        <h3 class="text-danger">KES <?php echo number_format($ledgerSummary['balance'], 2); ?></h3>
                    <?php else: ?>
                        <h3 class="text-success">Cleared</h3>
                    <?php endif; ?>
                    <p>Outstanding Ledger Balance</p>
                </div>
            </div>
        </div>
    </div>

    <!-- RATIO METRICS COVER CARD -->
    <div class="premium-card p-4 mb-4">
        <div class="row align-items-center g-3">
            <div class="col-md-9">
                <h6 class="mb-1" style="font-weight: 700; color: #1e293b;">Tuition Fee Clearance Progress</h6>
                <p class="text-muted small mb-0">You have completed paying <strong><?php echo $paymentProgress; ?>%</strong> of your total billed university fees inside this curriculum track.</p>
            </div>
            <div class="col-md-3">
                <div class="premium-progress-bar mb-1">
                    <div class="premium-progress-fill bg-success" style="width: <?php echo $paymentProgress; ?>%"></div>
                </div>
                <div class="text-end font-monospace small text-success" style="font-weight: 700;"><?php echo $paymentProgress; ?>% Complete</div>
            </div>
        </div>
    </div>

    <!-- DUAL TABS CONSOLE (INVOICES & RECEIPTS) -->
    <ul class="nav nav-tabs mb-4 border-bottom-0 btn-print" id="ledgerTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link active font-weight-bold px-4 py-2.5 border-0" id="invoices-tab" data-bs-toggle="tab" data-bs-target="#invoices-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-file-invoice-dollar me-2"></i> Billed Invoices (<?php echo count($invoices); ?>)</button>
        </li>
        <li class="nav-item">
            <button class="nav-link font-weight-bold px-4 py-2.5 border-0" id="receipts-tab" data-bs-toggle="tab" data-bs-target="#receipts-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-receipt me-2"></i> Transaction Receipts (<?php echo count($receipts); ?>)</button>
        </li>
    </ul>

    <!-- LEDGER TAB PANELS -->
    <div class="tab-content bg-transparent" id="ledgerPanels">
        
        <!-- ── TAB 1: OUTSTANDING INVOICES ── -->
        <div class="tab-pane fade show active" id="invoices-panel" role="tabpanel">
            <div class="premium-card p-4">
                <div class="table-responsive">
                    <table class="table table-custom table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Invoice ID</th>
                                <th>Billing Item Summary</th>
                                <th>Invoice Amount</th>
                                <th>Pending Balance</th>
                                <th>Invoice Date</th>
                                <th>Ledger Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($invoices as $inv): 
                                $invStatus = strtolower($inv['status']);
                                $statusClass = 'bg-secondary';
                                if ($invStatus === 'paid') $statusClass = 'bg-success';
                                elseif ($invStatus === 'pending') $statusClass = 'bg-warning text-dark';
                                elseif ($invStatus === 'overdue') $statusClass = 'bg-danger';
                            ?>
                                <tr>
                                    <td><span class="badge bg-light text-dark border font-monospace"><?php echo htmlspecialchars($inv['invoice_number']); ?></span></td>
                                    <td>
                                        <strong>Semester Tuition Invoice</strong>
                                        <br><small class="text-muted">Due date: <?php echo date('M d, Y', strtotime($inv['due_date'])); ?></small>
                                    </td>
                                    <td><strong>KES <?php echo number_format($inv['amount'], 2); ?></strong></td>
                                    <td>
                                        <?php if ((float)$inv['balance'] > 0): ?>
                                            <span class="text-danger" style="font-weight: 700;">KES <?php echo number_format($inv['balance'], 2); ?></span>
                                        <?php else: ?>
                                            <span class="text-success" style="font-weight: 700;">Cleared</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($inv['created_at'])); ?></td>
                                    <td><span class="badge <?php echo $statusClass; ?> text-uppercase"><?php echo htmlspecialchars($inv['status']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($invoices)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No billed invoices were found inside your accounts record history.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ── TAB 2: TRANSACTION RECEIPTS LOG ── -->
        <div class="tab-pane fade" id="receipts-panel" role="tabpanel">
            <div class="premium-card p-4">
                <div class="table-responsive">
                    <table class="table table-custom table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Transaction Ref</th>
                                <th>Method</th>
                                <th>Paid Amount</th>
                                <th>Verification Status</th>
                                <th>Date Submitted</th>
                                <th>Auditor Remarks</th>
                                <th class="text-end btn-print" style="width: 250px;">Receipt Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($receipts as $pay): 
                                $payStatus = strtolower($pay['status']);
                                $statusClass = 'bg-secondary';
                                if ($payStatus === 'approved') $statusClass = 'bg-success';
                                elseif ($payStatus === 'pending') $statusClass = 'bg-warning text-dark';
                                elseif ($payStatus === 'rejected') $statusClass = 'bg-danger';
                            ?>
                                <tr>
                                    <td><strong class="font-monospace text-primary"><?php echo htmlspecialchars($pay['reference_no']); ?></strong></td>
                                    <td><strong><?php echo htmlspecialchars($pay['payment_method']); ?></strong></td>
                                    <td><strong class="text-success">KES <?php echo number_format($pay['amount'], 2); ?></strong></td>
                                    <td><span class="badge <?php echo $statusClass; ?> text-uppercase"><?php echo htmlspecialchars($pay['status']); ?></span></td>
                                    <td><?php echo date('M d, Y', strtotime($pay['paid_at'])); ?></td>
                                    <td>
                                        <?php if ($pay['remarks']): ?>
                                            <small class="text-muted d-block" style="max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?php echo htmlspecialchars($pay['remarks']); ?>"><?php echo htmlspecialchars($pay['remarks']); ?></small>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end btn-print">
                                        <div class="d-flex justify-content-end gap-2">
                                            <!-- FIXED: Links approved transactions directly to the official printed receipt.php -->
                                            <?php if ($payStatus === 'approved'): ?>
                                                <a href="receipt.php?id=<?php echo $pay['id']; ?>" class="btn btn-xs btn-primary rounded-pill px-3" style="font-size: 0.72rem; font-weight:700;">
                                                    <i class="fas fa-print me-1"></i> Official Receipt
                                                </a>
                                            <?php endif; ?>

                                            <?php if ($pay['receipt_slip']): ?>
                                                <a href="../<?php echo htmlspecialchars($pay['receipt_slip']); ?>" target="_blank" class="btn btn-xs btn-outline-secondary rounded-pill px-3" style="font-size: 0.72rem; font-weight:700;">
                                                    <i class="fas fa-eye me-1"></i> View Slip
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($receipts)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No completed transactional receipts have been logged yet.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>



<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>