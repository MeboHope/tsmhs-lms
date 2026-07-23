<?php
require_once '../database.php';

session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: dashboard.php");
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


$lab_id = (int)$_GET['id'];

$stmt = $db->prepare("SELECT * FROM virtual_labs WHERE id = ?");
$stmt->execute([$lab_id]);
$lab = $stmt->fetch(PDO::FETCH_ASSOC);
$data = json_decode($lab['simulation_data'], true);

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>
<div class="main-content" style="margin-left:0; padding:30px;">
    <div class="container">
        <div class="row">
            <div class="col-md-8">
                <div class="content-card">
                    <div class="card-header bg-dark text-white d-flex justify-content-between">
                        <h5>Simulation Workspace</h5>
                        <span class="badge bg-danger">LIVE LAB</span>
                    </div>
                    <div class="card-body bg-light text-center py-5" style="min-height:400px;">
                        <i class="fas fa-flask fa-5x text-primary mb-4"></i>
                        <h4><?php echo htmlspecialchars($lab['title']); ?></h4>
                        <p class="text-muted">Interactive Laboratory Procedural Simulator</p>
                        <!-- In a production app, you would embed a JS simulation here -->
                        <div class="p-4 border border-dashed rounded mt-4">
                            <h6>Lab Instructions:</h6>
                            <p><?php echo nl2br(htmlspecialchars($data['procedure'])); ?></p>
                        </div>
                        <button class="btn btn-success btn-lg mt-4" onclick="alert('Simulation Completed Successfully!')">Complete Procedure</button>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="content-card mb-3">
                    <div class="card-header"><h5>Objectives</h5></div>
                    <div class="card-body small"><?php echo nl2br(htmlspecialchars($data['objectives'])); ?></div>
                </div>
                <div class="content-card">
                    <div class="card-header bg-warning"><h5>Safety Warning</h5></div>
                    <div class="card-body small"><?php echo nl2br(htmlspecialchars($data['safety_guidelines'])); ?></div>
                </div>
            </div>
        </div>
    </div>
</div>