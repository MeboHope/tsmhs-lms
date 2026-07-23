<?php
// ══════════════════════════════════════════════════════════════
//  instructor/student_progress.php  –  Student Learning Progress Monitor
//  - Displays real-time completion tracking and grades across units
//  - Secure parameter lookups with anti-IDOR owner verification
//  - Features responsive progress bars and chronological dates
// ══════════════════════════════════════════════════════════════

$pageTitle = "Student Progress - TSMHS LMS";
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

if (!function_exists('cleanStr')) {
    function cleanStr($v): string { return trim((string)$v); }
}

// Enforce Access Control
requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$instructorId = (int)$user['id'];

// Retrieve selected Course ID
$selectedCourseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: ASSIGNED CLASSES & PROGRESS ROSTER
// ══════════════════════════════════════════════════════════════

// 1. Fetch assigned units classes
$stmt = $db->prepare("
    SELECT c.id AS course_id, c.title AS course_title, u.code AS unit_code
    FROM courses c
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC
");
$stmt->execute([$instructorId]);
$myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// If course selected, verify ownership and load student progress datasets
$courseDetails = null;
$progressRoster = [];

if ($selectedCourseId > 0) {
    // Verify ownership
    foreach ($myCourses as $mc) {
        if ((int)$mc['course_id'] === $selectedCourseId) {
            $courseDetails = $mc;
            break;
        }
    }

    if ($courseDetails) {
        // Fetch active enrolled students and their detailed progression metrics
        $stmt = $db->prepare("
            SELECT 
                e.id AS enrollment_id,
                e.progress_percentage,
                e.final_score,
                e.final_grade,
                e.status AS enroll_status,
                e.enrolled_at,
                e.started_at,
                e.completed_at,
                stud.first_name, 
                stud.last_name, 
                stud.email,
                s.admission_no,
                s.current_year
            FROM enrollments e
            JOIN users stud ON stud.id = e.student_id
            LEFT JOIN students s ON s.user_id = stud.id
            WHERE e.course_id = ? AND e.status != 'dropped'
            ORDER BY stud.first_name ASC
        ");
        $stmt->execute([$selectedCourseId]);
        $progressRoster = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $selectedCourseId = 0; // Reset if unauthorized
    }
}

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    
    <!-- CLASSROOM SELECTOR HEADER -->
    <div class="content-card mb-4">
        <div class="card-body">
            <div class="row align-items-center g-3">
                <div class="col-md-6">
                    <h5 class="mb-1" style="font-weight: 700; color: #1a202c;"><i class="fas fa-chart-line me-2"></i>Student Progress Monitor</h5>
                    <p class="text-muted small mb-0">Select an assigned class unit below to view student course completion metrics and learning pathways</p>
                </div>
                <div class="col-md-6 text-end">
                    <form method="GET" action="student_progress.php" class="d-inline-block text-start" style="min-width: 280px;">
                        <label class="form-label small text-muted font-weight-bold">Select Active Class Unit</label>
                        <select class="form-select form-select-sm" name="course_id" onchange="this.form.submit();">
                            <option value="">-- Choose Unit Class --</option>
                            <?php foreach ($myCourses as $mc): ?>
                                <option value="<?php echo $mc['course_id']; ?>" <?php echo $selectedCourseId === (int)$mc['course_id'] ? 'selected' : ''; ?>>[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <?php if ($selectedCourseId > 0 && $courseDetails): ?>

        <!-- ACTIVE ROSTER METRICS GRID -->
        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5><i class="fas fa-users me-2"></i>Class Progress Directory</h5>
                    <p class="text-muted small mb-0">Roster of student completion metrics for <strong><?php echo htmlspecialchars($courseDetails['course_title']); ?></strong></p>
                </div>
                <span class="badge bg-primary rounded-pill px-3 py-2" style="font-weight: 700;"><?php echo count($progressRoster); ?> Students Registered</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-custom table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Admission No</th>
                                <th>Student Name</th>
                                <th>Date Enrolled</th>
                                <th>Class Progress</th>
                                <th>First Accessed</th>
                                <th>Date Completed</th>
                                <th>Final Grade</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($progressRoster as $s): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-light text-dark font-monospace" style="border: 1px solid #cbd5e1;">
                                            <?php echo htmlspecialchars($s['admission_no'] ?? 'N/A'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <!-- Fixed: Safe string index extraction for PHP 8.x compatibility -->
                                            <div class="avatar" style="width: 32px; height: 32px; font-size: 0.8rem;">
                                                <?php echo strtoupper(substr($s['first_name'] ?? 'S', 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></strong>
                                                <small class="text-muted d-block" style="font-size:0.7rem;"><?php echo htmlspecialchars($s['email']); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($s['enrolled_at'])); ?></td>
                                    <td style="width: 200px;">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress" style="height: 6px; flex-grow: 1; background: #edf2f7; border-radius: 10px; overflow: hidden;">
                                                <div class="progress-bar bg-success" role="progressbar" 
                                                     style="width: <?php echo (float)$s['progress_percentage']; ?>%" 
                                                     aria-valuenow="<?php echo (float)$s['progress_percentage']; ?>" 
                                                     aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>
                                            <span class="small font-weight-bold text-muted"><?php echo (int)$s['progress_percentage']; ?>%</span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($s['started_at']): ?>
                                            <?php echo date('M d, Y', strtotime($s['started_at'])); ?>
                                        <?php else: ?>
                                            <span class="text-muted small">Not Started</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($s['completed_at']): ?>
                                            <span class="text-success" style="font-weight: 600;"><i class="fas fa-check-circle me-1"></i><?php echo date('M d, Y', strtotime($s['completed_at'])); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($s['final_grade']): ?>
                                            <span class="badge bg-success" style="font-weight: 700;"><?php echo htmlspecialchars($s['final_grade']); ?></span>
                                            <small class="text-muted d-block" style="font-size: 0.65rem;"><?php echo number_format($s['final_score'], 1); ?>%</small>
                                        <?php else: ?>
                                            <span class="text-muted small">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($s['enroll_status'] === 'completed'): ?>
                                            <span class="badge bg-success">Completed</span>
                                        <?php elseif ($s['enroll_status'] === 'active'): ?>
                                            <?php if ($s['started_at']): ?>
                                                <span class="badge bg-info">In Progress</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Unstarted</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-secondary"><?php echo ucfirst(htmlspecialchars($s['enroll_status'])); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php else: ?>

        <!-- EMPTY WORKSPACE PANEL -->
        <div class="content-card py-5">
            <div class="card-body text-center text-muted">
                <i class="fas fa-chart-line fa-4x mb-3" style="color: #cbd5e1;"></i>
                <h5>No Class Selected</h5>
                <p class="small">Choose one of your assigned unit classes from the dropdown selector in the top-right to view student progress reports.</p>
            </div>
        </div>

    <?php endif; ?>

</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>