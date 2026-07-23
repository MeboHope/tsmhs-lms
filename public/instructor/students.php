<?php
// ══════════════════════════════════════════════════════════════
//  instructor/students.php  –  My Enrolled Students Directory
//  - Displays a directory of students currently taking the instructor's units
//  - Advanced class filtering with dynamic multi-unit aggregation
//  - Fully secured against cross-instructor data exposure (Anti-IDOR)
//  - Added: Direct shortcut links to student progress trackers
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Students - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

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

if (!function_exists('cleanStr')) {
    function cleanStr($v): string { return trim((string)$v); }
}

// Enforce Access Control
requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$instructorId = (int)$user['id'];

// Retrieve selected Course ID filter
$selectedCourseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: ASSIGNED UNITS & ACTIVE SEMESTER
// ══════════════════════════════════════════════════════════════

// 1. Fetch current active semester
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;

// 2. Fetch assigned units classes
$stmt = $db->prepare("
    SELECT c.id AS course_id, c.title AS course_title, u.code AS unit_code
    FROM courses c
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE c.instructor_id = ? AND uo.semester_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC
");
$stmt->execute([$instructorId, $currentSemesterId]);
$myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Validate selected filter belongs to this instructor (Anti-IDOR)
$courseDetails = null;
if ($selectedCourseId > 0) {
    foreach ($myCourses as $mc) {
        if ((int)$mc['course_id'] === $selectedCourseId) {
            $courseDetails = $mc;
            break;
        }
    }
    if (!$courseDetails) {
        $selectedCourseId = 0; // Reset on unauthorized parameter bypass
    }
}

// 3. Fetch student roster based on selected filter
$roster = [];
if ($currentSemesterId) {
    $sql = "
        SELECT DISTINCT
          stud.id AS student_id,
          stud.first_name,
          stud.last_name,
          stud.email,
          stud.phone,
          s.admission_no,
          p.code AS programme_code,
          p.title AS programme_title,
          s.current_year,
          -- Advanced GROUP_CONCAT to aggregate all units this student takes under this instructor
          (
              SELECT GROUP_CONCAT(CONCAT(un.code, ' - ', un.title) SEPARATOR '||')
              FROM enrollments e2
              JOIN courses c2 ON c2.id = e2.course_id
              JOIN unit_offerings uo2 ON uo2.id = c2.unit_offering_id
              JOIN units un ON un.id = uo2.unit_id
              WHERE e2.student_id = stud.id 
                AND c2.instructor_id = ? 
                AND uo2.semester_id = ? 
                AND e2.status = 'active'
          ) AS assigned_units
        FROM enrollments e
        JOIN courses c ON c.id = e.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        JOIN users stud ON stud.id = e.student_id
        JOIN students s ON s.user_id = stud.id
        JOIN programmes p ON p.id = s.programme_id
        WHERE c.instructor_id = ?
          AND uo.semester_id = ?
          AND e.status = 'active'
          AND uo.is_active = 1
          AND (? = 0 OR c.id = ?)
        ORDER BY stud.first_name ASC
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([
        $instructorId, $currentSemesterId, 
        $instructorId, $currentSemesterId,
        $selectedCourseId, $selectedCourseId
    ]);
    $roster = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    
    <!-- DIRECTORY SELECTOR HEADER -->
    <div class="content-card mb-4">
        <div class="card-body">
            <div class="row align-items-center g-3">
                <div class="col-md-6">
                    <h5 class="mb-1" style="font-weight: 700; color: #1a202c;"><i class="fas fa-user-graduate me-2"></i>Students Directory</h5>
                    <p class="text-muted small mb-0">Browse student profiles, departments, and active unit rosters inside your assigned classes</p>
                </div>
                <div class="col-md-6 text-end">
                    <form method="GET" action="students.php" class="d-inline-block text-start" style="min-width: 280px;">
                        <label class="form-label small text-muted font-weight-bold">Filter By Class Unit</label>
                        <select class="form-select form-select-sm" name="course_id" onchange="this.form.submit();">
                            <option value="0">All My Classes (Consolidated)</option>
                            <?php foreach ($myCourses as $mc): ?>
                                <option value="<?php echo $mc['course_id']; ?>" <?php echo $selectedCourseId === (int)$mc['course_id'] ? 'selected' : ''; ?>>[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- MAIN STUDENT DIRECTORY CARD -->
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-users me-2"></i>Active Student Registry</h5>
                <p class="text-muted small mb-0">
                    <?php if ($selectedCourseId > 0 && $courseDetails): ?>
                        Roster of students registered in <strong><?php echo htmlspecialchars($courseDetails['course_title']); ?></strong>
                    <?php else: ?>
                        Roster of all unique students enrolled across all units assigned to you
                    <?php endif; ?>
                </p>
            </div>
            
            <div class="text-end d-flex gap-2">
                <!-- FIXED: Added quick shortcut link to Student Progress report card -->
                <?php if ($selectedCourseId > 0): ?>
                    <a href="student_progress.php?course_id=<?php echo $selectedCourseId; ?>" class="btn btn-sm btn-outline-success">
                        <i class="fas fa-chart-line me-1"></i> View Class Progress
                    </a>
                <?php endif; ?>
                <span class="badge bg-primary rounded-pill px-3 py-2" style="font-weight:700;"><?php echo (int)count($roster); ?> Active Students</span>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Admission No</th>
                            <th>Student Name</th>
                            <th>Email Address</th>
                            <th>Contact Phone</th>
                            <th>Major Programme</th>
                            <th>Study Track</th>
                            <th>Assigned Classes Taught By You</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roster as $s): 
                            $assignedClassesList = !empty($s['assigned_units']) ? explode('||', $s['assigned_units']) : [];
                        ?>
                            <tr>
                                <td>
                                    <span class="badge bg-light text-dark font-monospace" style="border: 1px solid #cbd5e1;">
                                        <?php echo htmlspecialchars($s['admission_no'] ?? 'N/A'); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar" style="width: 32px; height: 32px; font-size: 0.8rem;">
                                            <?php echo strtoupper(substr($s['first_name'] ?? 'S', 0, 1)); ?>
                                        </div>
                                        <strong><?php echo htmlspecialchars(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')); ?></strong>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($s['email'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($s['phone'] ?? 'N/A'); ?></td>
                                <td>
                                    <span class="text-primary font-weight-bold">[<?php echo htmlspecialchars($s['programme_code']); ?>]</span>
                                    <small class="text-muted d-block" style="font-size: 0.72rem;"><?php echo htmlspecialchars($s['programme_title']); ?></small>
                                </td>
                                <td>Year <?php echo (int)$s['current_year']; ?></td>
                                <td>
                                    <?php if (empty($assignedClassesList)): ?>
                                        <span class="text-muted small">None assigned</span>
                                    <?php else: ?>
                                        <?php foreach ($assignedClassesList as $ac): ?>
                                            <div class="small" style="font-weight: 500;">
                                                <i class="fas fa-book-medical text-muted me-1"></i> <?php echo htmlspecialchars($ac); ?>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($roster)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No student enrollments found inside your assigned units classes.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>