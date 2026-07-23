<?php
// public/exams/practical_assessment.php

$pageTitle = "Practical Assessment";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams', 'instructor']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$userId = (int)$user['id'];
$role = $user['role'] ?? '';

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) $sidebarPath = __DIR__ . '/sidebar.php';

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) $topbarPath = __DIR__ . '/topbar.php';

$message = $_SESSION['flash_success'] ?? '';
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$courseId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? (int)($_POST['course_id'] ?? 0)
    : (int)($_GET['course_id'] ?? 0);

try {
    $sql = "
        SELECT DISTINCT
            c.id,
            COALESCE(NULLIF(c.code, ''), NULLIF(un.code, ''), CONCAT('COURSE-', c.id)) AS course_code,
            COALESCE(NULLIF(c.title, ''), NULLIF(un.title, ''), 'Untitled Unit') AS course_title,
            COALESCE(p.curriculum_type, 'KICD') AS curriculum_type,
            COALESCE(cur.unit_type, 'basic') AS unit_type
        FROM courses c
        LEFT JOIN unit_offerings uo ON c.unit_offering_id = uo.id
        LEFT JOIN units un ON uo.unit_id = un.id
        LEFT JOIN programmes p ON uo.programme_id = p.id
        LEFT JOIN curriculum cur ON cur.programme_id = uo.programme_id AND cur.unit_id = uo.unit_id
        LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id
        WHERE COALESCE(p.curriculum_type, 'KICD') = 'CBET'
          AND COALESCE(cur.unit_type, 'basic') = 'core'
    ";

    $params = [];

    if ($role === 'instructor') {
        $sql .= "
            AND (
                c.instructor_id = ?
                OR uo.instructor_id = ?
                OR ia.instructor_user_id = ?
            )
        ";
        $params = [$userId, $userId, $userId];
    }

    $sql .= " ORDER BY c.title ASC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $courses = [];
    $error = "Unable to load CBET core units: " . $e->getMessage();
}

$selectedCourse = null;

foreach ($courses as $c) {
    if ((int)$c['id'] === $courseId) {
        $selectedCourse = $c;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_practical'])) {
    if (!$selectedCourse) {
        $error = "Invalid or unauthorized CBET core unit.";
    } else {
        $scores = $_POST['scores'] ?? [];

        try {
            $db->beginTransaction();

            foreach ($scores as $studentId => $row) {
                $studentId = (int)$studentId;
                $practicalScore = ($row['practical_score'] ?? '') !== ''
                    ? clampMark($row['practical_score'], 100)
                    : null;

                $practicalMax = 100;
                $practicalPercentage = $practicalScore !== null
                    ? round(($practicalScore / $practicalMax) * 100, 2)
                    : null;

                $stmt = $db->prepare("
                    SELECT *
                    FROM exam_results
                    WHERE student_id = ?
                      AND course_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$studentId, $courseId]);
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                $theoryScore = $existing && $existing['theory_score'] !== null
                    ? (float)$existing['theory_score']
                    : 0;

                $calc = calculateCbetFinal($theoryScore, $practicalPercentage, 'core');

                if ($existing) {
                    $stmt = $db->prepare("
                        UPDATE exam_results
                        SET
                            practical_score = ?,
                            practical_max_score = ?,
                            practical_percentage = ?,
                            practical_status = ?,
                            final_score = ?,
                            grade = ?,
                            competency_status = ?,
                            pass_fail = ?,
                            approval_status = 'submitted',
                            graded_by = ?,
                            graded_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $practicalScore,
                        $practicalMax,
                        $practicalPercentage,
                        $calc['practical_status'],
                        $calc['final_score'],
                        $calc['level'],
                        $calc['status_key'],
                        $calc['pass_fail'],
                        $userId,
                        (int)$existing['id']
                    ]);
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO exam_results (
                            student_id,
                            course_id,
                            course_code,
                            course_title,
                            curriculum_type,
                            unit_type,
                            theory_score,
                            practical_score,
                            practical_max_score,
                            practical_percentage,
                            practical_status,
                            final_score,
                            grade,
                            competency_status,
                            pass_fail,
                            graded_by,
                            graded_at,
                            approval_status
                        ) VALUES (?, ?, ?, ?, 'CBET', 'core', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'submitted')
                    ");
                    $stmt->execute([
                        $studentId,
                        $courseId,
                        $selectedCourse['course_code'],
                        $selectedCourse['course_title'],
                        $theoryScore,
                        $practicalScore,
                        $practicalMax,
                        $practicalPercentage,
                        $calc['practical_status'],
                        $calc['final_score'],
                        $calc['level'],
                        $calc['status_key'],
                        $calc['pass_fail'],
                        $userId
                    ]);
                }
            }

            $db->commit();

            $_SESSION['flash_success'] = "Practical assessments saved successfully.";
            header("Location: practical_assessment.php?course_id=" . $courseId);
            exit();
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = "Failed to save practical assessments: " . $e->getMessage();
        }
    }
}

