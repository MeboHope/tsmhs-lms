<?php
// public/exams/marks_entry.php

$pageTitle = "Mark Entry";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams', 'instructor']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$userId = (int)$user['id'];
$role = $user['role'] ?? '';

$message = $_SESSION['flash_success'] ?? '';
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$courseId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_marks'])) {
    $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : null;
} else {
    $courseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : null;
}

/**
 * Fetch courses accessible to user.
 */
try {
    $sql = "
        SELECT DISTINCT
            c.id,
            COALESCE(NULLIF(c.code, ''), NULLIF(un.code, ''), CONCAT('COURSE-', c.id)) AS course_code,
            COALESCE(NULLIF(c.title, ''), NULLIF(un.title, ''), 'Untitled Unit') AS course_title,
            c.instructor_id,
            c.unit_offering_id,
            uo.programme_id,
            p.code AS programme_code,
            p.title AS programme_title,
            COALESCE(p.curriculum_type, 'KICD') AS curriculum_type,
            COALESCE(cur.unit_type, 'basic') AS unit_type
        FROM courses c
        LEFT JOIN unit_offerings uo ON c.unit_offering_id = uo.id
        LEFT JOIN units un ON uo.unit_id = un.id
        LEFT JOIN programmes p ON uo.programme_id = p.id
        LEFT JOIN curriculum cur 
            ON cur.programme_id = uo.programme_id 
           AND cur.unit_id = uo.unit_id
        LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id
        WHERE 1 = 1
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
    $error = "Unable to load courses: " . $e->getMessage();
}

$selectedCourse = null;

foreach ($courses as $c) {
    if ((int)$c['id'] === (int)$courseId) {
        $selectedCourse = $c;
        break;
    }
}

$courseCode = '';
$courseTitle = '';
$curriculum = 'KICD';
$unitType = 'basic';
$isCbetCore = false;

if ($selectedCourse) {
    $courseCode = $selectedCourse['course_code'] ?: ('COURSE-' . (int)$selectedCourse['id']);
    $courseTitle = $selectedCourse['course_title'] ?: 'Untitled Unit';
    $curriculum = normalizeCurriculum($selectedCourse['curriculum_type'] ?? 'KICD');
    $unitType = strtolower((string)($selectedCourse['unit_type'] ?? 'basic'));

    if (!in_array($unitType, ['core', 'basic', 'common'], true)) {
        $unitType = 'basic';
    }

    $isCbetCore = $curriculum === 'CBET' && $unitType === 'core';
}

