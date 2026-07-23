<?php
// public/exams/dashboard.php

$pageTitle = "Exams Dashboard";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';

$totalResults = 0;
$kicdTotal = 0;
$kicdPassed = 0;
$kicdPassRate = 0;
$cbetTotal = 0;
$cbetPassed = 0;
$cbetPassRate = 0;
$failedCount = 0;
$suppCount = 0;
$pendingPracticals = 0;
$clearedStudents = 0;
$recentResults = [];
$recentCards = [];
$error = '';

try {
    $stmt = $db->query("SELECT COUNT(*) AS total FROM exam_results");
    $totalResults = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $stmt = $db->query("
        SELECT
            SUM(CASE WHEN pass_fail = 'PASS' THEN 1 ELSE 0 END) AS passed,
            SUM(CASE WHEN pass_fail = 'FAIL' THEN 1 ELSE 0 END) AS failed
        FROM exam_results
    ");
    $pf = $stmt->fetch(PDO::FETCH_ASSOC);
    $failedCount = (int)($pf['failed'] ?? 0);

    $stmt = $db->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN pass_fail = 'PASS' THEN 1 ELSE 0 END) AS passed
        FROM exam_results
        WHERE curriculum_type = 'KICD'
    ");
    $kicd = $stmt->fetch(PDO::FETCH_ASSOC);
    $kicdTotal = (int)($kicd['total'] ?? 0);
    $kicdPassed = (int)($kicd['passed'] ?? 0);
    $kicdPassRate = $kicdTotal > 0 ? round(($kicdPassed / $kicdTotal) * 100, 1) : 0;

    $stmt = $db->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN pass_fail = 'PASS' THEN 1 ELSE 0 END) AS passed
        FROM exam_results
        WHERE curriculum_type = 'CBET'
    ");
    $cbet = $stmt->fetch(PDO::FETCH_ASSOC);
    $cbetTotal = (int)($cbet['total'] ?? 0);
    $cbetPassed = (int)($cbet['passed'] ?? 0);
    $cbetPassRate = $cbetTotal > 0 ? round(($cbetPassed / $cbetTotal) * 100, 1) : 0;

    $stmt = $db->query("
        SELECT COUNT(*) AS total
        FROM exam_results
        WHERE pass_fail = 'FAIL'
           OR competency_status = 'not_yet_competent'
    ");
    $suppCount = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $stmt = $db->query("
        SELECT COUNT(*) AS total
        FROM exam_results
        WHERE curriculum_type = 'CBET'
          AND unit_type = 'core'
          AND (
                practical_percentage IS NULL
                OR practical_status = 'not_yet_competent'
              )
    ");
    $pendingPracticals = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    if (tableExists($db, 'student_balances')) {
        $stmt = $db->query("
            SELECT COUNT(DISTINCT u.id) AS total
            FROM users u
            LEFT JOIN student_balances sb ON sb.student_id = u.id
            WHERE u.role = 'student'
              AND COALESCE(sb.balance, 0) <= 0
        ");
        $clearedStudents = (int)($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
    }

    $stmt = $db->query("
        SELECT
            er.*,
            COALESCE(er.final_score, er.total_score, 0) AS display_score,
            u.first_name,
            u.last_name,
            COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), 'N/A') AS admission_no,
            g.first_name AS grader_first,
            g.last_name AS grader_last
        FROM exam_results er
        JOIN users u ON er.student_id = u.id
        LEFT JOIN students st ON st.user_id = u.id
        LEFT JOIN users g ON er.graded_by = g.id
        ORDER BY er.graded_at DESC, er.id DESC
        LIMIT 6
    ");
    $recentResults = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (tableExists($db, 'exam_cards')) {
        $stmt = $db->query("
            SELECT
                ec.*,
                u.email,
                c.title AS course_title,
                COALESCE(NULLIF(c.code, ''), CONCAT('COURSE-', c.id)) AS course_code
            FROM exam_cards ec
            JOIN users u ON ec.student_id = u.id
            LEFT JOIN courses c ON ec.course_id = c.id
            ORDER BY ec.card_generated_at DESC, ec.id DESC
            LIMIT 5
        ");
        $recentCards = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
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
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo h($error); ?></div>
        <?php endif; ?>

        <div class="row g-4 mb-4">
            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stat-card" style="border-left:4px solid #3498db;">
                    <div class="icon blue"><i class="fas fa-file-alt"></i></div>
                    <h3><?php echo $totalResults; ?></h3>
                    <p>Total Results</p>
                </div>
            </div>

            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stat-card" style="border-left:4px solid #9b59b6;">
                    <div class="icon purple"><i class="fas fa-award"></i></div>
                    <h3><?php echo $kicdPassRate; ?>%</h3>
                    <p>KICD Pass Rate</p>
                </div>
            </div>

            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stat-card" style="border-left:4px solid #1abc9c;">
                    <div class="icon teal"><i class="fas fa-certificate"></i></div>
                    <h3><?php echo $cbetPassRate; ?>%</h3>
                    <p>CBET Competency</p>
                </div>
            </div>

            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stat-card" style="border-left:4px solid #e74c3c;">
                    <div class="icon red"><i class="fas fa-tools"></i></div>
                    <h3><?php echo $suppCount; ?></h3>
                    <p>Remedial / Supp</p>
                </div>
            </div>

            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stat-card" style="border-left:4px solid #e67e22;">
                    <div class="icon orange"><i class="fas fa-vials"></i></div>
                    <h3><?php echo $pendingPracticals; ?></h3>
                    <p>Pending Practicals</p>
                </div>
            </div>

            <div class="col-lg-2 col-md-4 col-sm-6">
                <div class="stat-card" style="border-left:4px solid #27ae60;">
                    <div class="icon green"><i class="fas fa-id-card"></i></div>
                    <h3><?php echo $clearedStudents; ?></h3>
                    <p>Fee Cleared</p>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-12">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-bolt me-2"></i>Quick Actions
                    </div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-3">
                            <a href="marks_entry.php" class="btn btn-primary quick-action-btn">
                                <i class="fas fa-edit me-2"></i>Mark Entry
                            </a>

                            <a href="practical_assessment.php" class="btn btn-info text-white quick-action-btn">
                                <i class="fas fa-vials me-2"></i>Practical Assessment
                            </a>

                            <a href="results.php" class="btn btn-secondary quick-action-btn">
                                <i class="fas fa-list me-2"></i>Results
                            </a>

                            <a href="transcripts.php" class="btn btn-success quick-action-btn">
                                <i class="fas fa-file-contract me-2"></i>Transcripts
                            </a>

                            <a href="manage_cards.php" class="btn btn-warning quick-action-btn">
                                <i class="fas fa-id-badge me-2"></i>Exam Cards
                            </a>

                            <a href="grading_policy.php" class="btn btn-dark quick-action-btn">
                                <i class="fas fa-scale-balanced me-2"></i>Grading Policy
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-8">
                <div class="content-card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-tasks me-2"></i>Recent Results</span>
                        <a href="results.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>

                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Unit</th>
                                        <th>Curriculum</th>
                                        <th>Score</th>
                                        <th>Grade / Level</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($recentResults as $r): ?>
                                        <?php
                                            $curr = normalizeCurriculum($r['curriculum_type'] ?? 'KICD');
                                            $score = (float)($r['display_score'] ?? 0);
                                            $status = $r['pass_fail'] ?? 'PENDING';
                                            $statusClass = $status === 'PASS' ? 'success' : ($status === 'FAIL' ? 'danger' : 'secondary');
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo h(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')); ?></strong><br>
                                                <small class="text-muted"><?php echo h($r['admission_no']); ?></small>
                                            </td>

                                            <td>
                                                <strong><?php echo h($r['course_code'] ?? 'COURSE-' . ($r['course_id'] ?? '')); ?></strong><br>
                                                <small class="text-muted"><?php echo h($r['course_title'] ?? 'Untitled Unit'); ?></small>
                                            </td>

                                            <td>
                                                <span class="badge bg-<?php echo $curr === 'CBET' ? 'info' : 'primary'; ?>">
                                                    <?php echo h($curr); ?>
                                                </span>
                                                <span class="badge bg-dark"><?php echo h($r['unit_type'] ?? 'basic'); ?></span>
                                            </td>

                                            <td><strong><?php echo number_format($score, 1); ?>%</strong></td>

                                            <td>
                                                <?php if ($curr === 'CBET'): ?>
                                                    <span class="badge bg-<?php echo badgeForCbetLevel($r['grade'] ?? 'Not yet competent'); ?>">
                                                        <?php echo h($r['grade'] ?? 'Not yet competent'); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-dark"><?php echo h($r['grade'] ?? '-'); ?></span>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <span class="badge bg-<?php echo h($statusClass); ?>">
                                                    <?php echo h($status); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>

                                    <?php if (empty($recentResults)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">
                                                No results recorded yet.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-chart-pie me-2"></i>Performance Summary
                    </div>
                    <div class="card-body">
                        <canvas id="performanceChart" height="250"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-id-card me-2"></i>Recent Exam Cards</span>
                <a href="manage_cards.php" class="btn btn-sm btn-outline-warning">Manage Cards</a>
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Admission No</th>
                                <th>Unit</th>
                                <th>Period</th>
                                <th>Fee Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($recentCards as $c): ?>
                                <?php $balance = (float)($c['balance'] ?? 0); ?>
                                <tr>
                                    <td><?php echo h($c['full_name'] ?? ''); ?></td>
                                    <td><?php echo h($c['admission_no'] ?? 'N/A'); ?></td>
                                    <td>
                                        <strong><?php echo h($c['course_code'] ?? ''); ?></strong><br>
                                        <small><?php echo h($c['course_title'] ?? ''); ?></small>
                                    </td>
                                    <td><?php echo h($c['exam_period'] ?? ''); ?></td>
                                    <td>
                                        <?php if ($balance <= 0): ?>
                                            <span class="badge bg-success">Cleared</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ((int)($c['is_allowed_to_write'] ?? 0) === 1 && $balance <= 0): ?>
                                            <a href="print_exam_card.php?card_id=<?php echo (int)$c['id']; ?>" class="btn btn-sm btn-primary" target="_blank">
                                                <i class="fas fa-print"></i>
                                            </a>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-secondary" disabled>
                                                Locked
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($recentCards)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        No exam cards generated yet.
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
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const ctx = document.getElementById('performanceChart');
if (ctx) {
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['KICD Pass', 'CBET Competent+', 'Fail / Not Yet Competent'],
            datasets: [{
                data: [
                    <?php echo (int)$kicdPassed; ?>,
                    <?php echo (int)$cbetPassed; ?>,
                    <?php echo (int)$failedCount; ?>
                ],
                backgroundColor: ['#9b59b6', '#1abc9c', '#e74c3c'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '65%',
            plugins: {
                legend: { position: 'bottom' }
            }
        }
    });
}
</script>

</body>
</html>