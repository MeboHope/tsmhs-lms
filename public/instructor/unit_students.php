<?php
// ══════════════════════════════════════════════════════════════
//  instructor/unit_students.php – View Students in a Unit
//  - Secures classroom parameters against cross-user IDOR exploits
//  - Fetches dynamic student class rosters & real-time progress
//  - Features defensive HTML output and clean Bootstrap 5 metrics
// ══════════════════════════════════════════════════════════════

$pageTitle = "Unit Students - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() { 
    return isset($_SESSION['user_id']); 
}

// FIXED: Corrected relative path to prevent 404 loops inside nested folders
function requireLogin() { 
    if (!isLoggedIn()) { 
        header("Location: ../signin.php"); 
        exit(); 
    } 
}

// FIXED: Corrected relative path to prevent 404 loops inside nested folders
function requireRole($roles) { 
    requireLogin(); 
    if (!in_array($_SESSION['role'], (array)$roles)) { 
        header("Location: ../unauthorized.php"); 
        exit(); 
    } 
}

function getCurrentUser() { 
    return [
        'id'         => $_SESSION['user_id'] ?? null, 
        'username'   => $_SESSION['username'] ?? null, 
        'email'      => $_SESSION['email'] ?? null, 
        'first_name' => $_SESSION['first_name'] ?? null, 
        'last_name'  => $_SESSION['last_name']  ?? null, 
        'role'       => $_SESSION['role']       ?? null, 
        'department' => $_SESSION['department'] ?? null
    ]; 
}

requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$instructorId = (int)$user['id'];

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Retrieve and validate Unit Offering ID from GET parameter
$offeringId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($offeringId <= 0) {
    header("Location: my_units.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  IDOR PROTECTION: SECURE OWNERSHIP LOOKUP
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT uo.id, u.code AS unit_code, u.title AS unit_title, sem.academic_year, sem.term
    FROM unit_offerings uo
    JOIN units u ON u.id = uo.unit_id
    JOIN semesters sem ON sem.id = uo.semester_id
    WHERE uo.id = ? AND uo.instructor_id = ? AND uo.is_active = 1
    LIMIT 1
");
$stmt->execute([$offeringId, $instructorId]);
$offering = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$offering) {
    // Stop unauthorized requests and redirect safely
    header("Location: ../unauthorized.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH ENROLLED CLASS ROSTER
// ══════════════════════════════════════════════════════════════
$sql = "
    SELECT 
      e.id AS enrollment_id,
      e.status AS enroll_status,
      e.progress_percentage,
      e.final_score,
      e.final_grade,
      e.enrolled_at,
      stud.first_name, 
      stud.last_name, 
      stud.email,
      s.admission_no
    FROM enrollments e
    JOIN courses c ON c.id = e.course_id
    JOIN users stud ON stud.id = e.student_id
    LEFT JOIN students s ON s.user_id = stud.id
    WHERE c.unit_offering_id = ? AND stud.is_active = 1
    ORDER BY stud.first_name ASC
";
$stmt = $db->prepare($sql);
$stmt->execute([$offeringId]);
$roster = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    
    <!-- HEADER ROADMAP -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #1a202c;">Class Roster</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0" style="font-size: 0.85rem;">
                    <li class="breadcrumb-item"><a href="my_units.php" class="text-decoration-none">My Units</a></li>
                    <li class="breadcrumb-item"><a href="unit_detail.php?id=<?php echo $offeringId; ?>" class="text-decoration-none"><?php echo htmlspecialchars($offering['unit_code']); ?></a></li>
                    <li class="breadcrumb-item active" aria-current="page">Students</li>
                </ol>
            </nav>
        </div>
        <a href="unit_detail.php?id=<?php echo $offeringId; ?>" class="btn btn-outline-secondary d-flex align-items-center gap-2">
            <i class="fas fa-arrow-left"></i> Back to Classroom
        </a>
    </div>

    <!-- MAIN STUDENT DIRECTORY CARD -->
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-users me-2"></i>Active Student Registry</h5>
                <p class="text-muted small mb-0">Roster of students enrolled in <strong><?php echo htmlspecialchars($offering['unit_title']); ?></strong> for <?php echo htmlspecialchars($offering['academic_year'] . ' - Term ' . $offering['term']); ?></p>
            </div>
            <span class="badge bg-primary rounded-pill px-3 py-2" style="font-weight: 700;"><?php echo (int)count($roster); ?> Students Enrolled</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Admission No</th>
                            <th>Student Name</th>
                            <th>Email Address</th>
                            <th>Course Progress</th>
                            <th>Current Grade</th>
                            <th>Date Enrolled</th>
                            <th>Class Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roster as $s): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-light text-dark font-monospace" style="border: 1px solid #e2e8f0;">
                                        <?php echo htmlspecialchars($s['admission_no'] ?? 'N/A'); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <!-- Fixed: Safe string index extraction for PHP 8.x compatibility -->
                                        <div class="avatar" style="width: 32px; height: 32px; font-size: 0.8rem;">
                                            <?php echo strtoupper(substr($s['first_name'] ?? 'S', 0, 1)); ?>
                                        </div>
                                        <strong><?php echo htmlspecialchars(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')); ?></strong>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($s['email'] ?? ''); ?></td>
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
                                    <?php if ($s['final_grade']): ?>
                                        <span class="badge bg-success" style="font-weight: 700; font-size: 0.8rem;"><?php echo htmlspecialchars($s['final_grade']); ?></span>
                                        <small class="text-muted d-block" style="font-size: 0.7rem;"><?php echo number_format($s['final_score'], 1); ?>%</small>
                                    <?php else: ?>
                                        <span class="text-muted small">Not Graded</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($s['enrolled_at'])); ?></td>
                                <td>
                                    <?php if ($s['enroll_status'] === 'active'): ?>
                                        <span class="badge bg-success">In Progress</span>
                                    <?php elseif ($s['enroll_status'] === 'completed'): ?>
                                        <span class="badge bg-info">Completed</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?php echo ucfirst(htmlspecialchars($s['enroll_status'])); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($roster)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No student enrollments found inside this active unit class.</td>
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