/**
 * Save marks.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_marks'])) {
    if (!$selectedCourse) {
        $error = "Course not found or you are not allowed to enter marks for this course.";
    } else {
        $marks = $_POST['marks'] ?? [];

        if (empty($marks)) {
            $error = "No marks were submitted.";
        } else {
            try {
                $db->beginTransaction();

                foreach ($marks as $studentId => $data) {
                    $studentId = (int)$studentId;

                    if ($studentId <= 0) {
                        continue;
                    }

                    if ($curriculum === 'KICD') {
                        // KICD: Assignment 10 + CAT 20 + Presentation 10 + Exam 60
                        $assignment = clampMark($data['assignment_score'] ?? 0, 10);
                        $cat1 = clampMark($data['cat_1_score'] ?? 0, 20);
                        $presentation = clampMark($data['presentation_score'] ?? 0, 10);
                        $exam = clampMark($data['exam_score'] ?? 0, 60);

                        $finalScore = round($assignment + $cat1 + $presentation + $exam, 2);
                        $grade = calculateKicdGrade($finalScore);
                        $passFail = calculateKicdStatus($finalScore);
                        $competencyStatus = $passFail === 'PASS' ? 'pass' : 'fail';

                        $cta1 = 0;
                        $cta2 = 0;
                        $cta3 = 0;
                        $theoryScore = null;
                        $practicalScore = null;
                        $practicalMax = 100;
                        $practicalPercentage = null;
                        $practicalStatus = 'not_applicable';
                    } else {
                        // CBET: CTA I 50 + CTA II 50 + CTA III 100, sum / 2
                        $cta1 = clampMark($data['cta_1_score'] ?? 0, 50);
                        $cta2 = clampMark($data['cta_2_score'] ?? 0, 50);
                        $cta3 = clampMark($data['cta_3_score'] ?? 0, 100);

                        $theoryScore = calculateCbetTheoryScore($cta1, $cta2, $cta3);

                        $assignment = 0;
                        $cat1 = 0;
                        $presentation = 0;
                        $exam = $cta3;

                        $practicalScore = null;
                        $practicalMax = 100;
                        $practicalPercentage = null;

                        if ($isCbetCore) {
                            $practicalScore = isset($data['practical_score']) && $data['practical_score'] !== ''
                                ? clampMark($data['practical_score'], 100)
                                : null;

                            $practicalMax = isset($data['practical_max_score']) && (float)$data['practical_max_score'] > 0
                                ? (float)$data['practical_max_score']
                                : 100;

                            if ($practicalScore !== null) {
                                $practicalPercentage = round(($practicalScore / $practicalMax) * 100, 2);
                            }
                        }

                        $cbet = calculateCbetFinal($theoryScore, $practicalPercentage, $unitType);

                        $finalScore = $cbet['final_score'];
                        $grade = $cbet['level'];
                        $passFail = $cbet['pass_fail'];
                        $competencyStatus = $cbet['status_key'];
                        $practicalStatus = $cbet['practical_status'];
                    }

                    $check = $db->prepare("
                        SELECT id
                        FROM exam_results
                        WHERE student_id = ?
                          AND (
                                course_id = ?
                                OR course_code = ?
                              )
                        LIMIT 1
                    ");
                    $check->execute([$studentId, (int)$selectedCourse['id'], $courseCode]);
                    $existing = $check->fetch(PDO::FETCH_ASSOC);

                    if ($existing) {
                        $stmt = $db->prepare("
                            UPDATE exam_results
                            SET
                                course_id = ?,
                                course_code = ?,
                                course_title = ?,
                                curriculum_type = ?,
                                unit_type = ?,

                                assignment_score = ?,
                                cat_1_score = ?,
                                presentation_score = ?,
                                exam_score = ?,

                                cta_1_score = ?,
                                cta_2_score = ?,
                                cta_3_score = ?,
                                theory_score = ?,

                                practical_score = ?,
                                practical_max_score = ?,
                                practical_percentage = ?,
                                practical_status = ?,

                                final_score = ?,
                                grade = ?,
                                competency_status = ?,
                                pass_fail = ?,

                                graded_by = ?,
                                graded_at = NOW(),
                                approval_status = 'submitted'
                            WHERE id = ?
                        ");

                        $stmt->execute([
                            (int)$selectedCourse['id'],
                            $courseCode,
                            $courseTitle,
                            $curriculum,
                            $unitType,

                            $assignment,
                            $cat1,
                            $presentation,
                            $exam,

                            $cta1,
                            $cta2,
                            $cta3,
                            $theoryScore,

                            $practicalScore,
                            $practicalMax,
                            $practicalPercentage,
                            $practicalStatus,

                            $finalScore,
                            $grade,
                            $competencyStatus,
                            $passFail,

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

                                assignment_score,
                                cat_1_score,
                                presentation_score,
                                exam_score,

                                cta_1_score,
                                cta_2_score,
                                cta_3_score,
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
                            ) VALUES (
                                ?, ?, ?, ?, ?, ?,
                                ?, ?, ?, ?,
                                ?, ?, ?, ?,
                                ?, ?, ?, ?,
                                ?, ?, ?, ?,
                                ?, NOW(), 'submitted'
                            )
                        ");

                        $stmt->execute([
                            $studentId,
                            (int)$selectedCourse['id'],
                            $courseCode,
                            $courseTitle,
                            $curriculum,
                            $unitType,

                            $assignment,
                            $cat1,
                            $presentation,
                            $exam,

                            $cta1,
                            $cta2,
                            $cta3,
                            $theoryScore,

                            $practicalScore,
                            $practicalMax,
                            $practicalPercentage,
                            $practicalStatus,

                            $finalScore,
                            $grade,
                            $competencyStatus,
                            $passFail,

                            $userId
                        ]);
                    }
                }

                $db->commit();

                $_SESSION['flash_success'] = "Marks saved successfully.";
                header("Location: marks_entry.php?course_id=" . (int)$courseId);
                exit();
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }

                $error = "Failed to save marks: " . $e->getMessage();
            }
        }
    }
}

/**
 * Fetch enrolled students.
 */
