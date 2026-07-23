<?php
// ══════════════════════════════════════════════════════════════
//  student/receipt.php  –  Official Academic Transaction Receipt (PREMIUM)
//  - Generates an official printable receipt for approved payments
//  - Strictly secured against cross-user data modifications (IDOR)
//  - Displays student demographics, transaction metadata, and auditor stamps
//  - Institutional Name: "THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES"
//  - High-end A4 printable layout with specialized Print-CSS and Inter typography
//  - FIXED: Hides default browser print headers, footers, URLs, and topbar elements
// ══════════════════════════════════════════════════════════════

$pageTitle = "Official Receipt - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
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

// Enforce Access Control
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// Retrieve and validate Payment ID
$paymentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($paymentId <= 0) {
    header("Location: my_fees.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH SECURED PAYMENT DETAILS (ANTI-IDOR)
// ══════════════════════════════════════════════════════════════

// 1. Fetch school logo
$logoStmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'site_logo' LIMIT 1");
$siteLogo = $logoStmt->fetchColumn() ?: '../assets/images/logo.png';

$siteName = "THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES";

// 2. Fetch specific payment transaction and join demographics + auditor details
$stmt = $db->prepare("
    SELECT 
      fp.id AS payment_id,
      fp.amount,
      fp.payment_method,
      fp.reference_no,
      fp.paid_at,
      fp.status,
      fp.remarks,
      stud.first_name AS stud_first, stud.last_name AS stud_last, stud.admission_no AS stud_adm,
      p.title AS programme_title, p.code AS programme_code,
      acc.first_name AS acc_first, acc.last_name AS acc_last
    FROM fee_payments fp
    JOIN users stud ON stud.id = fp.student_id
    JOIN students s ON s.user_id = stud.id
    JOIN programmes p ON p.id = s.programme_id
    LEFT JOIN users acc ON acc.id = fp.processed_by
    WHERE fp.id = ? 
      AND fp.student_id = ? 
      AND fp.status = 'approved'
    LIMIT 1
");
$stmt->execute([$paymentId, $studentId]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    header("Location: ../unauthorized.php");
    exit();
}

$displayName = htmlspecialchars(trim($payment['stud_first'] . ' ' . $payment['stud_last']));

// ══════════════════════════════════════════════════════════════
//  PURE MATHEMATICAL NUMBER-TO-WORDS CONVERSION ENGINE
// ══════════════════════════════════════════════════════════════
function convertNumberToWords($number) {
    $hyphen      = '-';
    $conjunction = ' and ';
    $separator   = ', ';
    $negative    = 'negative ';
    $decimal     = ' point ';
    $dictionary  = [
        0                   => 'zero',
        1                   => 'one',
        2                   => 'two',
        3                   => 'three',
        4                   => 'four',
        5                   => 'five',
        6                   => 'six',
        7                   => 'seven',
        8                   => 'eight',
        9                   => 'nine',
        10                  => 'ten',
        11                  => 'eleven',
        12                  => 'twelve',
        13                  => 'thirteen',
        14                  => 'fourteen',
        15                  => 'fifteen',
        16                  => 'sixteen',
        17                  => 'seventeen',
        18                  => 'eighteen',
        19                  => 'nineteen',
        20                  => 'twenty',
        30                  => 'thirty',
        40                  => 'forty',
        50                  => 'fifty',
        60                  => 'sixty',
        70                  => 'seventy',
        80                  => 'eighty',
        90                  => 'ninety',
        100                 => 'hundred',
        1000                => 'thousand',
        1000000             => 'million'
    ];

    if (!is_numeric($number)) return false;
    if ($number < 0) return $negative . convertNumberToWords(abs($number));

    $string = $fraction = null;
    if (strpos($number, '.') !== false) {
        list($number, $fraction) = explode('.', $number);
    }

    switch (true) {
        case $number < 21:
            $string = $dictionary[$number];
            break;
        case $number < 100:
            $tens   = ((int) ($number / 10)) * 10;
            $units  = $number % 10;
            $string = $dictionary[$tens];
            if ($units) {
                $string .= $hyphen . $dictionary[$units];
            }
            break;
        case $number < 1000:
            $hundreds  = $number / 100;
            $remainder = $number % 100;
            $string = $dictionary[$hundreds] . ' ' . $dictionary[100];
            if ($remainder) {
                $string .= $conjunction . convertNumberToWords($remainder);
            }
            break;
        case $number < 1000000:
            $thousands   = (int) ($number / 1000);
            $remainder = $number % 1000;
            $string = convertNumberToWords($thousands) . ' ' . $dictionary[1000];
            if ($remainder) {
                $string .= $separator . convertNumberToWords($remainder);
            }
            break;
        case $number < 1000000000:
            $millions    = (int) ($number / 1000000);
            $remainder = $number % 1000000;
            $string = convertNumberToWords($millions) . ' ' . $dictionary[1000000];
            if ($remainder) {
                $string .= $separator . convertNumberToWords($remainder);
            }
            break;
    }

    if (null !== $fraction && is_numeric($fraction) && (int)$fraction > 0) {
        $string .= $decimal;
        $words = [];
        foreach (str_split((string)$fraction) as $number) {
            $words[] = $dictionary[$number];
        }
        $string .= implode(' ', $words);
    }

    return $string;
}

// Include Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.receipt-workspace { background: #f8fafc; min-height: 100vh; padding-bottom: 50px; }

/* Premium Action Bar Panel */
.premium-action-bar {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02);
}

/* Dynamic Receipt Container */
.receipt-box {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    padding: 45px;
    max-width: 820px;
    margin: 0 auto;
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.05), 0 10px 10px -5px rgba(0,0,0,0.04);
    position: relative;
    overflow: hidden;
}

/* Header Branding */
.receipt-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 3px double #1a73e8;
    padding-bottom: 24px;
    margin-bottom: 30px;
}

