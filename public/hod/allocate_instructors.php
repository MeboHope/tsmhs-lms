<?php
// ══════════════════════════════════════════════════════════════
//  hod/allocate_instructors.php  –  FINAL ADVANCED
//  Advanced:
//   - Back to Offerings button (returns to exact semester/programme/year)
//   - Preserves from params across Assign/Unassign (PRG redirect)
//   - Focus/highlight + auto-scroll to a specific offering row
//   - Updates: unit_offerings (truth), instructor_allocations (mirror), courses (optional sync)
// ══════════════════════════════════════════════════════════════

$pageTitle = "Allocate Instructors - TSMHS LMS";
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

if (!function_exists('clean')) {
    function clean($v): string { return trim((string)$v); }
}
requireRole('HoD');

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf_token = $_SESSION['csrf_token'];

$database = new Database();
$db = $database->getConnection();

$user  = getCurrentUser();

$hodId = (int)($_SESSION['user_id'] ?? 0);

/* ── Resolve HoD department_id ───────────────────────────────── */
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
$deptWarning = $deptId ? null : "HoD not assigned to any department. Please ask admin to assign your department.";

/* ── Current semester + term ────────────────────────────────── */
$currentSemester = $db->query("
    SELECT id, academic_year, term
    FROM semesters
    WHERE is_current=1
    ORDER BY id DESC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

$currentSemesterId = $currentSemester ? (int)$currentSemester['id'] : 0;
$currentTerm = $currentSemester ? (int)$currentSemester['term'] : 0;
$currentSemesterName = $currentSemester ? ($currentSemester['academic_year'].' - Term '.$currentSemester['term']) : 'Not set';

/* ── “From offerings” params (for back button) ───────────────── */
$from = clean($_GET['from'] ?? '');
$fromSemesterId = (int)($_GET['from_semester_id'] ?? 0); // offerings page semester
$backToOfferingsUrl = '';

/* ── Filters / focus ────────────────────────────────────────── */
$filterProgrammeId = (int)($_GET['programme_id'] ?? 0);
$filterYear = (int)($_GET['year'] ?? 0);
$filterStatus = clean($_GET['status'] ?? 'all');
$focusOfferingId = (int)($_GET['unit_offering_id'] ?? 0);

$success = '';
$error = '';

if (!empty($_GET['msg'])) {
    $m = (string)$_GET['msg'];
    if (stripos($m, 'fail') !== false || stripos($m, 'error') !== false) $error = $m;
    else $success = $m;
}

/* Build back URL if we came from offerings */
if ($from === 'offerings' && $fromSemesterId > 0 && $filterProgrammeId > 0 && $filterYear > 0) {
    $backToOfferingsUrl = 'unit_offerings.php?' . http_build_query([
        'semester_id' => $fromSemesterId,
        'programme_id' => $filterProgrammeId,
        'year' => $filterYear,
    ]);
}

/* ── Programmes list (HoD dept) ─────────────────────────────── */
$programmes = [];
if ($deptId) {
    $st = $db->prepare("SELECT id, code, title FROM programmes WHERE department_id=? AND status='active' ORDER BY title");
    $st->execute([$deptId]);
    $programmes = $st->fetchAll(PDO::FETCH_ASSOC);
}

/* ── Instructors grouped by department ───────────────────────── */
$instructorsByDept = [];
$st = $db->query("
    SELECT id, first_name, last_name, username, email, department_id
    FROM users
    WHERE role='instructor' AND is_active=1 AND department_id IS NOT NULL
    ORDER BY first_name, last_name, username
");
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $ins) {
    $did = (int)$ins['department_id'];
    $instructorsByDept[$did][] = $ins;
}

/* ── Auto-resolve programme/year from focus offering if needed ─ */
if ($focusOfferingId > 0 && ($filterProgrammeId <= 0 || $filterYear <= 0)) {
    $st = $db->prepare("
        SELECT uo.programme_id, c.year_of_study
        FROM unit_offerings uo
        JOIN curriculum c
          ON c.programme_id = uo.programme_id
         AND c.unit_id = uo.unit_id
        WHERE uo.id = ?
        LIMIT 1
    ");
    $st->execute([$focusOfferingId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if ($r) {
        if ($filterProgrammeId <= 0) $filterProgrammeId = (int)$r['programme_id'];
        if ($filterYear <= 0) $filterYear = (int)$r['year_of_study'];
    }
}

/* ── Helpers ────────────────────────────────────────────────── */
function offeringAllowed(PDO $db, int $offeringId, int $semesterId, int $hodDeptId, int $term, int $year): bool {
    $st = $db->prepare("
        SELECT COUNT(*)
        FROM unit_offerings uo
        JOIN programmes p ON p.id = uo.programme_id
        JOIN curriculum c
          ON c.programme_id = uo.programme_id
         AND c.unit_id = uo.unit_id
         AND c.term = ?
         AND c.year_of_study = ?
        WHERE uo.id = ?
          AND uo.semester_id = ?
          AND p.department_id = ?
          AND uo.is_active = 1
    ");
    $st->execute([$term, $year, $offeringId, $semesterId, $hodDeptId]);
    return (int)$st->fetchColumn() === 1;
}

function instructorMatchesUnitDept(PDO $db, int $offeringId, int $instructorId): bool {
    $st = $db->prepare("
        SELECT COUNT(*)
        FROM unit_offerings uo
        JOIN units u ON u.id = uo.unit_id
        JOIN users ins ON ins.id = ?
        WHERE uo.id = ?
          AND ins.role='instructor'
          AND ins.is_active=1
          AND ins.department_id = u.department_id
    ");
    $st->execute([$instructorId, $offeringId]);
    return (int)$st->fetchColumn() === 1;
}

/* ── POST allocate/unassign (PRG redirect back to focus) ─────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_action'])) {

    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Invalid CSRF token. Refresh and try again.";
    } elseif (!$deptId) {
        $error = "HoD department not assigned.";
    } elseif (!$currentSemesterId || !$currentTerm) {
        $error = "No current semester set.";
    } else {
        $do = (string)$_POST['do_action'];
        $yearPosted = (int)($_POST['year'] ?? 0);
        $offeringId = (int)($_POST['unit_offering_id'] ?? 0);

        // preserve from params across redirect
        $fromPosted = clean($_POST['from'] ?? '');
        $fromSemesterPosted = (int)($_POST['from_semester_id'] ?? 0);

        if ($yearPosted <= 0) {
            $error = "Select Year of Study first.";
        } elseif ($offeringId <= 0) {
            $error = "Invalid offering.";
        } elseif (!offeringAllowed($db, $offeringId, $currentSemesterId, $deptId, $currentTerm, $yearPosted)) {
            $error = "Offering not allowed (not current semester/term curriculum / not in your department / not active).";
        } else {

            try {
                $db->beginTransaction();

                if ($do === 'allocate') {
                    $instructorId = (int)($_POST['instructor_user_id'] ?? 0);
                    if ($instructorId <= 0) throw new Exception("Select an instructor.");
                    if (!instructorMatchesUnitDept($db, $offeringId, $instructorId)) {
                        throw new Exception("Instructor must belong to the unit's department.");
                    }

                    // Truth
                    $db->prepare("UPDATE unit_offerings SET instructor_id=?, assigned_by_hod_id=?, updated_at=CURRENT_TIMESTAMP WHERE id=?")
                       ->execute([$instructorId, $hodId, $offeringId]);

                    // Mirror/audit
                    $db->prepare("
                        INSERT INTO instructor_allocations (unit_offering_id, instructor_user_id, assigned_by_user_id, assigned_at)
                        VALUES (?, ?, ?, NOW())
                        ON DUPLICATE KEY UPDATE
                          instructor_user_id = VALUES(instructor_user_id),
                          assigned_by_user_id = VALUES(assigned_by_user_id),
                          assigned_at = NOW()
                    ")->execute([$offeringId, $instructorId, $hodId]);

                    // Optional: sync courses
                    $db->prepare("UPDATE courses SET instructor_id=? WHERE unit_offering_id=?")
                       ->execute([$instructorId, $offeringId]);

                    $msg = "Instructor assigned successfully.";
                }

                if ($do === 'unassign') {
                    $db->prepare("UPDATE unit_offerings SET instructor_id=NULL, updated_at=CURRENT_TIMESTAMP WHERE id=?")
                       ->execute([$offeringId]);

                    $db->prepare("DELETE FROM instructor_allocations WHERE unit_offering_id=?")
                       ->execute([$offeringId]);

                    $db->prepare("UPDATE courses SET instructor_id=NULL WHERE unit_offering_id=?")
                       ->execute([$offeringId]);

                    $msg = "Instructor unassigned.";
                }

                $db->commit();

                // PRG redirect back focused (and preserve from params)
                $qs = [
                    'programme_id' => $filterProgrammeId,
                    'year' => $yearPosted,
                    'status' => $filterStatus,
                    'unit_offering_id' => $offeringId,
                    'msg' => $msg,
                ];
                if ($fromPosted === 'offerings') {
                    $qs['from'] = 'offerings';
                    $qs['from_semester_id'] = $fromSemesterPosted;
                }
                header("Location: allocate_instructors.php?" . http_build_query($qs));
                exit;

            } catch (Throwable $e) {
                $db->rollBack();
                $error = "Action failed: " . $e->getMessage();
            }
        }
    }
}

/* ── Build offerings list ───────────────────────────────────── */
$offerings = [];
$stats = ['total'=>0,'allocated'=>0,'unallocated'=>0];

if ($deptId && $currentSemesterId && $filterProgrammeId > 0 && $filterYear > 0) {

    $where = "WHERE uo.semester_id=? AND uo.is_active=1 AND p.department_id=? AND p.id=? AND c.term=? AND c.year_of_study=?";
    $params = [$currentSemesterId, $deptId, $filterProgrammeId, $currentTerm, $filterYear];

    if ($filterStatus === 'allocated') $where .= " AND uo.instructor_id IS NOT NULL";
    if ($filterStatus === 'unallocated') $where .= " AND uo.instructor_id IS NULL";

    if ($focusOfferingId > 0) {
        $where .= " AND uo.id=?";
        $params[] = $focusOfferingId;
    }

    $sql = "
      SELECT
        uo.id AS unit_offering_id,
        p.code AS programme_code,
        p.title AS programme_title,
        u.code AS unit_code,
        u.title AS unit_title,
        u.department_id AS unit_department_id,
        d.name AS unit_department_name,
        uo.instructor_id,
        ia.assigned_at,
        ins.first_name AS ins_first,
        ins.last_name AS ins_last,
        (SELECT COUNT(*) FROM registrations r WHERE r.unit_offering_id = uo.id) AS registered_count
      FROM unit_offerings uo
      JOIN programmes p ON p.id = uo.programme_id
      JOIN units u ON u.id = uo.unit_id
      LEFT JOIN departments d ON d.id = u.department_id
      JOIN curriculum c
        ON c.programme_id = uo.programme_id
       AND c.unit_id = uo.unit_id
       AND c.term = ?
       AND c.year_of_study = ?
      LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id
      LEFT JOIN users ins ON ins.id = uo.instructor_id
      $where
      ORDER BY u.code
    ";
    $finalParams = [$currentTerm, $filterYear, ...$params];

    $st = $db->prepare($sql);
    $st->execute($finalParams);
    $offerings = $st->fetchAll(PDO::FETCH_ASSOC);

    $st = $db->prepare("
      SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN uo.instructor_id IS NOT NULL THEN 1 ELSE 0 END) AS allocated,
        SUM(CASE WHEN uo.instructor_id IS NULL THEN 1 ELSE 0 END) AS unallocated
      FROM unit_offerings uo
      JOIN programmes p ON p.id = uo.programme_id
      JOIN curriculum c
        ON c.programme_id = uo.programme_id
       AND c.unit_id = uo.unit_id
       AND c.term = ?
       AND c.year_of_study = ?
      WHERE uo.semester_id = ?
        AND uo.is_active = 1
        AND p.department_id = ?
        AND p.id = ?
    ");
    $st->execute([$currentTerm, $filterYear, $currentSemesterId, $deptId, $filterProgrammeId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if ($r) $stats = ['total'=>(int)$r['total'], 'allocated'=>(int)$r['allocated'], 'unallocated'=>(int)$r['unallocated']];
}

/* ── Layout ─────────────────────────────────────────────────── */
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

  <?php if (!empty($deptWarning)): ?>
    <div class="alert alert-warning"><?php echo htmlspecialchars($deptWarning); ?></div>
  <?php endif; ?>

  <?php if (!$currentSemesterId): ?>
    <div class="alert alert-danger">
      No current semester found. Please set the current semester first.
      <a href="set_current_semester.php" class="alert-link">Set Current Semester</a>
    </div>
  <?php endif; ?>

  <?php if (!empty($success)): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
  <?php endif; ?>

  <?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
  <?php endif; ?>

  <div class="content-card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0"><i class="fas fa-user-tie me-2"></i>Allocate Instructors</h5>
        <div class="small text-muted">Current Semester: <strong><?php echo htmlspecialchars($currentSemesterName); ?></strong></div>
      </div>

      <div class="d-flex gap-2">
        <?php if ($backToOfferingsUrl): ?>
          <a class="btn btn-sm btn-outline-secondary" href="<?php echo htmlspecialchars($backToOfferingsUrl); ?>">
            ← Back to Offerings
          </a>
        <?php endif; ?>

        <a class="btn btn-sm btn-outline-primary" href="unit_offerings.php<?php
          // convenience: if we have from_semester, keep it
          echo ($fromSemesterId > 0 && $filterProgrammeId > 0 && $filterYear > 0)
            ? ('?'.http_build_query(['semester_id'=>$fromSemesterId,'programme_id'=>$filterProgrammeId,'year'=>$filterYear]))
            : '';
        ?>">
          Offer Units
        </a>
      </div>
    </div>

    <div class="card-body">
      <div class="row g-4 mb-3">
        <div class="col-lg-4 col-md-6">
          <div class="stat-card">
            <div class="icon blue"><i class="fas fa-list"></i></div>
            <div class="stat-info">
              <h3><?php echo (int)$stats['total']; ?></h3>
              <p>Offerings</p>
            </div>
          </div>
        </div>
        <div class="col-lg-4 col-md-6">
          <div class="stat-card">
            <div class="icon green"><i class="fas fa-user-check"></i></div>
            <div class="stat-info">
              <h3><?php echo (int)$stats['allocated']; ?></h3>
              <p>Allocated</p>
            </div>
          </div>
        </div>
        <div class="col-lg-4 col-md-6">
          <div class="stat-card">
            <div class="icon orange"><i class="fas fa-user-times"></i></div>
            <div class="stat-info">
              <h3><?php echo (int)$stats['unallocated']; ?></h3>
              <p>Unallocated</p>
            </div>
          </div>
        </div>
      </div>

      <form method="GET" class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <select name="programme_id" class="form-select form-select-sm" style="min-width:220px;" required>
          <option value="">Select Programme</option>
          <?php foreach ($programmes as $p): ?>
            <option value="<?php echo (int)$p['id']; ?>" <?php echo ($filterProgrammeId === (int)$p['id']) ? 'selected' : ''; ?>>
              <?php echo htmlspecialchars($p['code'] . ' - ' . $p['title']); ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select name="year" class="form-select form-select-sm" style="width:140px;" required>
          <option value="">Year</option>
          <?php for ($y=1; $y<=6; $y++): ?>
            <option value="<?php echo $y; ?>" <?php echo ($filterYear === $y) ? 'selected' : ''; ?>>Year <?php echo $y; ?></option>
          <?php endfor; ?>
        </select>

        <select name="status" class="form-select form-select-sm" style="width:160px;">
          <option value="all" <?php echo $filterStatus === 'all' ? 'selected' : ''; ?>>All</option>
          <option value="allocated" <?php echo $filterStatus === 'allocated' ? 'selected' : ''; ?>>Allocated</option>
          <option value="unallocated" <?php echo $filterStatus === 'unallocated' ? 'selected' : ''; ?>>Unallocated</option>
        </select>

        <?php if ($from === 'offerings' && $fromSemesterId > 0): ?>
          <input type="hidden" name="from" value="offerings">
          <input type="hidden" name="from_semester_id" value="<?php echo (int)$fromSemesterId; ?>">
        <?php endif; ?>

        <button class="btn btn-sm btn-outline-primary" type="submit">Filter</button>
        <a class="btn btn-sm btn-outline-secondary" href="allocate_instructors.php">Reset</a>
      </form>

      <?php if (!$deptId): ?>
        <div class="text-muted">Assign your department to manage allocations.</div>
      <?php elseif (!$currentSemesterId): ?>
        <div class="text-muted">Set the current semester to manage allocations.</div>
      <?php elseif ($filterProgrammeId <= 0 || $filterYear <= 0): ?>
        <div class="text-muted">Select Programme and Year to view offerings for the current term.</div>
      <?php elseif (empty($offerings)): ?>
        <div class="text-muted">
          No offerings found for this Programme/Year/Current Term.
          Create offerings first in <a href="unit_offerings.php">Unit Offerings</a>.
        </div>
      <?php else: ?>

        <div class="table-responsive">
          <table class="table table-sm table-striped align-middle mb-0">
            <thead>
              <tr>
                <th>Programme</th>
                <th>Unit</th>
                <th class="text-center">Registered</th>
                <th>Instructor</th>
                <th>Assigned</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($offerings as $o): ?>
              <?php
                $isAllocated = !empty($o['instructor_id']);
                $insName = trim(($o['ins_first'] ?? '') . ' ' . ($o['ins_last'] ?? ''));
                $unitDeptId = (int)($o['unit_department_id'] ?? 0);
                $deptInstructorList = $instructorsByDept[$unitDeptId] ?? [];
                $isFocus = ($focusOfferingId > 0 && $focusOfferingId === (int)$o['unit_offering_id']);
              ?>
              <tr class="<?php echo $isFocus ? 'table-warning' : ''; ?>"
                  data-offering-id="<?php echo (int)$o['unit_offering_id']; ?>">
                <td>
                  <div style="font-weight:700;"><?php echo htmlspecialchars($o['programme_code']); ?></div>
                  <div class="text-muted small"><?php echo htmlspecialchars($o['programme_title']); ?></div>
                </td>

                <td>
                  <div style="font-weight:700;"><?php echo htmlspecialchars($o['unit_code']); ?></div>
                  <div class="text-muted small">
                    <?php echo htmlspecialchars($o['unit_title']); ?>
                    <?php if (!empty($o['unit_department_name'])): ?>
                      • <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($o['unit_department_name']); ?></span>
                    <?php endif; ?>
                  </div>
                </td>

                <td class="text-center">
                  <span class="badge bg-primary"><?php echo (int)$o['registered_count']; ?></span>
                </td>

                <td>
                  <?php if ($isAllocated): ?>
                    <span class="badge bg-success">Allocated</span>
                    <div class="small mt-1"><?php echo htmlspecialchars($insName ?: 'Instructor'); ?></div>
                  <?php else: ?>
                    <span class="badge bg-warning text-dark">Not Allocated</span>
                  <?php endif; ?>
                </td>

                <td><?php echo $isAllocated && !empty($o['assigned_at']) ? htmlspecialchars($o['assigned_at']) : '-'; ?></td>

                <td class="text-end">
                  <form method="POST" class="d-inline-flex gap-2 align-items-center">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="do_action" value="allocate">
                    <input type="hidden" name="unit_offering_id" value="<?php echo (int)$o['unit_offering_id']; ?>">
                    <input type="hidden" name="year" value="<?php echo (int)$filterYear; ?>">

                    <?php if ($from === 'offerings' && $fromSemesterId > 0): ?>
                      <input type="hidden" name="from" value="offerings">
                      <input type="hidden" name="from_semester_id" value="<?php echo (int)$fromSemesterId; ?>">
                    <?php endif; ?>

                    <select name="instructor_user_id" class="form-select form-select-sm" style="width:240px;" required
                      <?php echo empty($deptInstructorList) ? 'disabled' : ''; ?>>
                      <option value="">
                        <?php echo empty($deptInstructorList) ? '-- No instructors in unit department --' : '-- Select instructor --'; ?>
                      </option>
                      <?php foreach ($deptInstructorList as $ins): ?>
                        <?php
                          $optName = trim(($ins['first_name'] ?? '').' '.($ins['last_name'] ?? ''));
                          $optName = $optName !== '' ? $optName : ($ins['username'] ?? $ins['email'] ?? 'Instructor');
                          $selected = ((int)$o['instructor_id'] === (int)$ins['id']) ? 'selected' : '';
                        ?>
                        <option value="<?php echo (int)$ins['id']; ?>" <?php echo $selected; ?>>
                          <?php echo htmlspecialchars($optName); ?>
                        </option>
                      <?php endforeach; ?>
                    </select>

                    <button class="btn btn-sm btn-success" type="submit" <?php echo empty($deptInstructorList) ? 'disabled' : ''; ?>>
                      <?php echo $isAllocated ? 'Re-Assign' : 'Assign'; ?>
                    </button>
                  </form>

                  <?php if ($isAllocated): ?>
                    <form method="POST" style="display:inline-block;" onsubmit="return confirm('Unassign this instructor?');">
                      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                      <input type="hidden" name="do_action" value="unassign">
                      <input type="hidden" name="unit_offering_id" value="<?php echo (int)$o['unit_offering_id']; ?>">
                      <input type="hidden" name="year" value="<?php echo (int)$filterYear; ?>">

                      <?php if ($from === 'offerings' && $fromSemesterId > 0): ?>
                        <input type="hidden" name="from" value="offerings">
                        <input type="hidden" name="from_semester_id" value="<?php echo (int)$fromSemesterId; ?>">
                      <?php endif; ?>

                      <button class="btn btn-sm btn-outline-danger" type="submit">Unassign</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <script>
        (function(){
          const focusId = <?php echo (int)$focusOfferingId; ?>;
          if (!focusId) return;
          const row = document.querySelector(`tr[data-offering-id="${focusId}"]`);
          if (row) row.scrollIntoView({behavior:'smooth', block:'center'});
        })();
        </script>

      <?php endif; ?>
    </div>
  </div>

</div>

<?php include 'includes/footer.php'; ?>