<?php
// student/process_mpesa.php
session_start();
header('Content-Type: application/json');

require_once '../database.php';

// Check authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

$database = new Database();
$db = $database->getConnection();

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

$phone = $input['phone'] ?? '';
$amount = $input['amount'] ?? 0;
$fee_id = $input['fee_id'] ?? 0;
$student_id = $_SESSION['user_id'];

// Validate inputs
if (empty($phone) || $amount <= 0 || $fee_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid request parameters']);
    exit;
}

// TODO: Integrate with M-Pesa Daraja API
// For now, simulate successful payment
try {
    // Simulate API delay
    usleep(2000000); // 2 seconds
    
    // Generate mock transaction ID
    $transaction_id = 'MP' . time() . rand(1000, 9999);
    
    // Check if columns exist
    $hasTransactionId = false;
    $hasPaymentDate = false;
    $hasSubmittedAt = false;
    
    $cols = $db->query("SHOW COLUMNS FROM fees");
    foreach ($cols->fetchAll(PDO::FETCH_ASSOC) as $col) {
        if ($col['Field'] === 'transaction_id') $hasTransactionId = true;
        if ($col['Field'] === 'payment_date') $hasPaymentDate = true;
        if ($col['Field'] === 'submitted_at') $hasSubmittedAt = true;
    }
    
    // Build update query
    $setClauses = ["status = 'paid'", "payment_method = 'mpesa'"];
    if ($hasTransactionId) $setClauses[] = "transaction_id = '$transaction_id'";
    if ($hasPaymentDate) $setClauses[] = "payment_date = NOW()";
    if ($hasSubmittedAt) $setClauses[] = "submitted_at = NOW()";
    
    // Update fee record
    $stmt = $db->prepare("UPDATE fees SET " . implode(', ', $setClauses) . " WHERE id = ? AND student_id = ?");
    $stmt->execute([$fee_id, $student_id]);
    
    // Return success
    echo json_encode([
        'success' => true,
        'message' => 'Payment processed successfully',
        'transaction_id' => $transaction_id
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Payment processing failed: ' . $e->getMessage()
    ]);
}
?>