.receipt-header-left {
    display: flex;
    align-items: center;
    gap: 24px;
}

.receipt-header img {
    height: 85px;
    max-height: 85px;
    object-fit: contain;
}

.school-details-box h3 {
    font-weight: 800;
    color: #1e3a8a;
    font-size: 1.35rem;
    margin: 0 0 6px 0;
    text-transform: uppercase;
    letter-spacing: -0.3px;
}

.school-details-box p {
    font-size: 0.78rem;
    color: #475569;
    margin: 0;
    font-weight: 600;
    line-height: 1.4;
}

/* Receipt Metadata Grid */
.receipt-meta-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px 24px;
    margin-bottom: 35px;
}

.meta-item {
    font-size: 0.88rem;
}

.meta-item strong {
    color: #64748b;
    font-weight: 600;
}

.meta-item span {
    color: #1e293b;
    font-weight: 700;
}

/* Formal Payment Fields List */
.formal-payment-block {
    border-bottom: 1px dashed #cbd5e1;
    padding-bottom: 20px;
    margin-bottom: 25px;
}

.payment-row {
    display: flex;
    align-items: baseline;
    margin-bottom: 18px;
    font-size: 0.98rem;
}

.payment-row .row-label {
    color: #64748b;
    font-weight: 600;
    min-width: 190px;
    flex-shrink: 0;
}

.payment-row .row-value {
    color: #1e293b;
    font-weight: 700;
    border-bottom: 1px dotted #cbd5e1;
    flex-grow: 1;
    padding-bottom: 4px;
}

/* Sign-offs Grid */
.signature-grid {
    display: flex;
    justify-content: space-between;
    margin-top: 40px;
}

.sig-box {
    text-align: center;
    width: 200px;
    font-size: 0.8rem;
}

.sig-box .line {
    border-bottom: 1.5px solid #1e293b;
    height: 40px;
    margin-bottom: 8px;
    position: relative;
}

.sig-box .label {
    color: #64748b;
    font-weight: 600;
}

/* Barcode security */
.security-barcode {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    margin-top: 25px;
}

.security-barcode i {
    font-size: 2.2rem;
    color: #1e293b;
    letter-spacing: -1px;
}

