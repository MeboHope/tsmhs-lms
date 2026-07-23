<?php
// public/exams/supplementary.php

$pageTitle = "Supplementary / Remedial List";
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
    $stmt = $db->query("
        SELECT
            er.*,
            COALESCE(er.final_score, er.total_score, 0) AS display_score,
            u.first_name,
            u.last_name,
            COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), 'N/A') AS admission_no
        FROM exam_results er
        JOIN users u ON er.student_id = u.id
        LEFT JOIN students st ON st.user_id = u.id
        WHERE er.pass_fail = 'FAIL'
           OR er.competency_status = 'not_yet_competent'
           OR (
                er.curriculum_type = 'CBET'
                AND er.unit_type = 'core'
                AND (
                    er.practical_percentage IS NULL
                    OR er.practical_status = 'not_yet_competent'
                )
           )
        ORDER BY er.graded_at DESC, er.id DESC
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $rows = [];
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

        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-tools me-2"></i>Supplementary / Remedial Candidates</span>
                <span class="badge bg-danger"><?php echo count($rows); ?> candidate(s)</span>
            </div>

            <div class="card-body">
                <div class="alert alert-warning">
                    <strong>KICD:</strong> Below 40% is Grade E and requires supplementary.
                    <br>
                    <strong>CBET:</strong> Below 50% or failed practical competency is “Not yet competent”.
                </div>

                <div class="table-responsive">
                    <table class="table table-custom align-middle">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Unit</th>
                                <th>Curriculum</th>
                                <th>Score</th>
                                <th>Grade / Level</th>
                                <th>Reason</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <?php
                                    $curr = normalizeCurriculum($r['curriculum_type'] ?? 'KICD');
                                    $reason = $curr === 'KICD'
                                        ? 'Below KICD pass mark'
                                        : 'Not yet competent';

                                    if ($curr === 'CBET' && ($r['unit_type'] ?? '') === 'core' && $r['practical_percentage'] === null) {
                                        $reason = 'Practical pending';
                                    } elseif ($curr === 'CBET' && ($r['practical_status'] ?? '') === 'not_yet_competent') {
                                        $reason = 'Practical not yet competent';
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo h(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')); ?></strong><br>
                                        <small class="text-muted"><?php echo h($r['admission_no']); ?></small>
                                    </td>

                                    <td>
                                        <strong><?php echo h($r['course_code'] ?? 'COURSE-' . ($r['course_id'] ?? '')); ?></strong><br>
                                        <small><?php echo h($r['course_title'] ?? 'Untitled Unit'); ?></small>
                                    </td>

                                    <td>
                                        <span class="badge bg-<?php echo $curr === 'CBET' ? 'info' : 'primary'; ?>"><?php echo h($curr); ?></span>
                                        <span class="badge bg-dark"><?php echo h($r['unit_type'] ?? 'basic'); ?></span>
                                    </td>

                                    <td><strong><?php echo number_format((float)$r['display_score'], 1); ?>%</strong></td>

                                    <td>
                                        <?php if ($curr === 'CBET'): ?>
                                            <span class="badge bg-danger"><?php echo h($r['grade'] ?? 'Not yet competent'); ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-dark"><?php echo h($r['grade'] ?? 'E'); ?></span>
                                        <?php endif; ?>
                                    </td>

                                    <td><?php echo h($reason); ?></td>

                                    <td>
                                        <?php if ($curr === 'CBET' && ($r['unit_type'] ?? '') === 'core'): ?>
                                            <a href="practical_assessment.php?course_id=<?php echo (int)$r['course_id']; ?>" class="btn btn-sm btn-info text-white">
                                                Practical
                                            </a>
                                        <?php else: ?>
                                            <a href="marks_entry.php?course_id=<?php echo (int)$r['course_id']; ?>" class="btn btn-sm btn-primary">
                                                Edit Marks
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        No supplementary/remedial candidates found.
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