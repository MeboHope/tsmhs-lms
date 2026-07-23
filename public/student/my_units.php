<?php
// ══════════════════════════════════════════════════════════════
//  student/my_units.php
//  - Student's Registered Units Workspace (Current & Archived)
//  - Dynamic visual progress trackers and final grade indicators
//  - Fully corrected subfolder redirect paths and local includes
//  - Redesigned into a high-class, responsive SaaS card grid
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Registered Units - TSMHS LMS";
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

// Enforce Access Control
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// Retrieve Active Current Semester
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH ACTIVE & ARCHIVED ENROLLMENTS
// ══════════════════════════════════════════════════════════════

// 1. Current Semester Registered Units
$activeEnrollments = [];
if ($currentSemesterId) {
    $stmt = $db->prepare("
        SELECT 
          e.id AS enrollment_id,
          e.progress_percentage,
          e.final_score,
          e.final_grade,
          e.status AS enroll_status,
          e.enrolled_at,
          u.code AS unit_code,
          u.title AS unit_title,
          u.credit_hours,
          c.id AS course_id,
          CONCAT(ins.first_name, ' ', ins.last_name) AS instructor_name
        FROM enrollments e
        JOIN courses c ON c.id = e.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        LEFT JOIN users ins ON ins.id = uo.instructor_id
        WHERE e.student_id = ? 
          AND uo.semester_id = ? 
          AND e.status != 'dropped'
        ORDER BY u.code ASC
    ");
    $stmt->execute([$studentId, $currentSemesterId]);
    $activeEnrollments = $fetchAll = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// 2. Archived / Past Semesters Registered Units
$historicalEnrollments = [];
$histSql = "
    SELECT 
      e.id AS enrollment_id,
      e.progress_percentage,
      e.final_score,
      e.final_grade,
      e.status AS enroll_status,
      e.enrolled_at,
      u.code AS unit_code,
      u.title AS unit_title,
      u.credit_hours,
      c.id AS course_id,
      sem.academic_year,
      sem.term,
      CONCAT(ins.first_name, ' ', ins.last_name) AS instructor_name
    FROM enrollments e
    JOIN courses c ON c.id = e.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    JOIN semesters sem ON sem.id = uo.semester_id
    LEFT JOIN users ins ON ins.id = uo.instructor_id
    WHERE e.student_id = ? 
      AND (uo.semester_id != ? OR ? IS NULL)
      AND e.status != 'dropped'
    ORDER BY sem.start_date DESC, u.code ASC
";
$stmt = $db->prepare($histSql);
$stmt->execute([$studentId, $currentSemesterId, $currentSemesterId]);
$historicalEnrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Local Student Layout Components (sidebar & topbar)
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.student-portal-body { background: #f8fafc; min-height: 100vh; }
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); overflow: hidden; }
.premium-card:hover { transform: translateY(-4px); box-shadow: 0 16px 24px rgba(0,0,0,0.04); }

/* Classroom Cards */
.classroom-grid-card { border-radius: 18px; border: 1px solid #e2e8f0; background: #ffffff; padding: 24px; height: 100%; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
.classroom-grid-card:hover { transform: translateY(-4px); border-color: #4f46e5; box-shadow: 0 16px 24px rgba(79, 70, 229, 0.05); }
.classroom-grid-thumb { height: 130px; background: linear-gradient(135deg, #eef2f6, #fff); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 3.2rem; color: #4f46e5; margin-bottom: 18px; border: 1px solid #edf2f7; }

/* Custom Progress Meter */
.premium-progress-bar { height: 6px; background: #f1f5f9; border-radius: 100px; overflow: hidden; }
.premium-progress-fill { height: 100%; border-radius: 100px; transition: width 0.8s ease-in-out; }
</style>

<div class="student-portal-body content-area">

    <!-- PAGE ACTION HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #0f172a;">My Registered Units Workspace</h4>
            <p class="text-muted small mb-0">Browse through your currently assigned classes and past academic archive history</p>
        </div>
        <div class="text-end">
            <span class="badge bg-light text-primary font-monospace" style="font-size:0.85rem; border:1px solid #cbd5e1; font-weight:700; padding: 8px 16px; border-radius: 8px;">
                Semester: <?php echo $currentSem ? htmlspecialchars($currentSem['academic_year'] . ' - Term ' . $currentSem['term']) : 'Not Set'; ?>
            </span>
        </div>
    </div>

    <!-- SECTION 1: CURRENT ACTIVE REGISTERED UNITS -->
    <div class="premium-card p-4 mb-4">
        <h5 class="mb-3" style="font-weight: 700; color:#0f172a;"><i class="fas fa-book-reader me-2 text-indigo"></i>Active Classes This Semester</h5>
        
        <div class="row g-4">
            <?php foreach ($activeEnrollments as $ae): ?>
                <div class="col-lg-4 col-md-6">
                    <div class="classroom-grid-card">
                        <div>
                            <!-- Classroom Image Thumbnail -->
                            <div class="classroom-grid-thumb"><i class="fas fa-book-medical"></i></div>
                            <span class="badge bg-light text-primary font-monospace mb-2" style="border: 1px solid #cbd5e1;"><?php echo htmlspecialchars($ae['unit_code']); ?></span>
                            <h6 style="font-weight: 700; color: #1e293b; font-size:1.05rem;"><?php echo htmlspecialchars($ae['unit_title']); ?></h6>
                            <span class="text-muted d-block mb-3" style="font-size:0.78rem;"><i class="fas fa-user-md me-1 text-primary"></i>Trainer: Dr. <?php echo htmlspecialchars($ae['instructor_name'] ?? 'Not Assigned'); ?></span>
                        </div>

                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-1.5" style="font-size: 0.78rem;">
                                <span class="text-muted">Class Progress</span>
                                <strong class="text-success"><?php echo (int)$ae['progress_percentage']; ?>%</strong>
                            </div>
                            <div class="premium-progress-bar mb-3">
                                <div class="premium-progress-fill bg-success" style="width: <?php echo (float)$ae['progress_percentage']; ?>%"></div>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center border-top pt-3">
                                <div>
                                    <?php if ($ae['final_grade']): ?>
                                        <span class="badge bg-success" style="font-size:0.75rem; font-weight:700; padding:6px 10px;">Grade: <?php echo htmlspecialchars($ae['final_grade']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <a href="course.php?id=<?php echo $ae['course_id']; ?>" class="btn btn-sm btn-primary px-3 rounded-pill" style="font-weight: 700; font-size:0.75rem;">Enter Classroom</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if (empty($activeEnrollments)): ?>
                <div class="col-12 text-center text-muted py-5">
                    <i class="fas fa-calendar-times fa-3x mb-3" style="color: #cbd5e1;"></i>
                    <h5>No Active Registered Units</h5>
                    <p class="small">You have not registered for any active classes inside the current semester yet.</p>
                    <a href="unit_registration.php" class="btn btn-primary btn-sm mt-2 rounded-pill fw-bold">Register Now</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- SECTION 2: ARCHIVED/PAST CLASSES (Premium Table UI) -->
    <div class="premium-card p-4">
        <h5 class="mb-3" style="font-weight: 700; color:#0f172a;"><i class="fas fa-history me-2 text-secondary"></i>My Registered Units Archive</h5>
        <div class="table-responsive">
            <table class="table table-custom table-striped align-middle mb-0">
                <thead>
                    <tr>
                        <th>Academic Year / Term</th>
                        <th>Unit Code</th>
                        <th>Unit Title</th>
                        <th>Course Instructor</th>
                        <th>Syllabus Progress</th>
                        <th>Final Grade</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historicalEnrollments as $he): ?>
                        <tr>
                            <td><strong class="text-secondary"><?php echo htmlspecialchars($he['academic_year'] . ' - Term ' . $he['term']); ?></strong></td>
                            <td><span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($he['unit_code']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($he['unit_title']); ?></strong></td>
                            <td>
                                <?php if ($he['instructor_name']): ?>
                                    <span class="small text-muted"><i class="fas fa-user-md me-1"></i>Dr. <?php echo htmlspecialchars($he['instructor_name']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                            <td>Completed (<?php echo (int)$he['progress_percentage']; ?>%)</td>
                            <td>
                                <?php if ($he['final_grade']): ?>
                                    <span class="badge bg-secondary" style="font-weight:700;"><?php echo htmlspecialchars($he['final_grade']); ?></span>
                                    <small class="text-muted d-block" style="font-size: 0.65rem;"><?php echo number_format($he['final_score'], 1); ?>%</small>
                                <?php else: ?>
                                    <span class="text-muted small">Not Graded</span>
                                <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="course.php?id=<?php echo $he['course_id']; ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3" style="font-size: 0.72rem; font-weight:700;">
                                        <i class="fas fa-archive me-1"></i> View Archive
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($historicalEnrollments)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No archived classes found on your academic history.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
    </div>

</div>

<?php 
// Include local student footer
include 'includes/footer.php'; 
?>