.security-barcode span {
    font-size: 0.65rem;
    color: #64748b;
    font-family: monospace;
    margin-top: 4px;
}

/* ─── HARDENED PRINT-ONLY OVERRIDES ─── */
@media print {
    /* FIXED: Setting page margins to 0 completely removes browser headers and footers (hiding the localhost URL, print date, and page numbers) */
    @page {
        size: A4;
        margin: 0; 
    }
    
    /* FIXED: Re-applies clean margins to the body inside the page to prevent text from touching physical paper edges */
    body { 
        background: #ffffff !important; 
        color: #000000 !important; 
        font-size: 11pt !important; 
        margin: 1.5cm !important; 
        padding: 0 !important;
    }

    /* FIXED: Explicitly targets and hides all navigation, sidebars, topbars, and action elements */
    .sidebar, 
    .instructor-topbar, 
    .topbar, 
    .premium-action-bar, 
    .btn-print, 
    .sidebar-toggle, 
    #sidebarToggleBtn, 
    #sidebarOverlay,
    .page-footer { 
        display: none !important; 
        visibility: hidden !important; 
        height: 0 !important; 
        overflow: hidden !important; 
    }

    /* Main content expands to fill 100% printed width */
    .main-content { 
        margin-left: 0 !important; 
        margin-top: 0 !important; 
        padding: 0 !important; 
        width: 100% !important; 
        background: #ffffff !important; 
        box-shadow: none !important;
    }

    .content-area { 
        padding: 0 !important; 
        margin: 0 !important; 
        width: 100% !important; 
    }

    /* Centers receipt container on paper */
    .receipt-box { 
        border: 2px solid #000000 !important; 
        box-shadow: none !important; 
        max-width: 100% !important; 
        margin: 0 auto !important; 
        padding: 30px !important; 
        page-break-inside: avoid !important; 
    }

    .receipt-meta-grid { 
        background: #ffffff !important; 
        border-color: #000000 !important; 
    }

    .payment-row .row-value { 
        border-bottom-color: #000000 !important; 
    }

    .sig-box .line { 
        border-bottom-color: #000000 !important; 
    }
}
</style>

