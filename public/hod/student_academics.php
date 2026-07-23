<?php
// ══════════════════════════════════════════════════════════════
//  hod/student_academics.php – View Student Academic Records
//  - Base Truth: Academic `registrations` -> `unit_offerings` -> `units`
//  - Fetches Instructor info from `unit_offerings`
//  - Live Data: LEFT JOINs LMS `courses` -> `enrollments` -> `grades`
// ══════════════════════════════════════════════════════════════

$pageTitle = "Student Academics - TSMHS LMS";
require_once '../database.php';

session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: signin.php");
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: unauthorized.php");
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


requireRole('HoD');

$database = new Database();
$db = $database->getConnection();

$user  = getCurrentUser();

$hodId = (int)($_SESSION['user_id'] ?? 0);

/* ── Resolve HoD department_id ────────────────────────────────── */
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

$deptId = getHodDepartmentId($db, $hodId);
if (!$deptId) die("Error: HoD not assigned to any department");

/* ── Get & Validate Target Student ────────────────────────────── */
$studentId = (int)($_GET['student_id'] ?? 0);

if ($studentId <= 0) {
    die("<div class='container mt-5 alert alert-danger'>Invalid Student ID. <a href='students.php'>Go Back</a></div>");
}

$stmt = $db->prepare("
    SELECT u.id, u.username, u.first_name, u.last_name, u.email, u.is_active,
           s.admission_no, s.current_year, 
           p.code AS prog_code, p.title AS prog_title
    FROM users u
    LEFT JOIN students s ON u.id = s.user_id
    LEFT JOIN programmes p ON s.programme_id = p.id
    WHERE u.id = ? AND u.department_id = ? AND u.role = 'student'
    LIMIT 1
");
$stmt->execute([$studentId, $deptId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("<div class='container mt-5 alert alert-danger'>Student not found or you do not have permission. <a href='students.php'>Go Back</a></div>");
}

$studentName = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));
if ($studentName === '') $studentName = $student['admission_no'] ?? $student['username'] ?? 'Unknown Student';

$lookupId = $studentId;

/* ── Fetch Academic Registrations + LMS Enrollments + Instructor ── */
try {
    $sql = "
        SELECT r.id AS registration_id, r.registered_at,
               u.code AS unit_code, u.title AS unit_title, u.credit_hours,
               sem.academic_year, sem.term, sem.is_current,
               instr.first_name AS instr_fname, instr.last_name AS instr_lname,
               c.id AS course_id,
               e.status AS lms_status, e.progress_percentage, e.final_score, e.final_grade
        FROM registrations r
        JOIN unit_offerings uo ON r.unit_offering_id = uo.id
        JOIN units u ON uo.unit_id = u.id
        JOIN semesters sem ON uo.semester_id = sem.id
        LEFT JOIN users instr ON uo.instructor_id = instr.id
        LEFT JOIN courses c ON c.unit_offering_id = uo.id
        LEFT JOIN enrollments e ON e.course_id = c.id AND e.student_id = r.student_user_id
        WHERE r.student_user_id = ?
        ORDER BY sem.is_current DESC, sem.academic_year DESC, sem.term DESC, u.code ASC
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$lookupId]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $records = [];
    $dbError = "Could not load academic records. Ensure table relations are correct.";
}

/* ── Fetch Detailed Grade Breakdown (Only for LMS enrolled) ───── */
$courseGrades = [];

if (!empty($records)) {
    try {
        $gradeSql = "
            SELECT gi.course_id, gi.name, gi.item_type, gi.max_score, gi.weight, gi.is_included_in_final,
                   g.score AS student_score, g.percentage, g.letter_grade, g.feedback, g.is_overridden
            FROM grade_items gi
            LEFT JOIN grades g ON gi.id = g.grade_item_id AND g.student_id = ?
            WHERE gi.course_id IN (
                SELECT c.id FROM courses c
                JOIN unit_offerings uo ON c.unit_offering_id = uo.id
                JOIN registrations r ON r.unit_offering_id = uo.id
                WHERE r.student_user_id = ?
            )
            ORDER BY gi.course_id, gi.sort_order ASC, gi.id ASC
        ";
        $stmtG = $db->prepare($gradeSql);
        $stmtG->execute([$lookupId, $lookupId]);
        $gradesRaw = $stmtG->fetchAll(PDO::FETCH_ASSOC);

        // Group grades by course_id
        foreach ($gradesRaw as $g) {
            $courseGrades[$g['course_id']][] = $g;
        }
    } catch (PDOException $e) {
        $dbError = "Could not load detailed grades: " . $e->getMessage();
    }
}

