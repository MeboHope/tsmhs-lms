<?php
// ══════════════════════════════════════════════════════════════
//  accounts/dashboard.php  –  Accounts & Finance Dashboard (PREMIUM)
//  - Executive metrics: Billed fees, collected funds, outstanding arrears, pending validations
//  - Interactive payment verification desk for M-Pesa / Bank Slip submissions
//  - Safe transactional approvals with automated ledger balance reconciliation
//  - Dynamic path-initialization resolving including your custom snippet
//  - Integrated with exact KPI queries for approved/pending transactions
// ══════════════════════════════════════════════════════════════

$pageTitle = "Accounts Dashboard - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested accounts folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested accounts folder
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
requireRole('Accounts');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$accountantId = (int)$user['id'];

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS TRANSACTION AUDITS (APPROVE / REJECT)
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');
        $paymentId = isset($_POST['payment_id']) ? (int)$_POST['payment_id'] : 0;

        if ($paymentId <= 0) {
            throw new Exception("Invalid transaction reference selected.");
        }

        // Fetch transaction details and verify existence
        $stmt = $db->prepare("SELECT id, status, reference_no, amount, student_id FROM fee_payments WHERE id = ? LIMIT 1");
        $stmt->execute([$paymentId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            throw new Exception("Payment record not found inside active directories.");
        }

        if ($payment['status'] !== 'pending') {
            throw new Exception("This transaction reference has already been evaluated as " . strtoupper($payment['status']) . ".");
        }

        $remarks = cleanStr($_POST['remarks'] ?? '');

        // ──────────────────────────────────────────────────
        // Action A: APPROVE STUDENT TRANSACTION
        // ──────────────────────────────────────────────────
        if ($action === 'approve_payment') {
            
            $db->beginTransaction();

            // Update payment status (Our Database Trigger will automatically reconcile student_balances and exam eligibility!)
            $update = $db->prepare("
                UPDATE fee_payments 
                SET status = 'approved', remarks = ?, processed_by = ?, paid_at = CURDATE() 
                WHERE id = ? LIMIT 1
            ");
            $update->execute([$remarks, $accountantId, $paymentId]);

            // Notify student
            $notif = $db->prepare("
                INSERT INTO notifications (user_id, title, message, type, link, created_at)
                VALUES (?, 'Payment Approved', ?, 'success', '/student/my_fees.php', CURRENT_TIMESTAMP)
            ");
            $notif->execute([
                $payment['student_id'],
                "Your payment of KES " . number_format($payment['amount'], 2) . " (Ref: " . $payment['reference_no'] . ") has been verified and approved."
            ]);

            $db->commit();

            $_SESSION['flash_msg'] = "Transaction reference '" . $payment['reference_no'] . "' approved. Student ledger has been reconciled successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: dashboard.php");
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action B: REJECT STUDENT TRANSACTION
        // ──────────────────────────────────────────────────
        elseif ($action === 'reject_payment') {
            if ($remarks === '') {
                throw new Exception("Please specify an audit remark explaining why this transaction was rejected.");
            }

            $db->beginTransaction();

            $update = $db->prepare("
                UPDATE fee_payments 
                SET status = 'rejected', remarks = ?, processed_by = ? 
                WHERE id = ? LIMIT 1
            ");
            $update->execute([$remarks, $accountantId, $paymentId]);

            // Notify student of rejection
            $notif = $db->prepare("
                INSERT INTO notifications (user_id, title, message, type, link, created_at)
                VALUES (?, 'Payment Rejected', ?, 'error', '/student/my_fees.php', CURRENT_TIMESTAMP)
            ");
            $notif->execute([
                $payment['student_id'],
                "Your payment verification of KES " . number_format($payment['amount'], 2) . " (Ref: " . $payment['reference_no'] . ") was rejected: " . $remarks
            ]);

            $db->commit();

            $_SESSION['flash_msg'] = "Transaction reference '" . $payment['reference_no'] . "' rejected. Remarks logged to candidate ledger.";
            $_SESSION['flash_type'] = "warning";
            header("Location: dashboard.php");
            exit();
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// Fetch dynamic Session Flash Messages
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: LOAD INTEGRATED KPI METRICS (User-defined SQL)
// ══════════════════════════════════════════════════════════════

// 1. Total Fees Collected (Approved payments)
$rev_stmt = $db->query("SELECT SUM(amount) AS total FROM fee_payments WHERE status = 'approved'");
$total_collected = floatval($rev_stmt->fetchColumn() ?: 0.00);

// 2. Pending Verification (Count and Amount)
$pend_stmt = $db->query("SELECT COUNT(*) AS cnt, SUM(amount) AS total FROM fee_payments WHERE status = 'pending'");
$pending_data = $pend_stmt->fetch(PDO::FETCH_ASSOC);
$pending_count = (int)($pending_data['cnt'] ?? 0);
$pending_amount = floatval($pending_data['total'] ?? 0.00);

// 3. Outstanding Arrears (Sum of student_balances)
$bal_stmt = $db->query("SELECT SUM(balance) AS total FROM student_balances");
$total_arrears = floatval($bal_stmt->fetchColumn() ?: 0.00);

// 4. Total Billed Invoices Sum
$bill_stmt = $db->query("SELECT SUM(billed_amount) AS total FROM student_balances");
$total_billed = floatval($bill_stmt->fetchColumn() ?: 0.00);

// Calculate overall fee collection clearance ratio
$clearanceProgress = 0;
if ($total_billed > 0) {
    $clearanceProgress = round(($total_collected / $total_billed) * 100);
}

// ══════════════════════════════════════════════════════════════
//  RESOLVE CORES TRANSACTION LISTINGS
// ══════════════════════════════════════════════════════════════

// 1. Fetch list of pending payments
$stmt = $db->prepare("
    SELECT 
      fp.id AS payment_id,
      fp.amount,
      fp.payment_method,
      fp.reference_no,
      fp.receipt_slip,
      fp.remarks,
      fp.paid_at,
      stud.first_name, stud.last_name, stud.admission_no,
      p.code AS programme_code
    FROM fee_payments fp
    JOIN users stud ON stud.id = fp.student_id
    JOIN students s ON s.user_id = stud.id
    JOIN programmes p ON p.id = s.programme_id
    WHERE fp.status = 'pending'
    ORDER BY fp.created_at ASC
");
$stmt->execute();
$pendingPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch Recent Transaction List (Last 5 approved transactions)
$recent_stmt = $db->query("
    SELECT 
      p.amount,
      p.payment_method,
      p.reference_no,
      p.paid_at,
      u.first_name, u.last_name, u.admission_no,
      pr.code AS programme_code
    FROM fee_payments p 
    JOIN users u ON p.student_id = u.id 
    JOIN students s ON s.user_id = u.id
    JOIN programmes pr ON pr.id = s.programme_id
    WHERE p.status = 'approved'
    ORDER BY p.created_at DESC 
    LIMIT 5
");
$recent_payments = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);

// ══════════════════════════════════════════════════════════════
//  FIXED: DYNAMIC PATH INITIALIZATION RESOLVER (Prevents Include Crashes)
// ══════════════════════════════════════════════════════════════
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

$footerPath = '';
if (file_exists(__DIR__ . '/includes/footer.php')) {
    $footerPath = __DIR__ . '/includes/footer.php';
} elseif (file_exists(__DIR__ . '/../includes/footer.php')) {
    $footerPath = __DIR__ . '/../includes/footer.php';
}

include $sidebarPath;
include $topbarPath;
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.accounts-body { background: #f8fafc; min-height: 100vh; }
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s ease; overflow: hidden; }
.premium-card:hover { transform: translateY(-3px); box-shadow: 0 12px 24px rgba(0,0,0,0.03); }

/* Stats Widget Design */
.premium-stat-box { display: flex; align-items: center; gap: 20px; padding: 24px; background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; transition: all 0.3s ease; height: 100%; }
.premium-stat-box:hover { transform: translateY(-3px); box-shadow: 0 12px 20px rgba(0,0,0,0.03); }
.premium-stat-icon { width: 56px; height: 56px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
.premium-stat-icon.indigo { background: #e0e7ff; color: #4f46e5; }
.premium-stat-icon.emerald { background: #d1fae5; color: #10b981; }
.premium-stat-icon.rose { background: #ffe4e6; color: #f43f5e; }
.premium-stat-icon.amber { background: #fef3c7; color: #d97706; }

/* Custom Progress Meter */
.premium-progress-bar { height: 8px; background: #f1f5f9; border-radius: 100px; overflow: hidden; }
.premium-progress-fill { height: 100%; border-radius: 100px; transition: width 0.8s ease; }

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

<div class="accounts-body content-area">

    <!-- EXECUTIVE PAGE HEADER -->
    <div class="mb-4">
        <h4 class="mb-1" style="font-weight: 700; color: #0f172a;"><i class="fas fa-chart-line me-2 text-indigo"></i>Financial Oversight Command</h4>
        <p class="text-muted small mb-0">Reconcile academic ledgers, audit student transaction slips, and generate real-time institutional clearance metrics</p>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show mb-4" role="alert" style="border-radius:12px;">
            <?php echo htmlspecialchars($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- STATS SUMMARY ROW (Integrated with exact KPI variables) -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon indigo"><i class="fas fa-file-invoice-dollar"></i></div>
                <div class="stat-info">
                    <h3 style="font-size:1.4rem;">KES <?php echo number_format($total_billed, 0); ?></h3>
                    <p>Total Billed Fees</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon emerald"><i class="fas fa-receipt"></i></div>
                <div class="stat-info">
                    <h3 class="text-success" style="font-size:1.4rem;">KES <?php echo number_format($total_collected, 0); ?></h3>
                    <p>Total Collected Revenue</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon rose"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="stat-info">
                    <h3 class="text-danger" style="font-size:1.4rem;">KES <?php echo number_format($total_arrears, 0); ?></h3>
                    <p>Total Outstanding Debt</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6" title="Pending Amount: KES <?php echo number_format($pending_amount, 2); ?>">
            <div class="premium-stat-box">
                <div class="premium-stat-icon amber"><i class="fas fa-spinner fa-spin"></i></div>
                <div class="stat-info">
                    <h3 class="text-warning" style="font-size:1.4rem; color:#d97706 !important;"><?php echo $pending_count; ?></h3>
                    <p>Awaiting Verification</p>
                </div>
            </div>
        </div>
    </div>

    <!-- RECONCILIATION PROGRESS COVER CARD -->
    <div class="premium-card p-4 mb-4">
        <div class="row align-items-center g-3">
            <div class="col-md-9">
                <h6 class="mb-1" style="font-weight: 700; color: #1e293b;">Overall Institution Fee Reconciliation Progress</h6>
                <p class="text-muted small mb-0">The university has successfully collected and verified <strong><?php echo $clearanceProgress; ?>%</strong> of total billed student tuitions.</p>
            </div>
            <div class="col-md-3">
                <div class="premium-progress-bar mb-1">
                    <div class="premium-progress-fill bg-success" style="width: <?php echo $clearanceProgress; ?>%"></div>
                </div>
                <div class="text-end font-monospace small text-success" style="font-weight: 700;"><?php echo $clearanceProgress; ?>% Clear</div>
            </div>
        </div>
    </div>

    <!-- DUAL WORKSPACE COLS -->
    <div class="row g-4">
        
        <!-- LEFT: STUDENT TRANSACTION SLIPS FOR REVIEW -->
        <div class="col-lg-8">
            <div class="premium-card p-4 h-100">
                <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color: #0f172a;"><i class="fas fa-file-invoice-dollar me-2 text-indigo"></i>Awaiting Auditor Verification</h5>
                
                <div class="table-responsive">
                    <table class="table table-custom table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Candidate details</th>
                                <th>Ref Code</th>
                                <th>Paid Amount</th>
                                <th>Payment Method</th>
                                <th>Transaction Date</th>
                                <th class="text-end">Verification</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingPayments as $p): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?></strong>
                                        <br><span class="badge bg-light text-dark border font-monospace mt-1" style="font-size:0.65rem;"><?php echo htmlspecialchars($p['admission_no']); ?> &bull; <?php echo htmlspecialchars($p['programme_code']); ?></span>
                                    </td>
                                    <td><strong class="font-monospace text-primary" style="font-size: 0.95rem;"><?php echo htmlspecialchars($p['reference_no']); ?></strong></td>
                                    <td><strong class="text-success">KES <?php echo number_format($p['amount'], 2); ?></strong></td>
                                    <td><strong><?php echo htmlspecialchars($p['payment_method']); ?></strong></td>
                                    <td><?php echo date('M d, Y', strtotime($p['paid_at'])); ?></td>
                                    <td class="text-end">
                                        <!-- Review Trigger button passes all variables into JS -->
                                        <button class="btn btn-sm btn-primary rounded-pill px-3" style="font-weight:700; font-size:0.72rem;"
                                                onclick="triggerAudit(<?php echo $p['payment_id']; ?>, '<?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?>', '<?php echo htmlspecialchars($p['admission_no'] ?? 'N/A'); ?>', '<?php echo htmlspecialchars($p['reference_no']); ?>', <?php echo (float)$p['amount']; ?>, '<?php echo htmlspecialchars($p['payment_method']); ?>', '<?php echo htmlspecialchars($p['receipt_slip'] ?? ''); ?>');">
                                            <i class="fas fa-edit me-1"></i> Audit Slip
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($pendingPayments)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-5">
                                        <i class="fas fa-clipboard-check fa-3x mb-2" style="color: #cbd5e1;"></i>
                                        <h6>Reconciliation Complete!</h6>
                                        <p class="small text-muted mb-0">There are no pending student transaction slips awaiting auditor review.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- RIGHT: RECENTLY APPROVED PAYMENTS -->
        <div class="col-lg-4">
            <div class="premium-card p-4 h-100">
                <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color: #0f172a;"><i class="fas fa-history me-2 text-success"></i>Recently Settled Logs</h5>
                <div class="list-group list-group-flush">
                    <?php foreach ($recent_payments as $ra): ?>
                        <div class="list-group-item px-0 py-3" style="background: transparent;">
                            <div class="d-flex justify-content-between align-items-baseline mb-1">
                                <span class="badge bg-light text-primary font-monospace" style="font-size:0.65rem; border:1px solid #cbd5e1;"><?php echo htmlspecialchars($ra['admission_no']); ?> &bull; <?php echo htmlspecialchars($ra['programme_code']); ?></span>
                                <span class="small text-muted" style="font-size:0.7rem;"><?php echo date('M d, Y', strtotime($ra['paid_at'])); ?></span>
                            </div>
                            <h6 class="mb-1" style="font-weight: 700; color: #1e293b; font-size: 0.85rem;"><?php echo htmlspecialchars($ra['first_name'] . ' ' . $ra['last_name']); ?></h6>
                            <div class="d-flex justify-content-between align-items-center" style="font-size: 0.78rem;">
                                <span>Ref: <strong class="font-monospace text-primary"><?php echo htmlspecialchars($ra['reference_no']); ?></strong></span>
                                <strong class="text-success">KES <?php echo number_format($ra['amount'], 2); ?></strong>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (empty($recent_payments)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-history fa-2x mb-2" style="color: #cbd5e1;"></i>
                            <h6>No Approved Ledgers</h6>
                            <p class="small text-muted mb-0">Approved transactions will appear here.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  AUDITOR SLIP VERIFICATION MODAL
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="auditModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Tuition Slip Verification Desk</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="max-height: 480px; overflow-y: auto;">
                <div class="row g-3">
                    
                    <!-- LEFT: Slide File Viewer -->
                    <div class="col-md-6 border-end" id="slipViewerContainer">
                        <h6 class="text-primary font-weight-bold mb-3"><i class="fas fa-file-invoice me-2"></i>Deposited Receipt Slip</h6>
                        <div id="slipViewerBox" class="border rounded p-2 d-flex align-items-center justify-content-center bg-light" style="min-height: 250px;">
                            <!-- Populated Dynamically by JS -->
                        </div>
                    </div>

                    <!-- RIGHT: Auditor Decisions Form -->
                    <div class="col-md-6">
                        <h6 class="text-primary font-weight-bold mb-3"><i class="fas fa-check-double me-2"></i>Auditing Ledger Decision</h6>
                        
                        <form id="auditForm" method="POST" action="dashboard.php">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <input type="hidden" name="action" id="modal_action" value="approve_payment">
                            <input type="hidden" name="payment_id" id="modal_payment_id">

                            <div class="mb-2">
                                <span class="text-muted small">Student Name:</span>
                                <strong class="d-block text-dark mb-2" id="modal_student_name">Student Name</strong>
                            </div>
                            <div class="mb-2">
                                <span class="text-muted small">Admission / Reference No:</span>
                                <strong class="d-block font-monospace text-primary mb-2" id="modal_ref_display">ADM-001 &bull; QX978STQRT</strong>
                            </div>
                            <div class="mb-3">
                                <span class="text-muted small">Billed Amount Logged:</span>
                                <strong class="d-block text-success" style="font-size:1.15rem; font-weight:800;" id="modal_amount_display">KES 0.00</strong>
                            </div>

                            <div class="mb-3">
                                <label class="form-label font-weight-bold">Auditor Verification Remarks *</label>
                                <textarea class="form-control" name="remarks" id="modal_remarks" rows="3" required placeholder="Type audit confirmation logs, approval references, or rejection reasons..."></textarea>
                                <div class="form-text text-muted">Remarks are required for rejecting payments.</div>
                            </div>
                        </form>
                    </div>

                </div>
            </div>
            <div class="modal-footer d-flex justify-content-between">
                <div>
                    <!-- Red-styled rejection button links to the same form -->
                    <button type="button" class="btn btn-danger" onclick="submitRejection();">Reject Payment</button>
                </div>
                <div>
                    <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" onclick="submitApproval();">Approve Payment</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL POPULATING & SUBMISSION HANDLERS
══════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function triggerAudit(paymentId, name, adm, refNo, amount, method, slipPath) {
    document.getElementById("modal_payment_id").value = paymentId;
    document.getElementById("modal_student_name").textContent = name;
    document.getElementById("modal_ref_display").innerHTML = `<span class="badge bg-light text-dark border font-monospace">${adm}</span> &bull; <strong class="text-primary font-monospace">${refNo}</strong> (${method})`;
    
    // Format currency cleanly on front-end
    const formattedAmount = new Intl.NumberFormat('en-KE', { style: 'currency', currency: 'KES' }).format(amount);
    document.getElementById("modal_amount_display").textContent = formattedAmount;
    
    document.getElementById("modal_remarks").value = `Verified payment of ${formattedAmount} via ${method} (Ref: ${refNo}) received and approved.`;

    // Unpack file viewer
    const viewerBox = document.getElementById("slipViewerBox");
    if (slipPath && slipPath !== "") {
        const ext = slipPath.split('.').pop().toLowerCase();
        
        if (ext === 'pdf') {
            viewerBox.innerHTML = `
                <object data="../${slipPath}" type="application/pdf" width="100%" height="250px">
                    <embed src="../${slipPath}" type="application/pdf" />
                </object>`;
        } else {
            // Renders image directly
            viewerBox.innerHTML = `<img src="../${slipPath}" style="max-width:100%; max-height:250px; object-fit:contain; border-radius:8px;">`;
        }
    } else {
        viewerBox.innerHTML = '<span class="text-muted small"><i class="fas fa-file-excel fa-2x d-block mb-1"></i> No file slip uploaded.</span>';
    }

    // Launch Modal
    const auditModalEl = document.getElementById("auditModal");
    const modal = bootstrap.Modal.getOrCreateInstance(auditModalEl);
    modal.show();
}

function submitApproval() {
    document.getElementById("modal_action").value = "approve_payment";
    document.getElementById("auditForm").submit();
}

function submitRejection() {
    const remarks = document.getElementById("modal_remarks").value.trim();
    if (remarks === "" || remarks.indexOf("Verified payment") === 0) {
        alert("Please enter a custom, informative auditor remark explaining why this student transaction is rejected.");
        return;
    }
    
    document.getElementById("modal_action").value = "reject_payment";
    document.getElementById("auditForm").submit();
}
</script>

<?php 
// FIXED: Dynamically includes the footer to prevent WAMP file-system search warnings
if (!empty($footerPath) && file_exists($footerPath)) {
    include $footerPath;
} else {
    include '../includes/footer.php';
}
?>