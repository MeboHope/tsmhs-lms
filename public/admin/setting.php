<?php
require_once '../includes/session.php';
require_once '../config/database.php';
requireRole('admin');

include '../includes/header.php';
?>
<div class="sidebar"><!-- Admin Sidebar --></div>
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