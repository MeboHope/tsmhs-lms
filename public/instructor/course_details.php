<?php
// ══════════════════════════════════════════════════════════════
//  instructor/course_details.php – LMS Course Control Center
//  - Verifies instructor ownership of the course
//  - Displays course statistics, progress, and pending tasks
//  - Provides quick links to manage content and grades
// ══════════════════════════════════════════════════════════════

$pageTitle = "Course Details - TSMHS LMS";
require_once '../database.php';
session_start();

// ── Auth & Helpers ─────────────────────────────────────────────
function isLoggedIn() { return isset($_SESSION['user_id']); }
function requireLogin() { if (!isLoggedIn()) { header("Location: ../signin.php"); exit(); } }
function requireRole($roles) { 
    requireLogin(); 
    if (!in_array($_SESSION['role'], (array)$roles)) { 
        header("Location: ../unauthorized.php"); 
        exit(); 
    } 
}
function getCurrentUser() { 
    return [
        'id' => $_SESSION['user_id'] ?? null, 
        'username' => $_SESSION['username'] ?? null, 
        'email' => $_SESSION['email'] ?? null, 
        'first_name' => $_SESSION['first_name'] ?? null, 
        'last_name' => $_SESSION['last_name'] ?? null, 
        'role' => $_SESSION['role'] ?? null, 
        'department' => $_SESSION['department'] ?? null
    ]; 
}

requireRole('instructor');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$instructorId = (int)($_SESSION['user_id'] ?? 0);
$courseId = (int)($_GET['id'] ?? 0);

if ($courseId <= 0) {
    die("Invalid course.");
}

/* ── Validate Ownership ───────────────────────────────────── */
$stmt = $db->prepare("
    SELECT
        c.*,

        u.code AS unit_code,
        u.title AS unit_title,
        u.credit_hours,
        u.year_of_study,

        p.title AS programme_name,
        p.code AS programme_code,

        sem.academic_year,
        sem.term,

        (
            SELECT COUNT(*)
            FROM enrollments e
            WHERE e.course_id = c.id
        ) AS total_enrollments,

        (
            SELECT COUNT(*)
            FROM lectures l
            WHERE l.course_id = c.id
        ) AS total_lectures,

        (
            SELECT COUNT(*)
            FROM quizzes q
            WHERE q.course_id = c.id
        ) AS total_quizzes,

        (
            SELECT COUNT(*)
            FROM assignments a
            WHERE a.course_id = c.id
        ) AS total_assignments

    FROM courses c

    LEFT JOIN unit_offerings uo
        ON uo.id = c.unit_offering_id

    LEFT JOIN units u
        ON u.id = uo.unit_id

    LEFT JOIN programmes p
        ON p.id = uo.programme_id

    LEFT JOIN semesters sem
        ON sem.id = uo.semester_id

    WHERE c.id = ?
      AND c.instructor_id = ?

    LIMIT 1
");

$stmt->execute([$courseId, $instructorId]);

$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    die("Course not found or access denied.");
}