$students = [];

if ($selectedCourse) {
    try {
        $stmt = $db->prepare("
            SELECT
                u.id,
                u.first_name,
                u.last_name,
                COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), 'N/A') AS admission_no,

                er.assignment_score,
                er.cat_1_score,
                er.presentation_score,
                er.exam_score,

                er.cta_1_score,
                er.cta_2_score,
                er.cta_3_score,
                er.theory_score,

                er.practical_score,
                er.practical_max_score,
                er.practical_percentage,
                er.practical_status,

                er.final_score,
                er.grade,
                er.competency_status,
                er.pass_fail,
                er.approval_status
            FROM enrollments e
            JOIN users u ON e.student_id = u.id
            LEFT JOIN students st ON st.user_id = u.id
            LEFT JOIN exam_results er
                ON er.student_id = u.id
               AND (
                    er.course_id = ?
                    OR er.course_code = ?
               )
            WHERE e.course_id = ?
              AND e.status = 'active'
            ORDER BY u.first_name ASC, u.last_name ASC
        ");
        $stmt->execute([(int)$selectedCourse['id'], $courseCode, (int)$selectedCourse['id']]);
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $students = [];
        $error = "Unable to load students: " . $e->getMessage();
    }
}

$sidebarPath = __DIR__ . '/includes/sidebar.php';
if (!file_exists($sidebarPath)) {
    $sidebarPath = __DIR__ . '/sidebar.php';
}

