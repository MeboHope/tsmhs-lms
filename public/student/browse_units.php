<?php
// ══════════════════════════════════════════════════════════════
//  student/browse_units.php  –  Assigned Curriculum Units Catalog (PREMIUM THEME)
//  - Displays a directory of all course units registered under the student's program
//  - Tracks student completion progress and overall final grading statuses
//  - Secure parameters, local inclusions, and fluid grid alignments
//  - Redirects to student's active unit classroom (course.php) if enrolled
// ══════════════════════════════════════════════════════════════

$pageTitle = "Browse Units - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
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

// Retrieve Student's major programme mappings
$stmt = $db->prepare("
    SELECT s.programme_id, p.code AS programme_code, p.title AS programme_title
    FROM students s
    JOIN programmes p ON p.id = s.programme_id
    WHERE s.user_id = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$studentProfile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$studentProfile) {
    die("Error: Student academic mapping not found.");
}

$programmeId = (int)$studentProfile['programme_id'];

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH ALL CURRICULUM CATALOG UNITS & ENROLLMENT STATES
// ══════════════════════════════════════════════════════════════
$sql = "
    SELECT 
      u.id AS unit_id,
      u.code AS unit_code,
      u.title AS unit_title,
      u.credit_hours,
      u.description AS unit_desc,
      curr.year_of_study,
      curr.term,
      curr.unit_type,
      -- Fetch the course ID linked to this unit if actively offered
      c.id AS course_id,
      -- Check enrollment status
      (SELECT status FROM enrollments WHERE course_id = c.id AND student_id = ?) AS enroll_status,
      (SELECT progress_percentage FROM enrollments WHERE course_id = c.id AND student_id = ?) AS progress,
      (SELECT final_grade FROM enrollments WHERE course_id = c.id AND student_id = ?) AS final_grade,
      CONCAT(ins.first_name, ' ', ins.last_name) AS instructor_name
    FROM curriculum curr
    JOIN units u ON u.id = curr.unit_id
    LEFT JOIN unit_offerings uo ON uo.unit_id = u.id AND uo.is_active = 1
    LEFT JOIN courses c ON c.unit_offering_id = uo.id
    LEFT JOIN users ins ON ins.id = uo.instructor_id
    WHERE curr.programme_id = ?
    ORDER BY curr.year_of_study ASC, curr.term ASC, u.code ASC
";
$stmt = $db->prepare($sql);
$stmt->execute([$studentId, $studentId, $studentId, $programmeId]);
$catalogUnits = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.student-portal-body { background: #f8fafc; min-height: 100vh; }
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s ease; overflow: hidden; }
.premium-card:hover { transform: translateY(-4px); box-shadow: 0 16px 24px rgba(0,0,0,0.04); }

