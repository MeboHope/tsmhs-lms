<?php
// ══════════════════════════════════════════════════════════════
//  hod/unit_enrollments.php  –  Active Class Enrollments
//  Queries the live 'enrollments' table as the definitive record
//  of students taking units this semester.
// ══════════════════════════════════════════════════════════════

$pageTitle = "Active Unit Enrollments - TSMHS LMS";
require_once '../database.php';

session_start();

// ══════════════════════════════════════════════════════════════
//  AUTHENTICATION & IDENTITY HELPERS (FIXED: Added missing definitions)
// ══════════════════════════════════════════════════════════════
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

if (!function_exists('getCurrentUser')) {
    function getCurrentUser() {
        return [
            'id'         => $_SESSION['user_id'] ?? null,
            'username'   => $_SESSION['username'] ?? null,
            'email'      => $_SESSION['email'] ?? null,
            'first_name' => $_SESSION['first_name'] ?? null,
            'last_name'  => $_SESSION['last_name'] ?? null,
            'role'       => $_SESSION['role'] ?? null,
            'department' => $_SESSION['department'] ?? null
        ];
    }
}

// ══════════════════════════════════════════════════════════════
//  ROBUST DEPARTMENT RESOLVER
// ══════════════════════════════════════════════════════════════
function getHodDepartmentId(PDO $db, int $hodId): ?int {
    try {
        $s = $db->prepare("SELECT department_id FROM staff WHERE user_id = ? LIMIT 1");
        $s->execute([$hodId]);
        $d = $s->fetchColumn();
        if ($d) return (int)$d;
    } catch (Throwable $e) {}
    try {
        $s = $db->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
        $s->execute([$hodId]);
        $d = $s->fetchColumn();
        if ($d) return (int)$d;
    } catch (Throwable $e) {}
    return null;
}

// Enforce access control and establish connection
requireRole('HoD');
$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$hodId = (int)$user['id'];

$deptId = getHodDepartmentId($db, $hodId);
if (!$deptId) {
    die("Error: HoD not assigned to any department.");
}

// Fetch active semester
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;

// Query students registered for unit offerings inside HoD's department
$enrollments = [];
if ($currentSemesterId) {
    // Queries 'enrollments' & joins via 'courses' to fetch live semester classes
    $sql = "
        SELECT 
          e.id AS enrollment_id,
          e.status AS enroll_status,
          e.enrolled_at,
          u.code AS unit_code,
          u.title AS unit_title,
          stud.first_name AS stud_first, stud.last_name AS stud_last, stud.admission_no AS stud_adm,
          ins.first_name AS ins_first, ins.last_name AS ins_last,
          p.code AS programme_code
        FROM enrollments e
        JOIN courses c ON c.id = e.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        JOIN programmes p ON p.id = uo.programme_id
        JOIN users stud ON stud.id = e.student_id
        LEFT JOIN users ins ON ins.id = uo.instructor_id
        WHERE uo.semester_id = ? 
          AND p.department_id = ?
        ORDER BY u.code ASC, stud.first_name ASC
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$currentSemesterId, $deptId]);
    $enrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-clipboard-check me-2"></i>Unit Enrollments</h5>
                <p class="text-muted small mb-0">Track active student unit registrations, class lists, and assigned trainers for the current semester</p>
            </div>
            <div class="text-end">
                <span class="badge bg-light text-dark font-monospace" style="font-size: 0.8rem; border: 1px solid #cbd5e1;">
                    Semester: <?php echo $currentSem ? htmlspecialchars($currentSem['academic_year'] . ' - Term ' . $currentSem['term']) : 'None'; ?>
                </span>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-custom table-striped">
                    <thead>
                        <tr>
                            <th>Unit Offered</th>
                            <th>Student</th>
                            <th>Admission No</th>
                            <th>Programme</th>
                            <th>Course Instructor</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($enrollments as $e): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($e['unit_code']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($e['unit_title']); ?></small>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar" style="width: 30px; height: 30px; font-size: 0.75rem;">
                                            <?php echo strtoupper($e['stud_first'][0]); ?>
                                        </div>
                                        <span><?php echo htmlspecialchars($e['stud_first'] . ' ' . $e['stud_last']); ?></span>
                                    </div>
                                </td>
                                <td><span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($e['stud_adm']); ?></span></td>
                                <td><span class="text-primary font-weight-bold"><?php echo htmlspecialchars($e['programme_code']); ?></span></td>
                                <td>
                                    <?php if ($e['ins_first']): ?>
                                        <div class="small" style="font-weight: 500;">
                                            <i class="fas fa-user-md me-1 text-muted"></i>Dr. <?php echo htmlspecialchars($e['ins_first'] . ' ' . $e['ins_last']); ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-danger small" style="font-weight: 600;"><i class="fas fa-exclamation-triangle me-1"></i>Unassigned</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($e['enroll_status'] === 'active'): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php elseif ($e['enroll_status'] === 'completed'): ?>
                                        <span class="badge bg-info">Completed</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?php echo ucfirst(htmlspecialchars($e['enroll_status'])); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($enrollments)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No student registrations found for this semester inside your department's offerings.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>