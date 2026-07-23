<?php
// public/exams/view_transcript.php

$pageTitle = "Student Transcript";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams', 'student']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';

$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

if (($user['role'] ?? '') === 'student') {
    $studentId = (int)$user['id'];
}

try {
    $stmt = $db->prepare("
        SELECT
            u.id,
            u.first_name,
            u.last_name,
            u.email,
            COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), 'N/A') AS admission_no,
            COALESCE(p.title, u.department, 'N/A') AS programme_title,
            COALESCE(st.current_year, u.current_year, 1) AS current_year
        FROM users u
        LEFT JOIN students st ON st.user_id = u.id
        LEFT JOIN programmes p ON st.programme_id = p.id
        WHERE u.id = ?
        LIMIT 1
    ");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        throw new Exception("Student not found.");
    }

    $stmt = $db->prepare("
        SELECT
            er.*,
            COALESCE(er.final_score, er.total_score, 0) AS display_score
        FROM exam_results er
        WHERE er.student_id = ?
        ORDER BY er.course_code ASC
    ");
    $stmt->execute([$studentId]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $units = count($results);
    $sum = 0;
    $failed = 0;

    foreach ($results as $r) {
        $sum += (float)$r['display_score'];
        if (($r['pass_fail'] ?? '') === 'FAIL') {
            $failed++;
        }
    }

    $average = $units > 0 ? $sum / $units : null;
} catch (Exception $e) {
    $student = null;
    $results = [];
    $units = 0;
    $failed = 0;
    $average = null;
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

        <?php if ($student): ?>
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-file-contract me-2"></i>Academic Transcript</span>
                    <button onclick="window.print()" class="btn btn-sm btn-primary no-print">
                        <i class="fas fa-print me-1"></i>Print
                    </button>
                </div>

                <div class="card-body">
                    <div class="text-center mb-4">
                        <h3>THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES</h3>
                        <p class="text-muted mb-0">Official Academic Transcript</p>
                    </div>

                    <div class="row mb-4">
                        <div class="col-md-6">
                            <p><strong>NAME OF STUDENT:</strong> <?php echo h($student['first_name'] . ' ' . $student['last_name']); ?></p>
                            <p><strong>Admission No:</strong> <?php echo h($student['admission_no']); ?></p>
                            <p><strong>Email:</strong> <?php echo h($student['email']); ?></p>
                        </div>

                        <div class="col-md-6">
                            <p><strong>Programme:</strong> <?php echo h($student['programme_title']); ?></p>
                            <p><strong>Year:</strong> <?php echo h($student['current_year']); ?></p>
                            <p><strong>Generated:</strong> <?php echo date('M d, Y'); ?></p>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded">
                                <small>Units Graded</small>
                                <h4><?php echo $units; ?></h4>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded">
                                <small>Average Score</small>
                                <h4><?php echo $average !== null ? number_format($average, 1) . '%' : 'N/A'; ?></h4>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded">
                                <small>Standing</small>
                                <h4><?php echo $failed > 0 ? 'Remedial Pending' : ($units > 0 ? 'Good Standing' : 'Pending'); ?></h4>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-custom align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Unit</th>
                                    <th>Curriculum</th>
                                    <th>Details</th>
                                    <th>Final</th>
                                    <th>Grade / Level</th>
                                    <th>Status</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($results as $i => $r): ?>
                                    <?php $curr = normalizeCurriculum($r['curriculum_type'] ?? 'KICD'); ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td>
                                            <strong><?php echo h($r['course_code'] ?? ''); ?></strong><br>
                                            <small><?php echo h($r['course_title'] ?? ''); ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $curr === 'CBET' ? 'info' : 'primary'; ?>">
                                                <?php echo h($curr); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($curr === 'CBET'): ?>
                                                <small>
                                                    Theory: <?php echo $r['theory_score'] !== null ? number_format((float)$r['theory_score'], 1) . '%' : 'Pending'; ?><br>
                                                    <?php if (($r['unit_type'] ?? '') === 'core'): ?>
                                                        Practical: <?php echo $r['practical_percentage'] !== null ? number_format((float)$r['practical_percentage'], 1) . '%' : 'Pending'; ?>
                                                    <?php else: ?>
                                                        Practical: N/A
                                                    <?php endif; ?>
                                                </small>
                                            <?php else: ?>
                                                <small>KICD Summative Result</small>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong><?php echo number_format((float)$r['display_score'], 1); ?>%</strong></td>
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
                                            <span class="badge bg-<?php echo ($r['pass_fail'] ?? '') === 'PASS' ? 'success' : 'danger'; ?>">
                                                <?php echo h($r['pass_fail'] ?? 'PENDING'); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                                <?php if (empty($results)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">
                                            No results available.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="row mt-5">
                        <div class="col-md-6">
                            Prepared By: ___________________________<br>
                            <small>Exams Office</small>
                        </div>
                        <div class="col-md-6 text-end">
                            Approved By: ___________________________<br>
                            <small>Registrar / Academic Office</small>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>