$students = [];

if ($selectedCourse) {
    try {
        $stmt = $db->prepare("
            SELECT
                u.id,
                u.first_name,
                u.last_name,
                COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), 'N/A') AS admission_no,
                er.theory_score,
                er.practical_score,
                er.practical_percentage,
                er.practical_status,
                er.final_score,
                er.grade,
                er.pass_fail
            FROM enrollments e
            JOIN users u ON e.student_id = u.id
            LEFT JOIN students st ON st.user_id = u.id
            LEFT JOIN exam_results er ON er.student_id = u.id AND er.course_id = ?
            WHERE e.course_id = ?
              AND e.status = 'active'
            ORDER BY u.first_name ASC, u.last_name ASC
        ");
        $stmt->execute([$courseId, $courseId]);
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $error = "Unable to load students: " . $e->getMessage();
    }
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
            <div class="alert alert-success"><?php echo h($message); ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo h($error); ?></div>
        <?php endif; ?>

        <div class="content-card mb-4">
            <div class="card-header">
                <i class="fas fa-filter me-2"></i>Select CBET Core Unit
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-9">
                        <select name="course_id" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Select CBET Core Unit --</option>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === $courseId ? 'selected' : ''; ?>>
                                    <?php echo h($c['course_code'] . ' - ' . $c['course_title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <a href="dashboard.php" class="btn btn-outline-secondary w-100">Back</a>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($selectedCourse): ?>
            <div class="content-card">
                <div class="card-header">
                    <i class="fas fa-vials me-2"></i>
                    Practical Assessment: <?php echo h($selectedCourse['course_code'] . ' - ' . $selectedCourse['course_title']); ?>
                </div>
                <div class="card-body">
                    <div class="alert alert-info">
                        CBET core units require practical competency. A learner must meet theory and practical competency requirements.
                    </div>

                    <?php if (empty($students)): ?>
                        <p class="text-muted text-center py-4">No enrolled students found.</p>
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="course_id" value="<?php echo (int)$courseId; ?>">

                            <div class="table-responsive">
                                <table class="table table-custom align-middle">
                                    <thead>
                                        <tr>
                                            <th>Student</th>
                                            <th>Theory Score</th>
                                            <th>Practical Score /100</th>
                                            <th>Practical %</th>
                                            <th>Final</th>
                                            <th>Level</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($students as $s): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo h(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')); ?></strong><br>
                                                    <small><?php echo h($s['admission_no']); ?></small>
                                                </td>
                                                <td>
                                                    <?php echo $s['theory_score'] !== null ? number_format((float)$s['theory_score'], 1) . '%' : 'Pending'; ?>
                                                </td>
                                                <td>
                                                    <input type="number" min="0" max="100" step="0.1"
                                                           class="form-control form-control-sm mark-input"
                                                           name="scores[<?php echo (int)$s['id']; ?>][practical_score]"
                                                           value="<?php echo h($s['practical_score'] ?? ''); ?>">
                                                </td>
                                                <td>
                                                    <?php echo $s['practical_percentage'] !== null ? number_format((float)$s['practical_percentage'], 1) . '%' : 'Pending'; ?>
                                                </td>
                                                <td>
                                                    <?php echo $s['final_score'] !== null ? number_format((float)$s['final_score'], 1) . '%' : 'Pending'; ?>
                                                </td>
                                                <td><?php echo h($s['grade'] ?? '-'); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo ($s['pass_fail'] ?? '') === 'PASS' ? 'success' : 'danger'; ?>">
                                                        <?php echo h($s['pass_fail'] ?? 'PENDING'); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="text-end mt-3">
                                <button type="submit" name="save_practical" value="1" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i>Save Practical Assessments
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>