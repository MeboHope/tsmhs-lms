<?php
// ══════════════════════════════════════════════════════════════
//  student/grades.php  –  My Comprehensive Academic Gradebook
//  - Displays overall final course marks and letter grades
//  - Compiles itemized breakdown of quizzes, assignments, and case studies
//  - Displays past quiz attempts, proctoring violations, and feedback logs
//  - Fully secured against cross-user data modifications (IDOR)
//  - Local includes mapping for student folder configurations
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Grades - TSMHS LMS";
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

if (!function_exists('cleanStr')) {
    function cleanStr($v): string { return trim((string)$v); }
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
//  DATA RESOLUTION: COMPILING THE GRADEBOOK LEDGERS
// ══════════════════════════════════════════════════════════════

// 1. Fetch Student overall Course Finals
$stmt = $db->prepare("
    SELECT 
      e.final_score, 
      e.final_grade, 
      e.progress_percentage,
      e.status AS enroll_status,
      u.code AS unit_code, 
      u.title AS unit_title,
      c.id AS course_id
    FROM enrollments e
    JOIN courses c ON c.id = e.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE e.student_id = ? AND e.status != 'dropped'
    ORDER BY u.code ASC
");
$stmt->execute([$studentId]);
$courseAverages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch Itemized Grades Breakdown (Quizzes, Assignments, Case Studies, Labs)
$stmt = $db->prepare("
    SELECT 
      g.score, 
      g.percentage, 
      g.letter_grade, 
      g.feedback,
      g.is_overridden,
      g.override_reason,
      g.graded_at,
      gi.name AS item_name, 
      gi.item_type, 
      gi.max_score, 
      gi.weight,
      u.code AS unit_code
    FROM grades g
    JOIN grade_items gi ON gi.id = g.grade_item_id
    JOIN courses c ON c.id = gi.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE g.student_id = ?
    ORDER BY g.graded_at DESC, u.code ASC
");
$stmt->execute([$studentId]);
$itemizedGrades = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 3. Fetch past Quiz Submissions and Attempts Log
$stmt = $db->prepare("
    SELECT 
      qs.id AS submission_id, 
      qs.attempt_number, 
      qs.score, 
      qs.percentage, 
      qs.passed, 
      qs.time_taken, 
      qs.status, 
      qs.submitted_at, 
      qs.feedback,
      q.title AS quiz_title, 
      q.total_marks,
      u.code AS unit_code
    FROM quiz_submissions qs
    JOIN quizzes q ON qs.quiz_id = q.id
    JOIN courses c ON q.course_id = c.id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE qs.student_id = ?
    ORDER BY qs.submitted_at DESC
");
$stmt->execute([$studentId]);
$quizAttempts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Student Layout Components (sidebar & topbar)
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- HEADER PANEL -->
    <div class="mb-4">
        <h4 class="mb-1" style="font-weight: 700; color: #1a202c;"><i class="fas fa-marker me-2 text-primary"></i>My Gradebook Ledger</h4>
        <p class="text-muted small mb-0">Monitor final course grades, review completed assignment scores, and view details of proctored quiz attempts</p>
    </div>

    <!-- TABS NAVIGATION STRIP -->
    <ul class="nav nav-tabs mb-4 border-bottom-0" id="gradebookTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link active font-weight-bold px-3 py-2 border-0" id="finals-tab" data-bs-toggle="tab" data-bs-target="#finals-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-graduation-cap me-1"></i> Course Final Grades</button>
        </li>
        <li class="nav-item">
            <button class="nav-link font-weight-bold px-3 py-2 border-0" id="items-tab" data-bs-toggle="tab" data-bs-target="#items-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-list-ul me-1"></i> Graded Tasks Breakdown (<?php echo count($itemizedGrades); ?>)</button>
        </li>
        <li class="nav-item">
            <button class="nav-link font-weight-bold px-3 py-2 border-0" id="attempts-tab" data-bs-toggle="tab" data-bs-target="#attempts-panel" type="button" role="tab" style="border-radius:8px 8px 0 0;"><i class="fas fa-history me-1"></i> Quiz Attempts History (<?php echo count($quizAttempts); ?>)</button>
        </li>
    </ul>

    <!-- PANELS WRAPPER -->
    <div class="tab-content bg-transparent" id="gradebookPanels">
        
        <!-- ── PANEL 1: COURSE OVERALL FINALS ── -->
        <div class="tab-pane fade show active" id="finals-panel" role="tabpanel">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-award me-2"></i>Class Overall Final Averages</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Unit Code</th>
                                    <th>Unit Title</th>
                                    <th>Course Syllabus Progress</th>
                                    <th>Weighted Score</th>
                                    <th class="text-center">Final Grade</th>
                                    <th>Class Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($courseAverages as $ca): ?>
                                    <tr>
                                        <td><span class="badge bg-light text-primary font-monospace" style="border: 1px solid #cbd5e1;"><?php echo htmlspecialchars($ca['unit_code']); ?></span></td>
                                        <td><strong><?php echo htmlspecialchars($ca['unit_title']); ?></strong></td>
                                        <td style="width: 200px;">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress" style="height: 6px; flex-grow: 1; background: #edf2f7; border-radius: 10px; overflow: hidden;">
                                                    <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo (float)$ca['progress_percentage']; ?>%"></div>
                                                </div>
                                                <span class="small font-weight-bold text-muted"><?php echo (int)$ca['progress_percentage']; ?>%</span>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($ca['final_grade']): ?>
                                                <strong style="font-size:1.05rem;" class="text-primary"><?php echo number_format($ca['final_score'], 2); ?>%</strong>
                                            <?php else: ?>
                                                <span class="text-muted small">Not Computed</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($ca['final_grade']): ?>
                                                <span class="badge bg-success px-2 py-1" style="font-weight: 700; font-size: 0.8rem;"><?php echo htmlspecialchars($ca['final_grade']); ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($ca['enroll_status'] === 'completed'): ?>
                                                <span class="badge bg-success">Completed</span>
                                            <?php else: ?>
                                                <span class="badge bg-info">In Progress</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($courseAverages)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">No active unit enrollments found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── PANEL 2: ITEMISED REVIEWS BREAKDOWN ── -->
        <div class="tab-pane fade" id="items-panel" role="tabpanel">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-list me-2"></i>Graded Evaluation Tasks</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Unit Code</th>
                                    <th>Task Title</th>
                                    <th>Task Type</th>
                                    <th>Score Awarded</th>
                                    <th>Percentage</th>
                                    <th class="text-center">Grade</th>
                                    <th>Evaluation Date</th>
                                    <th>Instructor Feedback</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($itemizedGrades as $ig): ?>
                                    <tr>
                                        <td><span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($ig['unit_code']); ?></span></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($ig['item_name']); ?></strong>
                                            <?php if ($ig['is_overridden']): ?>
                                                <small class="text-danger d-block font-weight-bold" title="Reason: <?php echo htmlspecialchars($ig['override_reason'] ?? 'None'); ?>"><i class="fas fa-exclamation-circle"></i> Grade Overridden By Trainer</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-secondary text-uppercase border" style="font-size:0.65rem;"><?php echo htmlspecialchars($ig['item_type']); ?></span>
                                            <small class="text-muted d-block mt-1" style="font-size: 0.65rem;">Weight: <?php echo $ig['weight']; ?></small>
                                        </td>
                                        <td><strong><?php echo number_format($ig['score'], 2); ?></strong> / <?php echo (int)$ig['max_score']; ?></td>
                                        <td><?php echo number_format($ig['percentage'], 1); ?>%</td>
                                        <td class="text-center"><span class="badge bg-dark px-2 py-1" style="font-weight:700; min-width:28px;"><?php echo htmlspecialchars($ig['letter_grade']); ?></span></td>
                                        <td><?php echo date('M d, Y', strtotime($ig['graded_at'])); ?></td>
                                        <td>
                                            <?php if ($ig['feedback']): ?>
                                                <small class="text-muted d-block" style="max-width: 250px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?php echo htmlspecialchars($ig['feedback']); ?>"><?php echo htmlspecialchars($ig['feedback']); ?></small>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($itemizedGrades)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">No graded tasks are currently logged on your gradebook sheets.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── PANEL 3: PAST ATTEMPTS HISTORY ── -->
        <div class="tab-pane fade" id="attempts-panel" role="tabpanel">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-history me-2"></i>My Quiz Submission Logs</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Unit</th>
                                    <th>Quiz Title</th>
                                    <th class="text-center">Attempt Index</th>
                                    <th class="text-center">Score Recorded</th>
                                    <th class="text-center">Completion Time</th>
                                    <th>Date Submitted</th>
                                    <th>Status</th>
                                    <th>Instructor Feedback</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($quizAttempts as $qa): ?>
                                    <tr>
                                        <td><span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($qa['unit_code']); ?></span></td>
                                        <td><strong><?php echo htmlspecialchars($qa['quiz_title']); ?></strong></td>
                                        <td class="text-center"><span class="badge bg-light text-secondary border font-weight-bold">Attempt #<?php echo (int)$qa['attempt_number']; ?></span></td>
                                        <td class="text-center">
                                            <?php if ($qa['status'] === 'graded' || $qa['status'] === 'submitted'): ?>
                                                <strong><?php echo number_format($qa['score'], 2); ?></strong> / <?php echo (int)$qa['total_marks']; ?>
                                                <small class="text-muted d-block" style="font-size:0.65rem;"><?php echo number_format($qa['percentage'], 1); ?>%</small>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($qa['time_taken']): ?>
                                                <span class="small text-muted"><i class="far fa-clock me-1"></i><?php echo round($qa['time_taken'] / 60); ?> mins</span>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($qa['submitted_at']): ?>
                                                <?php echo date('M d, Y', strtotime($qa['submitted_at'])); ?>
                                                <small class="text-muted d-block" style="font-size:0.65rem;"><?php echo date('H:i A', strtotime($qa['submitted_at'])); ?></small>
                                            <?php else: ?>
                                                <span class="text-muted small">Incomplete</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($qa['status'] === 'graded'): ?>
                                                <span class="badge bg-success">Graded</span>
                                                <?php if ($qa['passed']): ?>
                                                    <span class="badge bg-success-light text-success" style="font-size:0.65rem;">Pass</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger-light text-danger" style="font-size:0.65rem;">Fail</span>
                                                <?php endif; ?>
                                            <?php elseif ($qa['status'] === 'submitted'): ?>
                                                <span class="badge bg-warning text-dark">Awaiting Grade</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><?php echo ucfirst(htmlspecialchars($qa['status'])); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($qa['feedback']): ?>
                                                <small class="text-muted d-block" style="max-width: 250px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?php echo htmlspecialchars($qa['feedback']); ?>"><?php echo htmlspecialchars($qa['feedback']); ?></small>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>



<?php 
// Include local student footer
include 'includes/footer.php'; 
?>