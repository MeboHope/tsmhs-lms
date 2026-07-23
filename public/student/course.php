<?php
// ══════════════════════════════════════════════════════════════
//  student/course.php  –  My Active Classroom Hub (PREMIUM THEME)
//  - Complete student classroom view organizing weekly curriculum
//  - Sequenced lectures grouped by modules
//  - Classroom access restricted to active enrollments (Anti-IDOR)
//  - Features tabbed panels for lectures, materials, quizzes, and labs
//  - FIXED: Redirects to browse_units.php if enrollment check fails
//  - Quizzes tab has been completely modified to link directly to take_quiz.php with correct styling
//  - FIXED: Local includes mapping for student folder configurations
//  - FIXED: Action labels set to exactly "Take Quiz" and "Repeat Quiz"
// ══════════════════════════════════════════════════════════════

$pageTitle = "Classroom - TSMHS LMS";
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

// Retrieve and validate Course ID
$courseId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($courseId <= 0) {
    header("Location: dashboard.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  IDOR PROTECTION: VERIFY STUDENT ENROLLMENT
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("SELECT * FROM enrollments WHERE course_id = ? AND student_id = ? AND status = 'active' LIMIT 1");
$stmt->execute([$courseId, $studentId]);
$enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$enrollment) {
    header("Location: browse_units.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: RETRIEVE COURSE, UNIT, & INSTRUCTOR INFOS
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT c.id, c.title AS course_title, u.code AS unit_code, u.title AS unit_title, 
           CONCAT(ins.first_name, ' ', ins.last_name) AS instructor_name, ins.email AS instructor_email
    FROM courses c
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    LEFT JOIN users ins ON ins.id = uo.instructor_id
    WHERE c.id = ? AND uo.is_active = 1
    LIMIT 1
");
$stmt->execute([$courseId]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    die("Error: Classroom structure not found.");
}

// 1. Fetch Course Modules
$stmt = $db->prepare("SELECT * FROM course_modules WHERE course_id = ? AND is_published = 1 ORDER BY sort_order ASC, id ASC");
$stmt->execute([$courseId]);
$modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch Lectures (and group them dynamically in memory)
$stmt = $db->prepare("SELECT * FROM lectures WHERE course_id = ? AND is_published = 1 ORDER BY sort_order ASC, id ASC");
$stmt->execute([$courseId]);
$lecturesList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$lecturesByModule = [];
$unassignedLectures = [];
foreach ($lecturesList as $l) {
    if ($l['module_id']) {
        $lecturesByModule[$l['module_id']][] = $l;
    } else {
        $unassignedLectures[] = $l;
    }
}

// 3. Fetch Course Materials (Files)
$stmt = $db->prepare("SELECT * FROM course_materials WHERE course_id = ? ORDER BY uploaded_at DESC");
$stmt->execute([$courseId]);
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Helper to format file sizes cleanly
function formatFileSize(?int $bytes): string {
    if ($bytes === null || $bytes <= 0) return '0 Bytes';
    $units = ['Bytes', 'KB', 'MB', 'GB'];
    $pow = floor(log($bytes) / log(1024));
    return round($bytes / pow(1024, $pow), 2) . ' ' . $units[$pow];
}

// 4. Fetch Quizzes (With active attempt metrics and high scores)
$stmt = $db->prepare("
    SELECT q.*, 
           (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) AS question_count,
           (SELECT COUNT(*) FROM quiz_submissions WHERE quiz_id = q.id AND student_id = ? AND status != 'in_progress') AS attempt_count,
           (SELECT MAX(score) FROM quiz_submissions WHERE quiz_id = q.id AND student_id = ? AND status IN ('submitted', 'graded')) AS high_score
    FROM quizzes q 
    WHERE q.course_id = ? AND q.is_published = 1 
    ORDER BY q.created_at DESC
");
$stmt->execute([$studentId, $studentId, $courseId]);
$quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 5. Fetch Case Studies
$stmt = $db->prepare("SELECT * FROM case_studies WHERE course_id = ? AND is_published = 1 ORDER BY created_at DESC");
$stmt->execute([$courseId]);
$cases = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 6. Fetch Virtual Labs
$stmt = $db->prepare("SELECT * FROM virtual_labs WHERE course_id = ? AND is_published = 1 ORDER BY created_at DESC");
$stmt->execute([$courseId]);
$labs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 7. Fetch Classroom Student Count
$stmt = $db->prepare("SELECT COUNT(*) FROM enrollments WHERE course_id = ? AND status = 'active'");
$stmt->execute([$courseId]);
$studentCount = (int)$stmt->fetchColumn();

// Include Student Layout Components (sidebar & topbar)
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- ══════════════════════════════════════════════════════════════
   HIGH-CLASS PORTAL SCOPED STYLES
══════════════════════════════════════════════════════════════ -->
<style>
.student-portal-body { background: #f8fafc; min-height: 100vh; }
.premium-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); transition: all 0.3s ease; overflow: hidden; }
.premium-card:hover { transform: translateY(-4px); box-shadow: 0 12px 24px rgba(0,0,0,0.03); }

/* Tab Panels Styling overrides */
.instructor-topbar { background: #ffffff; border-bottom: 1px solid #eef0f7; }
.classroom-grid-row { display: flex; flex-direction: column; gap: 15px; }
.classroom-item-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 20px; display: flex; align-items: center; justify-content: space-between; transition: all 0.2s ease-in-out; }
.classroom-item-card:hover { border-color: #4f46e5; box-shadow: 0 8px 16px rgba(79, 70, 229, 0.03); }
</style>

<div class="student-portal-body content-area">

    <!-- CLASSROOM HEADER BANNER -->
    <div class="premium-card mb-4" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);">
        <div class="card-body p-4">
            <div class="row align-items-center g-3">
                <div class="col-md-8">
                    <span class="badge bg-primary mb-2 font-monospace" style="font-size:0.85rem; font-weight:700; padding:6px 12px; border-radius:6px;"><?php echo htmlspecialchars($course['unit_code']); ?></span>
                    <h3 class="mb-1" style="font-weight: 800; color: #1a202c; letter-spacing:-0.2px;"><?php echo htmlspecialchars($course['unit_title']); ?></h3>
                    <p class="text-muted mb-0" style="font-size: 0.9rem;">
                        <i class="fas fa-user-md me-1 text-primary"></i> Trainer: Dr. <strong><?php echo htmlspecialchars($course['instructor_name'] ?? 'Not Assigned'); ?></strong>
                        <?php if ($course['instructor_email']): ?>
                            &bull; <a href="mailto:<?php echo htmlspecialchars($course['instructor_email']); ?>" class="text-decoration-none"><i class="far fa-envelope me-1"></i>Contact Trainer</a>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- TABS NAVIGATION STRIP -->
    <ul class="nav nav-tabs mb-4 border-bottom-0" id="classroomTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link active font-weight-bold px-3 py-2 border-0" id="lectures-tab" data-bs-toggle="tab" data-bs-target="#lectures-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-video me-1"></i> Lectures & Modules</button>
        </li>
        <li class="nav-item">
            <button class="nav-link font-weight-bold px-3 py-2 border-0" id="materials-tab" data-bs-toggle="tab" data-bs-target="#materials-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-file-alt me-1"></i> References (<?php echo count($materials); ?>)</button>
        </li>
        <li class="nav-item">
            <button class="nav-link font-weight-bold px-3 py-2 border-0" id="quizzes-tab" data-bs-toggle="tab" data-bs-target="#quizzes-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-question-circle me-1"></i> Quizzes (<?php echo count($quizzes); ?>)</button>
        </li>
        <li class="nav-item">
            <button class="nav-link font-weight-bold px-3 py-2 border-0" id="cases-tab" data-bs-toggle="tab" data-bs-target="#cases-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-briefcase-medical"></i> Case Studies</button>
        </li>
        <li class="nav-item">
            <button class="nav-link font-weight-bold px-3 py-2 border-0" id="labs-tab" data-bs-toggle="tab" data-bs-target="#labs-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-flask"></i> Virtual Labs</button>
        </li>
    </ul>

    <!-- PANELS WRAPPER -->
    <div class="tab-content bg-transparent" id="classroomPanels">
        
        <!-- ── TAB 1: LECTURES & MODULES ── -->
        <div class="tab-pane fade show active" id="lectures-panel" role="tabpanel">
            <h5 class="mb-3" style="font-weight: 700; color: #2d3748;"><i class="fas fa-stream me-2"></i>Weekly Course Structure</h5>

            <!-- Loop modules -->
            <?php foreach ($modules as $mod): 
                $modLectures = $lecturesByModule[$mod['id']] ?? [];
            ?>
                <div class="premium-card mb-3">
                    <div class="card-header bg-light d-flex justify-content-between align-items-center" style="background:#fafbfc !important; border-bottom:1px solid #edf2f7;">
                        <div>
                            <h6 class="mb-0" style="font-weight:700; color:#2d3748;"><i class="fas fa-layer-group text-primary me-2"></i><?php echo htmlspecialchars($mod['title']); ?></h6>
                            <?php if ($mod['description']): ?>
                                <small class="text-muted"><?php echo htmlspecialchars($mod['description']); ?></small>
                            <?php endif; ?>
                        </div>
                        <span class="badge bg-light text-dark border font-weight-bold" style="padding: 6px 12px; border-radius:6px;"><?php echo count($modLectures); ?> Lessons</span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($modLectures)): ?>
                            <div class="text-muted p-4 small text-center">No lessons released inside this module yet.</div>
                        <?php else: ?>
                            <div class="classroom-grid-row p-3">
                                <?php foreach ($modLectures as $ml): ?>
                                    <div class="classroom-item-card">
                                        <div>
                                            <span class="badge bg-light text-dark font-monospace mb-1" style="font-size:0.7rem; border:1px solid #e2e8f0;"><?php echo strtoupper($ml['content_type']); ?></span>
                                            <h6 class="mb-0" style="font-weight:700; color:#2d3748; font-size:0.92rem;"><?php echo htmlspecialchars($ml['title']); ?></h6>
                                            <?php if ($ml['duration']): ?>
                                                <small class="text-muted ms-2"><i class="far fa-clock me-1"></i><?php echo round($ml['duration'] / 60); ?> mins</small>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-end">
                                            <a href="lecture_view.php?id=<?php echo $ml['id']; ?>" class="btn btn-sm btn-primary px-3 rounded-pill" style="font-weight:600; font-size: 0.75rem;">
                                                <i class="fas fa-book-open me-1"></i> Study Lesson
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Unassigned Lectures -->
            <?php if (!empty($unassignedLectures)): ?>
                <div class="premium-card mb-3">
                    <div class="card-header bg-light">
                        <h6 class="mb-0" style="font-weight:700; color:#2d3748;"><i class="fas fa-stream text-primary me-2"></i>General / Unassigned Lessons</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="classroom-grid-row p-3">
                            <?php foreach ($unassignedLectures as $ul): ?>
                                <div class="classroom-item-card">
                                    <div>
                                        <span class="badge bg-light text-dark font-monospace mb-1" style="font-size:0.7rem; border:1px solid #e2e8f0;"><?php echo strtoupper($ul['content_type']); ?></span>
                                        <h6 class="mb-0" style="font-weight:700; color:#2d3748; font-size:0.92rem;"><?php echo htmlspecialchars($ul['title']); ?></h6>
                                    </div>
                                    <div class="text-end">
                                        <a href="lecture_view.php?id=<?php echo $ul['id']; ?>" class="btn btn-sm btn-primary px-3 rounded-pill" style="font-weight:600; font-size: 0.75rem;">
                                            <i class="fas fa-book-open me-1"></i> Study Lesson
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($modules) && empty($unassignedLectures)): ?>
                <div class="premium-card text-center py-5">
                    <div class="card-body">
                        <i class="fas fa-folder-open fa-3x text-muted mb-2"></i>
                        <h6>Empty Classroom</h6>
                        <p class="small text-muted mb-0">No lessons or weekly modules have been uploaded to this classroom yet.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- ── TAB 2: REFERENCE MATERIALS ── -->
        <div class="tab-pane fade" id="materials-panel" role="tabpanel">
            <h5 class="mb-3" style="font-weight: 700; color: #2d3748;"><i class="fas fa-file-alt me-2"></i>Supplementary References</h5>
            <div class="premium-card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Material Title</th>
                                    <th>File Type</th>
                                    <th>Size</th>
                                    <th>Uploaded Date</th>
                                    <th class="text-end">Download</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($materials as $m): 
                                    $ext = htmlspecialchars($m['file_type'] ?? 'bin');
                                    $iconClass = 'fa-file-alt text-secondary';
                                    if ($ext === 'pdf') $iconClass = 'fa-file-pdf text-danger';
                                    elseif (in_array($ext, ['doc', 'docx'])) $iconClass = 'fa-file-word text-primary';
                                    elseif (in_array($ext, ['ppt', 'pptx'])) $iconClass = 'fa-file-powerpoint text-warning';
                                    elseif (in_array($ext, ['xls', 'xlsx', 'csv'])) $iconClass = 'fa-file-excel text-success';
                                ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="fas <?php echo $iconClass; ?> fa-lg"></i>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($m['title']); ?></strong>
                                                    <?php if ($m['description']): ?>
                                                        <small class="text-muted d-block"><?php echo htmlspecialchars($m['description']); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td><span class="badge bg-light text-dark border text-uppercase">.<?php echo $ext; ?></span></td>
                                        <td><?php echo formatFileSize($m['file_size']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($m['uploaded_at'])); ?></td>
                                        <td class="text-end">
                                            <a href="resources.php?action=download&material_id=<?php echo $m['id']; ?>" class="btn btn-sm btn-outline-success rounded-pill px-3" style="font-size:0.75rem; font-weight:700;">
                                                <i class="fas fa-cloud-download-alt me-1"></i> Download
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($materials)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">No reference files uploaded yet.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── TAB 3: QUIZZES ── -->
        <div class="tab-pane fade" id="quizzes-panel" role="tabpanel">
            <h5 class="mb-3" style="font-weight: 700; color: #2d3748;"><i class="fas fa-question-circle me-2"></i>Exam Sheets & Quizzes</h5>
            
            <div class="classroom-grid-row">
                <?php foreach ($quizzes as $q): 
                    $attemptCount = (int)$q['attempt_count'];
                    $maxAttempts = (int)$q['max_attempts'];
                    $isAvailable = ($attemptCount < $maxAttempts);
                ?>
                    <div class="classroom-item-card">
                        <div>
                            <span class="badge bg-light text-primary border font-weight-bold mb-1" style="font-size:0.7rem;"><?php echo (int)$q['question_count']; ?> questions &bull; <?php echo (int)$q['total_marks']; ?> Marks</span>
                            <h6 class="mb-1" style="font-weight:700; color:#2d3748; font-size:0.92rem;"><?php echo htmlspecialchars($q['title']); ?></h6>
                            <span class="text-muted d-block" style="font-size:0.75rem;"><i class="far fa-clock me-1"></i>Time Limit: <?php echo $q['duration'] ? $q['duration'] . ' mins' : 'No limit'; ?> &bull; Attempts used: <?php echo $attemptCount; ?> / <?php echo $maxAttempts; ?></span>
                        </div>
                        
                        <!-- FIXED: Student action buttons inside classroom tab layout styled as "Repeat Quiz" and "Take Quiz" -->
                        <div class="text-end d-flex align-items-center gap-3">
                            <?php if ($attemptCount > 0): ?>
                                <div class="text-end pe-2">
                                    <small class="text-muted d-block" style="font-size:0.7rem;">High Score</small>
                                    <strong class="text-success" style="font-size:0.9rem;"><?php echo number_format($q['high_score'], 1); ?></strong> / <?php echo (int)$q['total_marks']; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($isAvailable): ?>
                                <a href="take_quiz.php?quiz_id=<?php echo $q['id']; ?>" 
                                   class="btn btn-sm btn-primary px-4 rounded-pill" 
                                   style="font-weight:700; font-size: 0.75rem;"
                                   onclick="return confirm('Do you want to start this assessment? Your proctoring controls and countdown timer will initiate immediately.');">
                                    <i class="fas fa-edit me-1"></i> <?php echo $attemptCount > 0 ? 'Repeat Quiz' : 'Take Quiz'; ?>
                                </a>
                            <?php else: ?>
                                <button class="btn btn-sm btn-outline-secondary px-3 rounded-pill" disabled style="font-size: 0.75rem; font-weight:700;"><i class="fas fa-lock me-1"></i> Attempts Used</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (empty($quizzes)): ?>
                    <div class="premium-card text-center py-5">
                        <div class="card-body">
                            <i class="far fa-smile fa-3x text-muted mb-2"></i>
                            <h6>No Quizzes Released</h6>
                            <p class="small text-muted mb-0">There are no proctored quizzes assigned to this classroom yet.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── TAB 4: CASE STUDIES ── -->
        <div class="tab-pane fade" id="cases-panel" role="tabpanel">
            <h5 class="mb-3" style="font-weight: 700; color: #2d3748;"><i class="fas fa-briefcase-medical me-2"></i>Interactive Clinical Case Studies</h5>
            <div class="classroom-grid-row">
                <?php foreach ($cases as $c): ?>
                    <div class="classroom-item-card">
                        <div>
                            <?php if ($c['difficulty_level'] === 'advanced'): ?>
                                <span class="badge bg-danger-light text-danger mb-1" style="font-size:0.65rem; background:#fff5f5; border:1px solid #fecdd3;">Advanced</span>
                            <?php elseif ($c['difficulty_level'] === 'intermediate'): ?>
                                <span class="badge bg-warning-light text-warning mb-1" style="font-size:0.65rem; background:#fffbeb; border:1px solid #fef3c7;">Intermediate</span>
                            <?php else: ?>
                                <span class="badge bg-success-light text-success mb-1" style="font-size:0.65rem; background:#f0fdf4; border:1px solid #bbf7d0;">Beginner</span>
                            <?php endif; ?>
                            
                            <h6 class="mb-1" style="font-weight:700; color:#2d3748; font-size:0.92rem;"><?php echo htmlspecialchars($c['title']); ?></h6>
                            <?php if ($c['patient_name']): ?>
                                <span class="text-muted d-block" style="font-size:0.75rem;"><i class="fas fa-user-injured me-1"></i>Patient: <?php echo htmlspecialchars($c['patient_name']); ?> (<?php echo (int)$c['patient_age']; ?> &bull; <?php echo ucfirst(htmlspecialchars($c['patient_gender'])); ?>)</span>
                            <?php else: ?>
                                <span class="text-muted d-block" style="font-size:0.75rem;"><i class="fas fa-notes-medical me-1"></i>Theoretical Case Path</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-end">
                            <a href="case_studies.php?id=<?php echo $c['id']; ?>" class="btn btn-sm btn-primary px-3 rounded-pill" style="font-weight:600; font-size: 0.75rem;">
                                <i class="fas fa-stethoscope me-1"></i> Start Case
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($cases)): ?>
                    <div class="premium-card text-center py-5">
                        <div class="card-body">
                            <i class="fas fa-book-medical fa-3x text-muted mb-2"></i>
                            <h6>No Clinical Cases Configured</h6>
                            <p class="small text-muted mb-0">No active clinical case studies are assigned inside this unit syllabus yet.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── TAB 5: VIRTUAL LABS ── -->
        <div class="tab-pane fade" id="labs-panel" role="tabpanel">
            <h5 class="mb-3" style="font-weight: 700; color: #2d3748;"><i class="fas fa-flask me-2"></i>Virtual Clinical Labs</h5>
            <div class="classroom-grid-row">
                <?php foreach ($labs as $vl): ?>
                    <div class="classroom-item-card">
                        <div>
                            <span class="badge bg-light text-dark border text-uppercase mb-1" style="font-size:0.7rem;"><?php echo htmlspecialchars($vl['lab_type']); ?></span>
                            <h6 class="mb-1" style="font-weight:700; color:#2d3748; font-size:0.92rem;"><?php echo htmlspecialchars($vl['title']); ?></h6>
                            <span class="text-muted d-block" style="font-size:0.75rem;"><i class="fas fa-award me-1"></i>Max Marks Weight: <?php echo number_format($vl['max_score'], 1); ?> Marks</span>
                        </div>
                        <div class="text-end">
                            <a href="virtual_labs.php?id=<?php echo $vl['id']; ?>" class="btn btn-sm btn-primary px-3 rounded-pill" style="font-weight:600; font-size: 0.75rem;">
                                <i class="fas fa-flask me-1"></i> Run Lab
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($labs)): ?>
                    <div class="premium-card text-center py-5">
                        <div class="card-body">
                            <i class="fas fa-flask fa-3x text-muted mb-2"></i>
                            <h6>No Virtual Labs Integrated</h6>
                            <p class="small text-muted mb-0">There are no clinical virtual labs integrated into this classroom yet.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  INLINE ADD COURSE MODULE MODAL
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="addModuleModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Course Module</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addModuleForm" method="POST" action="unit_detail.php?id=<?php echo $offeringId; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="create_module">

                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Module Title *</label>
                        <input class="form-control" name="module_title" required placeholder="e.g. Week 1: Introduction & Pathologies" maxlength="255">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Sort Index Order</label>
                        <input type="number" class="form-control" name="sort_order" min="0" value="0">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Summary Description</label>
                        <textarea class="form-control" name="module_description" rows="3" placeholder="Describe the topics covered inside this weekly module..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="addModuleForm" class="btn btn-primary">Create Module</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<?php 
// FIXED: Corrected local student folder footer path
include 'includes/footer.php'; 
?>