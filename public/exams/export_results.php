<?php
// public/exams/export_results.php

$pageTitle = "Export Results";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';

$curriculum = $_GET['curriculum'] ?? '';
$status = $_GET['status'] ?? '';
$approval = $_GET['approval_status'] ?? '';
$search = trim((string)($_GET['search'] ?? ''));

$where = [];
$params = [];

if (in_array($curriculum, ['KICD','CBET'], true)) {
    $where[] = "er.curriculum_type = ?";
    $params[] = $curriculum;
}

if (in_array($status, ['PASS','FAIL'], true)) {
    $where[] = "er.pass_fail = ?";
    $params[] = $status;
}

if (in_array($approval, ['draft','submitted','approved','rejected'], true)) {
    $where[] = "er.approval_status = ?";
    $params[] = $approval;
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

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$stmt = $db->prepare("
    SELECT
        u.first_name,
        u.last_name,
        COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), 'N/A') AS admission_no,
        er.course_code,
        er.course_title,
        er.curriculum_type,
        er.unit_type,
        er.assignment_score,
        er.cat_1_score,
        er.presentation_score,
        er.exam_score,
        er.cta_1_score,
        er.cta_2_score,
        er.cta_3_score,
        er.theory_score,
        er.practical_percentage,
        COALESCE(er.final_score, er.total_score, 0) AS final_score,
        er.grade,
        er.pass_fail,
        er.approval_status,
        er.graded_at
    FROM exam_results er
    JOIN users u ON er.student_id = u.id
    LEFT JOIN students st ON st.user_id = u.id
    $whereSql
    ORDER BY er.course_code ASC, u.first_name ASC
");
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'exam_results_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');

    fputcsv($out, [
        'Student Name',
        'Admission No',
        'Unit Code',
        'Unit Title',
        'Curriculum',
        'Unit Type',
        'KICD Assignment',
        'KICD CAT',
        'KICD Presentation',
        'KICD Exam',
        'CBET CTA I',
        'CBET CTA II',
        'CBET CTA III',
        'Theory Score',
        'Practical %',
        'Final Score',
        'Grade / Level',
        'Status',
        'Approval Status',
        'Graded At'
    ]);

    foreach ($rows as $r) {
        fputcsv($out, [
            trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')),
            $r['admission_no'],
            $r['course_code'],
            $r['course_title'],
            $r['curriculum_type'],
            $r['unit_type'],
            $r['assignment_score'],
            $r['cat_1_score'],
            $r['presentation_score'],
            $r['exam_score'],
            $r['cta_1_score'],
            $r['cta_2_score'],
            $r['cta_3_score'],
            $r['theory_score'],
            $r['practical_percentage'],
            $r['final_score'],
            $r['grade'],
            $r['pass_fail'],
            $r['approval_status'],
            $r['graded_at']
        ]);
    }

    fclose($out);
    exit();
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
        <div class="content-card mb-4">
            <div class="card-header">
                <i class="fas fa-filter me-2"></i>Export Filters
            </div>

            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-2">
                        <select name="curriculum" class="form-select">
                            <option value="">All Curriculum</option>
                            <option value="KICD" <?php echo $curriculum === 'KICD' ? 'selected' : ''; ?>>KICD</option>
                            <option value="CBET" <?php echo $curriculum === 'CBET' ? 'selected' : ''; ?>>CBET</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="PASS" <?php echo $status === 'PASS' ? 'selected' : ''; ?>>PASS</option>
                            <option value="FAIL" <?php echo $status === 'FAIL' ? 'selected' : ''; ?>>FAIL</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select name="approval_status" class="form-select">
                            <option value="">All Approval</option>
                            <option value="draft" <?php echo $approval === 'draft' ? 'selected' : ''; ?>>Draft</option>
                            <option value="submitted" <?php echo $approval === 'submitted' ? 'selected' : ''; ?>>Submitted</option>
                            <option value="approved" <?php echo $approval === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $approval === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <input type="text" name="search" class="form-control" value="<?php echo h($search); ?>" placeholder="Search student/unit...">
                    </div>

                    <div class="col-md-2">
                        <button class="btn btn-primary w-100">
                            <i class="fas fa-search me-1"></i>Filter
                        </button>
                    </div>

                    <div class="col-12 d-flex gap-2">
                        <button type="button" onclick="window.print()" class="btn btn-outline-secondary">
                            <i class="fas fa-print me-1"></i>Print
                        </button>

                        <a href="?<?php echo h(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="btn btn-success">
                            <i class="fas fa-file-csv me-1"></i>Download CSV
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-file-export me-2"></i>Export Preview</span>
                <span class="badge bg-primary"><?php echo count($rows); ?> record(s)</span>
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom align-middle">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Admission No</th>
                                <th>Unit</th>
                                <th>Curriculum</th>
                                <th>Final</th>
                                <th>Grade / Level</th>
                                <th>Status</th>
                                <th>Approval</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><?php echo h(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''))); ?></td>
                                    <td><?php echo h($r['admission_no']); ?></td>
                                    <td>
                                        <strong><?php echo h($r['course_code']); ?></strong><br>
                                        <small><?php echo h($r['course_title']); ?></small>
                                    </td>
                                    <td><?php echo h($r['curriculum_type']); ?></td>
                                    <td><?php echo number_format((float)$r['final_score'], 1); ?>%</td>
                                    <td><?php echo h($r['grade']); ?></td>
                                    <td><?php echo h($r['pass_fail']); ?></td>
                                    <td><?php echo h($r['approval_status']); ?></td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">
                                        No records found.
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