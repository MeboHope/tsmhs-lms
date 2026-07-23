<?php
// public/instructor/exams.php

$pageTitle = "My Exam Units";

require_once __DIR__ . '/../exams/exam_common.php';
require_once __DIR__ . '/../exams/portal_layout.php';

exam_require_roles(['instructor']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);
$instructorId = (int)$user['id'];

try {
    $stmt = $db->prepare("
        SELECT DISTINCT
            c.id,
            COALESCE(NULLIF(c.code, ''), NULLIF(un.code, ''), CONCAT('COURSE-', c.id)) AS course_code,
            COALESCE(NULLIF(c.title, ''), NULLIF(un.title, ''), 'Untitled Unit') AS course_title,
            COALESCE(p.curriculum_type, 'KICD') AS curriculum_type,
            COALESCE(cur.unit_type, 'basic') AS unit_type,
            p.code AS programme_code,
            p.title AS programme_title,

            COUNT(DISTINCT e.student_id) AS enrolled_students,
            COUNT(DISTINCT er.id) AS results_recorded,
            SUM(CASE WHEN er.approval_status = 'approved' THEN 1 ELSE 0 END) AS approved_results,
            SUM(CASE WHEN er.approval_status = 'submitted' THEN 1 ELSE 0 END) AS submitted_results
        FROM courses c
        LEFT JOIN unit_offerings uo ON c.unit_offering_id = uo.id
        LEFT JOIN units un ON uo.unit_id = un.id
        LEFT JOIN programmes p ON uo.programme_id = p.id
        LEFT JOIN curriculum cur ON cur.programme_id = uo.programme_id AND cur.unit_id = uo.unit_id
        LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id
        LEFT JOIN enrollments e ON e.course_id = c.id AND e.status = 'active'
        LEFT JOIN exam_results er ON er.course_id = c.id
        WHERE c.instructor_id = ?
           OR uo.instructor_id = ?
           OR ia.instructor_user_id = ?
        GROUP BY
            c.id, course_code, course_title, curriculum_type, unit_type,
            p.code, p.title
        ORDER BY course_title ASC
    ");
    $stmt->execute([$instructorId, $instructorId, $instructorId]);
    $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalUnits = count($courses);
    $totalStudents = 0;
    $totalResults = 0;
    $pendingApproval = 0;

    foreach ($courses as $c) {
        $totalStudents += (int)$c['enrolled_students'];
        $totalResults += (int)$c['results_recorded'];
        $pendingApproval += (int)$c['submitted_results'];
    }

    $stmt = $db->prepare("
        SELECT
            er.*,
            COALESCE(er.final_score, er.total_score, 0) AS display_score,
            u.first_name,
            u.last_name,
            COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), 'N/A') AS admission_no
        FROM exam_results er
        JOIN users u ON er.student_id = u.id
        LEFT JOIN students st ON st.user_id = u.id
        WHERE er.graded_by = ?
        ORDER BY er.graded_at DESC, er.id DESC
        LIMIT 8
    ");
    $stmt->execute([$instructorId]);
    $recentResults = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $courses = [];
    $recentResults = [];
    $totalUnits = 0;
    $totalStudents = 0;
    $totalResults = 0;
    $pendingApproval = 0;
    $error = $e->getMessage();
}

portalStart($pageTitle, 'instructor', $user, $notifications);
?>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo h($error); ?></div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-lg-3 col-md-6">
        <div class="stat-card" style="border-left:4px solid #3498db;">
            <div class="icon blue"><i class="fas fa-book-open"></i></div>
            <h3><?php echo $totalUnits; ?></h3>
            <p>Assigned Units</p>
        </div>
    </div>

    <div class="col-lg-3 col-md-6">
        <div class="stat-card" style="border-left:4px solid #27ae60;">
            <div class="icon green"><i class="fas fa-user-graduate"></i></div>
            <h3><?php echo $totalStudents; ?></h3>
            <p>Enrolled Students</p>
        </div>
    </div>

    <div class="col-lg-3 col-md-6">
        <div class="stat-card" style="border-left:4px solid #9b59b6;">
            <div class="icon purple"><i class="fas fa-list"></i></div>
            <h3><?php echo $totalResults; ?></h3>
            <p>Results Recorded</p>
        </div>
    </div>

    <div class="col-lg-3 col-md-6">
        <div class="stat-card" style="border-left:4px solid #e67e22;">
            <div class="icon orange"><i class="fas fa-clock"></i></div>
            <h3><?php echo $pendingApproval; ?></h3>
            <p>Submitted for Approval</p>
        </div>
    </div>
