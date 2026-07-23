<?php
// ══════════════════════════════════════════════════════════════
//  instructor/my_units.php
//  - Instructor Assigned Units (Current & Historical)
//  - Fully corrected paths, strict SQL grouping, and secure lookups
//  - Added: Direct shortcut links to class rosters and student progress reports
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Assigned Units - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested /instructor/ folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested /instructor/ folder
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

// Enforce Access Control
requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$instructorId = (int)$user['id'];

// --- CURRENT SEMESTER ---
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;

// ══════════════════════════════════════════════════════════════
//  FETCH INSTRUCTOR ASSIGNED OFFERINGS
// ══════════════════════════════════════════════════════════════

// 1. Current Active Offerings (This Semester)
$activeUnits = [];
if ($currentSemesterId) {
    $stmt = $db->prepare("
        SELECT 
          uo.id AS offering_id,
          c.id AS course_id, -- FIXED: Resolved core course ID mapping
          u.code AS unit_code,
          u.title AS unit_title,
          u.credit_hours,
          p.code AS programme_code,
          p.title AS programme_title,
          (SELECT COUNT(e.id) FROM enrollments e WHERE e.course_id = c.id) AS student_count
        FROM unit_offerings uo
        JOIN courses c ON c.unit_offering_id = uo.id
        JOIN units u ON u.id = uo.unit_id
        JOIN programmes p ON p.id = uo.programme_id
        WHERE uo.instructor_id = ? 
          AND uo.semester_id = ? 
          AND uo.is_active = 1
        ORDER BY u.code ASC
    ");
    $stmt->execute([$instructorId, $currentSemesterId]);
    $activeUnits = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// 2. Historical Offerings (Past Semesters)
$historicalUnits = [];
$histSql = "
    SELECT 
      uo.id AS offering_id,
      c.id AS course_id, -- FIXED: Resolved core course ID mapping
      u.code AS unit_code,
      u.title AS unit_title,
      u.credit_hours,
      p.code AS programme_code,
      p.title AS programme_title,
      sem.academic_year,
      sem.term,
      (SELECT COUNT(e.id) FROM enrollments e WHERE e.course_id = c.id) AS student_count
    FROM unit_offerings uo
    JOIN courses c ON c.unit_offering_id = uo.id
    JOIN units u ON u.id = uo.unit_id
    JOIN programmes p ON p.id = uo.programme_id
    JOIN semesters sem ON sem.id = uo.semester_id
    WHERE uo.instructor_id = ? 
      AND (uo.semester_id != ? OR ? IS NULL)
      AND uo.is_active = 1
    ORDER BY sem.start_date DESC, u.code ASC
";
$stmt = $db->prepare($histSql);
$stmt->execute([$instructorId, $currentSemesterId, $currentSemesterId]);
$historicalUnits = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    
    <!-- CURRENT SEMESTER UNITS CARD -->
    <div class="content-card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-book-medical me-2"></i>Active Teaching Load</h5>
                <p class="text-muted small mb-0">Units assigned to you for instruction in the current active semester</p>
            </div>
            <div class="text-end">
                <span class="badge bg-light text-primary font-monospace" style="font-size: 0.8rem; border: 1px solid #cbd5e1;">
                    Semester: <?php echo $currentSem ? htmlspecialchars($currentSem['academic_year'] . ' - Term ' . $currentSem['term']) : 'Not Set'; ?>
                </span>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Unit Code</th>
                            <th>Unit Title</th>
                            <th>Programme</th>
                            <th>Credit Hours</th>
                            <th>Enrolled Students</th>
                            <th class="text-end" style="width: 280px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activeUnits as $u): ?>
                            <tr>
                                <td><span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($u['unit_code']); ?></span></td>
                                <td><strong><?php echo htmlspecialchars($u['unit_title']); ?></strong></td>
                                <td><span class="text-primary font-weight-bold">[<?php echo htmlspecialchars($u['programme_code']); ?>]</span> <?php echo htmlspecialchars($u['programme_title']); ?></td>
                                <td><?php echo (int)$u['credit_hours']; ?> Hrs</td>
                                <td>
                                    <?php if ($u['student_count'] > 0): ?>
                                        <span class="badge bg-primary" style="font-weight: 700;"><?php echo (int)$u['student_count']; ?> Students</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Empty Class</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <!-- FIXED: Dynamic action layout containing direct links to Roster & Progress trackers -->
                                    <div class="d-flex justify-content-end gap-2">
                                        <a href="student_progress.php?course_id=<?php echo $u['course_id']; ?>" class="btn btn-sm btn-outline-success" title="View Student Learning Progress">
                                            <i class="fas fa-chart-line"></i> Progress
                                        </a>
                                        <a href="unit_students.php?id=<?php echo $u['offering_id']; ?>" class="btn btn-sm btn-outline-primary" title="View Enrolled Student Roster">
                                            <i class="fas fa-users"></i> Roster
                                        </a>
                                        <a href="unit_detail.php?id=<?php echo $u['offering_id']; ?>" class="btn btn-sm btn-primary">
                                            <i class="fas fa-chalkboard-teacher"></i> Classroom
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($activeUnits)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No active unit offerings have been allocated to you for this semester.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- HISTORICAL UNITS CARD -->
    <div class="content-card">
        <div class="card-header">
            <div>
                <h5><i class="fas fa-history me-2"></i>Historical Teaching Load</h5>
                <p class="text-muted small mb-0">Record of classes and instruction history you managed in past semesters</p>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Academic Year / Term</th>
                            <th>Unit Code</th>
                            <th>Unit Title</th>
                            <th>Programme</th>
                            <th>Students Taught</th>
                            <th class="text-end" style="width: 280px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historicalUnits as $h): ?>
                            <tr>
                                <td><strong class="text-secondary"><?php echo htmlspecialchars($h['academic_year'] . ' - Term ' . $h['term']); ?></strong></td>
                                <td><span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($h['unit_code']); ?></span></td>
                                <td><?php echo htmlspecialchars($h['unit_title']); ?></td>
                                <td><span class="text-muted small">[<?php echo htmlspecialchars($h['programme_code']); ?>] <?php echo htmlspecialchars($h['programme_title']); ?></span></td>
                                <td><?php echo (int)$h['student_count']; ?> Students</td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <a href="student_progress.php?course_id=<?php echo $h['course_id']; ?>" class="btn btn-sm btn-outline-success" title="View Student Learning Progress">
                                            <i class="fas fa-chart-line"></i> Progress
                                        </a>
                                        <a href="unit_students.php?id=<?php echo $h['offering_id']; ?>" class="btn btn-sm btn-outline-primary" title="View Student Roster">
                                            <i class="fas fa-users"></i> Roster
                                        </a>
                                        <a href="unit_detail.php?id=<?php echo $h['offering_id']; ?>" class="btn btn-sm btn-outline-secondary">
                                            <i class="fas fa-archive"></i> Archive
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($historicalUnits)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No archived classes found on your record history.</td>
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