/* Card Grids Layout */
.unit-catalog-card { border-radius: 18px; border: 1px solid #e2e8f0; background: #ffffff; padding: 24px; height: 100%; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.3s ease; }
.unit-catalog-card:hover { border-color: #4f46e5; box-shadow: 0 16px 24px rgba(79, 70, 229, 0.05); transform: translateY(-4px); }
.unit-catalog-thumb { height: 120px; background: linear-gradient(135deg, #f1f5f9, #ffffff); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 3rem; color: #4f46e5; margin-bottom: 16px; border: 1px solid #edf2f7; }

/* Custom Progress Bar */
.premium-progress-bar { height: 6px; background: #f1f5f9; border-radius: 100px; overflow: hidden; }
.premium-progress-fill { height: 100%; border-radius: 100px; transition: width 0.8s ease; }
</style>

<div class="student-portal-body content-area">

    <!-- PAGE HEADER -->
    <div class="mb-4">
        <h4 class="mb-1" style="font-weight: 700; color: #0f172a;"><i class="fas fa-search me-2 text-indigo"></i>My Curriculum Units Catalog</h4>
        <p class="text-muted small mb-0">Browse through your complete program syllabus catalog, current registration requirements, and completed grades</p>
    </div>

    <!-- MAIN CATALOG GRID -->
    <div class="row g-4">
        <?php foreach ($catalogUnits as $u): 
            $status = $u['enroll_status']; // 'active', 'completed', etc.
            $stage = $u['year_of_study'] . '.' . $u['term'];
            $isAssignedClass = ($u['course_id'] !== null);
        ?>
            <div class="col-lg-4 col-md-6">
                <div class="unit-catalog-card">
                    <div>
                        <!-- Unit Icon representation -->
                        <div class="unit-catalog-thumb"><i class="fas fa-book-medical"></i></div>
                        
                        <div class="d-flex justify-content-between align-items-baseline mb-2 flex-wrap gap-1">
                            <span class="badge bg-light text-primary font-monospace border" style="border-radius: 6px; padding: 4px 8px; font-size:0.7rem; font-weight:700;"><?php echo htmlspecialchars($u['unit_code']); ?></span>
                            <span class="badge bg-indigo-light text-indigo font-weight-bold" style="background:#e0e7ff; color:#4f46e5; font-size:0.65rem; border-radius: 6px; padding: 4px 8px;">STAGE <?php echo $stage; ?></span>
                        </div>

                        <h6 style="font-weight: 700; color: #1e293b; font-size: 1.05rem;" class="mb-1"><?php echo htmlspecialchars($u['unit_title']); ?></h6>
                        <span class="text-muted d-block small mb-3"><i class="fas fa-user-md me-1 text-primary"></i>Trainer: Dr. <?php echo htmlspecialchars($u['instructor_name'] ?? 'Not Assigned'); ?></span>
                        <p class="text-muted small mb-4" style="line-height:1.4; display:-webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars($u['unit_desc'] ?? 'No syllabus catalog description has been uploaded for this curriculum unit.'); ?></p>
                    </div>

                    <div>
                        <!-- Progress Tracking block if actively enrolled -->
                        <?php if ($status === 'active' || $status === 'completed'): ?>
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1.5" style="font-size: 0.78rem;">
                                    <span class="text-muted">My Unit Progress</span>
                                    <strong class="text-success"><?php echo (int)$u['progress']; ?>%</strong>
                                </div>
                                <div class="premium-progress-bar">
                                    <div class="premium-progress-fill bg-success" style="width: <?php echo (float)$u['progress']; ?>%"></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between align-items-center border-top pt-3">
                            <div>
                                <?php if ($status === 'completed'): ?>
                                    <span class="badge bg-success" style="padding:6px 10px; font-size:0.75rem;">Grade: <?php echo htmlspecialchars($u['final_grade']); ?></span>
                                <?php elseif ($status === 'active'): ?>
                                    <span class="badge bg-primary-light text-primary" style="background:#e0f2fe; color:#0369a1; padding:6px 10px; font-size:0.75rem;">Enrolled</span>
                                <?php else: ?>
                                    <?php if ($isAssignedClass): ?>
                                        <span class="badge bg-light text-dark border" style="padding:6px 10px; font-size:0.75rem;">Offered (Available)</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border" style="padding:6px 10px; font-size:0.75rem;">Unscheduled</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <!-- Contextual Action Buttons -->
                            <?php if ($status === 'active' || $status === 'completed'): ?>
                                <a href="course.php?id=<?php echo $u['course_id']; ?>" class="btn btn-sm btn-primary px-3 rounded-pill" style="font-weight: 700; font-size: 0.75rem;">
                                    <i class="fas fa-door-open me-1"></i> Classroom
                                </a>
                            <?php else: ?>
                                <?php if ($isAssignedClass): ?>
                                    <a href="unit_registration.php" class="btn btn-sm btn-outline-primary px-3 rounded-pill font-weight-bold" style="font-size:0.75rem;">
                                        <i class="fas fa-clipboard-list me-1"></i> Register
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-sm btn-outline-secondary px-3 rounded-pill" disabled style="font-size:0.75rem; font-weight:700;">Locked</button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>