<?php
// public/exams/reports.php

$pageTitle = "Performance Reports";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';

try {
    $currStats = $db->query("
        SELECT
            curriculum_type,
            COUNT(*) AS total,
            SUM(CASE WHEN pass_fail = 'PASS' THEN 1 ELSE 0 END) AS passed,
            AVG(COALESCE(final_score, total_score, 0)) AS avg_score
        FROM exam_results
        GROUP BY curriculum_type
    ")->fetchAll(PDO::FETCH_ASSOC);

    $unitStats = $db->query("
        SELECT
            unit_type,
            COUNT(*) AS total,
            SUM(CASE WHEN pass_fail = 'PASS' THEN 1 ELSE 0 END) AS passed,
            AVG(COALESCE(final_score, total_score, 0)) AS avg_score
        FROM exam_results
        GROUP BY unit_type
    ")->fetchAll(PDO::FETCH_ASSOC);

    $courseStats = $db->query("
        SELECT
            course_code,
            course_title,
            curriculum_type,
            unit_type,
            COUNT(*) AS total,
            SUM(CASE WHEN pass_fail = 'PASS' THEN 1 ELSE 0 END) AS passed,
            AVG(COALESCE(final_score, total_score, 0)) AS avg_score
        FROM exam_results
        GROUP BY course_code, course_title, curriculum_type, unit_type
        ORDER BY course_code ASC
        LIMIT 30
    ")->fetchAll(PDO::FETCH_ASSOC);

    $practicalStats = $db->query("
        SELECT
            COUNT(*) AS total_core_cbet,
            SUM(CASE WHEN practical_status = 'competent' THEN 1 ELSE 0 END) AS competent,
            SUM(CASE WHEN practical_status = 'not_yet_competent' OR practical_percentage IS NULL THEN 1 ELSE 0 END) AS pending
        FROM exam_results
        WHERE curriculum_type = 'CBET'
          AND unit_type = 'core'
    ")->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $currStats = [];
    $unitStats = [];
    $courseStats = [];
    $practicalStats = ['total_core_cbet' => 0, 'competent' => 0, 'pending' => 0];
    $error = $e->getMessage();
}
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
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?php echo h($error); ?></div>
        <?php endif; ?>

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-chart-pie me-2"></i>Curriculum Performance
                    </div>
                    <div class="card-body">
                        <?php foreach ($currStats as $c): ?>
                            <?php
                                $total = (int)$c['total'];
                                $passed = (int)$c['passed'];
                                $rate = $total > 0 ? round(($passed / $total) * 100, 1) : 0;
                            ?>
                            <div class="mb-4">
                                <div class="d-flex justify-content-between">
                                    <strong><?php echo h($c['curriculum_type']); ?></strong>
                                    <strong><?php echo $rate; ?>%</strong>
                                </div>
                                <div class="progress" style="height:12px;">
                                    <div class="progress-bar bg-success" style="width:<?php echo $rate; ?>%;"></div>
                                </div>
                                <small class="text-muted">Average: <?php echo number_format((float)$c['avg_score'], 1); ?>%</small>
                            </div>
                        <?php endforeach; ?>

                        <?php if (empty($currStats)): ?>
                            <p class="text-muted text-center">No data available.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-vials me-2"></i>CBET Core Practical Performance
                    </div>
                    <div class="card-body">
                        <?php
                            $totalPrac = (int)($practicalStats['total_core_cbet'] ?? 0);
                            $competent = (int)($practicalStats['competent'] ?? 0);
                            $pending = (int)($practicalStats['pending'] ?? 0);
                            $rate = $totalPrac > 0 ? round(($competent / $totalPrac) * 100, 1) : 0;
                        ?>
                        <h3><?php echo $rate; ?>%</h3>
                        <p class="text-muted">Practical Competency Rate</p>

                        <div class="progress mb-3" style="height:14px;">
                            <div class="progress-bar bg-info" style="width:<?php echo $rate; ?>%;"></div>
                        </div>

                        <div class="d-flex justify-content-between">
                            <span>Competent: <strong><?php echo $competent; ?></strong></span>
                            <span>Pending/NYC: <strong><?php echo $pending; ?></strong></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="content-card">
            <div class="card-header">
                <i class="fas fa-book-open me-2"></i>Unit Performance Summary
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Unit</th>
                                <th>Curriculum</th>
                                <th>Type</th>
                                <th>Total</th>
                                <th>Pass/Competent</th>
                                <th>Rate</th>
                                <th>Average</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($courseStats as $c): ?>
                                <?php
                                    $total = (int)$c['total'];
                                    $passed = (int)$c['passed'];
                                    $rate = $total > 0 ? round(($passed / $total) * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo h($c['course_code']); ?></strong><br>
                                        <small><?php echo h($c['course_title']); ?></small>
                                    </td>
                                    <td><?php echo h($c['curriculum_type']); ?></td>
                                    <td><?php echo h($c['unit_type']); ?></td>
                                    <td><?php echo $total; ?></td>
                                    <td><?php echo $passed; ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $rate >= 70 ? 'success' : ($rate >= 50 ? 'warning text-dark' : 'danger'); ?>">
                                            <?php echo $rate; ?>%
                                        </span>
                                    </td>
                                    <td><?php echo number_format((float)$c['avg_score'], 1); ?>%</td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($courseStats)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        No report data available.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>