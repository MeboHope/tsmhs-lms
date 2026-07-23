<?php
// public/exams/approve_results.php

$pageTitle = "Approve Results";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$userId = (int)$user['id'];

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';

$message = $_SESSION['flash_success'] ?? '';
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $resultId = (int)($_POST['result_id'] ?? 0);

    try {
        if (isset($_POST['approve_result'])) {
            $stmt = $db->prepare("
                UPDATE exam_results
                SET approval_status = 'approved',
                    approved_by = ?,
                    approved_at = NOW(),
                    rejection_reason = NULL
                WHERE id = ?
            ");
            $stmt->execute([$userId, $resultId]);

            $_SESSION['flash_success'] = "Result approved successfully.";
        }

        if (isset($_POST['reject_result'])) {
            $reason = trim((string)($_POST['rejection_reason'] ?? ''));

            if ($reason === '') {
                throw new Exception("Rejection reason is required.");
            }

            $stmt = $db->prepare("
                UPDATE exam_results
                SET approval_status = 'rejected',
                    approved_by = NULL,
                    approved_at = NULL,
                    rejection_reason = ?
                WHERE id = ?
            ");
            $stmt->execute([$reason, $resultId]);

            $_SESSION['flash_success'] = "Result rejected successfully.";
        }

        header("Location: approve_results.php");
        exit();
    } catch (Exception $e) {
        $_SESSION['flash_error'] = $e->getMessage();
        header("Location: approve_results.php");
        exit();
    }
}

$status = $_GET['status'] ?? 'submitted';
$curriculum = $_GET['curriculum'] ?? '';
$search = trim((string)($_GET['search'] ?? ''));

$where = [];
$params = [];

if ($status !== '') {
    $where[] = "er.approval_status = ?";
    $params[] = $status;
}

if (in_array($curriculum, ['KICD', 'CBET'], true)) {
    $where[] = "er.curriculum_type = ?";
    $params[] = $curriculum;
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

try {
    $stmt = $db->prepare("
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
        $whereSql
        ORDER BY er.graded_at DESC, er.id DESC
    ");
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $results = [];
    $error = $error ?: $e->getMessage();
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
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i><?php echo h($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo h($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="content-card mb-4">
            <div class="card-header">
                <i class="fas fa-filter me-2"></i>Approval Filters
            </div>

            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <select name="status" class="form-select">
                            <option value="">All Statuses</option>
                            <?php foreach (['draft','submitted','approved','rejected'] as $s): ?>
                                <option value="<?php echo h($s); ?>" <?php echo $status === $s ? 'selected' : ''; ?>>
                                    <?php echo ucfirst($s); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <select name="curriculum" class="form-select">
                            <option value="">All Curriculum</option>
                            <option value="KICD" <?php echo $curriculum === 'KICD' ? 'selected' : ''; ?>>KICD</option>
                            <option value="CBET" <?php echo $curriculum === 'CBET' ? 'selected' : ''; ?>>CBET</option>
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
                </form>
            </div>
        </div>

        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-check-double me-2"></i>Results Approval</span>
                <span class="badge bg-primary"><?php echo count($results); ?> result(s)</span>
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom align-middle">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Unit</th>
                                <th>Curriculum</th>
                                <th>Score</th>
                                <th>Grade / Level</th>
                                <th>Status</th>
                                <th>Submitted By</th>
                                <th>Approval</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($results as $r): ?>
                                <?php
                                    $curr = normalizeCurriculum($r['curriculum_type'] ?? 'KICD');
                                    $passFail = $r['pass_fail'] ?? 'PENDING';
                                    $passClass = $passFail === 'PASS' ? 'success' : ($passFail === 'FAIL' ? 'danger' : 'secondary');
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
                                        <span class="badge bg-<?php echo $curr === 'CBET' ? 'info' : 'primary'; ?>"><?php echo h($curr); ?></span>
                                        <span class="badge bg-dark"><?php echo h($r['unit_type'] ?? 'basic'); ?></span>
                                    </td>

                                    <td><strong><?php echo number_format((float)($r['display_score'] ?? 0), 1); ?>%</strong></td>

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
                                        <span class="badge bg-<?php echo h($passClass); ?>">
                                            <?php echo h($passFail); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php echo h(trim(($r['grader_first'] ?? '') . ' ' . ($r['grader_last'] ?? '')) ?: 'N/A'); ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-secondary"><?php echo h($r['approval_status'] ?? 'draft'); ?></span>
                                        <?php if (($r['approval_status'] ?? '') === 'rejected' && !empty($r['rejection_reason'])): ?>
                                            <br><small class="text-danger"><?php echo h($r['rejection_reason']); ?></small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if (($r['approval_status'] ?? '') !== 'approved'): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="result_id" value="<?php echo (int)$r['id']; ?>">
                                                <button type="submit" name="approve_result" value="1" class="btn btn-sm btn-success" onclick="return confirm('Approve this result?')">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if (($r['approval_status'] ?? '') !== 'rejected'): ?>
                                            <form method="POST" class="d-inline-flex gap-1 mt-1">
                                                <input type="hidden" name="result_id" value="<?php echo (int)$r['id']; ?>">
                                                <input type="text" name="rejection_reason" class="form-control form-control-sm" placeholder="Reason" style="width:130px;">
                                                <button type="submit" name="reject_result" value="1" class="btn btn-sm btn-danger">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($results)): ?>
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        No results found for approval.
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