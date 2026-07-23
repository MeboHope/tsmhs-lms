<?php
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

requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

$case_id = (int)$_GET['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $diagnosis = $_POST['student_diagnosis'];
    $stmt = $db->prepare("INSERT INTO case_submissions (case_id, student_id, student_diagnosis) VALUES (?, ?, ?)");
    $stmt->execute([$case_id, $user['id'], $diagnosis]);
    header("Location: case_study.php?id=$case_id");
    exit();
}

$stmt = $db->prepare("SELECT cs.*, s.student_diagnosis, s.score, s.feedback FROM case_studies cs LEFT JOIN case_submissions s ON cs.id = s.case_id AND s.student_id = ? WHERE cs.id = ?");
$stmt->execute([$user['id'], $case_id]);
$case = $stmt->fetch(PDO::FETCH_ASSOC);

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>
<div class="main-content" style="margin-left:0; padding:30px;">
    <div class="container">
        <div class="content-card mb-4">
            <div class="card-header bg-primary text-white"><h5>Patient Presentation</h5></div>
            <div class="card-body">
                <h6>Patient History & Findings:</h6>
                <p class="p-3 bg-light rounded"><?php echo nl2br(htmlspecialchars($case['patient_history'])); ?></p>
            </div>
        </div>

        <?php if($case['student_diagnosis']): ?>
            <div class="content-card border-success">
                <div class="card-header bg-success text-white"><h5>Your Submission & Expert Feedback</h5></div>
                <div class="card-body">
                    <h6>Your Diagnosis:</h6>
                    <p><?php echo nl2br(htmlspecialchars($case['student_diagnosis'])); ?></p>
                    <hr>
                    <h6 class="text-primary">Correct Diagnosis:</h6>
                    <p><?php echo nl2br(htmlspecialchars($case['diagnosis'])); ?></p>
                    <h6 class="text-primary">Recommended Treatment:</h6>
                    <p><?php echo nl2br(htmlspecialchars($case['treatment'])); ?></p>
                </div>
            </div>
        <?php else: ?>
            <div class="content-card">
                <div class="card-header"><h5>Submit Your Diagnosis</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <textarea name="student_diagnosis" class="form-control mb-3" rows="5" placeholder="Based on the findings above, what is your diagnosis and clinical reasoning?" required></textarea>
                        <button type="submit" class="btn btn-primary">Submit for Review</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>