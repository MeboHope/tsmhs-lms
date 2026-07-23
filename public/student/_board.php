<?php
include 'header.php';
// 1. Security Check: Ensure user is logged in AND is a student
if (session_status() === PHP_SESSION_NONE) {
    
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: signin.php");
    exit();
}

// 2. Database Connection (Assumes you have $pdo from your main dashboard.php)
// If not, include your connection file here.
$conn = new mysqli("localhost", "root", "", "tsmhs_lms");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$username = $_SESSION['username'];
?>

<<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Distance Learning Student Portal</title>
    <link rel="stylesheet" type="text/css" href="css/dashboard.css">
    <link rel="stylesheet" type="text/css" href="css/student_dashboard.css">
</head>
<body>

<div class="col-md-12">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Student Learning Portal</h2>
        <span class="badge bg-info text-dark shadow-sm p-2">Status: Pre-Clinical Year 2</span>
    </div>

    <div class="row">
        <!-- 3. Medical Course Progress Cards -->
        <div class="col-md-4 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <h5 class="text-muted">Human Anatomy</h5>
                    <div class="progress mb-3" style="height: 10px;">
                        <div class="progress-bar bg-success" style="width: 75%"></div>
                    </div>
                    <p class="card-text small">75% of Cardiovascular Module Complete</p>
                    <a href="resume_lecture.html" class="btn btn-sm btn-outline-primary w-100">Resume Lecture</a>
                </div>
            </div>
        </div>

        <div class="col-md-4 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <h5 class="text-muted">Clinical Pathology</h5>
                    <div class="progress mb-3" style="height: 10px;">
                        <div class="progress-bar bg-warning" style="width: 40%"></div>
                    </div>
                    <p class="card-text small">Upcoming: Cellular Injury Exam (Friday)</p>
                    <a href="#" class="btn btn-sm btn-outline-primary w-100">Study Materials</a>
                </div>
            </div>
        </div>

        <div class="col-md-4 mb-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <h5 class="text-muted">Pharmacology</h5>
                    <div class="progress mb-3" style="height: 10px;">
                        <div class="progress-bar bg-danger" style="width: 15%"></div>
                    </div>
                    <p class="card-text small">New Assignment: Pharmacokinetics</p>
                    <a href="#" class="btn btn-sm btn-outline-primary w-100">View Assignment</a>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Quick Access Clinical Tools -->
    <div class="card border-0 shadow-sm mt-2">
        <div class="card-header bg-white font-weight-bold">
            <i class="bi bi-hospital"></i> Clinical Resources
        </div>
        <div class="card-body">
            <div class="list-group list-group-flush">
                <a href="#" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    Virtual Anatomy Atlas (3D)
                    <span class="badge bg-secondary rounded-pill">Tools</span>
                </a>
                <a href="#" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    Medical Ethics Forum
                    <span class="badge bg-secondary rounded-pill">Discuss</span>
                </a>
                <a href="#" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    Library: Clinical Case Studies
                    <span class="badge bg-secondary rounded-pill">PDFs</span>
                </a>
            </div>
        </div>
    </div>
</div>


</body>
</html>
<?php include 'footer.php'; ?>