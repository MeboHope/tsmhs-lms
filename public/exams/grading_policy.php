<?php
// public/exams/grading_policy.php

$pageTitle = "Grading Policy";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams', 'instructor']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php exam_render_head($pageTitle); ?>
</head>
<body>

<?php include_once $sidebarPath; ?>

<div class="main-content">
    <?php include_once $topbarPath; ?>

    <div class="dashboard-body">
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-book me-2"></i>KICD Grading Policy
                    </div>
                    <div class="card-body">
                        <p>
                            KICD assessment is out of 100 marks.
                        </p>

                        <table class="table table-custom">
                            <thead>
                                <tr>
                                    <th>Score Range</th>
                                    <th>Grade</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr><td>75 - 100</td><td><span class="badge bg-dark">A</span></td><td>Distinction</td></tr>
                                <tr><td>65 - 74</td><td><span class="badge bg-dark">B</span></td><td>Credit</td></tr>
                                <tr><td>50 - 64</td><td><span class="badge bg-dark">C</span></td><td>Satisfactory</td></tr>
                                <tr><td>40 - 49</td><td><span class="badge bg-dark">D</span></td><td>Pass</td></tr>
                                <tr><td>Below 40</td><td><span class="badge bg-danger">E</span></td><td>FAIL / Supplementary</td></tr>
                            </tbody>
                        </table>

                        <div class="alert alert-info">
                            KICD total = Assignment /10 + CAT /20 + Presentation /10 + Final Exam /60.
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-certificate me-2"></i>CBET Grading Policy
                    </div>
                    <div class="card-body">
                        <p>
                            CBET theory has three Continuous Theory Assessments.
                        </p>

                        <div class="alert alert-info">
                            CTA I /50 + CTA II /50 + CTA III /100 = 200.
                            <br>
                            Theory score = total divided by 2.
                        </div>

                        <table class="table table-custom">
                            <thead>
                                <tr>
                                    <th>Score Range</th>
                                    <th>Competency Level</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr><td>80 - 100</td><td><span class="badge bg-success">Mastery</span></td></tr>
                                <tr><td>65 - 79</td><td><span class="badge bg-primary">Proficient</span></td></tr>
                                <tr><td>50 - 64</td><td><span class="badge bg-info">Competent</span></td></tr>
                                <tr><td>Below 50</td><td><span class="badge bg-danger">Not yet competent</span></td></tr>
                            </tbody>
                        </table>

                        <div class="alert alert-warning">
                            For CBET core units, practical assessment is required.
                            A learner cannot be marked competent if practical assessment is not competent.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="content-card mt-4">
            <div class="card-header">
                <i class="fas fa-vials me-2"></i>CBET Core Practical Rule
            </div>
            <div class="card-body">
                <p>
                    For CBET core units, the system checks both:
                </p>

                <ul>
                    <li>Theory score must be at least 50%.</li>
                    <li>Practical score must be at least 50%.</li>
                </ul>

                <p>
                    If either theory or practical is below 50%, the final status becomes:
                    <strong>Not yet competent</strong>.
                </p>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>