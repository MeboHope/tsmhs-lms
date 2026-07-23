<?php
// public/exams/exam_timetable.php

$pageTitle = "Exam Timetable";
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
    try {
        if (isset($_POST['create_period'])) {
            $name = trim((string)($_POST['name'] ?? ''));
            $semesterId = !empty($_POST['semester_id']) ? (int)$_POST['semester_id'] : null;
            $startDate = $_POST['start_date'] ?: null;
            $endDate = $_POST['end_date'] ?: null;

            if ($name === '') {
                throw new Exception("Exam period name is required.");
            }

            $stmt = $db->prepare("
                INSERT INTO exam_periods (semester_id, name, start_date, end_date, created_by)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$semesterId, $name, $startDate, $endDate, $userId]);

            $_SESSION['flash_success'] = "Exam period created successfully.";
            header("Location: exam_timetable.php");
            exit();
        }

        if (isset($_POST['save_exam'])) {
            $periodId = (int)($_POST['exam_period_id'] ?? 0);
            $courseId = (int)($_POST['course_id'] ?? 0);
            $examDate = $_POST['exam_date'] ?? '';
            $startTime = $_POST['start_time'] ?? '';
            $endTime = $_POST['end_time'] ?? '';
            $venue = trim((string)($_POST['venue'] ?? ''));
            $invigilatorId = !empty($_POST['invigilator_id']) ? (int)$_POST['invigilator_id'] : null;
            $examType = $_POST['exam_type'] ?? 'regular';
            $instructions = trim((string)($_POST['instructions'] ?? ''));
            $isPublished = isset($_POST['is_published']) ? 1 : 0;

            if (!$periodId || !$courseId || !$examDate || !$startTime || !$endTime) {
                throw new Exception("Period, unit, date, start time and end time are required.");
            }

            $stmt = $db->prepare("
                SELECT uo.programme_id
                FROM courses c
                LEFT JOIN unit_offerings uo ON c.unit_offering_id = uo.id
                WHERE c.id = ?
                LIMIT 1
            ");
            $stmt->execute([$courseId]);
            $courseMeta = $stmt->fetch(PDO::FETCH_ASSOC);
            $programmeId = $courseMeta['programme_id'] ?? null;

            $stmt = $db->prepare("
                INSERT INTO exam_timetable (
                    exam_period_id,
                    course_id,
                    programme_id,
                    exam_date,
                    start_time,
                    end_time,
                    venue,
                    invigilator_id,
                    exam_type,
                    instructions,
                    is_published,
                    created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    programme_id = VALUES(programme_id),
                    end_time = VALUES(end_time),
                    venue = VALUES(venue),
                    invigilator_id = VALUES(invigilator_id),
                    exam_type = VALUES(exam_type),
                    instructions = VALUES(instructions),
                    is_published = VALUES(is_published),
                    updated_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([
                $periodId,
                $courseId,
                $programmeId,
                $examDate,
                $startTime,
                $endTime,
                $venue,
                $invigilatorId,
                $examType,
                $instructions,
                $isPublished,
                $userId
            ]);

            $_SESSION['flash_success'] = "Exam timetable entry saved successfully.";
            header("Location: exam_timetable.php?period_id=" . $periodId);
            exit();
        }

        if (isset($_POST['toggle_publish'])) {
            $entryId = (int)($_POST['entry_id'] ?? 0);
            $periodId = (int)($_POST['period_id'] ?? 0);
            $publish = (int)($_POST['publish'] ?? 0);

            $stmt = $db->prepare("UPDATE exam_timetable SET is_published = ? WHERE id = ?");
            $stmt->execute([$publish, $entryId]);

            $_SESSION['flash_success'] = "Publication status updated.";
            header("Location: exam_timetable.php?period_id=" . $periodId);
            exit();
        }

        if (isset($_POST['delete_entry'])) {
            $entryId = (int)($_POST['entry_id'] ?? 0);
            $periodId = (int)($_POST['period_id'] ?? 0);

            $stmt = $db->prepare("DELETE FROM exam_timetable WHERE id = ?");
            $stmt->execute([$entryId]);

            $_SESSION['flash_success'] = "Timetable entry deleted.";
            header("Location: exam_timetable.php?period_id=" . $periodId);
            exit();
        }
    } catch (Exception $e) {
        $_SESSION['flash_error'] = $e->getMessage();
        header("Location: exam_timetable.php");
        exit();
    }
}

try {
    $semesters = $db->query("
        SELECT id, academic_year, term, is_current
        FROM semesters
        ORDER BY is_current DESC, id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $periods = $db->query("
        SELECT ep.*, s.academic_year, s.term
        FROM exam_periods ep
        LEFT JOIN semesters s ON ep.semester_id = s.id
        ORDER BY ep.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $selectedPeriodId = isset($_GET['period_id']) ? (int)$_GET['period_id'] : 0;

    if (!$selectedPeriodId && !empty($periods)) {
        $selectedPeriodId = (int)$periods[0]['id'];
    }

    $courses = $db->query("
        SELECT
            c.id,
            COALESCE(NULLIF(c.code, ''), NULLIF(u.code, ''), CONCAT('COURSE-', c.id)) AS course_code,
            COALESCE(NULLIF(c.title, ''), NULLIF(u.title, ''), 'Untitled Unit') AS course_title,
            p.title AS programme_title,
            p.code AS programme_code
        FROM courses c
        LEFT JOIN unit_offerings uo ON c.unit_offering_id = uo.id
        LEFT JOIN units u ON uo.unit_id = u.id
        LEFT JOIN programmes p ON uo.programme_id = p.id
        ORDER BY course_title ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $invigilators = $db->query("
        SELECT id, first_name, last_name, role
        FROM users
        WHERE role IN ('admin','Exams','instructor')
          AND is_active = 1
        ORDER BY first_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    if ($selectedPeriodId) {
        $stmt = $db->prepare("
            SELECT
                et.*,
                ep.name AS period_name,
                c.title AS course_title_raw,
                COALESCE(NULLIF(c.code, ''), CONCAT('COURSE-', c.id)) AS course_code,
                COALESCE(NULLIF(c.title, ''), 'Untitled Unit') AS course_title,
                p.code AS programme_code,
                p.title AS programme_title,
                inv.first_name AS inv_first,
                inv.last_name AS inv_last
            FROM exam_timetable et
            JOIN exam_periods ep ON et.exam_period_id = ep.id
            JOIN courses c ON et.course_id = c.id
            LEFT JOIN programmes p ON et.programme_id = p.id
            LEFT JOIN users inv ON et.invigilator_id = inv.id
            WHERE et.exam_period_id = ?
            ORDER BY et.exam_date ASC, et.start_time ASC
        ");
        $stmt->execute([$selectedPeriodId]);
        $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $entries = [];
    }
} catch (Exception $e) {
    $semesters = [];
    $periods = [];
    $courses = [];
    $invigilators = [];
    $entries = [];
    $selectedPeriodId = 0;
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
                <?php echo h($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo h($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4 mb-4">
            <div class="col-lg-5">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-plus-circle me-2"></i>Create Exam Period
                    </div>

                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Period Name</label>
                                <input type="text" name="name" class="form-control" placeholder="e.g. May 2026 End Term Exams" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Semester</label>
                                <select name="semester_id" class="form-select">
                                    <option value="">None</option>
                                    <?php foreach ($semesters as $s): ?>
                                        <option value="<?php echo (int)$s['id']; ?>">
                                            <?php echo h($s['academic_year'] . ' Term ' . $s['term']); ?>
                                            <?php echo (int)$s['is_current'] === 1 ? ' (Current)' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Start Date</label>
                                    <input type="date" name="start_date" class="form-control">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">End Date</label>
                                    <input type="date" name="end_date" class="form-control">
                                </div>
                            </div>

                            <button type="submit" name="create_period" value="1" class="btn btn-primary mt-3">
                                <i class="fas fa-save me-1"></i>Create Period
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-calendar-plus me-2"></i>Add Exam Timetable Entry
                    </div>

                    <div class="card-body">
                        <form method="POST">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Exam Period</label>
                                    <select name="exam_period_id" class="form-select" required>
                                        <option value="">Select period</option>
                                        <?php foreach ($periods as $p): ?>
                                            <option value="<?php echo (int)$p['id']; ?>" <?php echo (int)$p['id'] === (int)$selectedPeriodId ? 'selected' : ''; ?>>
                                                <?php echo h($p['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Unit</label>
                                    <select name="course_id" class="form-select" required>
                                        <option value="">Select unit</option>
                                        <?php foreach ($courses as $c): ?>
                                            <option value="<?php echo (int)$c['id']; ?>">
                                                <?php echo h($c['course_code'] . ' - ' . $c['course_title']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Date</label>
                                    <input type="date" name="exam_date" class="form-control" required>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Start Time</label>
                                    <input type="time" name="start_time" class="form-control" required>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">End Time</label>
                                    <input type="time" name="end_time" class="form-control" required>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Venue</label>
                                    <input type="text" name="venue" class="form-control" placeholder="Room / Hall">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Invigilator</label>
                                    <select name="invigilator_id" class="form-select">
                                        <option value="">None</option>
                                        <?php foreach ($invigilators as $i): ?>
                                            <option value="<?php echo (int)$i['id']; ?>">
                                                <?php echo h($i['first_name'] . ' ' . $i['last_name'] . ' (' . $i['role'] . ')'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Exam Type</label>
                                    <select name="exam_type" class="form-select">
                                        <option value="regular">Regular</option>
                                        <option value="supplementary">Supplementary</option>
                                        <option value="special">Special</option>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Instructions</label>
                                    <textarea name="instructions" class="form-control" rows="2"></textarea>
                                </div>

                                <div class="col-12">
                                    <label class="form-check">
                                        <input type="checkbox" name="is_published" class="form-check-input">
                                        Publish immediately
                                    </label>
                                </div>
                            </div>

                            <button type="submit" name="save_exam" value="1" class="btn btn-primary mt-3">
                                <i class="fas fa-save me-1"></i>Save Timetable Entry
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-calendar-alt me-2"></i>Exam Timetable</span>

                <form method="GET" class="d-flex gap-2">
                    <select name="period_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($periods as $p): ?>
                            <option value="<?php echo (int)$p['id']; ?>" <?php echo (int)$p['id'] === (int)$selectedPeriodId ? 'selected' : ''; ?>>
                                <?php echo h($p['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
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
                                <th>Type</th>
                                <th>Published</th>
                                <th>Action</th>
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
                                    <td><?php echo h(($e['programme_code'] ?? '') . ' ' . ($e['programme_title'] ?? '')); ?></td>
                                    <td><?php echo h($e['venue'] ?? 'N/A'); ?></td>
                                    <td><?php echo h(trim(($e['inv_first'] ?? '') . ' ' . ($e['inv_last'] ?? '')) ?: 'N/A'); ?></td>
                                    <td><span class="badge bg-secondary"><?php echo h($e['exam_type']); ?></span></td>
                                    <td>
                                        <?php if ((int)$e['is_published'] === 1): ?>
                                            <span class="badge bg-success">Published</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Draft</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="entry_id" value="<?php echo (int)$e['id']; ?>">
                                            <input type="hidden" name="period_id" value="<?php echo (int)$selectedPeriodId; ?>">
                                            <input type="hidden" name="publish" value="<?php echo (int)$e['is_published'] === 1 ? 0 : 1; ?>">
                                            <button type="submit" name="toggle_publish" value="1" class="btn btn-sm btn-outline-primary">
                                                <?php echo (int)$e['is_published'] === 1 ? 'Unpublish' : 'Publish'; ?>
                                            </button>
                                        </form>

                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this timetable entry?')">
                                            <input type="hidden" name="entry_id" value="<?php echo (int)$e['id']; ?>">
                                            <input type="hidden" name="period_id" value="<?php echo (int)$selectedPeriodId; ?>">
                                            <button type="submit" name="delete_entry" value="1" class="btn btn-sm btn-danger">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($entries)): ?>
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        No timetable entries found.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="text-end mt-3">
                    <button onclick="window.print()" class="btn btn-outline-secondary">
                        <i class="fas fa-print me-1"></i>Print Timetable
                    </button>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>