// Group records by Semester for the Accordion
$groupedRecords = [];
foreach ($records as $row) {
    $semLabel = "AY " . $row['academic_year'] . " - Term " . $row['term'];
    if ((int)$row['is_current'] === 1) {
        $semLabel .= " <span class='badge bg-primary ms-2'>Current Semester</span>";
    }
    $groupedRecords[$semLabel][] = $row;
}

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

  <!-- Header -->
  <div class="d-flex justify-content-between align-items-center mb-3">
      <a href="students.php" class="btn btn-sm btn-outline-secondary">
          <i class="fas fa-arrow-left me-1"></i> Back to Students
      </a>
      <h5 class="mb-0"><i class="fas fa-book-reader me-2"></i> Academic Records</h5>
  </div>

  <!-- Student Profile Summary -->
  <div class="card shadow-sm border-0 mb-4">
      <div class="card-body" style="background-color: #f8f9fa;">
          <div class="row align-items-center">
              <div class="col-md-1 text-center">
                  <div class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center" style="width: 60px; height: 60px; font-size: 1.5rem;">
                      <i class="fas fa-user-graduate"></i>
                  </div>
              </div>
              <div class="col-md-4">
                  <h4 class="mb-1" style="font-weight: 700; color: #2d3748;"><?php echo htmlspecialchars($studentName); ?></h4>
                  <div class="text-muted small">
                      <i class="fas fa-id-card me-1"></i> <?php echo htmlspecialchars($student['admission_no'] ?? $student['username'] ?? 'N/A'); ?>
                  </div>
              </div>
              <div class="col-md-5 border-start">
                  <div class="row">
                      <div class="col-6 mb-1">
                          <small class="text-muted d-block">Programme</small>
                          <strong style="font-size: 0.9rem;"><?php echo htmlspecialchars($student['prog_code'] ?? 'Not Assigned'); ?></strong>
                      </div>
                      <div class="col-6 mb-1">
                          <small class="text-muted d-block">Current Year</small>
                          <strong style="font-size: 0.9rem;"><?php echo $student['current_year'] ? 'Year ' . (int)$student['current_year'] : '-'; ?></strong>
                      </div>
                      <div class="col-6">
                          <small class="text-muted d-block">Email</small>
                          <span style="font-size: 0.9rem;"><?php echo htmlspecialchars($student['email']); ?></span>
                      </div>
                      <div class="col-6">
                          <small class="text-muted d-block">Account Status</small>
                          <?php echo ((int)$student['is_active'] === 1) ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Inactive</span>'; ?>
                      </div>
                  </div>
              </div>
          </div>
      </div>
  </div>

  <!-- Academic Records Display -->
  <?php if (isset($dbError)): ?>
      <div class="alert alert-warning shadow-sm"><i class="fas fa-exclamation-triangle me-2"></i> <?php echo $dbError; ?></div>
  <?php elseif (empty($groupedRecords)): ?>
      <div class="card shadow-sm"><div class="card-body text-center py-5"><h5 class="text-muted">No Academic Registrations Found</h5></div></div>
  <?php else: ?>
      
      <div class="accordion shadow-sm" id="recordsAccordion">
          <?php 
          $isFirst = true;
          foreach ($groupedRecords as $semLabel => $semRecords): 
              $collapseId = "collapse_" . md5($semLabel);
          ?>
              <div class="accordion-item border-0 border-bottom">
                  <h2 class="accordion-header" id="heading_<?php echo $collapseId; ?>">
                      <button class="accordion-button <?php echo $isFirst ? '' : 'collapsed'; ?>" style="background-color: #fff; font-weight: 600;" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo $collapseId; ?>">
                          <i class="fas fa-calendar-alt text-muted me-2"></i> <?php echo $semLabel; ?>
                          <span class="badge bg-secondary ms-auto me-3"><?php echo count($semRecords); ?> Units</span>
                      </button>
                  </h2>
                  <div id="<?php echo $collapseId; ?>" class="accordion-collapse collapse <?php echo $isFirst ? 'show' : ''; ?>" data-bs-parent="#recordsAccordion">
                      <div class="accordion-body p-0">
                          <div class="table-responsive">
                              <table class="table table-hover align-middle mb-0" style="border-collapse: collapse;">
                                  <thead class="table-light">
                                      <tr>
                                          <th class="ps-4">Academic Unit & Instructor</th>
                                          <th style="width: 20%;">LMS Progress</th>
                                          <th class="text-center">Status</th>
                                          <th class="text-center">Final Score</th>
                                          <th></th>
                                      </tr>
                                  </thead>
                                  <tbody>
                                      <?php foreach ($semRecords as $row): 
                                          $cId = $row['course_id'];
                                          $hasGrades = $cId && isset($courseGrades[$cId]) && count($courseGrades[$cId]) > 0;
                                          
                                          // Instructor Logic
                                          $instrName = "TBA";
                                          if ($row['instr_fname'] || $row['instr_lname']) {
                                              $instrName = trim($row['instr_fname'] . ' ' . $row['instr_lname']);
                                          }

                                          // LMS Progress Logic
                                          $prog = (float)($row['progress_percentage'] ?? 0);
                                          $progColor = $prog >= 100 ? 'bg-success' : ($prog > 0 ? 'bg-primary' : 'bg-secondary');

                                          // Status Badge Logic
                                          if ($row['lms_status'] === null) {
                                              $statusBadge = '<span class="badge bg-light border text-dark" title="Student is registered, but course is not active on LMS">Registered Only</span>';
                                          } else {
                                              $status = strtolower($row['lms_status']);
                                              $statusBadge = '<span class="badge bg-secondary">Unknown</span>';
                                              if ($status == 'active') $statusBadge = '<span class="badge bg-primary">Active</span>';
                                              if ($status == 'completed') $statusBadge = '<span class="badge bg-success">Completed</span>';
                                              if ($status == 'pending') $statusBadge = '<span class="badge bg-warning text-dark">Pending</span>';
                                              if ($status == 'dropped' || $status == 'suspended') $statusBadge = '<span class="badge bg-danger">'.ucfirst($status).'</span>';
                                          }
                                      ?>
                                          <!-- Main Unit Row -->
                                          <tr>
                                              <td class="ps-4 py-3">
                                                  <strong><?php echo htmlspecialchars($row['unit_code']); ?></strong>
                                                  <span class="badge bg-info text-dark ms-1" style="font-size:0.6rem;"><?php echo (int)$row['credit_hours']; ?> CR</span><br>
                                                  <small class="text-muted d-block mb-1"><?php echo htmlspecialchars($row['unit_title']); ?></small>
                                                  <small class="text-secondary"><i class="fas fa-chalkboard-teacher me-1"></i> <?php echo htmlspecialchars($instrName); ?></small>
                                              </td>
                                              <td>
                                                  <?php if ($row['lms_status'] !== null): ?>
                                                      <div class="d-flex align-items-center" title="LMS Completion Progress">
                                                          <div class="progress flex-grow-1" style="height: 8px;">
                                                              <div class="progress-bar <?php echo $progColor; ?>" style="width: <?php echo $prog; ?>%;"></div>
                                                          </div>
                                                          <span class="ms-2 small text-muted" style="min-width: 35px;"><?php echo $prog; ?>%</span>
                                                      </div>
                                                  <?php else: ?>
                                                      <span class="small text-muted fst-italic">Not active on LMS</span>
                                                  <?php endif; ?>
                                              </td>
                                              <td class="text-center">
                                                  <?php echo $statusBadge; ?>
                                              </td>
                                              <td class="text-center">
                                                  <?php if ($row['final_score'] !== null): ?>
                                                      <strong class="fs-6"><?php echo (float)$row['final_score']; ?></strong>
                                                      <?php if ($row['final_grade']): ?>
                                                          <span class="badge border border-secondary text-dark ms-1"><?php echo htmlspecialchars($row['final_grade']); ?></span>
                                                      <?php endif; ?>
                                                  <?php else: ?>
                                                      <span class="text-muted">-</span>
                                                  <?php endif; ?>
                                              </td>
                                              <td class="text-end pe-4">
                                                  <?php if ($hasGrades): ?>
                                                      <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#grades_<?php echo $cId; ?>">
                                                          Assessments <i class="fas fa-chevron-down ms-1"></i>
                                                      </button>
                                                  <?php else: ?>
                                                      <span class="small text-muted fst-italic">No assessments</span>
                                                  <?php endif; ?>
                                              </td>
                                          </tr>

                                          <!-- Nested Grades Row -->
                                          <?php if ($hasGrades): ?>
                                              <tr id="grades_<?php echo $cId; ?>" class="collapse bg-light">
                                                  <td colspan="5" class="p-0 border-0">
                                                      <div class="p-3 bg-light border-bottom border-top shadow-inner">
                                                          <h6 class="text-muted small mb-2 text-uppercase fw-bold"><i class="fas fa-tasks me-1"></i> Grade Breakdown</h6>
                                                          <table class="table table-sm table-bordered bg-white mb-0 text-secondary">
                                                              <thead class="table-dark" style="font-size: 0.85rem;">
                                                                  <tr>
                                                                      <th>Assessment Name</th>
                                                                      <th>Type</th>
                                                                      <th class="text-center">Score</th>
                                                                      <th class="text-center">Grade / %</th>
                                                                      <th class="text-center">Feedback</th>
                                                                  </tr>
                                                              </thead>
                                                              <tbody style="font-size: 0.9rem;">
                                                                  <?php foreach ($courseGrades[$cId] as $gi): 
                                                                      $typeFormatted = ucwords(str_replace('_', ' ', $gi['item_type']));
                                                                      $stuScore = $gi['student_score'];
                                                                      $maxScore = (float)$gi['max_score'];
                                                                      
                                                                      $scoreText = '<span class="text-muted fst-italic">Pending</span>';
                                                                      if ($stuScore !== null) {
                                                                          $scoreText = "<strong>" . (float)$stuScore . "</strong> / " . $maxScore;
                                                                          if ((int)$gi['is_overridden'] === 1) {
                                                                              $scoreText .= ' <i class="fas fa-exclamation-circle text-warning" title="Manually Overridden"></i>';
                                                                          }
                                                                      }
                                                                      
                                                                      $gradeText = '-';
                                                                      if ($gi['letter_grade']) {
                                                                          $gradeText = '<span class="badge bg-secondary">' . htmlspecialchars($gi['letter_grade']) . '</span>';
                                                                      } elseif ($gi['percentage'] !== null) {
                                                                          $gradeText = (float)$gi['percentage'] . '%';
                                                                      }
                                                                  ?>
                                                                      <tr>
                                                                          <td>
                                                                              <?php echo htmlspecialchars($gi['name']); ?>
                                                                              <?php if(!(int)$gi['is_included_in_final']): ?>
                                                                                  <span class="badge bg-light text-dark border ms-1" style="font-size:0.6rem;" title="Does not count towards final score">Ungraded</span>
                                                                              <?php endif; ?>
                                                                          </td>
                                                                          <td><?php echo $typeFormatted; ?></td>
                                                                          <td class="text-center"><?php echo $scoreText; ?></td>
                                                                          <td class="text-center"><?php echo $gradeText; ?></td>
                                                                          <td class="text-center">
                                                                              <?php if (!empty($gi['feedback'])): ?>
                                                                                  <button type="button" class="btn btn-sm btn-link text-info p-0" title="<?php echo htmlspecialchars($gi['feedback']); ?>">
                                                                                      <i class="fas fa-comment-dots fs-5"></i>
                                                                                  </button>
                                                                              <?php else: ?>
                                                                                  <span class="text-muted">-</span>
                                                                              <?php endif; ?>
                                                                          </td>
                                                                      </tr>
                                                                  <?php endforeach; ?>
                                                              </tbody>
                                                          </table>
                                                      </div>
                                                  </td>
                                              </tr>
                                          <?php endif; ?>

                                      <?php endforeach; ?>
                                  </tbody>
                              </table>
                          </div>
                      </div>
                  </div>
              </div>
          <?php 
          $isFirst = false;
          endforeach; 
          ?>
      </div>
  <?php endif; ?>

</div>

<?php include 'includes/footer.php'; ?>