<?php
// ══════════════════════════════════════════════════════════════
//  hod/instructor_workload.php – Instructor Workload (HoD) FINAL
//  Advanced:
//   - Instructor selector (current semester workload under HoD dept programmes)
//   - Quick Unassign (transaction): unit_offerings + instructor_allocations + courses
//   - Export workload to CSV (GET download + CSRF token)
// ══════════════════════════════════════════════════════════════

$pageTitle = "Instructor Workload - TSMHS LMS";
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

if (!function_exists('cleanStr')) {
    function cleanStr($v): string { return trim((string)$v); }
}
requireRole('HoD');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

$hodId = (int)($_SESSION['user_id'] ?? 0);

/* ── Resolve HoD department_id (prefer staff) ────────────────── */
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

/* ── Current semester ───────────────────────────────────────── */
$currentSemester = $db->query("
    SELECT id, academic_year, term
    FROM semesters
    WHERE is_current=1
    ORDER BY id DESC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

$currentSemesterId = $currentSemester ? (int)$currentSemester['id'] : 0;
$currentSemesterName = $currentSemester ? ($currentSemester['academic_year'].' - Term '.$currentSemester['term']) : 'Not set';

/* ── Inputs ─────────────────────────────────────────────────── */
$selectedInstructorId = (int)($_GET['instructor_id'] ?? 0);
$q = cleanStr($_GET['q'] ?? '');
$export = (int)($_GET['export'] ?? 0);

/* ── Helpers ────────────────────────────────────────────────── */
function instructorHasWorkloadInHodDept(PDO $db, int $semesterId, int $hodDeptId, int $instructorId): bool {
    $st = $db->prepare("
        SELECT 1
        FROM unit_offerings uo
        JOIN programmes p ON p.id = uo.programme_id
        WHERE uo.semester_id = ?
          AND uo.is_active = 1
          AND p.department_id = ?
          AND uo.instructor_id = ?
        LIMIT 1
    ");
    $st->execute([$semesterId, $hodDeptId, $instructorId]);
    return (bool)$st->fetchColumn();
}

function fetchInstructorWorkload(PDO $db, int $semesterId, int $hodDeptId, int $instructorId): array {
    $st = $db->prepare("
        SELECT
          uo.id AS unit_offering_id,
          p.code AS programme_code,
          p.title AS programme_title,

          un.code AS unit_code,
          un.title AS unit_title,
          du.name AS unit_department,

          uo.max_students,
          COUNT(r.id) AS registered_count,

          uo.updated_at,
          ia.assigned_at,
          CONCAT(ah.first_name,' ',ah.last_name) AS assigned_by_name

        FROM unit_offerings uo
        JOIN programmes p ON p.id = uo.programme_id
        JOIN units un ON un.id = uo.unit_id
        LEFT JOIN departments du ON du.id = un.department_id

        LEFT JOIN registrations r ON r.unit_offering_id = uo.id
        LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id
        LEFT JOIN users ah ON ah.id = uo.assigned_by_hod_id

        WHERE uo.semester_id = ?
          AND uo.is_active = 1
          AND p.department_id = ?
          AND uo.instructor_id = ?
        GROUP BY uo.id
        ORDER BY p.code, un.code
    ");
    $st->execute([$semesterId, $hodDeptId, $instructorId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/* ── CSV Export (GET) ───────────────────────────────────────── */
if ($export === 1) {
    // CSRF on download link
    $csrf = (string)($_GET['csrf'] ?? '');
    if (empty($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        http_response_code(403);
        exit("Invalid CSRF token.");
    }
    if (!$currentSemesterId) {
        http_response_code(400);
        exit("No current semester set.");
    }
    if ($selectedInstructorId <= 0) {
        http_response_code(400);
        exit("No instructor selected.");
    }
    if (!instructorHasWorkloadInHodDept($db, $currentSemesterId, $deptId, $selectedInstructorId)) {
        http_response_code(403);
        exit("Not allowed.");
    }

    // Get instructor name for filename
    $st = $db->prepare("SELECT first_name, last_name, username FROM users WHERE id=? LIMIT 1");
    $st->execute([$selectedInstructorId]);
    $u = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    $name = trim(($u['first_name'] ?? '').' '.($u['last_name'] ?? ''));
    if ($name === '') $name = (string)($u['username'] ?? 'instructor');

    $safeName = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', $name);
    $safeSem  = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', $currentSemesterName);
    $filename = "workload_{$safeName}_{$safeSem}.csv";

    $rows = fetchInstructorWorkload($db, $currentSemesterId, $deptId, $selectedInstructorId);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');

    // metadata
    fputcsv($out, ['Instructor Workload Export']);
    fputcsv($out, ['Semester', $currentSemesterName]);
    fputcsv($out, ['Instructor', $name]);
    fputcsv($out, []); // blank line

    // header row
    fputcsv($out, [
        'Programme Code','Programme Title',
        'Unit Code','Unit Title','Unit Department',
        'Registered','Max Students',
        'Assigned At','Assigned By'
    ]);

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['programme_code'] ?? '',
            $r['programme_title'] ?? '',
            $r['unit_code'] ?? '',
            $r['unit_title'] ?? '',
            $r['unit_department'] ?? '',
            (int)($r['registered_count'] ?? 0),
            (int)($r['max_students'] ?? 0),
            $r['assigned_at'] ?? ($r['updated_at'] ?? ''),
            $r['assigned_by_name'] ?? ''
        ]);
    }

    fclose($out);
    exit;
}

/* ── Messages ───────────────────────────────────────────────── */
$success = '';
$error = '';
if (!empty($_GET['msg'])) {
    $m = (string)$_GET['msg'];
    if (stripos($m, 'fail') !== false || stripos($m, 'error') !== false) $error = $m;
    else $success = $m;
}

/* ── POST: Quick Unassign ───────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'unassign_offering') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Invalid CSRF token. Refresh and try again.";
    } elseif (!$currentSemesterId) {
        $error = "No current semester set.";
    } else {
        $offeringId = (int)($_POST['unit_offering_id'] ?? 0);
        $selectedInstructorId = (int)($_POST['instructor_id'] ?? 0);

        try {
            if ($offeringId <= 0 || $selectedInstructorId <= 0) throw new Exception("Invalid input.");

            // Must belong to current semester + HoD dept programmes + currently assigned to instructor
            $st = $db->prepare("
                SELECT 1
                FROM unit_offerings uo
                JOIN programmes p ON p.id = uo.programme_id
                WHERE uo.id = ?
                  AND uo.semester_id = ?
                  AND uo.is_active = 1
                  AND p.department_id = ?
                  AND uo.instructor_id = ?
                LIMIT 1
            ");
            $st->execute([$offeringId, $currentSemesterId, $deptId, $selectedInstructorId]);
            if (!$st->fetchColumn()) throw new Exception("Offering not found or not allowed.");

            $db->beginTransaction();

            $db->prepare("UPDATE unit_offerings SET instructor_id=NULL, updated_at=CURRENT_TIMESTAMP WHERE id=?")
               ->execute([$offeringId]);

            $db->prepare("DELETE FROM instructor_allocations WHERE unit_offering_id=?")
               ->execute([$offeringId]);

            $db->prepare("UPDATE courses SET instructor_id=NULL WHERE unit_offering_id=?")
               ->execute([$offeringId]);

            $db->commit();

            header("Location: instructor_workload.php?" . http_build_query([
                'instructor_id' => $selectedInstructorId,
                'msg' => 'Unassigned successfully.'
            ]));
            exit;

        } catch (Throwable $e) {
            $db->rollBack();
            $error = "Unassign failed: " . $e->getMessage();
        }
    }
}

/* ── Instructor list (instructors WITH current workload under HoD dept programmes) ── */
$instructorRows = [];
if ($currentSemesterId) {
    $whereQ = "";
    $params = [$currentSemesterId, $deptId];

    if ($q !== '') {
        $whereQ = " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)";
        $like = "%{$q}%";
        $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    }

    $st = $db->prepare("
        SELECT
          u.id,
          u.first_name, u.last_name, u.username, u.email,
          d.name AS instructor_department,

          COUNT(DISTINCT uo.id) AS assigned_units,
          COUNT(r.id) AS total_registrations,
          MAX(COALESCE(ia.assigned_at, uo.updated_at)) AS last_assigned_at

        FROM unit_offerings uo
        JOIN programmes p ON p.id = uo.programme_id
        JOIN users u ON u.id = uo.instructor_id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN registrations r ON r.unit_offering_id = uo.id
        LEFT JOIN instructor_allocations ia ON ia.unit_offering_id = uo.id

        WHERE uo.semester_id = ?
          AND uo.is_active = 1
          AND uo.instructor_id IS NOT NULL
          AND p.department_id = ?
          $whereQ
        GROUP BY u.id
        ORDER BY assigned_units DESC, u.first_name, u.last_name
    ");
    $st->execute($params);
    $instructorRows = $st->fetchAll(PDO::FETCH_ASSOC);
}

/* ── Workload for selected instructor ───────────────────────── */
$selectedInstructor = null;
$workload = [];
$workloadStats = ['units' => 0, 'registrations' => 0];

if ($currentSemesterId && $selectedInstructorId > 0) {
    // instructor basic info
    $st = $db->prepare("
        SELECT u.id, u.first_name, u.last_name, u.username, u.email,
               d.name AS instructor_department
        FROM users u
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.id = ?
          AND u.role = 'instructor'
        LIMIT 1
    ");
    $st->execute([$selectedInstructorId]);
    $selectedInstructor = $st->fetch(PDO::FETCH_ASSOC);

    // verify HoD is allowed (workload under HoD dept programmes)
    if (!instructorHasWorkloadInHodDept($db, $currentSemesterId, $deptId, $selectedInstructorId)) {
        $selectedInstructor = null;
        $workload = [];
    } else {
        $workload = fetchInstructorWorkload($db, $currentSemesterId, $deptId, $selectedInstructorId);
        $workloadStats['units'] = count($workload);
        $workloadStats['registrations'] = array_sum(array_map(fn($x) => (int)$x['registered_count'], $workload));
    }
}

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
  <div class="content-card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0"><i class="fas fa-briefcase me-2"></i>Instructor Workload</h5>
        <div class="small text-muted">Current Semester: <strong><?php echo htmlspecialchars($currentSemesterName); ?></strong></div>
      </div>
      <a class="btn btn-sm btn-outline-secondary" href="instructors.php">← Back to Instructors</a>
    </div>

    <div class="card-body">
      <?php if (!$currentSemesterId): ?>
        <div class="alert alert-danger">
          No current semester set. Please set the current semester first.
          <a href="set_current_semester.php" class="alert-link">Set Current Semester</a>
        </div>
      <?php endif; ?>

      <?php if (!empty($success)): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
      <?php if (!empty($error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

      <form class="row g-2 mb-3" method="GET">
        <div class="col-md-6">
          <label class="form-label">Select Instructor (with current workload)</label>
          <select name="instructor_id" class="form-select" onchange="this.form.submit()">
            <option value="0">-- Select --</option>
            <?php foreach ($instructorRows as $r): ?>
              <?php
                $name = trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? ''));
                $name = $name !== '' ? $name : ($r['username'] ?? $r['email']);
              ?>
              <option value="<?php echo (int)$r['id']; ?>" <?php echo ((int)$r['id'] === $selectedInstructorId) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($name . " ({$r['assigned_units']} units)"); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-4">
          <label class="form-label">Search Instructor</label>
          <input name="q" class="form-control" value="<?php echo htmlspecialchars($q); ?>" placeholder="Name / Username / Email">
        </div>

        <div class="col-md-2 d-flex align-items-end">
          <button class="btn btn-primary w-100" type="submit">Search</button>
        </div>
      </form>

      <?php if ($selectedInstructorId > 0 && $selectedInstructor): ?>
        <div class="d-flex justify-content-between align-items-center mb-2">
          <div class="small text-muted">
            Showing workload for:
            <strong>
              <?php
                $nm = trim(($selectedInstructor['first_name'] ?? '').' '.($selectedInstructor['last_name'] ?? ''));
                echo htmlspecialchars($nm !== '' ? $nm : ($selectedInstructor['username'] ?? $selectedInstructor['email']));
              ?>
            </strong>
          </div>

          <a class="btn btn-sm btn-outline-success"
             href="instructor_workload.php?<?php echo http_build_query([
                 'instructor_id' => $selectedInstructorId,
                 'export' => 1,
                 'csrf' => $csrf_token
             ]); ?>">
            Export CSV
          </a>
        </div>
      <?php endif; ?>

      <?php if ($selectedInstructorId <= 0): ?>
        <div class="text-muted">Select an instructor to view workload and export.</div>
      <?php else: ?>

        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <div class="p-3 rounded" style="background:#f7fafc;border:1px solid #e2e8f0;">
              <div class="small text-muted">Units Assigned</div>
              <div style="font-weight:700;"><?php echo (int)$workloadStats['units']; ?></div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="p-3 rounded" style="background:#ebf8ff;border:1px solid #bee3f8;">
              <div class="small text-muted">Total Registrations</div>
              <div style="font-weight:700;"><?php echo (int)$workloadStats['registrations']; ?></div>
            </div>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-sm table-striped align-middle">
            <thead>
              <tr>
                <th>Programme</th>
                <th>Unit</th>
                <th>Unit Dept</th>
                <th class="text-center">Registered</th>
                <th>Assigned At</th>
                <th>Assigned By</th>
                <th class="text-end">Quick Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($workload)): ?>
                <tr><td colspan="7" class="text-muted text-center py-4">No workload found.</td></tr>
              <?php else: ?>
                <?php foreach ($workload as $w): ?>
                  <tr>
                    <td>
                      <strong><?php echo htmlspecialchars($w['programme_code']); ?></strong><br>
                      <small class="text-muted"><?php echo htmlspecialchars($w['programme_title']); ?></small>
                    </td>
                    <td>
                      <strong><?php echo htmlspecialchars($w['unit_code']); ?></strong><br>
                      <small class="text-muted"><?php echo htmlspecialchars($w['unit_title']); ?></small>
                    </td>
                    <td><?php echo htmlspecialchars($w['unit_department'] ?? ''); ?></td>
                    <td class="text-center"><span class="badge bg-primary"><?php echo (int)$w['registered_count']; ?></span></td>
                    <td><?php echo htmlspecialchars($w['assigned_at'] ?? $w['updated_at'] ?? '-'); ?></td>
                    <td><?php echo htmlspecialchars($w['assigned_by_name'] ?? '-'); ?></td>
                    <td class="text-end">
                      <form method="POST" onsubmit="return confirm('Unassign this unit from the instructor?');" style="display:inline-block;">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="action" value="unassign_offering">
                        <input type="hidden" name="unit_offering_id" value="<?php echo (int)$w['unit_offering_id']; ?>">
                        <input type="hidden" name="instructor_id" value="<?php echo (int)$selectedInstructorId; ?>">
                        <button class="btn btn-sm btn-outline-danger" type="submit">Unassign</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      <?php endif; ?>

    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>