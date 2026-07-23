<?php
// public/accounts/download_receipt.php
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/receipt_template.php';

session_start();

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    die("Access Denied.");
}

$database = new Database();
$db = $database->getConnection();

$payment_id = isset($_GET['payment_id']) ? (int)$_GET['payment_id'] : 0;

if ($payment_id <= 0) {
    die("Invalid payment ID.");
}

// Fetch payment transaction details
$stmt = $db->prepare("
    SELECT p.*, u.first_name, u.last_name, u.username AS student_no
    FROM fee_payments p
    JOIN users u ON p.student_id = u.id
    WHERE p.id = ? AND p.status = 'approved'
");
$stmt->execute([$payment_id]);
$receipt = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$receipt) {
    die("Unverified payment transaction record not found.");
}

try {
    // Initialize the mPDF engine
    $mpdf = new \Mpdf\Mpdf([
        'margin_left' => 15,
        'margin_right' => 15,
        'margin_top' => 15,
        'margin_bottom' => 15
    ]);

    // Generate HTML from receipt template file
    $htmlContent = generateReceiptHTML($receipt);

    // Render PDF
    $mpdf->WriteHTML($htmlContent);

    // Output to browser for instant viewing and printing
    $filename = "Receipt_#" . $receipt['id'] . "_" . htmlspecialchars($receipt['reference_no']) . ".pdf";
    $mpdf->Output($filename, \Mpdf\Output\Destination::INLINE);

} catch (\Mpdf\MpdfException $e) {
    die("Error compiling PDF Statement: " . $e->getMessage());
}