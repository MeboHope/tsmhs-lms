<?php
// public/instructor/exam_timetable.php

$pageTitle = "My Exam Timetable";

require_once __DIR__ . '/../exams/exam_common.php';
require_once __DIR__ . '/../exams/portal_layout.php';

exam_require_roles(['instructor']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);
$instructorId = (int)$user['id'];

$periodId = isset($_GET['period_id']) ? (int)$_GET['period_id'] : 0;

try {
    $stmt = $db->prepare("
        SELECT DISTINCT ep.id, ep.name
        FROM exam_timetable et
        JOIN exam_periods ep ON et.exam_period_id = ep.id
        JOIN courses c ON et.course_id = c.id
        LEFT JOIN unit_offerings uo ON c.unit_offering_id = uo.id
        LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id
        WHERE et.invigilator_id = ?
           OR c.instructor_id = ?
           OR uo.instructor_id = ?
           OR ia.instructor_user_id = ?
        ORDER BY ep.created_at DESC
    ");
    $stmt->execute([$instructorId, $instructorId, $instructorId, $instructorId]);
    $periods = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($periodId <= 0 && !empty($periods)) {
        $periodId = (int)$periods[0]['id'];
    }

    if ($periodId > 0) {
        $stmt = $db->prepare("
            SELECT DISTINCT
                et.*,
                ep.name AS period_name,
                c.title AS course_title,
                COALESCE(NULLIF(c.code, ''), CONCAT('COURSE-', c.id)) AS course_code,
                p.code AS programme_code,
                p.title AS programme_title,
                inv.first_name AS inv_first,
                inv.last_name AS inv_last,
                CASE 
                    WHEN et.invigilator_id = ? THEN 'Invigilator'
                    ELSE 'Teaching Unit'
                END AS my_role
            FROM exam_timetable et
            JOIN exam_periods ep ON et.exam_period_id = ep.id
            JOIN courses c ON et.course_id = c.id
            LEFT JOIN unit_offerings uo ON c.unit_offering_id = uo.id
            LEFT JOIN programmes p ON et.programme_id = p.id
            LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id
            LEFT JOIN users inv ON et.invigilator_id = inv.id
            WHERE et.exam_period_id = ?
              AND (
                    et.invigilator_id = ?
                    OR c.instructor_id = ?
                    OR uo.instructor_id = ?
                    OR ia.instructor_user_id = ?
                  )
            ORDER BY et.exam_date ASC, et.start_time ASC
        ");
        $stmt->execute([
            $instructorId,
            $periodId,
            $instructorId,
            $instructorId,
            $instructorId,
            $instructorId
        ]);
        $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $entries = [];
    }
} catch (Exception $e) {
    $periods = [];
    $entries = [];
    $error = $e->getMessage();
}

portalStart($pageTitle, 'instructor', $user, $notifications);
?>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo h($error); ?></div>
<?php endif; ?>

<div class="content-card mb-4 no-print">
    <div class="card-header">
        <i class="fas fa-filter me-2"></i>Select Exam Period
    </div>

    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-8">
                <select name="period_id" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($periods as $p): ?>
                        <option value="<?php echo (int)$p['id']; ?>" <?php echo (int)$p['id'] === $periodId ? 'selected' : ''; ?>>
                            <?php echo h($p['name']); ?>
                        </option>
                    <?php endforeach; ?>

                    <?php if (empty($periods)): ?>
                        <option value="">No timetable assigned</option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="col-md-4">
                <button type="button" onclick="window.print()" class="btn btn-outline-secondary w-100">
                    <i class="fas fa-print me-1"></i>Print
                </button>
            </div>
        </form>
    </div>
</div>

<div class="content-card">
    <div class="card-header">
        <i class="fas fa-calendar-alt me-2"></i>My Exam Timetable / Invigilation Schedule
    </div>

    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-custom align-middle">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Unit</th>
                        <th>Programme</th>
                        <th>Venue</th>
                        <th>Invigilator</th>
                        <th>My Role</th>
                        <th>Type</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($entries as $e): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($e['exam_date'])); ?></td>
                            <td><?php echo h(substr($e['start_time'], 0, 5) . ' - ' . substr($e['end_time'], 0, 5)); ?></td>
                            <td>
                                <strong><?php echo h($e['course_code']); ?></strong><br>
                                <small><?php echo h($e['course_title']); ?></small>
                            </td>
                            <td>
                                <strong><?php echo h($e['programme_code'] ?? ''); ?></strong><br>
                                <small><?php echo h($e['programme_title'] ?? ''); ?></small>
                            </td>
                            <td><?php echo h($e['venue'] ?? 'TBA'); ?></td>
                            <td><?php echo h(trim(($e['inv_first'] ?? '') . ' ' . ($e['inv_last'] ?? '')) ?: 'TBA'); ?></td>
                            <td>
                                <span class="badge bg-<?php echo $e['my_role'] === 'Invigilator' ? 'warning text-dark' : 'info'; ?>">
                                    <?php echo h($e['my_role']); ?>
                                </span>
                            </td>
                            <td><span class="badge bg-secondary"><?php echo h($e['exam_type']); ?></span></td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($entries)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                No exam timetable/invigilation schedule assigned to you.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php portalEnd(); ?>