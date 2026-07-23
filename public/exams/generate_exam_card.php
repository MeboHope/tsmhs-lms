<?php
// generate_exam_card.php - Generate Exam Cards (Exams Officer Only)
session_start();

// ============================================
// SECURITY CHECKS
// ============================================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../signin.php");
    exit();
}

$allowedRoles = ['admin', 'Exams'];
if (!in_array($_SESSION['role'], $allowedRoles)) {
    header("Location: unauthorized.php");
    exit();
}

// ============================================
// DATABASE CONNECTION (FIXED!)
// ============================================
try {
    require_once __DIR__ . '/../database.php';
    $database = new Database();
    $db = $database->getConnection();
    
    if (!$db) {
        $_SESSION['error_msg'] = "Database connection failed! Please check credentials.";
        header("Location: dashboard.php");
        exit();
    }
} catch (Exception $e) {
    die("Connection Error: " . htmlspecialchars($e->getMessage()));
}

// Get User Info
$userStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$_SESSION['user_id']]);
$user = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header("Location: ../signin.php");
    exit();
}

// Success/Error Messages
$successMsg = $_SESSION['success_msg'] ?? '';
$errorMessage = $_SESSION['error_msg'] ?? '';
unset($_SESSION['success_msg'], $_SESSION['error_msg']);

// Process Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $programId = isset($_POST['programme_id']) ? (int)$_POST['programme_id'] : 0;
    $termYear = trim($_POST['term_year'] ?? '');
    
    // Validate input
    if ($programId <= 0 || empty($termYear)) {
        $_SESSION['error_msg'] = "Please select programme and enter term year.";
    } else {
        try {
            $generatedCount = 0;
            
            // Step 1: Get students who have cleared fees
            $studentsSql = "
                SELECT DISTINCT s.user_id, u.first_name, u.last_name, u.admission_no, p.title as programme, p.id as programme_id
                FROM students s 
                JOIN users u ON s.user_id = u.id 
                JOIN programmes p ON s.programme_id = p.id 
                WHERE s.programme_id = ? 
                AND EXISTS (
                    SELECT 1 FROM fee_payments fp 
                    WHERE fp.student_id = s.user_id 
                    AND fp.status IN ('approved', 'paid')
                )
                ORDER BY u.last_name, u.first_name
            ";
            
            $studentStmt = $db->prepare($studentsSql);
            $studentStmt->execute([$programId]);
            $eligibleStudents = $studentStmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Step 2: For each student, calculate fees and generate card
            foreach ($eligibleStudents as $student) {
                $studentId = $student['user_id'];
                
                // Calculate total fees due vs paid
                $feesDueQuery = "SELECT SUM(amount) FROM invoices WHERE student_id = ? GROUP BY student_id";
                $dueStmt = $db->prepare($feesDueQuery);
                $dueStmt->execute([$studentId]);
                $feesDueResult = $dueStmt->fetch(PDO::FETCH_ASSOC);
                $feesDue = ($feesDueResult && !empty($feesDueResult['SUM(amount)'])) ? (float)$feesDueResult['SUM(amount)'] : 0;
                
                $feesPaidQuery = "SELECT SUM(amount) FROM payments WHERE student_id = ? GROUP BY student_id";
                $paidStmt = $db->prepare($feesPaidQuery);
                $paidStmt->execute([$studentId]);
                $feesPaidResult = $paidStmt->fetch(PDO::FETCH_ASSOC);
                $feesPaid = ($feesPaidResult && !empty($feesPaidResult['SUM(amount)'])) ? (float)$feesPaidResult['SUM(amount)'] : 0;
                
                $balance = max(0, $feesDue - $feesPaid);
                $feeStatus = ($balance <= 0) ? 'cleared' : 'pending';
                $allowedToWrite = ($balance <= 0) ? 1 : 0;
                
                // Insert into exam_cards table
                $cardSql = "INSERT INTO exam_cards (
                    student_id, 
                    admission_no, 
                    full_name, 
                    programme_title, 
                    year_of_study, 
                    fee_status, 
                    total_fees_due, 
                    total_fees_paid, 
                    balance, 
                    is_allowed_to_write,
                    card_generated_at
                ) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    fee_status = VALUES(fee_status),
                    total_fees_due = VALUES(total_fees_due),
                    total_fees_paid = VALUES(total_fees_paid),
                    balance = VALUES(balance),
                    is_allowed_to_write = VALUES(is_allowed_to_write)
                ";
                
                $cardStmt = $db->prepare($cardSql);
                $cardStmt->execute([
                    $studentId, 
                    $student['admission_no'], 
                    "$student[first_name] $student[last_name]", 
                    $student['programme'],
                    $feeStatus,
                    $feesDue,
                    $feesPaid,
                    $balance,
                    $allowedToWrite
                ]);
                
                $generatedCount++;
            }
            
            $_SESSION['success_msg'] = "$generatedCount Exam Cards Generated Successfully! Only students who cleared fees are eligible.";
            header("Location: generate_exam_card.php");
            exit();
            
        } catch (PDOException $e) {
            $_SESSION['error_msg'] = "Error generating cards: " . htmlspecialchars($e->getMessage());
        }
    }
}

