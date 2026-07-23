<?php
// public/exams/analytics.php

$pageTitle = "Exams Analytics";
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
    $curriculumStats = $db->query("
        SELECT
            curriculum_type,
            COUNT(*) AS total,
            SUM(CASE WHEN pass_fail = 'PASS' THEN 1 ELSE 0 END) AS passed,
            SUM(CASE WHEN pass_fail = 'FAIL' THEN 1 ELSE 0 END) AS failed,
            AVG(COALESCE(final_score, total_score, 0)) AS avg_score
        FROM exam_results
        GROUP BY curriculum_type
    ")->fetchAll(PDO::FETCH_ASSOC);

    $kicdGrades = $db->query("
        SELECT grade, COUNT(*) AS total
        FROM exam_results
        WHERE curriculum_type = 'KICD'
        GROUP BY grade
        ORDER BY FIELD(grade, 'A','B','C','D','E')
    ")->fetchAll(PDO::FETCH_ASSOC);

    $cbetLevels = $db->query("
        SELECT grade, COUNT(*) AS total
        FROM exam_results
        WHERE curriculum_type = 'CBET'
        GROUP BY grade
        ORDER BY FIELD(grade, 'Mastery','Proficient','Competent','Not yet competent')
    ")->fetchAll(PDO::FETCH_ASSOC);

    $monthlyTrend = $db->query("
        SELECT
            DATE_FORMAT(graded_at, '%Y-%m') AS month,
            DATE_FORMAT(graded_at, '%b %Y') AS month_label,
            COUNT(*) AS total,
            SUM(CASE WHEN pass_fail = 'PASS' THEN 1 ELSE 0 END) AS passed
        FROM exam_results
        WHERE graded_at IS NOT NULL
        GROUP BY month, month_label
        ORDER BY month ASC
        LIMIT 12
    ")->fetchAll(PDO::FETCH_ASSOC);

    $riskUnits = $db->query("
        SELECT
            course_code,
            course_title,
            curriculum_type,
            unit_type,
            COUNT(*) AS total,
            SUM(CASE WHEN pass_fail = 'FAIL' THEN 1 ELSE 0 END) AS failed,
            AVG(COALESCE(final_score, total_score, 0)) AS avg_score
        FROM exam_results
        GROUP BY course_code, course_title, curriculum_type, unit_type
        HAVING failed > 0
        ORDER BY failed DESC, avg_score ASC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    $approvalStats = $db->query("
        SELECT approval_status, COUNT(*) AS total
        FROM exam_results
        GROUP BY approval_status
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $curriculumStats = [];
    $kicdGrades = [];
    $cbetLevels = [];
    $monthlyTrend = [];
    $riskUnits = [];
    $approvalStats = [];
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
                        <i class="fas fa-chart-pie me-2"></i>Curriculum Distribution
                    </div>
                    <div class="card-body">
                        <canvas id="curriculumChart" height="250"></canvas>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-check-double me-2"></i>Approval Progress
                    </div>
                    <div class="card-body">
                        <canvas id="approvalChart" height="250"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-award me-2"></i>KICD Grade Distribution
                    </div>
                    <div class="card-body">
                        <canvas id="kicdChart" height="250"></canvas>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-certificate me-2"></i>CBET Competency Levels
                    </div>
                    <div class="card-body">
                        <canvas id="cbetChart" height="250"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-7">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-chart-line me-2"></i>Monthly Result Trend
                    </div>
                    <div class="card-body">
                        <canvas id="trendChart" height="250"></canvas>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-exclamation-triangle me-2"></i>At-Risk Units
                    </div>
                    <div class="card-body">
                        <?php foreach ($riskUnits as $r): ?>
                            <?php
                                $total = (int)$r['total'];
                                $failed = (int)$r['failed'];
                                $failRate = $total > 0 ? round(($failed / $total) * 100, 1) : 0;
                            ?>
                            <div class="mb-3 p-3 rounded" style="background:#fdecea;border-left:4px solid #e74c3c;">
                                <strong><?php echo h($r['course_code']); ?></strong>
                                <br>
                                <small><?php echo h($r['course_title']); ?></small>
                                <div class="d-flex justify-content-between mt-2">
                                    <span>Fail/NYC Rate</span>
                                    <strong><?php echo $failRate; ?>%</strong>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if (empty($riskUnits)): ?>
                            <p class="text-muted text-center py-4">No at-risk units found.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const curriculumStats = <?php echo json_encode($curriculumStats); ?>;
const kicdGrades = <?php echo json_encode($kicdGrades); ?>;
const cbetLevels = <?php echo json_encode($cbetLevels); ?>;
const monthlyTrend = <?php echo json_encode($monthlyTrend); ?>;
const approvalStats = <?php echo json_encode($approvalStats); ?>;

function makeChart(id, type, labels, data, colors) {
    const el = document.getElementById(id);
    if (!el) return;

    new Chart(el, {
        type,
        data: {
            labels,
            datasets: [{
                data,
                backgroundColor: colors,
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } }
        }
    });
}

makeChart(
    'curriculumChart',
    'doughnut',
    curriculumStats.map(x => x.curriculum_type),
    curriculumStats.map(x => parseInt(x.total || 0)),
    ['#9b59b6', '#1abc9c']
);

makeChart(
    'approvalChart',
    'doughnut',
    approvalStats.map(x => x.approval_status || 'draft'),
    approvalStats.map(x => parseInt(x.total || 0)),
    ['#95a5a6', '#f39c12', '#27ae60', '#e74c3c']
);

makeChart(
    'kicdChart',
    'bar',
    kicdGrades.map(x => x.grade || '-'),
    kicdGrades.map(x => parseInt(x.total || 0)),
    ['#2c3e50', '#3498db', '#1abc9c', '#f39c12', '#e74c3c']
);

makeChart(
    'cbetChart',
    'bar',
    cbetLevels.map(x => x.grade || '-'),
    cbetLevels.map(x => parseInt(x.total || 0)),
    ['#27ae60', '#3498db', '#1abc9c', '#e74c3c']
);

const trendEl = document.getElementById('trendChart');
if (trendEl) {
    new Chart(trendEl, {
        type: 'line',
        data: {
            labels: monthlyTrend.map(x => x.month_label),
            datasets: [
                {
                    label: 'Total Results',
                    data: monthlyTrend.map(x => parseInt(x.total || 0)),
                    borderColor: '#3498db',
                    backgroundColor: 'rgba(52,152,219,.15)',
                    tension: .35,
                    fill: true
                },
                {
                    label: 'Passed / Competent',
                    data: monthlyTrend.map(x => parseInt(x.passed || 0)),
                    borderColor: '#27ae60',
                    backgroundColor: 'rgba(39,174,96,.15)',
                    tension: .35,
                    fill: true
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } }
        }
    });
}
</script>
</body>
</html>