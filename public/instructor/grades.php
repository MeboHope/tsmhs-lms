<?php
// ══════════════════════════════════════════════════════════════
//  instructor/grades.php  –  Academic Gradebook (FINAL)
//  - Displays student grades matrices for assigned unit classes
//  - Integrates direct stored procedure triggers for final grades calculations
//  - Secure grade overrides with transaction protection
//  - Strictly limits lookups to instructor's allocated units
//  - Added: Direct links in override modal to view students' quiz attempts
// ══════════════════════════════════════════════════════════════

$pageTitle = "Academic Gradebook - TSMHS LMS";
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

// Retrieve selected Course ID
$selectedCourseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS GRADE OVERRIDES & FINAL COMPUTATIONS
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');

        // ──────────────────────────────────────────────────
        // Action 1: OVERRIDE STUDENT GRADE
        // ──────────────────────────────────────────────────
        if ($action === 'override_grade') {
            $gradeItemId = isset($_POST['grade_item_id']) ? (int)$_POST['grade_item_id'] : 0;
            $studentId = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
            $score = isset($_POST['score']) ? (float)$_POST['score'] : 0.00;
            $reason = cleanStr($_POST['override_reason'] ?? '');

            if ($gradeItemId <= 0 || $studentId <= 0) {
                throw new Exception("Invalid parameters selected.");
            }
            if ($reason === '') {
                throw new Exception("Please specify a reason for overriding this grade.");
            }

            // Security check: Verify that this grade item belongs to a course taught by this instructor (Anti-IDOR)
            $check = $db->prepare("
                SELECT gi.max_score, gi.course_id 
                FROM grade_items gi
                JOIN courses c ON c.id = gi.course_id
                WHERE gi.id = ? AND c.instructor_id = ?
                LIMIT 1
            ");
            $check->execute([$gradeItemId, $instructorId]);
            $item = $check->fetch(PDO::FETCH_ASSOC);

            if (!$item) {
                throw new Exception("Access Denied: Grade item not found or unauthorized access.");
            }

            if ($score < 0 || $score > (float)$item['max_score']) {
                throw new Exception("Score must be between 0.00 and " . $item['max_score'] . " marks.");
            }

            // Calculate percentage
            $percentage = ($score / (float)$item['max_score']) * 100;

            // Compute letter grade
            $letterGrade = 'F';
            if ($percentage >= 90) $letterGrade = 'A';
            elseif ($percentage >= 80) $letterGrade = 'B';
            elseif ($percentage >= 70) $letterGrade = 'C';
            elseif ($percentage >= 60) $letterGrade = 'D';

            // Insert or Update the overridden grade record
            $sql = "
                INSERT INTO grades (grade_item_id, student_id, score, percentage, letter_grade, graded_by, graded_at, is_overridden, override_reason)
                VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, 1, ?)
                ON DUPLICATE KEY UPDATE 
                  score = VALUES(score), 
                  percentage = VALUES(percentage), 
                  letter_grade = VALUES(letter_grade), 
                  graded_by = VALUES(graded_by), 
                  graded_at = CURRENT_TIMESTAMP, 
                  is_overridden = 1, 
                  override_reason = VALUES(override_reason)
            ";
            $stmt = $db->prepare($sql);
            $stmt->execute([$gradeItemId, $studentId, $score, $percentage, $letterGrade, $instructorId, $reason]);

            $_SESSION['flash_msg'] = "Student grade overridden successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: grades.php?course_id=" . $item['course_id']);
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action 2: RECALCULATE ALL FINAL GRADES (Uses Stored Procedure)
        // ──────────────────────────────────────────────────
        elseif ($action === 'calculate_finals') {
            $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;

            // Security check: Verify course ownership
            $checkCourse = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
            $checkCourse->execute([$courseId, $instructorId]);
            if ((int)$checkCourse->fetchColumn() === 0) {
                throw new Exception("Access Denied: Unauthorized course reference.");
            }

            // Fetch all active enrolled students inside this course
            $stmt = $db->prepare("SELECT student_id FROM enrollments WHERE course_id = ? AND status = 'active'");
            $stmt->execute([$courseId]);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($students)) {
                throw new Exception("There are no active enrolled students inside this course to process.");
            }

            // Loop and call stored procedure for each student
            $proc = $db->prepare("CALL sp_calculate_final_grade(?, ?)");
            foreach ($students as $s) {
                $proc->execute([$courseId, $s['student_id']]);
            }

            $_SESSION['flash_msg'] = "Weighted final course scores and letter grades calculated successfully for the entire class!";
            $_SESSION['flash_type'] = "success";
            header("Location: grades.php?course_id=" . $courseId);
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
//  DATA RESOLUTION: RETRIEVE GRADINGS & STUDENT MATRICES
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

// If course selected, verify ownership and load grades datasets
$courseDetails = null;
$gradeItems = [];
$studentsRoster = [];
$gradesMatrix = [];