</div>

<div class="content-card mb-4">
    <div class="card-header">
        <i class="fas fa-graduation-cap me-2"></i>My Exam Units
    </div>

    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-custom align-middle">
                <thead>
                    <tr>
                        <th>Unit</th>
                        <th>Programme</th>
                        <th>Curriculum</th>
                        <th>Type</th>
                        <th>Students</th>
                        <th>Results</th>
                        <th>Approval</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($courses as $c): ?>
                        <?php $curr = normalizeCurriculum($c['curriculum_type'] ?? 'KICD'); ?>
                        <tr>
                            <td>
                                <strong><?php echo h($c['course_code']); ?></strong><br>
                                <small><?php echo h($c['course_title']); ?></small>
                            </td>

                            <td>
                                <strong><?php echo h($c['programme_code'] ?? ''); ?></strong><br>
                                <small><?php echo h($c['programme_title'] ?? ''); ?></small>
                            </td>

                            <td>
                                <span class="badge bg-<?php echo $curr === 'CBET' ? 'info' : 'primary'; ?>">
                                    <?php echo h($curr); ?>
                                </span>
                            </td>

                            <td>
                                <span class="badge bg-dark"><?php echo h($c['unit_type']); ?></span>
                            </td>

                            <td><?php echo (int)$c['enrolled_students']; ?></td>
                            <td><?php echo (int)$c['results_recorded']; ?></td>

                            <td>
                                <span class="badge bg-success"><?php echo (int)$c['approved_results']; ?> approved</span><br>
                                <span class="badge bg-warning text-dark"><?php echo (int)$c['submitted_results']; ?> submitted</span>
                            </td>

                            <td>
                                <a href="../exams/marks_entry.php?course_id=<?php echo (int)$c['id']; ?>" class="btn btn-sm btn-primary mb-1">
                                    <i class="fas fa-edit me-1"></i>Marks
                                </a>

                                <?php if ($curr === 'CBET' && ($c['unit_type'] ?? '') === 'core'): ?>
                                    <a href="../exams/practical_assessment.php?course_id=<?php echo (int)$c['id']; ?>" class="btn btn-sm btn-info text-white mb-1">
                                        <i class="fas fa-vials me-1"></i>Practical
                                    </a>
                                <?php endif; ?>

                                <a href="../exams/results.php?search=<?php echo urlencode($c['course_code']); ?>" class="btn btn-sm btn-outline-secondary mb-1">
                                    Results
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($courses)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                No exam units assigned to you.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="content-card">
    <div class="card-header">
        <i class="fas fa-clock me-2"></i>Recently Submitted Results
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
                        <th>Approval</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($recentResults as $r): ?>
                        <?php $curr = normalizeCurriculum($r['curriculum_type'] ?? 'KICD'); ?>
                        <tr>
                            <td>
                                <strong><?php echo h(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')); ?></strong><br>
                                <small><?php echo h($r['admission_no']); ?></small>
                            </td>

                            <td>
                                <strong><?php echo h($r['course_code']); ?></strong><br>
                                <small><?php echo h($r['course_title']); ?></small>
                            </td>

                            <td><?php echo h($curr); ?></td>
                            <td><strong><?php echo number_format((float)$r['display_score'], 1); ?>%</strong></td>
                            <td><?php echo h($r['grade'] ?? '-'); ?></td>
                            <td>
                                <span class="badge bg-secondary"><?php echo h($r['approval_status'] ?? 'draft'); ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($recentResults)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                No results submitted yet.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php portalEnd(); ?>