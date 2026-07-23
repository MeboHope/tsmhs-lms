<?php
// public/exams/transcripts.php

$pageTitle = "Transcripts";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';

$programmeId = isset($_GET['programme_id']) ? (int)$_GET['programme_id'] : 0;
$search = trim((string)($_GET['search'] ?? ''));

try {
    $programmes = $db->query("
        SELECT id, code, title
        FROM programmes
        WHERE status = 'active'
        ORDER BY title ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $programmes = [];
}

$where = ["u.role = 'student'"];
$params = [];

if ($programmeId > 0) {
    $where[] = "st.programme_id = ?";
    $params[] = $programmeId;
}

if ($search !== '') {
    $where[] = "(
        u.first_name LIKE ?
        OR u.last_name LIKE ?
        OR u.email LIKE ?
        OR u.admission_no LIKE ?
        OR st.admission_no LIKE ?
    )";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like, $like);
}

$whereSql = "WHERE " . implode(" AND ", $where);

try {
    $stmt = $db->prepare("
        SELECT
            u.id,
            u.first_name,
            u.last_name,
            u.email,
            COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), 'N/A') AS admission_no,
            COALESCE(p.title, u.department, 'N/A') AS programme_title,
            COALESCE(st.current_year, u.current_year, 1) AS current_year,
            COUNT(er.id) AS units_done,
            AVG(COALESCE(er.final_score, er.total_score, 0)) AS avg_score,
            SUM(CASE WHEN er.pass_fail = 'FAIL' THEN 1 ELSE 0 END) AS failed_units
        FROM users u
        LEFT JOIN students st ON st.user_id = u.id
        LEFT JOIN programmes p ON st.programme_id = p.id
        LEFT JOIN exam_results er ON er.student_id = u.id
        $whereSql
        GROUP BY
            u.id, u.first_name, u.last_name, u.email, u.admission_no,
            st.admission_no, p.title, u.department, st.current_year, u.current_year
        ORDER BY u.first_name ASC, u.last_name ASC
    ");
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $students = [];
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
                <i class="fas fa-filter me-2"></i>Transcript Filters
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-5">
                        <select name="programme_id" class="form-select">
                            <option value="0">All Programmes</option>
                            <?php foreach ($programmes as $p): ?>
                                <option value="<?php echo (int)$p['id']; ?>" <?php echo $programmeId === (int)$p['id'] ? 'selected' : ''; ?>>
                                    <?php echo h($p['code'] . ' - ' . $p['title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-5">
                        <input type="text" name="search" class="form-control" value="<?php echo h($search); ?>" placeholder="Search student...">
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
            <div class="card-header">
                <i class="fas fa-file-contract me-2"></i>Students
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom align-middle">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Admission No</th>
                                <th>Programme</th>
                                <th>Year</th>
                                <th>Units Graded</th>
                                <th>Average</th>
                                <th>Standing</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($students as $s): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo h(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')); ?></strong><br>
                                        <small class="text-muted"><?php echo h($s['email']); ?></small>
                                    </td>

                                    <td><?php echo h($s['admission_no']); ?></td>
                                    <td><?php echo h($s['programme_title']); ?></td>
                                    <td><?php echo h($s['current_year']); ?></td>
                                    <td><?php echo (int)$s['units_done']; ?></td>
                                    <td>
                                        <?php echo $s['avg_score'] !== null ? number_format((float)$s['avg_score'], 1) . '%' : 'N/A'; ?>
                                    </td>
                                    <td>
                                        <?php if ((int)$s['failed_units'] > 0): ?>
                                            <span class="badge bg-danger"><?php echo (int)$s['failed_units']; ?> pending/remedial</span>
                                        <?php elseif ((int)$s['units_done'] > 0): ?>
                                            <span class="badge bg-success">Good Standing</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">No Results</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="view_transcript.php?student_id=<?php echo (int)$s['id']; ?>" class="btn btn-sm btn-primary">
                                            <i class="fas fa-eye me-1"></i>View / Print
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($students)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">
                                        No students found.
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