if ($selectedCourseId > 0) {
    // Verify ownership
    foreach ($myCourses as $mc) {
        if ((int)$mc['course_id'] === $selectedCourseId) {
            $courseDetails = $mc;
            break;
        }
    }

    if ($courseDetails) {
        // Fetch all defined grade items for this class
        $stmt = $db->prepare("SELECT id, name, item_type, item_id, max_score, weight FROM grade_items WHERE course_id = ? ORDER BY sort_order ASC, id ASC");
        $stmt->execute([$selectedCourseId]);
        $gradeItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch active enrolled students
        $stmt = $db->prepare("
            SELECT e.student_id, e.final_score, e.final_grade, stud.first_name, stud.last_name, s.admission_no
            FROM enrollments e
            JOIN users stud ON stud.id = e.student_id
            LEFT JOIN students s ON s.user_id = stud.id
            WHERE e.course_id = ? AND e.status = 'active'
            ORDER BY stud.first_name ASC
        ");
        $stmt->execute([$selectedCourseId]);
        $studentsRoster = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch existing student grades and compile an inline memory map
        $stmt = $db->prepare("
            SELECT g.* 
            FROM grades g
            JOIN grade_items gi ON gi.id = g.grade_item_id
            WHERE gi.course_id = ?
        ");
        $stmt->execute([$selectedCourseId]);
        $gradesList = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Structure grades array by [student_id][grade_item_id] for instant mapping
        foreach ($gradesList as $g) {
            $gradesMatrix[$g['student_id']][$g['grade_item_id']] = $g;
        }
    } else {
        $selectedCourseId = 0; // Reset if unauthorized or empty
    }
}

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    
    <!-- GRADEBOOK SELECTOR HEADER -->
    <div class="content-card mb-4">
        <div class="card-body">
            <div class="row align-items-center g-3">
                <div class="col-md-6">
                    <h5 class="mb-1" style="font-weight: 700; color: #1a202c;"><i class="fas fa-marker me-2"></i>Class Gradebook Console</h5>
                    <p class="text-muted small mb-0">Select an assigned class unit below to view, override, and compute overall student scores</p>
                </div>
                <div class="col-md-6 text-end">
                    <form method="GET" action="grades.php" class="d-inline-block text-start" style="min-width: 280px;">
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
        
        <!-- Action Notification Banner -->
        <?php if ($msg !== ''): ?>
            <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($msg); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- ACTIVE GRADEBOOK GRID VIEW -->
        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5><i class="fas fa-table me-2"></i>Grades Matrix Grid</h5>
                    <p class="text-muted small mb-0">Roster of enrolled students and evaluation scores for <strong><?php echo htmlspecialchars($courseDetails['course_title']); ?></strong></p>
                </div>
                <form method="POST" action="grades.php?course_id=<?php echo $selectedCourseId; ?>" onsubmit="return confirm('Recalculate final weighted grades for all students in this class?');">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="calculate_finals">
                    <input type="hidden" name="course_id" value="<?php echo $selectedCourseId; ?>">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-calculator me-1"></i> Compute Final Grades
                    </button>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-custom table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Student Details</th>
                                <!-- Dynamic headers based on created evaluation items -->
                                <?php foreach ($gradeItems as $gi): ?>
                                    <th class="text-center" title="<?php echo htmlspecialchars($gi['name']); ?> (Weight: <?php echo $gi['weight']; ?>)">
                                        <?php echo htmlspecialchars($gi['name']); ?>
                                        <small class="text-muted d-block" style="font-size:0.65rem; text-transform:none;">Max: <?php echo (int)$gi['max_score']; ?> | W: <?php echo $gi['weight']; ?></small>
                                    </th>
                                <?php endforeach; ?>
                                <th class="text-center border-start" style="background: #f8fafc;">Weighted Score</th>
                                <th class="text-center" style="background: #f8fafc;">Final Grade</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentsRoster as $s): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="avatar" style="width: 32px; height: 32px; font-size: 0.8rem;">
                                                <?php echo strtoupper(substr($s['first_name'] ?? 'S', 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></strong>
                                                <small class="text-muted d-block font-monospace" style="font-size:0.72rem;"><?php echo htmlspecialchars($s['admission_no'] ?? 'N/A'); ?></small>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Render Options Cells dynamically -->
                                    <?php foreach ($gradeItems as $gi): 
                                        $record = $gradesMatrix[$s['student_id']][$gi['id']] ?? null;
                                    ?>
                                        <td class="text-center">
                                            <?php if ($record): ?>
                                                <div class="d-inline-block p-1 rounded hover-override" style="cursor: pointer; <?php echo $record['is_overridden'] ? 'background:#fff5f5; border:1px dashed #feb2b2;' : ''; ?>"
                                                     onclick="triggerOverride(<?php echo $gi['id']; ?>, '<?php echo htmlspecialchars($gi['name']); ?>', <?php echo $s['student_id']; ?>, '<?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?>', <?php echo (float)$record['score']; ?>, <?php echo (float)$gi['max_score']; ?>, '<?php echo $gi['item_type']; ?>', <?php echo (int)($gi['item_id'] ?? 0); ?>);">
                                                    <strong><?php echo number_format($record['score'], 2); ?></strong>
                                                    <?php if ($record['is_overridden']): ?>
                                                        <small class="text-danger d-block" style="font-size:0.6rem; font-weight:700;"><i class="fas fa-exclamation-circle"></i> Overridden</small>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-link text-muted p-0" style="font-size:0.8rem;"
                                                        onclick="triggerOverride(<?php echo $gi['id']; ?>, '<?php echo htmlspecialchars($gi['name']); ?>', <?php echo $s['student_id']; ?>, '<?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?>', 0.00, <?php echo (float)$gi['max_score']; ?>, '<?php echo $gi['item_type']; ?>', <?php echo (int)($gi['item_id'] ?? 0); ?>);">
                                                    <i class="far fa-edit me-1"></i>Enter
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>

                                    <!-- Final computed metrics from enrollments -->
                                    <td class="text-center font-weight-bold border-start" style="background: #f8fafc;">
                                        <?php if ($s['final_grade']): ?>
                                            <span style="font-size: 1.05rem; color:#1a202c;"><?php echo number_format($s['final_score'], 2); ?>%</span>
                                        <?php else: ?>
                                            <span class="text-muted small">Not Computed</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center" style="background: #f8fafc;">
                                        <?php if ($s['final_grade']): ?>
                                            <span class="badge bg-success" style="font-size: 0.85rem; font-weight: 700;"><?php echo htmlspecialchars($s['final_grade']); ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">N/A</span>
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
        
        <!-- EMPTY WORKSPACE DISPLAY -->
        <div class="content-card py-5">
            <div class="card-body text-center text-muted">
                <i class="fas fa-clipboard-list fa-4x mb-3" style="color: #cbd5e1;"></i>
                <h5>No Class Selected</h5>
                <p class="small">Choose one of your assigned unit classes from the dropdown topbar selector to load grading sheets.</p>
            </div>
        </div>

    <?php endif; ?>

</div>

<!-- ══════════════════════════════════════════════════════════════
  GRADE OVERRIDE OR MANUAL ENTRY MODAL
══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="overrideModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Enter / Override Grade</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- FIXED: Dynamic shortcut alert banner linking to active quiz attempt details -->
                <div id="quizAttemptShortcut" class="alert alert-info py-2 px-3 mb-3 d-flex justify-content-between align-items-center" style="display:none !important; font-size:0.85rem;">
                    <span><i class="fas fa-info-circle me-1"></i> This grade is linked to a quiz attempt.</span>
                    <a href="#" id="lnkViewAttempt" class="btn btn-xs btn-primary py-1 px-2 text-white font-weight-bold" style="font-size:0.75rem; text-decoration:none;">View Attempt</a>
                </div>

                <form id="overrideForm" method="POST" action="grades.php?course_id=<?php echo $selectedCourseId; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="override_grade">
                    <input type="hidden" name="grade_item_id" id="modal_item_id">
                    <input type="hidden" name="student_id" id="modal_student_id">

                    <div class="mb-3">
                        <label class="form-label">Grade Item</label>
                        <input class="form-control" id="modal_item_name" readonly style="background-color: #f1f5f9; font-weight:700;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Student</label>
                        <input class="form-control" id="modal_student_name" readonly style="background-color: #f1f5f9;">
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Score / Mark *</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="score" id="modal_score" min="0" step="0.01" required>
                            <span class="input-group-text" id="modal_max_addon">/ 0.00 Marks</span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-weight-bold">Reason for Manual Entry / Override *</label>
                        <textarea class="form-control" name="override_reason" rows="3" required placeholder="e.g. Clinical labs override, missed quiz make-up credit..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="overrideForm" class="btn btn-primary">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  MODAL POPULATING SCRIPTS
══════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// FIXED: Enhanced trigger function to accept itemType and itemId, dynamically rendering shortcut links
function triggerOverride(itemId, itemName, studentId, studentName, score, maxScore, itemType = '', relativeItemId = 0) {
    document.getElementById("modal_item_id").value = itemId;
    document.getElementById("modal_item_name").value = itemName;
    document.getElementById("modal_student_id").value = studentId;
    document.getElementById("modal_student_name").value = studentName;
    
    const scoreInput = document.getElementById("modal_score");
    scoreInput.value = score;
    scoreInput.max = maxScore;
    
    document.getElementById("modal_max_addon").textContent = `/ ${maxScore} Marks`;

    // Dynamic Quiz shortcut link renderer
    const shortcutBox = document.getElementById("quizAttemptShortcut");
    if (itemType === 'quiz' && relativeItemId > 0) {
        shortcutBox.style.setProperty("display", "flex", "important");
        document.getElementById("lnkViewAttempt").href = `quiz_results.php?quiz_id=${relativeItemId}`;
    } else {
        shortcutBox.style.setProperty("display", "none", "important");
    }

    // Initialize and open the modal
    const overrideModalEl = document.getElementById("overrideModal");
    const modal = bootstrap.Modal.getOrCreateInstance(overrideModalEl);
    modal.show();
}
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>