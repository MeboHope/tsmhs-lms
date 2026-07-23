<?php
// ══════════════════════════════════════════════════════════════
//  student/pay_fees.php  –  Tuition Fees & Payments Center
//  - Fully styled with a premium, high-class SaaS interface
//  - Checks financial ledger clearances in real-time
//  - Allows students to log payment slips (M-Pesa, Bank Deposit) for audit
//  - Automatically resolves program IDs and admission codes for data integrity
//  - Fully secured against cross-user tampering & CSRF exploits
// ══════════════════════════════════════════════════════════════

$pageTitle = "Pay Fees - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireLogin() {
    if (!isLoggedIn()) {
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
    // Sanitize string parameters securely
    function cleanStr($v): string { return trim((string)$v); }
}

// Enforce Access Control
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// Generate and define CSRF Protection Token early
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$message = '';
$error = '';

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS TRANSACTION SUBMISSIONS
// ══════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payment'])) {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0.00;
        $method = cleanStr($_POST['payment_method'] ?? 'M-Pesa');
        $reference = strtoupper(cleanStr($_POST['reference_no'] ?? ''));
        $paid_date = cleanStr($_POST['paid_at'] ?? '');
        $remarks = cleanStr($_POST['remarks'] ?? '');
        $slip_path = null;

        // 1. Validation Checks
        if ($amount <= 0) {
            throw new Exception("Amount must be greater than zero.");
        }
        if (empty($reference)) {
            throw new Exception("Transaction reference code is required.");
        }
        if (empty($paid_date)) {
            throw new Exception("Please select the date when the payment was made.");
        }
        if (strtotime($paid_date) > time()) {
            throw new Exception("Payment date cannot be in the future.");
        }

        // Verify unique transaction reference to prevent double submission
        $chk = $db->prepare("SELECT COUNT(*) FROM fee_payments WHERE reference_no = ?");
        $chk->execute([$reference]);
        if ((int)$chk->fetchColumn() > 0) {
            throw new Exception("This transaction reference code '$reference' has already been logged inside our system.");
        }

        // Fetch Student Admission No & Active Programme ID dynamically (Ensures data integrity)
        $stmt = $db->prepare("SELECT s.admission_no, s.programme_id FROM students s WHERE s.user_id = ? LIMIT 1");
        $stmt->execute([$studentId]);
        $studentProfile = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$studentProfile) {
            throw new Exception("Academic profile mapping not found. Please contact the administrator.");
        }

        // 2. FILE UPLOADER SYSTEM (Locked to 10MB JPEG/PNG/PDF)
        if (isset($_FILES['receipt_slip']) && $_FILES['receipt_slip']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['receipt_slip'];
            $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            // Allow only secure, non-executable extensions
            $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
            if (!in_array($file_ext, $allowed)) {
                throw new Exception("Unsupported file format. Allowed formats: PDF, JPG, PNG");
            }

            if ($file['size'] > 10485760) { // 10MB Limit
                throw new Exception("Slip file size too large. Maximum size allowed is 10MB.");
            }

            $upload_dir = '../uploads/receipts/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            
            // Generate non-clashing unique system name on WAMP disk
            $filename = 'receipt_' . uniqid() . '.' . $file_ext;
            if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                $slip_path = 'uploads/receipts/' . $filename;
            } else {
                throw new Exception("Failed to save the physical receipt slip.");
            }
        }

        // 3. DATABASE WRITE
        $stmt = $db->prepare("
            INSERT INTO fee_payments (student_admission_no, programme_id, student_id, amount, payment_method, reference_no, receipt_slip, paid_at, status, remarks, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            $studentProfile['admission_no'] ?? '',
            (int)($studentProfile['programme_id'] ?? 0),
            $studentId,
            $amount,
            $method,
            $reference,
            $slip_path,
            $paid_date,
            $remarks
        ]);

        $message = "Payment reference '$reference' logged successfully! Pending verification by the Accountant.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH LEDGER SUMMARY & HISTORY
// ══════════════════════════════════════════════════════════════

