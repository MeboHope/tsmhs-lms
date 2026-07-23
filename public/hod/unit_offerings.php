<?php
// ══════════════════════════════════════════════════════════════
//  hod/unit_offerings.php  –  Offer Units (from Curriculum) FINAL
// ══════════════════════════════════════════════════════════════

$pageTitle = "Unit Offerings - TSMHS LMS";
require_once '../database.php';

session_start();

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

// ══════════════════════════════════════════════════════════════
//  ADDED: Robust Department Resolver (Guards Eunice's Access)
// ══════════════════════════════════════════════════════════════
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

// Establish Connection & Authenticate
requireRole('HoD');
$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$hodId = (int)$user['id'];

// Resolve Department ID safely
$deptId = getHodDepartmentId($db, $hodId);
if (!$deptId) {
    die("Error: HoD not assigned to any department. Please ask an administrator to assign your department mapping.");
}

/* ── Current semester (allocation page uses CURRENT semester only) ── */
$currentSemester = $db->query("
    SELECT id, academic_year, term
    FROM semesters
    WHERE is_current=1
    ORDER BY id DESC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

$currentSemesterId = $currentSemester ? (int)$currentSemester['id'] : 0;

/* ── Inputs (GET) ───────────────────────────────────────────── */
$semesterId  = isset($_GET['semester_id']) ? (int)$_GET['semester_id'] : $currentSemesterId;
$programmeId = isset($_GET['programme_id']) ? (int)$_GET['programme_id'] : 0;
$year        = isset($_GET['year']) ? (int)$_GET['year'] : 0;

$success = '';
$error = '';

/* ── Semester term + name ───────────────────────────────────── */
$term = 0;
$semesterName = '';
if ($semesterId > 0) {
    $st = $db->prepare("SELECT CONCAT(academic_year,' - Term ',term) AS name, term FROM semesters WHERE id=? LIMIT 1");
    $st->execute([$semesterId]);
    $sem = $st->fetch(PDO::FETCH_ASSOC);
    if ($sem) {
        $term = (int)$sem['term'];
        $semesterName = (string)$sem['name'];
    }
}

/* ── Dropdown data ──────────────────────────────────────────── */
$semesters = $db->query("
    SELECT id, CONCAT(academic_year,' - Term ',term) AS name, is_current
    FROM semesters
    ORDER BY academic_year DESC, term DESC, id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$programmes = $db->prepare("
    SELECT id, code, title
    FROM programmes
    WHERE department_id=? AND status='active'
    ORDER BY code
");
$programmes->execute([$deptId]);
$programmes = $programmes->fetchAll(PDO::FETCH_ASSOC);

/* ── POST actions ───────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Invalid CSRF token. Refresh and try again.";
    } else {
        // Determine action:
        $action = (string)($_POST['action'] ?? '');
        $deactivateId = (int)($_POST['deactivate_offering_id'] ?? 0);
        if ($deactivateId > 0) $action = 'deactivate_offering';

        $semesterIdP  = (int)($_POST['semester_id'] ?? 0);
        $programmeIdP = (int)($_POST['programme_id'] ?? 0);
        $yearP        = (int)($_POST['year'] ?? 0);

        // semester->term
        $st = $db->prepare("SELECT term FROM semesters WHERE id=? LIMIT 1");
        $st->execute([$semesterIdP]);
        $termP = (int)($st->fetchColumn() ?: 0);

        // programme must be in HoD dept
        $st = $db->prepare("SELECT 1 FROM programmes WHERE id=? AND department_id=? LIMIT 1");
        $st->execute([$programmeIdP, $deptId]);
        $programmeOk = (bool)$st->fetchColumn();

        if (!$semesterIdP || !$termP) {
            $error = "Please select a valid semester.";
        } elseif (!$programmeIdP || !$programmeOk) {
            $error = "Please select a valid programme in your department.";
        } elseif ($yearP < 1 || $yearP > 6) {
            $error = "Please select a valid year of study.";
        } else {

            if ($action === 'offer_selected' || $action === 'offer_all_missing') {
                try {
                    $db->beginTransaction();

                    // Determine unit IDs to offer
                    $unitIds = [];

                    if ($action === 'offer_selected') {
                        $unitIds = $_POST['unit_ids'] ?? [];
                        if (!is_array($unitIds) || empty($unitIds)) {
                            throw new Exception("Select at least one unit to offer.");
                        }
                    } else {
                        // offer_all_missing
                        $st = $db->prepare("
                            SELECT c.unit_id
                            FROM curriculum c
                            LEFT JOIN unit_offerings uo
                              ON uo.semester_id = ?
                             AND uo.programme_id = c.programme_id
                             AND uo.unit_id = c.unit_id
                            WHERE c.programme_id = ?
                              AND c.year_of_study = ?
                              AND c.term = ?
                              AND (uo.id IS NULL OR uo.is_active = 0)
                        ");
                        $st->execute([$semesterIdP, $programmeIdP, $yearP, $termP]);
                        $unitIds = $st->fetchAll(PDO::FETCH_COLUMN);
                    }

                    // Upsert offering (requires UNIQUE(semester_id, programme_id, unit_id))
                    $up = $db->prepare("
                        INSERT INTO unit_offerings
                          (semester_id, unit_id, instructor_id, programme_id, assigned_by_hod_id, max_students, is_active)
                        VALUES
                          (?, ?, NULL, ?, ?, 50, 1)
                        ON DUPLICATE KEY UPDATE
                          instructor_id = NULL,
                          assigned_by_hod_id = VALUES(assigned_by_hod_id),
                          is_active = 1,
                          updated_at = CURRENT_TIMESTAMP
                    ");

                    // Validate curriculum membership (prevents tampering)
                    $chk = $db->prepare("
                        SELECT 1
                        FROM curriculum
                        WHERE programme_id=? AND year_of_study=? AND term=? AND unit_id=?
                        LIMIT 1
                    ");

                    $offered = 0;
                    foreach ($unitIds as $uid) {
                        $uid = (int)$uid;
                        if ($uid <= 0) continue;

                        $chk->execute([$programmeIdP, $yearP, $termP, $uid]);
                        if (!$chk->fetchColumn()) continue;

                        $up->execute([$semesterIdP, $uid, $programmeIdP, $hodId]);
                        $offered++;
                    }

                    $db->commit();
                    $success = "Offered {$offered} unit(s) successfully.";
                } catch (Throwable $e) {
                    $db->rollBack();
                    $error = "Offer failed: " . $e->getMessage();
                }
            }

            if ($action === 'deactivate_offering') {
                try {
                    if ($deactivateId <= 0) throw new Exception("Invalid offering.");

                    // Ensure offering belongs to semester+programme and programme belongs to HoD dept
                    $st = $db->prepare("
                        SELECT 1
                        FROM unit_offerings uo
                        JOIN programmes p ON p.id = uo.programme_id
                        WHERE uo.id=? AND uo.semester_id=? AND uo.programme_id=? AND p.department_id=?
                        LIMIT 1
                    ");
                    $st->execute([$deactivateId, $semesterIdP, $programmeIdP, $deptId]);
                    if (!$st->fetchColumn()) throw new Exception("Offering not found / not allowed.");

                    $db->beginTransaction();

                    // Remove mirror allocation
                    $db->prepare("DELETE FROM instructor_allocations WHERE unit_offering_id=?")->execute([$deactivateId]);

                    // Deactivate offering and clear instructor
                    $db->prepare("UPDATE unit_offerings SET is_active=0, instructor_id=NULL WHERE id=?")->execute([$deactivateId]);

                    // Optional: keep courses consistent
                    $db->prepare("UPDATE courses SET instructor_id=NULL WHERE unit_offering_id=?")->execute([$deactivateId]);

                    $db->commit();
                    $success = "Offering deactivated.";
                } catch (Throwable $e) {
                    $db->rollBack();
                    $error = "Deactivate failed: " . $e->getMessage();
                }
            }

            // PRG redirect
            $msg = $success ?: $error;
            header("Location: unit_offerings.php?semester_id={$semesterIdP}&programme_id={$programmeIdP}&year={$yearP}&msg=" . urlencode($msg));
            exit;
        }
    }
}

if (!empty($_GET['msg']) && empty($success) && empty($error)) {
    $m = (string)$_GET['msg'];
    if (stripos($m, 'failed') !== false || stripos($m, 'error') !== false) $error = $m;
    else $success = $m;
}

/* ── Curriculum units + offering status ─────────────────────── */
$rows = [];
if ($semesterId > 0 && $programmeId > 0 && $year > 0 && $term > 0) {
    $st = $db->prepare("
        SELECT
          u.id AS unit_id,
          u.code,
          u.title,
          u.credit_hours,
          d.name AS unit_department_name,

          uo.id AS unit_offering_id,
          uo.is_active,
          uo.instructor_id
        FROM curriculum c
        JOIN units u ON u.id = c.unit_id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN unit_offerings uo
          ON uo.semester_id = ?
         AND uo.programme_id = c.programme_id
         AND uo.unit_id = c.unit_id
        WHERE c.programme_id = ?
          AND c.year_of_study = ?
          AND c.term = ?
          AND u.is_active = 1
        ORDER BY u.code
    ");
    $st->execute([$semesterId, $programmeId, $year, $term]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
}

/* ── Layout ─────────────────────────────────────────────────── */
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
  <div class="content-card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="mb-0"><i class="fas fa-calendar-plus me-2"></i>Offer Units (from Curriculum)</h5>
      <div class="small text-muted">
        <?php if ($semesterName): ?>
          Selected: <strong><?php echo htmlspecialchars($semesterName); ?></strong>
          <?php if ($currentSemesterId && $semesterId !== $currentSemesterId): ?>
            <span class="badge bg-warning text-dark ms-2">Not Current Semester</span>
          <?php elseif ($currentSemesterId && $semesterId === $currentSemesterId): ?>
            <span class="badge bg-success ms-2">Current Semester</span>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="card-body">
      <?php if (!empty($success)): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
      <?php if (!empty($error)): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

      <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4">
          <label class="form-label">Semester</label>
          <select name="semester_id" class="form-select" required>
            <option value="">Select semester</option>
            <?php foreach ($semesters as $s): ?>
              <option value="<?php echo (int)$s['id']; ?>" <?php echo ($semesterId === (int)$s['id']) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($s['name']); ?> <?php echo !empty($s['is_current']) ? '(Current)' : ''; ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-4">
          <label class="form-label">Programme</label>
          <select name="programme_id" class="form-select" required>
            <option value="">Select programme</option>
            <?php foreach ($programmes as $p): ?>
              <option value="<?php echo (int)$p['id']; ?>" <?php echo ($programmeId === (int)$p['id']) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($p['code'].' - '.$p['title']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-2">
          <label class="form-label">Year</label>
          <select name="year" class="form-select" required>
            <option value="">Year</option>
            <?php for ($i=1;$i<=6;$i++): ?>
              <option value="<?php echo $i; ?>" <?php echo ($year === $i) ? 'selected' : ''; ?>>Year <?php echo $i; ?></option>
            <?php endfor; ?>
          </select>
        </div>

        <div class="col-md-2 d-flex align-items-end">
          <button class="btn btn-primary w-100" type="submit">Load</button>
        </div>
      </form>

      <?php if ($semesterId && $programmeId && $year && $term): ?>
        <div class="small text-muted mb-2">
          Using term <strong><?php echo (int)$term; ?></strong> (derived from selected semester).
        </div>
      <?php endif; ?>

      <?php if (empty($rows)): ?>
        <div class="text-muted">Select Semester + Programme + Year to load curriculum units.</div>
      <?php else: ?>

        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="semester_id" value="<?php echo (int)$semesterId; ?>">
          <input type="hidden" name="programme_id" value="<?php echo (int)$programmeId; ?>">
          <input type="hidden" name="year" value="<?php echo (int)$year; ?>">

          <div class="d-flex gap-2 mb-2">
            <button class="btn btn-success" type="submit" name="action" value="offer_selected">Offer Selected</button>
            <button class="btn btn-outline-success" type="submit" name="action" value="offer_all_missing"
                    onclick="return confirm('Offer ALL missing curriculum units for this programme/year/term?');">
              Offer All Missing
            </button>
          </div>

          <div class="table-responsive">
            <table class="table table-sm table-striped align-middle">
              <thead>
                <tr>
                  <th style="width:40px;"></th>
                  <th>Unit</th>
                  <th>Department</th>
                  <th>Status</th>
                  <th class="text-end">Allocate</th>
                  <th class="text-end">Deactivate</th>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($rows as $r): ?>
                <?php
                  $offered = !empty($r['unit_offering_id']) && (int)$r['is_active'] === 1;
                  $allocated = $offered && !empty($r['instructor_id']);
                  $offeringId = (int)($r['unit_offering_id'] ?? 0);

                  // allocation allowed only when selected semester is current
                  $allocationAllowed = $offered && $currentSemesterId && ($semesterId === $currentSemesterId);
                  $allocUrl = $allocationAllowed
                    ? ('allocate_instructors.php?unit_offering_id='.$offeringId.'&programme_id='.$programmeId.'&year='.$year.'&from=offerings&from_semester_id='.$semesterId)
                    : '';
                ?>
                <tr <?php echo $allocUrl ? 'data-alloc-url="'.htmlspecialchars($allocUrl).'"' : ''; ?>>
                  <td>
                    <?php if (!$offered): ?>
                      <input type="checkbox" name="unit_ids[]" value="<?php echo (int)$r['unit_id']; ?>">
                    <?php endif; ?>
                  </td>

                  <td>
                    <strong><?php echo htmlspecialchars($r['code']); ?></strong><br>
                    <small class="text-muted"><?php echo htmlspecialchars($r['title']); ?></small>
                  </td>

                  <td><?php echo htmlspecialchars($r['unit_department_name'] ?? 'N/A'); ?></td>

                  <td>
                    <?php if (!$offered): ?>
                      <span class="badge bg-secondary">Not Offered</span>
                    <?php elseif ($allocated): ?>
                      <span class="badge bg-success">Offered + Allocated</span>
                    <?php else: ?>
                      <span class="badge bg-warning text-dark">Offered (Unallocated)</span>
                    <?php endif; ?>
                  </td>

                  <td class="text-end">
                    <?php if ($allocationAllowed): ?>
                      <a class="btn btn-sm btn-outline-primary" href="<?php echo htmlspecialchars($allocUrl); ?>">
                        <?php echo $allocated ? 'Reassign' : 'Allocate'; ?>
                      </a>
                    <?php elseif ($offered): ?>
                      <span class="text-muted small">Set semester as current to allocate</span>
                    <?php else: ?>
                      <span class="text-muted small">Offer first</span>
                    <?php endif; ?>
                  </td>

                  <td class="text-end">
                    <?php if ($offered): ?>
                      <button type="submit"
                              class="btn btn-sm btn-outline-danger"
                              name="deactivate_offering_id"
                              value="<?php echo $offeringId; ?>"
                              onclick="return confirm('Deactivate this offering?');">
                        Deactivate
                      </button>
                    <?php else: ?>
                      <span class="text-muted small">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </form>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
        <script>
        // Advanced UX: click row to go to allocation (not when clicking controls)
        document.querySelectorAll('tr[data-alloc-url]').forEach(tr => {
          const url = tr.getAttribute('data-alloc-url');
          if (!url) return;

          tr.style.cursor = 'pointer';
          tr.addEventListener('click', (e) => {
            const tag = (e.target.tagName || '').toLowerCase();
            if (['a','button','input','select','label'].includes(tag)) return;
            window.location.href = url;
          });
        });
        </script>

      <?php endif; ?>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>