/* ── Recent Lectures ──────────────────────────────────────── */
$stmt = $db->prepare("
    SELECT
        id,
        title,
        created_at
    FROM lectures
    WHERE course_id = ?
    ORDER BY created_at DESC
    LIMIT 5
");

$stmt->execute([$courseId]);

$lectures = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ── Recent Quizzes ───────────────────────────────────────── */
$stmt = $db->prepare("
    SELECT
        id,
        title,
        created_at
    FROM quizzes
    WHERE course_id = ?
    ORDER BY created_at DESC
    LIMIT 5
");

$stmt->execute([$courseId]);

$quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ── Enrolled Students ────────────────────────────────────── */
$stmt = $db->prepare("
    SELECT
        u.first_name,
        u.last_name,
        u.email,

        e.status,
        e.progress_percentage,
        e.final_grade

    FROM enrollments e

    JOIN users u
        ON u.id = e.student_id

    WHERE e.course_id = ?

    ORDER BY u.first_name ASC

    LIMIT 10
");

$stmt->execute([$courseId]);

$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- Header -->
    <div class="content-card mb-3">

        <div class="card-header">

            <div class="d-flex justify-content-between align-items-center">

                <div>

                    <h5 class="mb-0">
                        <i class="fas fa-book-open me-2"></i>
                        Course Details
                    </h5>

                    <div class="small text-muted mt-1">

                        <?php if (!empty($course['unit_code'])): ?>

                            <strong>
                                <?php echo htmlspecialchars($course['unit_code']); ?>
                            </strong>

                            —

                        <?php endif; ?>

                        <?php echo htmlspecialchars($course['title']); ?>

                    </div>

                </div>

                <div class="text-end">

                    <?php if ((int)$course['is_published'] === 1): ?>

                        <span class="badge bg-success">
                            Published
                        </span>

                    <?php else: ?>

                        <span class="badge bg-warning text-dark">
                            Draft
                        </span>

                    <?php endif; ?>

                </div>

            </div>

        </div>

        <div class="card-body">

            <div class="row g-3">

                <div class="col-md-3">
                    <div class="small text-muted">
                        Programme
                    </div>

                    <div style="font-weight:700;">
                        <?php echo htmlspecialchars($course['programme_name'] ?? '-'); ?>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="small text-muted">
                        Semester
                    </div>

                    <div style="font-weight:700;">

                        <?php
                        echo htmlspecialchars(
                            ($course['academic_year'] ?? '-') .
                            ' / Term ' .
                            ($course['term'] ?? '-')
                        );
                        ?>

                    </div>
                </div>

                <div class="col-md-3">
                    <div class="small text-muted">
                        Credit Hours
                    </div>

                    <div style="font-weight:700;">
                        <?php echo (int)($course['credit_hours'] ?? 0); ?>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="small text-muted">
                        Year of Study
                    </div>

                    <div style="font-weight:700;">
                        Year <?php echo (int)($course['year_of_study'] ?? 0); ?>
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- Analytics -->
    <div class="row g-3 mb-3">

        <div class="col-md-3">
            <div class="content-card p-3">

                <div style="font-size:24px;font-weight:700;">
                    <?php echo (int)$course['total_enrollments']; ?>
                </div>

                <div class="small text-muted">
                    Enrolled Students
                </div>

            </div>
        </div>

        <div class="col-md-3">
            <div class="content-card p-3">

                <div style="font-size:24px;font-weight:700;">
                    <?php echo (int)$course['total_lectures']; ?>
                </div>

                <div class="small text-muted">
                    Lectures
                </div>

            </div>
        </div>

        <div class="col-md-3">
            <div class="content-card p-3">

                <div style="font-size:24px;font-weight:700;">
                    <?php echo (int)$course['total_quizzes']; ?>
                </div>

                <div class="small text-muted">
                    Quizzes
                </div>

            </div>
        </div>

        <div class="col-md-3">
            <div class="content-card p-3">

                <div style="font-size:24px;font-weight:700;">
                    <?php echo (int)$course['total_assignments']; ?>
                </div>

                <div class="small text-muted">
                    Assignments
                </div>

            </div>
        </div>

    </div>

    <!-- Course Description -->
    <div class="content-card mb-3">

        <div class="card-header">
            <h5 class="mb-0">
                <i class="fas fa-align-left me-2"></i>
                Course Description
            </h5>
        </div>

        <div class="card-body">

            <?php if (!empty($course['description'])): ?>

                <div style="white-space:pre-wrap;">
                    <?php echo htmlspecialchars($course['description']); ?>
                </div>

            <?php else: ?>

                <div class="text-muted">
                    No description available.
                </div>

            <?php endif; ?>

        </div>

    </div>

    <!-- Recent Lectures -->
    <div class="content-card mb-3">

        <div class="card-header d-flex justify-content-between align-items-center">

            <h5 class="mb-0">
                <i class="fas fa-video me-2"></i>
                Recent Lectures
            </h5>

            <a href="lectures.php?course_id=<?php echo (int)$courseId; ?>"
               class="btn btn-sm btn-outline-primary">

                Manage

            </a>

        </div>

        <div class="card-body">

            <?php if (empty($lectures)): ?>

                <div class="text-muted">
                    No lectures created yet.
                </div>

            <?php else: ?>

                <div class="list-group list-group-flush">

                    <?php foreach ($lectures as $lecture): ?>

                        <div class="list-group-item px-0">

                            <div class="d-flex justify-content-between align-items-center">

                                <div>

                                    <strong>
                                        <?php echo htmlspecialchars($lecture['title']); ?>
                                    </strong>

                                </div>

                                <small class="text-muted">
                                    <?php echo htmlspecialchars($lecture['created_at']); ?>
                                </small>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </div>

    <!-- Recent Quizzes -->
    <div class="content-card mb-3">

        <div class="card-header d-flex justify-content-between align-items-center">

            <h5 class="mb-0">
                <i class="fas fa-question-circle me-2"></i>
                Recent Quizzes
            </h5>

            <a href="quizzes.php?course_id=<?php echo (int)$courseId; ?>"
               class="btn btn-sm btn-outline-primary">

                Manage

            </a>

        </div>

        <div class="card-body">

            <?php if (empty($quizzes)): ?>

                <div class="text-muted">
                    No quizzes created yet.
                </div>

            <?php else: ?>

                <div class="list-group list-group-flush">

                    <?php foreach ($quizzes as $quiz): ?>

                        <div class="list-group-item px-0">

                            <div class="d-flex justify-content-between align-items-center">

                                <div>

                                    <strong>
                                        <?php echo htmlspecialchars($quiz['title']); ?>
                                    </strong>

                                </div>

                                <small class="text-muted">
                                    <?php echo htmlspecialchars($quiz['created_at']); ?>
                                </small>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </div>

    <!-- Students -->
    <div class="content-card mb-3">

        <div class="card-header d-flex justify-content-between align-items-center">

            <h5 class="mb-0">
                <i class="fas fa-users me-2"></i>
                Enrolled Students
            </h5>

            <a href="unit_students.php?offering_id=<?php echo (int)$course['unit_offering_id']; ?>"
               class="btn btn-sm btn-outline-primary">

                View All

            </a>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-striped table-sm align-middle">

                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Status</th>
                            <th>Progress</th>
                            <th>Final Grade</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($students)): ?>

                        <tr>
                            <td colspan="4"
                                class="text-center text-muted py-4">

                                No students enrolled.

                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($students as $s): ?>

                            <?php
                            $studentName = trim(
                                ($s['first_name'] ?? '') . ' ' .
                                ($s['last_name'] ?? '')
                            );
                            ?>

                            <tr>

                                <td>

                                    <strong>
                                        <?php echo htmlspecialchars($studentName); ?>
                                    </strong>

                                    <br>

                                    <small class="text-muted">
                                        <?php echo htmlspecialchars($s['email']); ?>
                                    </small>

                                </td>

                                <td>

                                    <?php
                                    $status = $s['status'];
                                    $badge = 'secondary';

                                    if ($status === 'active') {
                                        $badge = 'primary';
                                    } elseif ($status === 'completed') {
                                        $badge = 'success';
                                    } elseif ($status === 'dropped') {
                                        $badge = 'danger';
                                    }
                                    ?>

                                    <span class="badge bg-<?php echo $badge; ?>">
                                        <?php echo ucfirst($status); ?>
                                    </span>

                                </td>

                                <td>
                                    <?php echo (float)$s['progress_percentage']; ?>%
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($s['final_grade'] ?? '-'); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<?php include 'includes/footer.php'; ?>