// 1. Fetch balance data
$bal_stmt = $db->prepare("SELECT * FROM student_balances WHERE student_id = ? LIMIT 1");
$bal_stmt->execute([$studentId]);
$balance = $bal_stmt->fetch(PDO::FETCH_ASSOC) ?: ['billed_amount' => 0.00, 'paid_amount' => 0.00, 'balance' => 0.00];

// Compute tuition payments progress percentage
$paymentProgress = 0;
if ((float)$balance['billed_amount'] > 0) {
    $paymentProgress = round(((float)$balance['paid_amount'] / (float)$balance['billed_amount']) * 100);
}

// 2. Fetch transaction history (Ordered by newest payments first)
$hist_stmt = $db->prepare("SELECT * FROM fee_payments WHERE student_id = ? ORDER BY paid_at DESC, id DESC");
$hist_stmt->execute([$studentId]);
$payments = $hist_stmt->fetchAll(PDO::FETCH_ASSOC);

// Include local Student Layout Components (sidebar & topbar)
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
</style>

<div class="student-portal-body content-area">

    <!-- HEADER PANEL -->
    <div class="mb-4">
        <h4 class="mb-1" style="font-weight: 700; color: #0f172a;"><i class="fas fa-wallet me-2 text-indigo"></i>My Fees & Payments</h4>
        <p class="text-muted small mb-0">Track active ledger statements, submit transaction reference slips, and view approved financial receipts</p>
    </div>

    <!-- Alert Banner Systems -->
    <?php if ($message !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show mb-4" role="alert" style="border-radius:12px;">
            <i class="fas fa-check-circle me-1"></i> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert" style="border-radius:12px;">
            <i class="fas fa-exclamation-circle me-1"></i> <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- FINANCIAL SUMMARY CARDS -->
    <div class="row g-4 mb-4">
        <div class="col-lg-4 col-md-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon indigo"><i class="fas fa-file-invoice-dollar"></i></div>
                <div class="stat-info">
                    <h3 style="color: #1e293b;">KES <?php echo number_format($balance['billed_amount'], 2); ?></h3>
                    <p>Total Tuition Billed</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4 col-md-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon emerald"><i class="fas fa-receipt"></i></div>
                <div class="stat-info">
                    <h3 class="text-success">KES <?php echo number_format($balance['paid_amount'], 2); ?></h3>
                    <p>Total Payments Made</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4 col-md-6">
            <div class="premium-stat-box">
                <div class="premium-stat-icon rose"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="stat-info">
                    <?php if ((float)$balance['balance'] > 0): ?>
                        <h3 class="text-danger">KES <?php echo number_format($balance['balance'], 2); ?></h3>
                    <?php else: ?>
                        <h3 class="text-success">Cleared</h3>
                    <?php endif; ?>
                    <p>Outstanding Balance</p>
                </div>
            </div>
        </div>
    </div>

    <!-- PROGRESS RATIO PANEL -->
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

    <!-- DOUBLE COLUMN FORM & HISTORY WORKSPACE -->
    <div class="row g-4">
        
        <!-- LEFT: LOG PAYMENT SUBMISSION FORM -->
        <div class="col-lg-5">
            <div class="premium-card p-4 h-100">
                <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color: #0f172a;"><i class="fas fa-cloud-upload-alt me-2 text-indigo"></i>Submit Payment Slip</h5>
                <form id="paymentForm" method="POST" action="pay_fees.php" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                    <!-- Payment Method -->
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Payment Channel *</label>
                        <select class="form-select" name="payment_method" required style="border-radius:10px; padding:10px;">
                            <option value="M-Pesa" selected>M-Pesa (Mobile Money)</option>
                            <option value="Bank Deposit">Bank Deposit Slip (KCB / Equity)</option>
                            <option value="Cheque">Bank Cheque Deposit</option>
                            <option value="Card">Visa / MasterCard Payment</option>
                        </select>
                    </div>

                    <!-- Transaction reference -->
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Transaction Reference Code *</label>
                        <input class="form-control font-monospace" name="reference_no" required placeholder="e.g. M-Pesa Code or Bank Slip Ref" style="text-transform: uppercase; border-radius:10px; padding:10px;">
                    </div>

                    <!-- Amount -->
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Amount Paid (KES) *</label>
                        <input type="number" class="form-control" name="amount" min="1" step="0.01" required placeholder="e.g. 15000.00" style="border-radius:10px; padding:10px;">
                    </div>

                    <!-- Paid date -->
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Payment Date *</label>
                        <!-- Validates dynamic max dates client side to prevent future values -->
                        <input type="date" class="form-control" name="paid_at" max="<?php echo date('Y-m-d'); ?>" required style="border-radius:10px; padding:10px;">
                    </div>

                    <!-- Document Upload -->
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Upload Deposit Slip / Image (Max 10MB) *</label>
                        <input type="file" class="form-control" name="receipt_slip" required style="border-radius:10px;">
                        <div class="form-text text-muted">Supported formats: PDF, JPG, PNG</div>
                    </div>

                    <!-- Remarks description -->
                    <div class="mb-3">
                        <label class="form-label">Student Remarks</label>
                        <textarea class="form-control" name="remarks" rows="2" placeholder="e.g. Settle part of term 1 tuition fee..." style="border-radius:10px;"></textarea>
                    </div>

                    <!-- Submit -->
                    <div class="pt-3 border-top text-end">
                        <button type="submit" name="submit_payment" class="btn btn-primary px-4 rounded-pill" style="font-weight:700;"><i class="fas fa-check-circle me-1"></i> Log Transaction</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- RIGHT: CHRONOLOGICAL TRANSACTION HISTORIES -->
        <div class="col-lg-7">
            <div class="premium-card p-4 h-100">
                <h5 class="mb-3 border-bottom pb-2" style="font-weight: 700; color: #0f172a;"><i class="fas fa-history me-2 text-emerald"></i>Logged Transactions History</h5>
                <div class="table-responsive">
                    <table class="table table-custom table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Ref Code</th>
                                <th>Method</th>
                                <th>Amount</th>
                                <th>Date Paid</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $pay): 
                                $status = strtolower($pay['status'] ?? 'pending');
                                $badgeClass = 'bg-secondary';
                                if ($status === 'approved') $badgeClass = 'bg-success';
                                elseif ($status === 'pending') $badgeClass = 'bg-warning text-dark';
                                elseif ($status === 'rejected') $badgeClass = 'bg-danger';
                            ?>
                                <tr>
                                    <td><strong class="font-monospace text-primary"><?php echo htmlspecialchars($pay['reference_no']); ?></strong></td>
                                    <td><strong><?php echo htmlspecialchars($pay['payment_method']); ?></strong></td>
                                    <td><strong class="text-success">KES <?php echo number_format($pay['amount'], 2); ?></strong></td>
                                    <td><?php echo date('M d, Y', strtotime($pay['paid_at'])); ?></td>
                                    <td><span class="badge <?php echo $badgeClass; ?> text-uppercase"><?php echo htmlspecialchars($pay['status'] ?? 'Pending'); ?></span></td>
                                    <td class="text-end">
                                        <?php if ($status === 'approved'): ?>
                                            <!-- Links directly to the beautiful, official printed receipt if approved -->
                                            <a href="receipt.php?id=<?php echo $pay['id']; ?>" class="btn btn-xs btn-primary rounded-pill px-3" style="font-size:0.7rem; font-weight:700;">
                                                <i class="fas fa-print me-1"></i> Official Receipt
                                            </a>
                                        <?php elseif ($pay['receipt_slip']): ?>
                                            <a href="../<?php echo htmlspecialchars($pay['receipt_slip']); ?>" target="_blank" class="btn btn-xs btn-outline-secondary rounded-pill px-3" style="font-size:0.7rem; font-weight:700;">
                                                <i class="fas fa-eye me-1"></i> View Slip
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($payments)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-5">No payment transactions found inside your history log sheets.</td>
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
// Include shared layout footer (Clears duplicate Bootstrap collisions)
include 'includes/footer.php'; 
?>