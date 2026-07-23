<?php
// public/accounts/record_payment.php
$pageTitle = "Record Student Payment - TSMHS LMS";
require_once '../database.php';
session_start();

// Ensure user is logged in and is an Accountant
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Accounts') {
    header("Location: ../unauthorized.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$accountant_id = $_SESSION['user_id'];

$message = ''; 
$error = '';
$receipt_data = null; // Holds data to trigger printable receipt modal

// ─── AJAX API: FETCH STUDENT BALANCE REAL-TIME ───
if (isset($_GET['get_balance']) && isset($_GET['student_id'])) {
    header('Content-Type: application/json');
    $student_id = (int)$_GET['student_id'];
    
    $stmt = $db->prepare("
        SELECT billed_amount, paid_amount, balance 
        FROM student_balances 
        WHERE student_id = ?
    ");
    $stmt->execute([$student_id]);
    $balance = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$balance) {
        $balance = ['billed_amount' => 0.00, 'paid_amount' => 0.00, 'balance' => 0.00];
    }
    echo json_encode($balance);
    exit();
}

// ─── PROCESS PAYMENT TRANSACTION ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_payment'])) {
    $student_id = (int)$_POST['student_id'];
    $amount = floatval($_POST['amount']);
    $method = $_POST['payment_method'];
    $reference = strtoupper(trim($_POST['reference_no']));
    $paid_date = $_POST['paid_at'];
    $remarks = trim($_POST['remarks'] ?? 'Walk-in payment posted.');

    try {
        $db->beginTransaction();

        if ($student_id <= 0) throw new Exception("Please select a valid student.");
        if ($amount <= 0) throw new Exception("Amount must be greater than zero.");
        if (empty($reference)) throw new Exception("Transaction Reference number is required.");

        // Check for duplicate reference
        $ref_check = $db->prepare("SELECT COUNT(*) FROM fee_payments WHERE reference_no = ?");
        $ref_check->execute([$reference]);
        if ($ref_check->fetchColumn() > 0) {
            throw new Exception("Error: A payment with Reference No. '{$reference}' has already been processed.");
        }

        // 1. Insert Approved Payment
        $stmt = $db->prepare("
            INSERT INTO fee_payments (student_id, amount, payment_method, reference_no, paid_at, status, remarks, processed_by) 
            VALUES (?, ?, ?, ?, ?, 'approved', ?, ?)
        ");
        $stmt->execute([$student_id, $amount, $method, $reference, $paid_date, $remarks, $accountant_id]);
        $payment_id = $db->lastInsertId();

        // 2. Update Balance Ledger
        $bal_stmt = $db->prepare("
            INSERT INTO student_balances (student_id, paid_amount) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE paid_amount = paid_amount + VALUES(paid_amount)
        ");
        $bal_stmt->execute([$student_id, $amount]);

        // 3. Log Notification for Student
        $notify = $db->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, 'Payment Processed', ?, 'success')");
        $notify->execute([$student_id, "Payment of KES " . number_format($amount, 2) . " (Ref: " . $reference . ") has been recorded on your ledger."]);

        $db->commit();

        // Fetch details of newly recorded transaction for the printable receipt
        $receipt_stmt = $db->prepare("
            SELECT p.*, u.first_name, u.last_name, u.username AS student_no
            FROM fee_payments p
            JOIN users u ON p.student_id = u.id
            WHERE p.id = ?
        ");
        $receipt_stmt->execute([$payment_id]);
        $receipt_data = $receipt_stmt->fetch(PDO::FETCH_ASSOC);

        $message = "Payment of KES " . number_format($amount, 2) . " successfully posted!";
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}

// --- Load Active Students ---
$student_stmt = $db->query("
    SELECT id, username, first_name, last_name 
    FROM users 
    WHERE role = 'student' AND is_active = 1 
    ORDER BY last_name ASC, first_name ASC
");
$students = $student_stmt->fetchAll(PDO::FETCH_ASSOC);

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
        /* FORCE SIDE-BY-SIDE SIDEBAR LAYOUT */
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
        
        /* PRINT SPECIFIC STYLES FOR THE RECEIPT */
        @media print {
            body * { visibility: hidden; }
            #receipt_print_area, #receipt_print_area * { visibility: visible; }
            #receipt_print_area {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                border: none !important;
                box-shadow: none !important;
            }
            .modal-footer, .btn-close { display: none !important; }
        }
    </style>
</head>
<body>

    <!-- 1. Left Column: Sidebar -->
    <?php if (!empty($sidebarPath) && file_exists($sidebarPath)) include_once $sidebarPath; ?>

    <!-- 2. Right Column: Everything Else -->
    <div id="page-content-wrapper">
        
        <!-- Topbar inside Right Column -->
        <?php if (!empty($topbarPath) && file_exists($topbarPath)) include_once $topbarPath; ?>

        <!-- Main Body Grid Container -->
        <div class="container-fluid mt-4 px-4 pb-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3><i class="fas fa-file-signature me-2 text-primary"></i>Log Walk-in Payment</h3>
                <a href="dashboard.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Dashboard</a>
            </div>

            <!-- Status Alerts -->
            <?php if($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i><?= $message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i><?= $error ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="row g-4">
                
                <!-- LEFT COLUMN: PAYMENT LOGGER FORM -->
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-primary text-white py-3">
                            <h5 class="mb-0"><i class="fas fa-cash-register me-2"></i>New Transaction Register</h5>
                        </div>
                        <div class="card-body p-4">
                            <form method="POST">
                                <div class="mb-3">
                                    <label class="form-label">Search / Select Student</label>
                                    <select name="student_id" id="student_id" class="form-select" required>
                                        <option value="">-- Choose Student --</option>
                                        <?php foreach ($students as $s): ?>
                                            <option value="<?= $s['id'] ?>">
                                                <?= htmlspecialchars($s['last_name'] . ' ' . $s['first_name']) ?> (<?= htmlspecialchars($s['username']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Payment Amount (KES)</label>
                                        <input type="number" step="0.01" name="amount" class="form-control" placeholder="0.00" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Payment Channel</label>
                                        <select name="payment_method" class="form-select" required>
                                            <option value="Cash" selected>Cash</option>
                                            <option value="M-Pesa">M-Pesa</option>
                                            <option value="Bank Deposit">Bank Deposit</option>
                                            <option value="Cheque">Cheque</option>
                                            <option value="Card">Credit/Debit Card</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Transaction Reference No.</label>
                                        <input type="text" name="reference_no" class="form-control" placeholder="Receipt or Transaction ID" required style="text-transform: uppercase;">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Payment Date</label>
                                        <input type="date" name="paid_at" class="form-control" value="<?= date('Y-m-d') ?>" required>
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label">Internal Remarks</label>
                                    <textarea name="remarks" class="form-control" rows="3" placeholder="Add payment purpose or details..."></textarea>
                                </div>
                                <button type="submit" name="record_payment" class="btn btn-success btn-lg w-100">
                                    <i class="fas fa-check-circle me-1"></i> Process & Post Payment
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- RIGHT COLUMN: REAL-TIME LEDGER OVERVIEW (AJAX UPDATED) -->
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm bg-white mb-4">
                        <div class="card-header bg-dark text-white py-3">
                            <h5 class="mb-0"><i class="fas fa-file-invoice me-2"></i>Student Ledger Profile</h5>
                        </div>
                        <div class="card-body p-4" id="ledger_empty_state">
                            <div class="text-center text-muted py-5">
                                <i class="fas fa-user-circle fa-4x mb-3 text-secondary opacity-50"></i><br>
                                Please select a student on the left to pull up their active invoice balance.
                            </div>
                        </div>
                        <!-- AJAX content target -->
                        <div class="card-body p-4 d-none" id="ledger_active_state">
                            <h5 class="text-primary mb-3"><i class="fas fa-user-graduate me-2"></i><span id="ledger_student_name"></span></h5>
                            <hr>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Total Invoiced Amount:</span>
                                <span class="fw-bold text-dark" id="ledger_billed"></span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Total Paid Collections:</span>
                                <span class="fw-bold text-success" id="ledger_paid"></span>
                            </div>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="text-muted fw-bold">Outstanding Balance:</span>
                                <h4 class="mb-0 text-danger fw-bold" id="ledger_balance"></h4>
                            </div>
                            <div class="alert alert-info py-2 small mb-0">
                                <i class="fas fa-info-circle me-2"></i>Ensure cash payments are locked immediately inside the physical safe.
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- PRINTABLE RECEIPT MODAL -->
    <?php if ($receipt_data): ?>
        <div class="modal fade" id="receiptModal" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-print me-2"></i>Payment Transaction Processed</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="receipt_print_area">
                        <!-- Receipt Outer Box style -->
                        <div class="p-3 border rounded text-center" style="font-family: 'Courier New', monospace; background: #fff;">
                            <h4 class="mb-1 fw-bold">THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES</h4>
                            <p class="small text-muted mb-3">P.O. Box 429 -01000 Mombasa, Kenya<br>Tel: +254 717 310 141</p>
                            <hr style="border-top: 2px dashed #000;">
                            
                            <h5 class="fw-bold mb-3">OFFICIAL FEE RECEIPT</h5>
                            <div class="text-start small">
                                <div class="d-flex justify-content-between mb-1">
                                    <span>Receipt ID:</span><strong>#REC-<?= $receipt_data['id'] ?></strong>
                                </div>
                                <div class="d-flex justify-content-between mb-1">
                                    <span>Date Posted:</span><strong><?= $receipt_data['paid_at'] ?></strong>
                                </div>
                                <div class="d-flex justify-content-between mb-1">
                                    <span>Ref / Slip No:</span><strong><?= htmlspecialchars($receipt_data['reference_no']) ?></strong>
                                </div>
                                <hr style="border-top: 1px dashed #000;">
                                <div class="d-flex justify-content-between mb-1">
                                    <span>Student Name:</span><strong><?= htmlspecialchars($receipt_data['last_name'] . ' ' . $receipt_data['first_name']) ?></strong>
                                </div>
                                <div class="d-flex justify-content-between mb-1">
                                    <span>Admission No:</span><strong><?= htmlspecialchars($receipt_data['student_no']) ?></strong>
                                </div>
                                <div class="d-flex justify-content-between mb-1">
                                    <span>Payment Method:</span><strong><?= htmlspecialchars($receipt_data['payment_method']) ?></strong>
                                </div>
                                <hr style="border-top: 1px dashed #000;">
                                <div class="d-flex justify-content-between py-2 align-items-center bg-light px-2 rounded">
                                    <span class="fw-bold text-uppercase">Paid Amount:</span>
                                    <h4 class="mb-0 fw-bold">KES <?= number_format($receipt_data['amount'], 2) ?></h4>
                                </div>
                            </div>
                            <hr style="border-top: 2px dashed #000;" class="mt-4">
                            <p class="small text-muted mb-0">Thank you for your transaction.<br>All payments are subject to audit verification.</p>
                        </div>
                    </div>
                    <div class="modal-footer">
    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
    <a href="download_receipt.php?payment_id=<?= $receipt_data['id'] ?>" class="btn btn-outline-danger" target="_blank">
        <i class="fas fa-file-pdf me-1"></i> Download PDF
    </a>
    <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fas fa-print me-1"></i> Print Receipt</button>
</div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- AJAX Student Profile Fetching Controller -->
    <script>
        const studentDropdown = document.getElementById('student_id');
        const emptyState = document.getElementById('ledger_empty_state');
        const activeState = document.getElementById('ledger_active_state');
        
        const ledStudentName = document.getElementById('ledger_student_name');
        const ledBilled = document.getElementById('ledger_billed');
        const ledPaid = document.getElementById('ledger_paid');
        const ledBalance = document.getElementById('ledger_balance');

        studentDropdown.addEventListener('change', function () {
            const studentId = this.value;
            const studentName = this.options[this.selectedIndex].text;

            if (studentId) {
                // Fetch dynamic ledger data from active page api
                fetch(`record_payment.php?get_balance=1&student_id=${studentId}`)
                    .then(response => response.json())
                    .then(data => {
                        ledStudentName.innerText = studentName;
                        ledBilled.innerText = "KES " + parseFloat(data.billed_amount).toLocaleString('en-US', { minimumFractionDigits: 2 });
                        ledPaid.innerText = "KES " + parseFloat(data.paid_amount).toLocaleString('en-US', { minimumFractionDigits: 2 });
                        ledBalance.innerText = "KES " + parseFloat(data.balance).toLocaleString('en-US', { minimumFractionDigits: 2 });

                        emptyState.classList.add('d-none');
                        activeState.classList.remove('d-none');
                    });
            } else {
                activeState.classList.add('d-none');
                emptyState.classList.remove('d-none');
            }
        });

        // Trigger Receipt Modal instantly if receipt exists on page reload
        <?php if ($receipt_data): ?>
            document.addEventListener("DOMContentLoaded", function() {
                const receiptModal = new bootstrap.Modal(document.getElementById('receiptModal'));
                receiptModal.show();
            });
        <?php endif; ?>
    </script>
</body>
</html>