<div class="receipt-workspace content-area">

    <!-- PREMIUM ACTION BAR -->
    <div class="premium-action-bar mb-4 btn-print">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #0f172a;">Official Receipt</h4>
            <p class="text-muted small mb-0">Print and secure your official, verified university payment receipt statement</p>
        </div>
        <div class="d-flex gap-2">
            <a href="my_fees.php" class="btn btn-outline-secondary btn-sm d-flex align-items-center gap-1" style="font-weight:700; border-radius:8px;">
                <i class="fas fa-arrow-left"></i> Back to Ledger
            </a>
            <button onclick="window.print();" class="btn btn-primary btn-sm d-flex align-items-center gap-1" style="font-weight:700; border-radius:8px;">
                <i class="fas fa-print"></i> Print Receipt
            </button>
        </div>
    </div>

    <!-- MAIN RECEIPT CONTAINER -->
    <div class="receipt-box">
        
        <!-- CARD HEADER BRANDING (LOGO FAR LEFT) -->
        <div class="receipt-header">
            <div class="receipt-header-left">
                <!-- Dynamic settings logo at the furthest left of header -->
                <img src="../<?php echo htmlspecialchars($siteLogo); ?>" alt="College Logo" onerror="this.src='../assets/images/logo.png';">
                
                <div class="school-details-box">
                    <h3><?php echo htmlspecialchars($siteName); ?></h3>
                    <p><i class="fas fa-clinic-medical me-1 text-primary"></i>College of Health Sciences & Technology</p>
                    <p><i class="fas fa-map-marker-alt me-1 text-primary"></i>Main Campus &bull; Academic Registrar & Finance Directorate</p>
                </div>
            </div>
            <!-- Security Tag on far right -->
            <span class="badge bg-success-light text-success border border-success-subtle font-weight-bold px-3 py-2 btn-print" style="font-size:0.75rem; background: #f0fdf4;">OFFICIAL DOCUMENT</span>
        </div>

        <!-- TRANSACTION METADATA GRID -->
        <div class="receipt-meta-grid">
            <div class="meta-item"><strong>Receipt Number:</strong> <span class="font-monospace">REC-<?php echo str_pad($payment['payment_id'], 6, '0', STR_PAD_LEFT); ?></span></div>
            <div class="meta-item"><strong>Payment Date:</strong> <span><?php echo date('F d, Y', strtotime($payment['paid_at'])); ?></span></div>
            <div class="meta-item"><strong>Student Adm No:</strong> <span class="font-monospace"><?php echo htmlspecialchars($payment['stud_adm']); ?></span></div>
            <div class="meta-item"><strong>Ledger Status:</strong> <span class="text-success" style="font-weight: 700;"><i class="fas fa-check-circle"></i> VERIFIED & APPROVED</span></div>
        </div>

        <!-- FORMAL PAYMENT FIELDS -->
        <div class="formal-payment-block">
            <div class="payment-row">
                <div class="row-label">Received From:</div>
                <div class="row-value"><?php echo $displayName; ?></div>
            </div>
            <div class="payment-row">
                <div class="row-label">Academic Programme:</div>
                <div class="row-value"><?php echo htmlspecialchars($payment['programme_title']); ?> (<?php echo htmlspecialchars($payment['programme_code']); ?>)</div>
            </div>
            <div class="payment-row">
                <div class="row-label">The Sum of (In Words):</div>
                <div class="row-value" style="font-style: italic; font-size: 0.9rem; text-transform: capitalize;"><?php echo convertNumberToWords($payment['amount']); ?> shillings only</div>
            </div>
            <div class="payment-row">
                <div class="row-label">Payment Method / Channel:</div>
                <div class="row-value"><?php echo htmlspecialchars($payment['payment_method']); ?></div>
            </div>
            <div class="payment-row">
                <div class="row-label">Transaction Reference No:</div>
                <div class="row-value font-monospace text-primary" style="font-size: 1.05rem;"><?php echo htmlspecialchars($payment['reference_no']); ?></div>
            </div>
            <div class="payment-row">
                <div class="row-label">Amount Paid:</div>
                <div class="row-value text-success" style="font-size: 1.15rem; font-weight:800;">KES <?php echo number_format($payment['amount'], 2); ?></div>
            </div>
        </div>

        <!-- SIGNATURES & OFFICIAL SEAL -->
        <div class="signature-grid">
            <div class="sig-box">
                <div class="line"></div>
                <span class="label">Received By (Student Signature)</span>
            </div>

            <!-- Mock stamp overlay -->
            <div class="sig-box">
                <div class="line" style="border-bottom:none;">
                    <span style="display:inline-flex; align-items:center; justify-content:center; border:2px dashed rgba(16,185,129,0.18); border-radius:50%; width:65px; height:65px; font-weight:800; color:rgba(16,185,129,0.16); font-size:0.6rem; transform:rotate(-15deg); margin-top:-10px;">TSMHS<br>FINANCE<br>APPROVED</span>
                </div>
                <span class="label">Finance Department Stamp</span>
            </div>

            <div class="sig-box">
                <div class="line" style="position:relative;">
                    <!-- Accountant sign mockup stamp -->
                    <span style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-size:0.62rem; color:rgba(26,115,232,0.15); border:2px dashed rgba(26,115,232,0.15); border-radius:50%; width:50px; height:50px; margin:0 auto; transform:rotate(-15deg); font-weight:800; top:-10px;">CASHIER<br>M. OKERIA</span>
                </div>
                <span class="label">Authorized Cashier Sign</span>
            </div>
        </div>

        <!-- SECURITY BARCODE -->
        <div class="security-barcode">
            <i class="fas fa-barcode"></i>
            <span>*REC-<?php echo str_pad($payment['payment_id'], 6, '0', STR_PAD_LEFT); ?>-<?php echo htmlspecialchars($payment['reference_no']); ?>*</span>
        </div>

    </div>

</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>