$topbarPath = __DIR__ . '/includes/topbar.php';
if (!file_exists($topbarPath)) {
    $topbarPath = __DIR__ . '/topbar.php';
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

        <!-- Course selector -->
        <div class="content-card mb-4">
            <div class="card-header">
                <i class="fas fa-filter me-2"></i>Select Unit
            </div>

            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-9">
                        <select name="course_id" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Choose unit --</option>

                            <?php foreach ($courses as $c): ?>
                                <?php
                                    $displayCurr = normalizeCurriculum($c['curriculum_type'] ?? 'KICD');
                                    $display = ($c['course_code'] ?? '') . ' - ' . ($c['course_title'] ?? '') .
                                               ' (' . $displayCurr . ', ' . ($c['unit_type'] ?? 'basic') . ')';
                                ?>
                                <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === (int)$courseId ? 'selected' : ''; ?>>
                                    <?php echo h($display); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <a href="dashboard.php" class="btn btn-outline-secondary w-100">
                            <i class="fas fa-arrow-left me-1"></i>Back
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($selectedCourse): ?>
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <i class="fas fa-edit me-2"></i>
                        <?php echo h($courseCode); ?> - <?php echo h($courseTitle); ?>
                    </div>

                    <div class="d-flex gap-2">
                        <span class="badge bg-<?php echo $curriculum === 'CBET' ? 'info' : 'primary'; ?>">
                            <?php echo h($curriculum); ?>
                        </span>

                        <span class="badge bg-dark">
                            <?php echo h(ucfirst($unitType)); ?> Unit
                        </span>
                    </div>
                </div>

                <div class="card-body">
                    <div class="quick-info mb-4">
                        <?php if ($curriculum === 'KICD'): ?>
                            <strong>KICD Assessment:</strong>
                            Assignment <strong>/10</strong>,
                            CAT <strong>/20</strong>,
                            Presentation <strong>/10</strong>,
                            Final Exam <strong>/60</strong>.
                            Grading: E below 40, D 40-49, C 50-64, B 65-74, A 75-100.
                        <?php else: ?>
                            <strong>CBET Theory Assessment:</strong>
                            CTA I <strong>/50</strong>,
                            CTA II <strong>/50</strong>,
                            CTA III <strong>/100</strong>.
                            Theory score = sum divided by 2.
                            Grading: below 50 Not yet competent, 50-64 Competent, 65-79 Proficient, 80-100 Mastery.
                            <?php if ($isCbetCore): ?>
                                <br><strong>Core unit:</strong> Practical assessment is required.
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($students)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-user-graduate text-muted" style="font-size:3rem;opacity:.4;"></i>
                            <h6 class="mt-3">No enrolled students found</h6>
                            <p class="text-muted mb-0">Students must be enrolled before marks can be entered.</p>
                        </div>
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="course_id" value="<?php echo (int)$selectedCourse['id']; ?>">

                            <div class="table-responsive">
                                <table class="table table-custom align-middle">
                                    <thead>
                                        <tr>
                                            <th>Student</th>

                                            <?php if ($curriculum === 'KICD'): ?>
                                                <th>Assignment<br><small>/10</small></th>
                                                <th>CAT<br><small>/20</small></th>
                                                <th>Presentation<br><small>/10</small></th>
                                                <th>Final Exam<br><small>/60</small></th>
                                            <?php else: ?>
                                                <th>CTA I<br><small>/50</small></th>
                                                <th>CTA II<br><small>/50</small></th>
                                                <th>CTA III<br><small>/100</small></th>
                                                <th>Theory<br><small>/100</small></th>

                                                <?php if ($isCbetCore): ?>
                                                    <th>Practical<br><small>/100</small></th>
                                                    <th>Practical %</th>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <th>Final</th>
                                            <th>Grade / Level</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($students as $s): ?>
                                            <?php
                                                $studentId = (int)$s['id'];
                                                $status = $s['pass_fail'] ?? 'PENDING';
                                                $statusClass = $status === 'PASS' ? 'success' : ($status === 'FAIL' ? 'danger' : 'secondary');
                                            ?>

                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="avatar" style="width:36px;height:36px;font-size:14px;background:#3498db;color:#fff;">
                                                            <?php echo strtoupper(substr((string)($s['first_name'] ?? 'S'), 0, 1)); ?>
                                                        </div>
                                                        <div>
                                                            <strong><?php echo h(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')); ?></strong>
                                                            <br>
                                                            <small class="text-muted"><?php echo h($s['admission_no'] ?? 'N/A'); ?></small>
                                                        </div>
                                                    </div>
                                                </td>

                                                <?php if ($curriculum === 'KICD'): ?>
                                                    <td>
                                                        <input type="number" min="0" max="10" step="0.1"
                                                               name="marks[<?php echo $studentId; ?>][assignment_score]"
                                                               class="form-control form-control-sm mark-input"
                                                               value="<?php echo h($s['assignment_score'] ?? 0); ?>">
                                                    </td>

                                                    <td>
                                                        <input type="number" min="0" max="20" step="0.1"
                                                               name="marks[<?php echo $studentId; ?>][cat_1_score]"
                                                               class="form-control form-control-sm mark-input"
                                                               value="<?php echo h($s['cat_1_score'] ?? 0); ?>">
                                                    </td>

                                                    <td>
                                                        <input type="number" min="0" max="10" step="0.1"
                                                               name="marks[<?php echo $studentId; ?>][presentation_score]"
                                                               class="form-control form-control-sm mark-input"
                                                               value="<?php echo h($s['presentation_score'] ?? 0); ?>">
                                                    </td>

                                                    <td>
                                                        <input type="number" min="0" max="60" step="0.1"
                                                               name="marks[<?php echo $studentId; ?>][exam_score]"
                                                               class="form-control form-control-sm mark-input"
                                                               value="<?php echo h($s['exam_score'] ?? 0); ?>">
                                                    </td>
                                                <?php else: ?>
                                                    <td>
                                                        <input type="number" min="0" max="50" step="0.1"
                                                               name="marks[<?php echo $studentId; ?>][cta_1_score]"
                                                               class="form-control form-control-sm mark-input"
                                                               value="<?php echo h($s['cta_1_score'] ?? 0); ?>">
                                                    </td>

                                                    <td>
                                                        <input type="number" min="0" max="50" step="0.1"
                                                               name="marks[<?php echo $studentId; ?>][cta_2_score]"
                                                               class="form-control form-control-sm mark-input"
                                                               value="<?php echo h($s['cta_2_score'] ?? 0); ?>">
                                                    </td>

                                                    <td>
                                                        <input type="number" min="0" max="100" step="0.1"
                                                               name="marks[<?php echo $studentId; ?>][cta_3_score]"
                                                               class="form-control form-control-sm mark-input"
                                                               value="<?php echo h($s['cta_3_score'] ?? 0); ?>">
                                                    </td>

                                                    <td>
                                                        <strong>
                                                            <?php echo $s['theory_score'] !== null ? number_format((float)$s['theory_score'], 1) . '%' : 'Pending'; ?>
                                                        </strong>
                                                    </td>

                                                    <?php if ($isCbetCore): ?>
                                                        <td>
                                                            <input type="number" min="0" max="100" step="0.1"
                                                                   name="marks[<?php echo $studentId; ?>][practical_score]"
                                                                   class="form-control form-control-sm mark-input"
                                                                   value="<?php echo h($s['practical_score'] ?? ''); ?>"
                                                                   placeholder="Score">
                                                            <input type="hidden"
                                                                   name="marks[<?php echo $studentId; ?>][practical_max_score]"
                                                                   value="100">
                                                        </td>

                                                        <td>
                                                            <?php if ($s['practical_percentage'] !== null): ?>
                                                                <strong><?php echo number_format((float)$s['practical_percentage'], 1); ?>%</strong>
                                                            <?php else: ?>
                                                                <span class="text-muted">Pending</span>
                                                            <?php endif; ?>
                                                        </td>
                                                    <?php endif; ?>
                                                <?php endif; ?>

                                                <td>
                                                    <?php if ($s['final_score'] !== null): ?>
                                                        <strong><?php echo number_format((float)$s['final_score'], 1); ?>%</strong>
                                                    <?php else: ?>
                                                        <span class="text-muted">Pending</span>
                                                    <?php endif; ?>
                                                </td>

                                                <td>
                                                    <?php if (!empty($s['grade'])): ?>
                                                        <?php if ($curriculum === 'CBET'): ?>
                                                            <span class="badge bg-<?php echo badgeForCbetLevel($s['grade']); ?>">
                                                                <?php echo h($s['grade']); ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge bg-dark">
                                                                <?php echo h($s['grade']); ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">-</span>
                                                    <?php endif; ?>
                                                </td>

                                                <td>
                                                    <span class="badge bg-<?php echo h($statusClass); ?>">
                                                        <?php echo h($status); ?>
                                                    </span>

                                                    <?php if (!empty($s['approval_status'])): ?>
                                                        <br>
                                                        <small class="text-muted"><?php echo h($s['approval_status']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex justify-content-end gap-2 mt-4">
                                <a href="dashboard.php" class="btn btn-outline-secondary">
                                    Cancel
                                </a>

                                <button type="submit" name="save_marks" value="1" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i>Save Marks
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