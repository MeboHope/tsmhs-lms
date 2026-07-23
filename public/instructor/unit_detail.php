<?php
// ══════════════════════════════════════════════════════════════
//  instructor/unit_detail.php  –  Assigned Classroom Hub (FINAL)
//  - Complete, interactive classroom control panel for instructors
//  - Organizes lessons sequentially by modules
//  - Handles inline module creation and quick-publishing controls
//  - Fully secured against cross-instructor data modifications (IDOR)
//  - Added: Direct links in welcome card to view student rosters & progress trackers
// ══════════════════════════════════════════════════════════════

$pageTitle = "Classroom Workspace - TSMHS LMS";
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

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Retrieve and validate Unit Offering ID
$offeringId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($offeringId <= 0) {
    header("Location: my_units.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
//  IDOR PROTECTION: VERIFY ACTIVE ALLOCATION & RETRIEVE COURSE ID
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT 
      uo.id AS offering_id, 
      uo.semester_id, 
      u.code AS unit_code, 
      u.title AS unit_title, 
      u.description AS unit_desc, 
      p.code AS programme_code, 
      p.title AS programme_title,
      sem.academic_year, 
      sem.term, 
      c.id AS course_id
    FROM unit_offerings uo
    JOIN units u ON u.id = uo.unit_id
    JOIN programmes p ON p.id = uo.programme_id
    JOIN semesters sem ON sem.id = uo.semester_id
    LEFT JOIN courses c ON c.unit_offering_id = uo.id
    WHERE uo.id = ? AND uo.instructor_id = ? AND uo.is_active = 1
    LIMIT 1
");
$stmt->execute([$offeringId, $instructorId]);
$offering = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$offering || empty($offering['course_id'])) {
    header("Location: ../unauthorized.php");
    exit();
}

$courseId = (int)$offering['course_id'];

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS INLINE MODULE CREATION
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed.");
        }

        $action = cleanStr($_POST['action'] ?? '');

        // Action: CREATE NEW COURSE MODULE
        if ($action === 'create_module') {
            $title = cleanStr($_POST['module_title'] ?? '');
            $desc = cleanStr($_POST['module_description'] ?? '');
            $sort = isset($_POST['sort_order']) ? (int)$_POST['sort_order'] : 0;

            if ($title === '') {
                throw new Exception("Module title is required.");
            }

            $ins = $db->prepare("INSERT INTO course_modules (course_id, title, description, sort_order, is_published) VALUES (?, ?, ?, ?, 1)");
            $ins->execute([$courseId, $title, $desc, $sort]);

            $_SESSION['flash_msg'] = "Course Module '$title' has been successfully appended!";
            $_SESSION['flash_type'] = "success";
            header("Location: unit_detail.php?id=" . $offeringId);
            exit();
        }
    } catch (Exception $e) {
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// Fetch dynamic Session Flash Messages
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: RETRIEVE COMPREHENSIVE CURRICULUM DATASETS
// ══════════════════════════════════════════════════════════════

// 1. Fetch Course Modules
$stmt = $db->prepare("SELECT * FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC");
$stmt->execute([$courseId]);
$modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch Lectures (and group them dynamically in memory)
$stmt = $db->prepare("SELECT * FROM lectures WHERE course_id = ? ORDER BY sort_order ASC, id ASC");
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

// 4. Fetch Quizzes
$stmt = $db->prepare("SELECT q.*, (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) AS question_count FROM quizzes q WHERE q.course_id = ? ORDER BY q.created_at DESC");
$stmt->execute([$courseId]);
$quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 5. Fetch Case Studies
$stmt = $db->prepare("SELECT * FROM case_studies WHERE course_id = ? ORDER BY created_at DESC");
$stmt->execute([$courseId]);
$cases = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 6. Fetch Virtual Labs
$stmt = $db->prepare("SELECT * FROM virtual_labs WHERE course_id = ? ORDER BY created_at DESC");
$stmt->execute([$courseId]);
$labs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 7. Fetch Classroom Student Count
$stmt = $db->prepare("SELECT COUNT(*) FROM enrollments WHERE course_id = ? AND status = 'active'");
$stmt->execute([$courseId]);
$studentCount = (int)$stmt->fetchColumn();

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- CLASSROOM HEADER BANNER -->
    <div class="content-card mb-4" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);">
        <div class="card-body p-4">
            <div class="row align-items-center g-3">
                <div class="col-md-8">
                    <span class="badge bg-primary mb-2 font-monospace" style="font-size:0.85rem; font-weight:700;"><?php echo htmlspecialchars($offering['unit_code']); ?></span>
                    <h3 class="mb-1" style="font-weight: 800; color: #1a202c;"><?php echo htmlspecialchars($offering['unit_title']); ?></h3>
                    <p class="text-muted mb-0" style="font-size: 0.9rem;">
                        <i class="fas fa-graduation-cap me-1"></i> <?php echo htmlspecialchars($offering['programme_title']); ?> &bull; 
                        <i class="far fa-calendar-alt me-1"></i> <?php echo htmlspecialchars($offering['academic_year'] . ' - Term ' . $offering['term']); ?>
                    </p>
                </div>
                <div class="col-md-4 text-md-end">
                    <div class="d-inline-block text-center p-3 rounded border bg-white" style="box-shadow: 0 1px 6px rgba(0,0,0,0.02); min-width: 170px;">
                        <h4 class="mb-0" style="font-weight: 800; color:#1a73e8;"><?php echo $studentCount; ?></h4>
                        <span class="small text-muted font-weight-bold">Enrolled Students</span>
                        
                        <!-- FIXED: Multi-action layout linking directly to student directory roster & dynamic learning tracking -->
                        <div class="d-flex flex-column gap-1 mt-2">
                            <a href="unit_students.php?id=<?php echo $offeringId; ?>" class="btn btn-xs btn-outline-primary py-1 px-2" style="font-size:0.7rem; font-weight:700; text-decoration:none;">
                                <i class="fas fa-users me-1"></i> Class Roster
                            </a>
                            <a href="student_progress.php?course_id=<?php echo $courseId; ?>" class="btn btn-xs btn-outline-success py-1 px-2" style="font-size:0.7rem; font-weight:700; text-decoration:none;">
                                <i class="fas fa-chart-line me-1"></i> Learning Progress
                            </a>
                        </div>
                    </div>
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
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0" style="font-weight: 700; color: #2d3748;"><i class="fas fa-stream me-2"></i>Weekly Course Structure</h5>
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addModuleModal">
                        <i class="fas fa-folder-plus me-1"></i> Add Module
                    </button>
                    <a href="add_lecture.php" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus me-1"></i> Add Lecture
                    </a>
                </div>
            </div>

            <!-- Loop modules -->
            <?php foreach ($modules as $mod): 
                $modLectures = $lecturesByModule[$mod['id']] ?? [];
            ?>
                <div class="content-card mb-3">
                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-0" style="font-weight:700; color:#2d3748;"><i class="fas fa-layer-group text-primary me-2"></i><?php echo htmlspecialchars($mod['title']); ?></h6>
                            <?php if ($mod['description']): ?>
                                <small class="text-muted"><?php echo htmlspecialchars($mod['description']); ?></small>
                            <?php endif; ?>
                        </div>
                        <span class="badge bg-light text-dark border font-weight-bold"><?php echo count($modLectures); ?> Lessons</span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($modLectures)): ?>
                            <div class="text-muted p-3 small text-center">No lessons added to this module yet. Click "Add Lecture" to assign lessons.</div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($modLectures as $ml): ?>
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-3 px-4">
                                        <div>
                                            <strong style="color: #2d3748;"><?php echo htmlspecialchars($ml['title']); ?></strong>
                                            <span class="ms-2 badge bg-light text-secondary border font-monospace" style="font-size:0.65rem;"><?php echo strtoupper($ml['content_type']); ?></span>
                                            <?php if ($ml['duration']): ?>
                                                <small class="text-muted ms-2"><i class="far fa-clock me-1"></i><?php echo round($ml['duration'] / 60); ?> mins</small>
                                            <?php endif; ?>
                                        </div>
                                        <div class="d-flex gap-2">
                                            <?php if ($ml['is_published']): ?>
                                                <span class="badge bg-success-light text-success">Published</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-light text-secondary">Draft</span>
                                            <?php endif; ?>
                                            <a href="lectures.php" class="btn btn-xs btn-outline-primary py-1"><i class="fas fa-cog"></i></a>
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
                <div class="content-card mb-3">
                    <div class="card-header bg-warning-light text-warning-dark">
                        <h6 class="mb-0" style="font-weight:700;"><i class="fas fa-exclamation-circle me-2"></i>Unassigned Lessons (Sandbox)</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php foreach ($unassignedLectures as $ul): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center py-3 px-4">
                                    <div>
                                        <strong><?php echo htmlspecialchars($ul['title']); ?></strong>
                                        <span class="ms-2 badge bg-light text-secondary border font-monospace" style="font-size:0.65rem;"><?php echo strtoupper($ul['content_type']); ?></span>
                                    </div>
                                    <a href="lectures.php" class="btn btn-xs btn-outline-primary py-1"><i class="fas fa-cog"></i></a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($modules) && empty($unassignedLectures)): ?>
                <div class="content-card text-center py-5">
                    <div class="card-body">
                        <i class="fas fa-folder-open fa-3x text-muted mb-2"></i>
                        <h6>Empty Classroom Catalog</h6>
                        <p class="small text-muted mb-3">Begin structured course delivery by creating your first module and lessons.</p>
                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addModuleModal">Create First Module</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- ── TAB 2: COURSE MATERIALS ── -->
        <div class="tab-pane fade" id="materials-panel" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0" style="font-weight: 700; color: #2d3748;"><i class="fas fa-file-alt me-2"></i>Supplementary References</h5>
                <a href="upload_material.php" class="btn btn-primary btn-sm"><i class="fas fa-upload me-1"></i> Upload Material</a>
            </div>
            <div class="content-card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Material Title</th>
                                    <th>File Type</th>
                                    <th>Downloads</th>
                                    <th>Uploaded Date</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($materials as $m): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($m['title']); ?></strong>
                                            <?php if ($m['description']): ?>
                                                <small class="text-muted d-block"><?php echo htmlspecialchars($m['description']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge bg-light text-dark border">.<?php echo htmlspecialchars($m['file_type']); ?></span></td>
                                        <td><?php echo (int)$m['download_count']; ?> times</td>
                                        <td><?php echo date('M d, Y', strtotime($m['uploaded_at'])); ?></td>
                                        <td class="text-end">
                                            <a href="materials.php" class="btn btn-xs btn-outline-primary"><i class="fas fa-cog"></i></a>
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
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0" style="font-weight: 700; color: #2d3748;"><i class="fas fa-question-circle me-2"></i>Exam Sheets & Quizzes</h5>
                <a href="create_quiz.php" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i> Create Quiz</a>
            </div>
            <div class="content-card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Quiz Title</th>
                                    <th>Questions count</th>
                                    <th>Passing Threshold</th>
                                    <th>Duration</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($quizzes as $q): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($q['title']); ?></strong></td>
                                        <td><span class="badge bg-light text-primary border font-weight-bold"><?php echo (int)$q['question_count']; ?> questions</span></td>
                                        <td><strong><?php echo (int)$q['total_marks']; ?> Marks</strong> (Pass: <?php echo (int)$q['passing_marks']; ?>)</td>
                                        <td><?php echo $q['duration'] ? $q['duration'] . ' mins' : 'No limit'; ?></td>
                                        <td>
                                            <?php if ($q['is_published']): ?>
                                                <span class="badge bg-success">Published</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Draft</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <a href="manage_quiz.php?quiz_id=<?php echo $q['id']; ?>" class="btn btn-xs btn-primary"><i class="fas fa-cog me-1"></i> Manage</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($quizzes)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">No quizzes added inside this unit workspace.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── TAB 4: CASE STUDIES ── -->
        <div class="tab-pane fade" id="cases-panel" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0" style="font-weight: 700; color: #2d3748;"><i class="fas fa-briefcase-medical me-2"></i>Interactive Clinical Case Studies</h5>
                <a href="add_case_study.php" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i> Add Case Study</a>
            </div>
            <div class="content-card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Case Title</th>
                                    <th>Patient Profile</th>
                                    <th>Difficulty</th>
                                    <th>Maximum Score</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cases as $c): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($c['title']); ?></strong></td>
                                        <td>
                                            <?php if ($c['patient_name']): ?>
                                                <span class="small font-weight-bold text-muted"><?php echo htmlspecialchars($c['patient_name']); ?> (<?php echo (int)$c['patient_age']; ?> • <?php echo ucfirst(htmlspecialchars($c['patient_gender'])); ?>)</span>
                                            <?php else: ?>
                                                <span class="text-muted small">Generic / Procedural</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($c['difficulty_level'] === 'advanced'): ?>
                                                <span class="badge bg-danger-light text-danger">Advanced</span>
                                            <?php elseif ($c['difficulty_level'] === 'intermediate'): ?>
                                                <span class="badge bg-warning-light text-warning">Intermediate</span>
                                            <?php else: ?>
                                                <span class="badge bg-success-light text-success">Beginner</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong><?php echo number_format($c['max_score'], 1); ?> Marks</strong></td>
                                        <td>
                                            <?php if ($c['is_published']): ?>
                                                <span class="badge bg-success">Published</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Draft</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <a href="case_studies.php" class="btn btn-xs btn-outline-primary"><i class="fas fa-cog"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($cases)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">No active case studies added.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── TAB 5: VIRTUAL LABS ── -->
        <div class="tab-pane fade" id="labs-panel" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0" style="font-weight: 700; color: #2d3748;"><i class="fas fa-flask me-2"></i>Virtual Clinical Labs</h5>
            </div>
            <div class="content-card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Lab Title</th>
                                    <th>Lab Type</th>
                                    <th>Max Score</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($labs as $vl): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($vl['title']); ?></strong></td>
                                        <td><span class="badge bg-light text-dark border text-uppercase" style="font-size:0.7rem;"><?php echo htmlspecialchars($vl['lab_type']); ?></span></td>
                                        <td><strong><?php echo number_format($vl['max_score'], 1); ?> Marks</strong></td>
                                        <td>
                                            <?php if ($vl['is_published']): ?>
                                                <span class="badge bg-success">Published</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Draft</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <a href="virtual_labs.php" class="btn btn-xs btn-outline-primary"><i class="fas fa-cog"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($labs)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">No virtual clinical labs integrated.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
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
// Include shared layout footer
include 'includes/footer.php'; 
?>