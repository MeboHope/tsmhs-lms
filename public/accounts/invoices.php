<?php
// accountant/invoices.php
$pageTitle = "Student Invoices - TSMHS LMS";
require_once '../database.php';
session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: signin.php");
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: unauthorized.php");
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
requireRole('Accounts');
$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();


// Generate invoices
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate'])) {
    $student_id = (int)$_POST['student_id'];
    $fee_structure_id = (int)$_POST['fee_structure_id'];
    $due_date = $_POST['due_date'];

    // Fetch fee amount
    $fee = $db->prepare("SELECT amount FROM fee_structures WHERE id = ?");
    $fee->execute([$fee_structure_id]);
    $amount = $fee->fetchColumn();

    // Create invoice
    $invoice_number = 'INV-' . date('Y') . '-' . str_pad($student_id, 6, '0', STR_PAD_LEFT);
    $stmt = $db->prepare("
        INSERT INTO invoices (student_id, fee_structure_id, invoice_number, amount, balance, due_date, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$student_id, $fee_structure_id, $invoice_number, $amount, $amount, $due_date, $_SESSION['user_id']]);
    
    $message = "Invoice generated successfully: $invoice_number";
}

// Load students and invoices
$students = $db->query("SELECT id, first_name, last_name, admission_no FROM users WHERE role = 'student' ORDER BY last_name")->fetchAll();
$invoices = $db->query("
    SELECT i.*, u.first_name, u.last_name, u.admission_no,
           CONCAT('Year ', fs.year_of_study, ', Term ', fs.term) AS period
    FROM invoices i
    JOIN users u ON i.student_id = u.id
    JOIN fee_structures fs ON i.fee_structure_id = fs.id
    ORDER BY i.created_at DESC
")->fetchAll();

?>
<!DOCTYPE html>
<html>
<head>
    <title><?= $pageTitle ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    
    
    <div class="main-content">
        <h3>Student Invoices</h3>
        
        <?php if (isset($message)): ?>
            <div class="alert alert-success"><?= $message ?></div>
        <?php endif; ?>

        <!-- Generate Invoice Form -->
        <div class="card mb-4">
            <div class="card-header">Generate New Invoice</div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-4">
                            <label>Student</label>
                            <select name="student_id" class="form-select" required>
                                <?php foreach ($students as $s): ?>
                                    <option value="<?= $s['id'] ?>">
                                        <?= htmlspecialchars($s['last_name'] . ', ' . $s['first_name'] . ' (' . $s['admission_no'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label>Fee Period</label>
                            <select name="fee_structure_id" class="form-select" required>
                                <?php foreach ($db->query("SELECT fs.id, p.title, fs.year_of_study, fs.term FROM fee_structures fs JOIN programmes p ON fs.programme_id = p.id")->fetchAll() as $fs): ?>
                                    <option value="<?= $fs['id'] ?>">
                                        <?= htmlspecialchars($fs['title'] . ' - Year ' . $fs['year_of_study'] . ', Term ' . $fs['term']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label>Due Date</label>
                            <input type="date" name="due_date" class="form-control" required>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" name="generate" class="btn btn-primary w-100">Generate Invoice</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Invoices Table -->
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Invoice #</th>
                    <th>Student</th>
                    <th>Period</th>
                    <th>Amount</th>
                    <th>Balance</th>
                    <th>Status</th>
                    <th>Due Date</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($invoices as $inv): ?>
                <tr>
                    <td><?= $inv['invoice_number'] ?></td>
                    <td><?= htmlspecialchars($inv['last_name'] . ', ' . $inv['first_name']) ?></td>
                    <td><?= $inv['period'] ?></td>
                    <td>KES <?= number_format($inv['amount'], 2) ?></td>
                    <td>KES <?= number_format($inv['balance'], 2) ?></td>
                    <td>
                        <span class="badge bg-<?= $inv['balance'] == 0 ? 'success' : 'warning' ?>">
                            <?= ucfirst($inv['status']) ?>
                        </span>
                    </td>
                    <td><?= date('Y-m-d', strtotime($inv['due_date'])) ?></td>
                    <td>
                        <a href="record_payment.php?invoice_id=<?= $inv['id'] ?>" class="btn btn-sm btn-success">
                            Record Payment
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</body>
</html>