// Get active programmes for dropdown
$programmes = [];
try {
    $stmt = $db->query("
        SELECT id, title, department_id 
        FROM programmes 
        WHERE status = 'active' 
        ORDER BY title
    ");
    $stmt->execute();
    $programmes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $errorMessage = "Error loading programmes: " . htmlspecialchars($e->getMessage());
}

// Get recent card generation stats
$recentStats = [];
try {
    $stmt = $db->query("
        SELECT 
            COUNT(*) as total_generated,
            SUM(CASE WHEN fee_status = 'cleared' THEN 1 ELSE 0 END) as cleared_count,
            SUM(CASE WHEN fee_status = 'pending' THEN 1 ELSE 0 END) as pending_count
        FROM exam_cards 
        WHERE card_generated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->execute();
    $recentStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
        'total_generated' => 0,
        'cleared_count' => 0,
        'pending_count' => 0
    ];
} catch (PDOException $e) {
    error_log("Error loading recent stats: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate Exam Cards - TSMHS LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f5f6f9; }
        .sidebar-nav { position: fixed; top: 56px; bottom: 0; width: 250px; background: #fff; border-right: 1px solid #dee2e6; overflow-y: auto; }
        .main-content { margin-left: 250px; padding: 20px; }
        .stat-card { background: white; border-radius: 8px; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .exam-preview { border: 2px dashed #2c5aa0; padding: 20px; margin-top: 20px; display: none; }
        .exam-preview.active { display: block; }
        @media print {
            .no-print { display: none !important; }
            .exam-preview { display: block !important; page-break-after: always; border: none; }
        }
    </style>
</head>
<body>
    <!-- Top Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top no-print">
        <div class="container-fluid">
            <a class="navbar-brand" href="#"><i class="fas fa-id-card"></i> Generate Exam Cards</a>
            <div class="d-flex align-items-center">
                <span class="text-white me-3"><?= htmlspecialchars($user['username']) ?></span>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </nav>

    <!-- Sidebar Navigation -->
    <div class="sidebar-nav no-print">
        <ul class="nav flex-column p-3">
            <li class="nav-item mb-2">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-home me-2"></i> Dashboard</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link" href="manage_exams.php"><i class="fas fa-calendar-alt me-2"></i> Manage Exams</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link" href="enter_results.php"><i class="fas fa-edit me-2"></i> Enter Results</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link active" href="generate_exam_card.php"><i class="fas fa-id-card me-2"></i> Generate Cards</a>
            </li>
            <li class="mt-auto pt-3">
                <a class="nav-link text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a>
            </li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <h2 class="mb-4 no-print"><i class="fas fa-file-contract"></i> Generate Examination Cards</h2>

        <?php if ($successMsg): ?>
        <div class="alert alert-success alert-dismissible fade show no-print">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($successMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show no-print">
            <?= htmlspecialchars($errorMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Statistics Summary -->
        <div class="row mb-4 no-print">
            <div class="col-md-4">
                <div class="stat-card border-start border-4 border-info">
                    <h5>Total Generated (30 days)</h5>
                    <h3 class="text-info"><?= number_format((int)$recentStats['total_generated']) ?></h3>
                    <small class="text-muted">All exam cards</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card border-start border-4 border-success">
                    <h5>Fees Cleared</h5>
                    <h3 class="text-success"><?= number_format((int)$recentStats['cleared_count']) ?></h3>
                    <small class="text-muted">Eligible to write exams</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card border-start border-4 border-warning">
                    <h5>Fees Pending</h5>
                    <h3 class="text-warning"><?= number_format((int)$recentStats['pending_count']) ?></h3>
                    <small class="text-muted">Not yet eligible</small>
                </div>
            </div>
        </div>

        <!-- Generate Card Form -->
        <div class="card shadow-sm no-print">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-calculator"></i> Generate New Exam Cards</h5>
            </div>
            <div class="card-body">
                <form method="POST" id="cardForm">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold"><i class="fas fa-graduation-cap me-1"></i> Select Programme *</label>
                            <select name="programme_id" id="programme_id" class="form-select" required>
                                <option value="">-- Choose Programme --</option>
                                <?php foreach ($programmes as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Only students from this programme will be considered.</small>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label fw-bold"><i class="fas fa-calendar-check me-1"></i> Term Year *</label>
                            <input type="text" name="term_year" class="form-control" placeholder="e.g., May 2026" required>
                        </div>
                        
                        <div class="col-12 mt-4">
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-1"></i> <strong>Note:</strong> Only students who have cleared all school fees will receive exam cards. Students with outstanding fees will be marked as ineligible.
                            </div>
                        </div>
                        
                        <div class="col-12 mt-4">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-cog me-2"></i> Generate Cards Now
                            </button>
                            <button type="reset" class="btn btn-outline-secondary btn-lg">
                                <i class="fas fa-redo me-2"></i> Reset Form
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Sample Card Preview (Printable) -->
        <div class="exam-preview active" id="sampleCard">
            <div class="text-center mb-4">
                <h3 class="text-primary">TSMHS LMS</h3>
                <h4>EXAMINATION ENTRY CARD</h4>
                <hr>
            </div>
            
            <table style="width: 100%; border-collapse: collapse; border: 2px solid #2c5aa0;">
                <tr style="background-color: #f8f9fa;">
                    <th colspan="2" style="padding: 15px; text-align: left;">Student Details</th>
                </tr>
                <tr>
                    <td style="border: 1px solid #2c5aa0; padding: 12px; width: 40%;">
                        <strong>Name:</strong><br>
                        Jane Doe
                    </td>
                    <td style="border: 1px solid #2c5aa0; padding: 12px; width: 60%;">
                        <strong>Admission No:</strong><br> DHRIT/J-0001/MOM/26<br><br>
                        <strong>Programme:</strong><br> Diploma in Health Records & IT<br><br>
                        <strong>Year of Study:</strong><br> 1st Year
                    </td>
                </tr>
                <tr>
                    <td colspan="2" style="border: 1px solid #2c5aa0; padding: 15px; text-align: center;">
                        <div style="display: inline-block; border: 3px solid #28a745; color: #28a745; padding: 5px 15px; font-weight: bold; font-size: 16px;">
                            FEES CLEARED ✓ ALLOWED TO WRITE EXAMS
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="2" style="border: 1px solid #2c5aa0; padding: 15px;">
                        <div class="row">
                            <div class="col-6">
                                <strong>Exam Period:</strong><br> May 2026
                            </div>
                            <div class="col-6 text-end">
                                <strong>Date Generated:</strong><br> <?= date('M d, Y') ?>
                            </div>
                        </div>
                    </td>
                </tr>
            </table>
            
            <div class="text-center mt-4 no-print">
                <button onclick="window.print()" class="btn btn-secondary">
                    <i class="fas fa-print"></i> Print Card
                </button>
                <button onclick="document.getElementById('sampleCard').style.display='none'" class="btn btn-outline-secondary">
                    Hide Preview
                </button>
            </div>
            
            <div class="mt-3 text-center small text-muted">
                <p>This card must be presented before sitting for examinations.</p>
                <p>Fees Outstanding? Contact Accounts Office immediately.</p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Auto-hide form after submission
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('show_preview') === 'true') {
            setTimeout(() => {
                document.getElementById('cardForm').style.display = 'none';
                document.getElementById('sampleCard').classList.add('active');
            }, 1000);
        }
        
        // Form validation
        document.getElementById('cardForm').addEventListener('submit', function(e) {
            const programmeId = document.getElementById('programme_id').value;
            const termYear = document.querySelector('input[name="term_year"]').value.trim();
            
            if (!programmeId) {
                e.preventDefault();
                alert('Please select a programme.');
                return false;
            }
            if (!termYear) {
                e.preventDefault();
                alert('Please enter term year.');
                return false;
            }
            
            if (!confirm('Are you sure you want to generate exam cards for this programme?')) {
                e.preventDefault();
                return false;
            }
        });
    });
    </script>
</body>
</html>