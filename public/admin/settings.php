<?php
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

require_once 'database.php';
requireRole('admin');

include 'sidebar.php';
?>
<?php include 'topbar.php'; ?>
<div class="main-content">
    <div class="top-navbar"><h5>System Settings</h5></div>
    
    <div class="row">
        <div class="col-md-6">
            <div class="content-card">
                <div class="card-header"><h5>General Configuration</h5></div>
                <div class="card-body">
                    <form>
                        <div class="mb-3">
                            <label class="form-label">College Name</label>
                            <input type="text" class="form-control" value="TSMHS Medical College">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">System Email</label>
                            <input type="email" class="form-control" value="admin@tsmhs.ac.ke">
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" checked>
                            <label class="form-check-label">Allow Student Self-Registration</label>
                        </div>
                        <button type="button" class="btn btn-primary">Save Settings</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="content-card">
                <div class="card-header"><h5>Maintenance</h5></div>
                <div class="card-body">
                    <p class="text-muted">Perform routine database maintenance and backup.</p>
                    <button class="btn btn-outline-danger mb-2 w-100"><i class="fas fa-database"></i> Backup Database</button>
                    <button class="btn btn-outline-secondary w-100"><i class="fas fa-broom"></i> Clear System Logs</button>
                </div>
            </div>
        </div>
    </div>
</div>