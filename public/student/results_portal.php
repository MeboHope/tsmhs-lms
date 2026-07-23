<?php
session_start();

// Simple authentication for students
if (!isset($_SESSION['user_id']) || !$_SESSION['role'] == 'student') {
    header("Location: ../signin.php");
    exit();
}

require_once '../database.php';
$db = $db ?? null;

$user = getCurrentUser();
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$userData = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all results for this student
$results = [];
try {
    $stmt = $db->prepare("SELECT * FROM exam_results WHERE student_id = ? ORDER BY graded_at DESC");
    $stmt->execute([$_SESSION['user_id']]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching results: " . $e->getMessage());
}

// Check if user can view results (has cleared fees)
$canView = true;
try {
    $stmt = $db->prepare("SELECT fee_status FROM exam_cards WHERE student_id = ? AND card_generated_at >= NOW() - INTERVAL 30 DAY");
    $stmt->execute([$_SESSION['user_id']]);
    $cardStatus = $stmt->fetchColumn();
    if ($cardStatus != 'cleared') {
        $canView = false;
    }
} catch (Exception $e) {
    $canView = false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>My Results - TSMHS LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <!-- Student Header -->
    <nav class="navbar navbar-dark bg-primary">
        <div class="container">
            <span class="navbar-brand">Welcome, <?= htmlspecialchars($userData['first_name']) ?></span>
            <a href="../logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </nav>

    <div class="container mt-4">
        <h2>📊 My Academic Results</h2>

        <?php if (!$canView): ?>
        <div class="alert alert-warning">
            ⚠️ You cannot view your results yet. Please clear school fees first. Contact Accounts Office.
        </div>
        <?php else: ?>
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Course Code</th>
                    <th>Course Title</th>
                    <th>Exam (%)</th>
                    <th>CA (%)</th>
                    <th>Total (%)</th>
                    <th>Grade</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($results as $r): ?>
                <tr>
                    <td><?= htmlspecialchars($r['course_code']) ?></td>
                    <td><?= htmlspecialchars($r['course_title']) ?></td>
                    <td><?= number_format($r['exam_score'], 2) ?>%</td>
                    <td><?= number_format($r['continuous_assessment'], 2) ?>%</td>
                    <td><strong><?= number_format($r['total_score'], 2) ?>%</strong></td>
                    <td><?= htmlspecialchars($r['grade']) ?></td>
                    <td>
                        <?php if ($r['pass_fail'] == 'PASS'): ?>
                        <span class="badge bg-success">PASSED</span>
                        <?php else: ?>
                        <span class="badge bg-danger">FAILED</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn btn-sm btn-info" onclick="window.open('print_result.php?id=<?= $r['id'] ?>')">
                            <i class="fas fa-print"></i> Print Slip
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</body>
</html>