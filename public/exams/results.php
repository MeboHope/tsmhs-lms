<?php
// public/exams/results.php

$pageTitle = "Exam Results";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams', 'instructor']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$role = $user['role'] ?? '';
$userId = (int)$user['id'];

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';

$curriculum = $_GET['curriculum'] ?? '';
$status = $_GET['status'] ?? '';
$search = trim((string)($_GET['search'] ?? ''));

$where = [];
$params = [];

if (in_array($curriculum, ['KICD', 'CBET'], true)) {
    $where[] = "er.curriculum_type = ?";
    $params[] = $curriculum;
}

if (in_array($status, ['PASS', 'FAIL'], true)) {
    $where[] = "er.pass_fail = ?";
    $params[] = $status;
}

if ($search !== '') {
    $where[] = "(
        u.first_name LIKE ?
        OR u.last_name LIKE ?
        OR u.admission_no LIKE ?
        OR st.admission_no LIKE ?
        OR er.course_code LIKE ?
        OR er.course_title LIKE ?
    )";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like, $like, $like);
}

if ($role === 'instructor') {
    $where[] = "(
        c.instructor_id = ?
        OR uo.instructor_id = ?
        OR ia.instructor_user_id = ?
        OR er.graded_by = ?
    )";
    array_push($params, $userId, $userId, $userId, $userId);
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

try {
    $stmt = $db->prepare("
        SELECT DISTINCT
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
        LEFT JOIN courses c ON c.id = er.course_id
        LEFT JOIN unit_offerings uo ON c.unit_offering_id = uo.id
        LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id
        $whereSql
        ORDER BY er.graded_at DESC, er.id DESC
    ");
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $results = [];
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

        <div class="content-card mb-4">
            <div class="card-header">
                <i class="fas fa-filter me-2"></i>Filter Results
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <select name="curriculum" class="form-select">
                            <option value="">All Curriculum</option>
                            <option value="KICD" <?php echo $curriculum === 'KICD' ? 'selected' : ''; ?>>KICD</option>
                            <option value="CBET" <?php echo $curriculum === 'CBET' ? 'selected' : ''; ?>>CBET</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="PASS" <?php echo $status === 'PASS' ? 'selected' : ''; ?>>PASS / Competent+</option>
                            <option value="FAIL" <?php echo $status === 'FAIL' ? 'selected' : ''; ?>>FAIL / Not Yet Competent</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <input type="text" name="search" class="form-control" value="<?php echo h($search); ?>" placeholder="Search student or unit...">
                    </div>

                    <div class="col-md-2">
                        <button class="btn btn-primary w-100">
                            <i class="fas fa-search me-1"></i>Filter
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-list me-2"></i>Results</span>
                <span class="badge bg-primary"><?php echo count($results); ?> record(s)</span>
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom align-middle">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Unit</th>
                                <th>Curriculum</th>
                                <th>Assessment Details</th>
                                <th>Final</th>
                                <th>Grade / Level</th>
                                <th>Status</th>
                                <th>Approval</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($results as $r): ?>
                                <?php
                                    $curr = normalizeCurriculum($r['curriculum_type'] ?? 'KICD');
                                    $score = (float)($r['display_score'] ?? 0);
                                    $statusText = $r['pass_fail'] ?? 'PENDING';
                                    $statusClass = $statusText === 'PASS' ? 'success' : ($statusText === 'FAIL' ? 'danger' : 'secondary');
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

                                    <td>
                                        <?php if ($curr === 'KICD'): ?>
                                            <small>
                                                Assign: <?php echo number_format((float)$r['assignment_score'], 1); ?>/10<br>
                                                CAT: <?php echo number_format((float)$r['cat_1_score'], 1); ?>/20<br>
                                                Pres: <?php echo number_format((float)$r['presentation_score'], 1); ?>/10<br>
                                                Exam: <?php echo number_format((float)$r['exam_score'], 1); ?>/60
                                            </small>
                                        <?php else: ?>
                                            <small>
                                                CTA I: <?php echo number_format((float)$r['cta_1_score'], 1); ?>/50<br>
                                                CTA II: <?php echo number_format((float)$r['cta_2_score'], 1); ?>/50<br>
                                                CTA III: <?php echo number_format((float)$r['cta_3_score'], 1); ?>/100<br>
                                                Theory: <?php echo $r['theory_score'] !== null ? number_format((float)$r['theory_score'], 1) . '%' : 'Pending'; ?><br>
                                                <?php if (($r['unit_type'] ?? '') === 'core'): ?>
                                                    Practical: <?php echo $r['practical_percentage'] !== null ? number_format((float)$r['practical_percentage'], 1) . '%' : 'Pending'; ?>
                                                <?php endif; ?>
                                            </small>
                                        <?php endif; ?>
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
                                            <?php echo h($statusText); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="badge bg-secondary">
                                            <?php echo h($r['approval_status'] ?? 'draft'); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($results)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">
                                        No results found.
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