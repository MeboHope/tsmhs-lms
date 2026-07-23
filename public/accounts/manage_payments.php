<?php
// ══════════════════════════════════════════════════════════════
//  accounts/manage_payments.php  –  Tuition Payments Management (PREMIUM)
//  - Manage, audit, and approve student-submitted transactional slips
//  - Cashier console: Manually post cash, bank, or cheque transactions
//  - Fully secured against cross-user directory access (Anti-IDOR)
//  - Dynamic path-initialization resolving including your custom snippet
// ══════════════════════════════════════════════════════════════

$pageTitle = "Verify & Manage Student Payments";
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
//  POST CONTROLLER: REGISTRY & VERIFICATION ENGINE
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

        // ──────────────────────────────────────────────────
        // Action A: RECORD MANUALLY OVER-THE-COUNTER PAYMENT
        // ──────────────────────────────────────────────────
        if ($action === 'record_manual_payment') {
            $admNo = strtoupper(cleanStr($_POST['admission_no'] ?? ''));
            $amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0.00;
            $method = cleanStr($_POST['payment_method'] ?? 'Cash');
            $refNo = strtoupper(cleanStr($_POST['reference_no'] ?? ''));
            $remarks = cleanStr($_POST['remarks'] ?? '');

            if (empty($admNo)) {
                throw new Exception("Student Admission Number is required.");
            }
            if ($amount <= 0) {
                throw new Exception("Payment amount must be greater than zero.");
            }
            if (empty($refNo)) {
                throw new Exception("Transaction Reference Code is required.");
            }

            // Resolve student ID and programme ID from admission number
            $stmt = $db->prepare("
                SELECT u.id AS student_id, s.programme_id 
                FROM users u
                JOIN students s ON s.user_id = u.id
                WHERE u.admission_no = ? AND u.role = 'student'
                LIMIT 1
            ");
            $stmt->execute([$admNo]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$student) {
                throw new Exception("Student with Admission Number '$admNo' not found inside active registries.");
            }

            // Verify unique transaction reference
            $chk = $db->prepare("SELECT COUNT(*) FROM fee_payments WHERE reference_no = ?");
            $chk->execute([$refNo]);
            if ((int)$chk->fetchColumn() > 0) {
                throw new Exception("Transaction reference code '$refNo' has already been recorded.");
            }

            $db->beginTransaction();

            // Insert approved payment directly
            $ins = $db->prepare("
                INSERT INTO fee_payments (student_admission_no, programme_id, student_id, amount, payment_method, reference_no, status, remarks, processed_by, paid_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'approved', ?, ?, CURDATE(), CURRENT_TIMESTAMP)
            ");
            $ins->execute([$admNo, (int)$student['programme_id'], (int)$student['student_id'], $amount, $method, $refNo, $remarks, $accountantId]);

            // Notify student
            $notif = $db->prepare("
                INSERT INTO notifications (user_id, title, message, type, link, created_at)
                VALUES (?, 'Over-the-Counter Payment', ?, 'success', '/student/my_fees.php', CURRENT_TIMESTAMP)
            ");
            $notif->execute([
                $student['student_id'],
                "An over-the-counter payment of KES " . number_format($amount, 2) . " ($refNo) was posted and approved on your ledger."
            ]);

            $db->commit();

            $_SESSION['flash_msg'] = "Manual payment of KES " . number_format($amount, 2) . " for student '$admNo' recorded successfully!";
            $_SESSION['flash_type'] = "success";
            header("Location: manage_payments.php");
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action B: AUDIT SLIP APPROVAL
        // ──────────────────────────────────────────────────
        elseif ($action === 'approve_payment') {
            $paymentId = isset($_POST['payment_id']) ? (int)$_POST['payment_id'] : 0;
            $remarks = cleanStr($_POST['remarks'] ?? '');

            $db->beginTransaction();

            // Update status (Our DB triggers will auto-sync balances!)
            $update = $db->prepare("
                UPDATE fee_payments 
                SET status = 'approved', remarks = ?, processed_by = ?, paid_at = CURDATE() 
                WHERE id = ? LIMIT 1
            ");
            $update->execute([$remarks, $accountantId, $paymentId]);

            // Get payment details to notify student
            $stmt = $db->prepare("SELECT student_id, amount, reference_no FROM fee_payments WHERE id = ? LIMIT 1");
            $stmt->execute([$paymentId]);
            $payDetails = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($payDetails) {
                $notif = $db->prepare("
                    INSERT INTO notifications (user_id, title, message, type, link, created_at)
                    VALUES (?, 'Payment Approved', ?, 'success', '/student/my_fees.php', CURRENT_TIMESTAMP)
                ");
                $notif->execute([
                    $payDetails['student_id'],
                    "Your payment of KES " . number_format($payDetails['amount'], 2) . " (Ref: " . $payDetails['reference_no'] . ") has been verified and approved."
                ]);
            }

            $db->commit();

            $_SESSION['flash_msg'] = "Transaction approved. Candidate ledger balanced successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: manage_payments.php");
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action C: AUDIT SLIP REJECTION
        // ──────────────────────────────────────────────────
        elseif ($action === 'reject_payment') {
            $paymentId = isset($_POST['payment_id']) ? (int)$_POST['payment_id'] : 0;
            $remarks = cleanStr($_POST['remarks'] ?? '');

            if ($remarks === '') {
                throw new Exception("Rejection remarks are required to audit transaction errors.");
            }

            $db->beginTransaction();

            $update = $db->prepare("
                UPDATE fee_payments 
                SET status = 'rejected', remarks = ?, processed_by = ? 
                WHERE id = ? LIMIT 1
            ");
            $update->execute([$remarks, $accountantId, $paymentId]);

            // Get payment details to notify student
            $stmt = $db->prepare("SELECT student_id, amount, reference_no FROM fee_payments WHERE id = ? LIMIT 1");
            $stmt->execute([$paymentId]);
            $payDetails = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($payDetails) {
                $notif = $db->prepare("
                    INSERT INTO notifications (user_id, title, message, type, link, created_at)
                    VALUES (?, 'Payment Rejected', ?, 'error', '/student/my_fees.php', CURRENT_TIMESTAMP)
                ");
                $notif->execute([
                    $payDetails['student_id'],
                    "Your payment verification of KES " . number_format($payDetails['amount'], 2) . " (Ref: " . $payDetails['reference_no'] . ") was rejected: " . $remarks
                ]);
            }

            $db->commit();

            $_SESSION['flash_msg'] = "Transaction rejected. Remarks logged to student account.";
            $_SESSION['flash_type'] = "warning";
            header("Location: manage_payments.php");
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
//  DATA RESOLUTION: FETCH ALL LEDGER TRANSACTIONS (FILTERS MAP)
// ══════════════════════════════════════════════════════════════
$filterStatus = cleanStr($_GET['status'] ?? '');
$searchQuery = cleanStr($_GET['search'] ?? '');

$sql = "
    SELECT 
      fp.id AS payment_id,
      fp.amount,
      fp.payment_method,
      fp.reference_no,
      fp.receipt_slip,
      fp.status,
      fp.remarks,
      fp.paid_at,
      stud.first_name, stud.last_name, stud.admission_no,
      p.code AS programme_code
    FROM fee_payments fp
    JOIN users stud ON stud.id = fp.student_id
    JOIN students s ON s.user_id = stud.id
    JOIN programmes p ON p.id = s.programme_id
    WHERE 1=1
";

$params = [];

if ($filterStatus !== '') {
    $sql .= " AND fp.status = ? ";
    $params[] = $filterStatus;
}
if ($searchQuery !== '') {
    $sql .= " AND (stud.first_name LIKE ? OR stud.last_name LIKE ? OR stud.admission_no LIKE ? OR fp.reference_no LIKE ?) ";
    $term = "%$searchQuery%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

$sql .= " ORDER BY fp.created_at DESC ";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$transactionsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ──────────────────────────────────────────────────────────────
// PATH INITIALIZATION RESOLVER (Your Custom Path Snippet)
// ──────────────────────────────────────────────────────────────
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
</style>

<div class="accounts-body content-area">

    <!-- PAGE ACTION HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 btn-print">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #0f172a;"><i class="fas fa-cash-register me-2 text-indigo"></i>Tuition Transactions Ledger</h4>
            <p class="text-muted small mb-0">Audit submitted student slips, filter ledger logs chronologically, and post over-the-counter payments</p>
        </div>
        <button class="btn btn-primary d-flex align-items-center gap-2 rounded-pill font-weight-bold btn-sm px-4" data-bs-toggle="modal" data-bs-target="#recordPaymentModal">
            <i class="fas fa-plus"></i> Post Cashier Payment
        </button>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show mb-4" role="alert" style="border-radius:12px;">
            <?php echo htmlspecialchars($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- FILTER & SEARCH CONTROL CARD -->
    <div class="premium-card p-4 mb-4">
        <form method="GET" action="manage_payments.php" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label font-weight-bold">Search Students or Reference</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                    <input class="form-control" name="search" value="<?php echo htmlspecialchars($searchQuery); ?>" placeholder="e.g. Student Name, Adm No, Ref Code...">
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Filter By Ledger Status</label>
                <select class="form-select" name="status">
                    <option value="">All Transactions</option>
                    <option value="pending" <?php echo $filterStatus === 'pending' ? 'selected' : ''; ?>>Pending Verification</option>
                    <option value="approved" <?php echo $filterStatus === 'approved' ? 'selected' : ''; ?>>Approved / Settled</option>
                    <option value="rejected" <?php echo $filterStatus === 'rejected' ? 'selected' : ''; ?>>Rejected Slips</option>
                </select>
            </div>
            <div class="col-md-5 d-flex gap-2">
                <button type="submit" class="btn btn-primary px-4 rounded-pill font-weight-bold" style="min-width: 120px;">Search</button>
                <a href="manage_payments.php" class="btn btn-outline-secondary px-3 rounded-pill" style="font-weight:700;">Reset Filters</a>
            </div>
        </form>
    </div>

    <!-- TRANSACTION DIRECTORY LEDGER CARD -->
    <div class="premium-card p-4">
        <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color:#0f172a;"><i class="fas fa-list me-2 text-primary"></i>Tuition Transactions Pool (<?php echo count($transactionsList); ?>)</h5>
        
        <div class="table-responsive">
            <table class="table table-custom table-striped align-middle mb-0">
                <thead>
                    <tr>
                        <th>Candidate details</th>
                        <th>Ref Code</th>
                        <th>Billed Amount</th>
                        <th>Payment Method</th>
                        <th>Transaction Date</th>
                        <th>Verification Status</th>
                        <th class="text-end" style="width: 180px;">Evaluation</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactionsList as $t): 
                        $status = strtolower($t['status'] ?? 'pending');
                        $badgeClass = 'bg-secondary';
                        if ($status === 'approved') $badgeClass = 'bg-success';
                        elseif ($status === 'pending') $badgeClass = 'bg-warning text-dark';
                        elseif ($status === 'rejected') $badgeClass = 'bg-danger';
                    ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($t['first_name'] . ' ' . $t['last_name']); ?></strong>
                                <br><span class="badge bg-light text-dark border font-monospace mt-1" style="font-size:0.65rem;"><?php echo htmlspecialchars($t['admission_no']); ?> &bull; <?php echo htmlspecialchars($t['programme_code']); ?></span>
                            </td>
                            <td><strong class="font-monospace text-primary" style="font-size: 0.95rem;"><?php echo htmlspecialchars($t['reference_no']); ?></strong></td>
                            <td><strong class="text-success">KES <?php echo number_format($t['amount'], 2); ?></strong></td>
                            <td><strong><?php echo htmlspecialchars($t['payment_method']); ?></strong></td>
                            <td><?php echo date('M d, Y', strtotime($t['paid_at'])); ?></td>
                            <td><span class="badge <?php echo $badgeClass; ?> text-uppercase"><?php echo htmlspecialchars($t['status']); ?></span></td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-2">
                                    <?php if ($status === 'pending'): ?>
                                        <button class="btn btn-sm btn-primary rounded-pill px-3" style="font-weight:700; font-size:0.72rem;"
                                                onclick="triggerAudit(<?php echo $t['payment_id']; ?>, '<?php echo htmlspecialchars($t['first_name'] . ' ' . $t['last_name']); ?>', '<?php echo htmlspecialchars($t['admission_no'] ?? 'N/A'); ?>', '<?php echo htmlspecialchars($t['reference_no']); ?>', <?php echo (float)$t['amount']; ?>, '<?php echo htmlspecialchars($t['payment_method']); ?>', '<?php echo htmlspecialchars($t['receipt_slip'] ?? ''); ?>');">
                                            <i class="fas fa-edit me-1"></i> Audit Slip
                                        </button>
                                    <?php elseif ($status === 'approved'): ?>
                                        <!-- Direct link to official receipt printer inside subpage directory -->
                                        <a href="../student/receipt.php?id=<?php echo $t['payment_id']; ?>" target="_blank" class="btn btn-sm btn-outline-success rounded-pill px-3" style="font-size:0.72rem; font-weight:700;">
                                            <i class="fas fa-print me-1"></i> Official Receipt
                                        </a>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-secondary rounded-pill px-3" disabled style="font-size:0.72rem; font-weight:700;">Purged</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($transactionsList)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">No transaction logs match your chosen filter criteria.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL 1: RECORD MANUAL OVER-THE-COUNTER CASHIER PAYMENT
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="recordPaymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Record Cashier Payment</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="recordPaymentForm" method="POST" action="manage_payments.php">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="record_manual_payment">

                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Student Admission Number *</label>
                        <input class="form-control font-monospace" name="admission_no" required placeholder="e.g. DHRIT/M-0014/MOM/26" style="text-transform: uppercase; border-radius:10px; padding:10px;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Payment Channel *</label>
                        <select class="form-select" name="payment_method" required style="border-radius:10px; padding:10px;">
                            <option value="Cash" selected>Cash Payment</option>
                            <option value="M-Pesa">M-Pesa Mobile Money</option>
                            <option value="Bank Deposit">Bank Deposit Slip (KCB / Equity)</option>
                            <option value="Cheque">Bank Cheque Deposit</option>
                            <option value="Card">Visa / MasterCard Swipe</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Transaction Reference Code / Receipt No *</label>
                        <input class="form-control font-monospace" name="reference_no" required placeholder="e.g. CASH-7890 or M-Pesa Ref Code" style="text-transform: uppercase; border-radius:10px; padding:10px;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Amount Paid (KES) *</label>
                        <input type="number" class="form-control" name="amount" min="1" step="0.01" required placeholder="e.g. 15000.00" style="border-radius:10px; padding:10px;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Cashier Remarks / Descriptions</label>
                        <textarea class="form-control" name="remarks" rows="2" placeholder="e.g. Cleared Year 1 Term 1 tuition balance directly..." style="border-radius:10px;"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="recordPaymentForm" class="btn btn-primary">Post Payment</button>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL 2: AUDITOR SLIP VERIFICATION MODAL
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
                        
                        <form id="auditForm" method="POST" action="manage_payments.php">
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
// Include shared parent footer
if (!empty($footerPath) && file_exists($footerPath)) {
    include $footerPath;
} else {
    include '../includes/footer.php';
}
?>