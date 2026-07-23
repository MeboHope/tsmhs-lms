<?php
// ══════════════════════════════════════════════════════════════
//  hod/units.php – Units Management (HoD) FINAL
//  - HoD manages only units in their department
//  - CSRF safe (stable token)
//  - Uses AJAX for create/update/toggle active and check_used
//  - Encodes row data as JSON in data-attributes for fast editing
// ══════════════════════════════════════════════════════════════

$pageTitle = "Units Management - TSMHS LMS";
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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$database = new Database();
$db = $database->getConnection();

$user  = getCurrentUser();

$hodId = (int)($_SESSION['user_id'] ?? 0);
$openCreate = (int)($_GET['open_create'] ?? 0);
$prefProgrammeId = (int)($_GET['pref_programme_id'] ?? 0);
$from = trim((string)($_GET['from'] ?? ''));

/* ── Resolve HoD department_id ────────────────────────────────── */
function getHodDepartmentId(PDO $db, int $hodId): ?int {
    try {
        $s = $db->prepare("SELECT department_id FROM staff WHERE user_id = ? LIMIT 1");
        $s->execute([$hodId]);
        if ($d = $s->fetchColumn()) return (int)$d;
    } catch (Throwable $e) {}

    try {
        $s = $db->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
        $s->execute([$hodId]);
        if ($d = $s->fetchColumn()) return (int)$d;
    } catch (Throwable $e) {}

    return null;
}
$deptId = getHodDepartmentId($db, $hodId);
if (!$deptId) die("Error: HoD not assigned to any department");

/* ── Common validations ─────────────────────────────────────── */
function validateYear(int $y): void {
    if ($y < 1 || $y > 6) throw new Exception("Year of study must be between 1 and 6.");
}
function validateCredits(int $c): void {
    if ($c < 1 || $c > 30) throw new Exception("Credit hours must be between 1 and 30.");
}
function cleanStr($v): string { return trim((string)$v); }

function unitUsed(PDO $db, int $unitId): bool {
    $st = $db->prepare("SELECT 1 FROM curriculum WHERE unit_id=? LIMIT 1");
    $st->execute([$unitId]);
    if ($st->fetchColumn()) return true;

    $st = $db->prepare("SELECT 1 FROM unit_offerings WHERE unit_id=? LIMIT 1");
    $st->execute([$unitId]);
    if ($st->fetchColumn()) return true;

    return false;
}

/* ── AJAX actions ───────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        exit;
    }

    try {
        $action = (string)$_POST['action'];

        // Action: Check if unit is used (for Edit Modal logic)
        if ($action === 'check_used') {
            $unitId = (int)($_POST['unit_id'] ?? 0);
            if ($unitId <= 0) throw new Exception("Invalid unit.");
            echo json_encode(['success' => true, 'used' => unitUsed($db, $unitId)]);
            exit;
        }

        // Action: Toggle Active Status
        if ($action === 'toggle_unit') {
            $unitId = (int)($_POST['unit_id'] ?? 0);
            $makeActive = (int)($_POST['make_active'] ?? 0);
            
            if ($unitId <= 0) throw new Exception("Invalid unit.");

            $check = $db->prepare("SELECT 1 FROM units WHERE id=? AND department_id=? LIMIT 1");
            $check->execute([$unitId, $deptId]);
            if (!$check->fetchColumn()) throw new Exception("Unit not found.");

            $st = $db->prepare("UPDATE units SET is_active=? WHERE id=? LIMIT 1");
            $st->execute([$makeActive, $unitId]);

            echo json_encode(['success' => true, 'message' => 'Status updated.']);
            exit;
        }

        // Action: Create Unit
        if ($action === 'create_unit') {
            $programmeId = (int)($_POST['programme_id'] ?? 0);
            $code = cleanStr($_POST['code'] ?? '');
            $title = cleanStr($_POST['title'] ?? '');
            $year = (int)($_POST['year_of_study'] ?? 1);
            $credits = (int)($_POST['credit_hours'] ?? 3);
            $description = cleanStr($_POST['description'] ?? '');

            if ($code === '' || $title === '') throw new Exception("Unit code and title are required.");
            if ($programmeId <= 0) throw new Exception("Programme is required.");
            validateYear($year);
            validateCredits($credits);

            $st = $db->prepare("SELECT 1 FROM programmes WHERE id=? AND department_id=? AND status='active' LIMIT 1");
            $st->execute([$programmeId, $deptId]);
            if (!$st->fetchColumn()) throw new Exception("Invalid programme.");

            $st = $db->prepare("
                INSERT INTO units (code, title, department_id, programme_id, year_of_study, credit_hours, description, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $st->execute([$code, $title, $deptId, $programmeId, $year, $credits, $description]);

            echo json_encode(['success' => true, 'message' => 'Unit created.']);
            exit;
        }

        // Action: Update Unit
        if ($action === 'update_unit') {
            $unitId = (int)($_POST['unit_id'] ?? 0);
            if ($unitId <= 0) throw new Exception("Invalid unit.");

            $st = $db->prepare("SELECT 1 FROM units WHERE id=? AND department_id=? LIMIT 1");
            $st->execute([$unitId, $deptId]);
            if (!$st->fetchColumn()) throw new Exception("Not allowed.");

            $title = cleanStr($_POST['title'] ?? '');
            $year = (int)($_POST['year_of_study'] ?? 1);
            $credits = (int)($_POST['credit_hours'] ?? 3);
            $description = cleanStr($_POST['description'] ?? '');

            if ($title === '') throw new Exception("Unit title is required.");
            validateYear($year);
            validateCredits($credits);

            $used = unitUsed($db, $unitId);

            if ($used) {
                // If used, code and programme_id are locked (disabled inputs aren't posted)
                $st = $db->prepare("
                    UPDATE units
                    SET title=?, year_of_study=?, credit_hours=?, description=?, updated_at=CURRENT_TIMESTAMP
                    WHERE id=? AND department_id=?
                ");
                $st->execute([$title, $year, $credits, $description, $unitId, $deptId]);
            } else {
                // Not used, read code and programme_id
                $code = cleanStr($_POST['code'] ?? '');
                $programmeId = (int)($_POST['programme_id'] ?? 0);
                
                if ($code === '') throw new Exception("Unit code is required.");
                if ($programmeId <= 0) throw new Exception("Programme is required.");

                $st = $db->prepare("SELECT 1 FROM programmes WHERE id=? AND department_id=? AND status='active' LIMIT 1");
                $st->execute([$programmeId, $deptId]);
                if (!$st->fetchColumn()) throw new Exception("Invalid programme.");

                $st = $db->prepare("
                    UPDATE units
                    SET code=?, title=?, programme_id=?, year_of_study=?, credit_hours=?, description=?, updated_at=CURRENT_TIMESTAMP
                    WHERE id=? AND department_id=?
                ");
                $st->execute([$code, $title, $programmeId, $year, $credits, $description, $unitId, $deptId]);
            }

            echo json_encode(['success' => true, 'message' => 'Unit updated.']);
            exit;
        }

        throw new Exception("Unknown action.");
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

/* ── Fetch Filter Data ────────────────────────────────────────── */
$st = $db->prepare("SELECT id, code, title FROM programmes WHERE department_id=? AND status='active' ORDER BY code ASC");
$st->execute([$deptId]);
$programmes = $st->fetchAll(PDO::FETCH_ASSOC);

$filterProgramme = (int)($_GET['programme_id'] ?? 0);
$filterStatus = $_GET['status'] ?? 'active';

$whereSql = "WHERE u.department_id = ?";
$params = [$deptId];

if ($filterProgramme > 0) {
    $whereSql .= " AND u.programme_id = ?";
    $params[] = $filterProgramme;
}
if ($filterStatus === 'active') {
    $whereSql .= " AND u.is_active = 1";
} elseif ($filterStatus === 'inactive') {
    $whereSql .= " AND u.is_active = 0";
}

$sql = "
    SELECT u.id, u.code, u.title, u.programme_id, u.description, u.year_of_study, u.credit_hours, u.is_active, p.code AS programme_code
    FROM units u
    LEFT JOIN programmes p ON u.programme_id = p.id
    $whereSql
    ORDER BY u.year_of_study ASC, u.code ASC
";
$st = $db->prepare($sql);
$st->execute($params);
$units = $st->fetchAll(PDO::FETCH_ASSOC);

/* ── Stats ──────────────────────────────────────────────────── */
$st = $db->prepare("SELECT COUNT(*) FROM units WHERE department_id=? AND is_active=1");
$st->execute([$deptId]);
$activeCount = (int)$st->fetchColumn();

$st = $db->prepare("SELECT COUNT(*) FROM units WHERE department_id=? AND is_active=0");
$st->execute([$deptId]);
$inactiveCount = (int)$st->fetchColumn();

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
  <div class="content-card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0"><i class="fas fa-book me-2"></i>Units Management</h5>
        <div class="small text-muted">Manage unit catalogue for your department.</div>
      </div>
      <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
        <i class="fas fa-plus me-1"></i>New Unit
      </button>
    </div>

    <div class="card-body">

      <div class="row g-3 mb-3">
        <div class="col-md-3">
          <div class="p-3 rounded" style="background:#f7fafc;border:1px solid #e2e8f0;">
            <div style="font-weight:700;"><?php echo $activeCount; ?></div>
            <div class="small text-muted">Active units</div>
          </div>
        </div>
        <div class="col-md-3">
          <div class="p-3 rounded" style="background:#fff5f5;border:1px solid #fed7d7;">
            <div style="font-weight:700;"><?php echo $inactiveCount; ?></div>
            <div class="small text-muted">Inactive units</div>
          </div>
        </div>
      </div>

      <form class="row g-2 mb-3" method="GET">
        <div class="col-md-5">
          <label class="form-label">Programme</label>
          <select class="form-select" name="programme_id">
            <option value="0">All</option>
            <?php foreach ($programmes as $p): ?>
              <option value="<?php echo (int)$p['id']; ?>" <?php echo $filterProgramme === (int)$p['id'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($p['code'].' - '.$p['title']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-3">
          <label class="form-label">Status</label>
          <select class="form-select" name="status">
            <option value="active" <?php echo $filterStatus==='active'?'selected':''; ?>>Active</option>
            <option value="inactive" <?php echo $filterStatus==='inactive'?'selected':''; ?>>Inactive</option>
            <option value="all" <?php echo $filterStatus==='all'?'selected':''; ?>>All</option>
          </select>
        </div>

        <div class="col-md-2 d-flex align-items-end">
          <button class="btn btn-primary w-100" type="submit">Filter</button>
        </div>
        <div class="col-md-2 d-flex align-items-end">
          <a class="btn btn-outline-secondary w-100" href="units.php">Reset</a>
        </div>
      </form>

      <?php if ($from === 'programmes' && $openCreate): ?>
        <div class="alert alert-success">
          Programme created. Now create the unit and select the programme (already preselected).
        </div>
      <?php endif; ?>

      <div class="table-responsive">
        <table class="table table-sm table-striped align-middle">
          <thead>
            <tr>
              <th>Code</th>
              <th>Title</th>
              <th>Programme</th>
              <th class="text-center">Year</th>
              <th class="text-center">Credits</th>
              <th class="text-center">Status</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($units)): ?>
              <tr><td colspan="7" class="text-muted text-center py-4">No units found.</td></tr>
            <?php else: ?>
              <?php foreach ($units as $u): ?>
                <tr>
                  <td><strong><?php echo htmlspecialchars($u['code']); ?></strong></td>
                  <td><?php echo htmlspecialchars($u['title']); ?></td>
                  <td>
                    <span class="badge bg-light text-dark border">
                      <?php echo htmlspecialchars($u['programme_code'] ?? 'N/A'); ?>
                    </span>
                  </td>
                  <td class="text-center"><?php echo (int)$u['year_of_study']; ?></td>
                  <td class="text-center"><?php echo (int)$u['credit_hours']; ?></td>
                  <td class="text-center">
                    <?php if ((int)$u['is_active'] === 1): ?>
                      <span class="badge bg-success">Active</span>
                    <?php else: ?>
                      <span class="badge bg-secondary">Inactive</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end">
                    <button class="btn btn-sm btn-outline-primary edit-btn"
                      data-unit='<?php echo htmlspecialchars(json_encode($u), ENT_QUOTES, "UTF-8"); ?>'>
                      Edit
                    </button>

                    <?php if ((int)$u['is_active'] === 1): ?>
                      <button class="btn btn-sm btn-outline-danger toggle-btn"
                        data-unit-id="<?php echo (int)$u['id']; ?>"
                        data-make-active="0">
                        Deactivate
                      </button>
                    <?php else: ?>
                      <button class="btn btn-sm btn-outline-success toggle-btn"
                        data-unit-id="<?php echo (int)$u['id']; ?>"
                        data-make-active="1">
                        Activate
                      </button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

    </div>
  </div>
</div>

<!-- Create Modal -->
<div class="modal fade" id="createModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Create Unit</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="createForm">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="action" value="create_unit">

          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Code *</label>
              <input class="form-control" name="code" required>
            </div>

            <div class="col-md-8">
              <label class="form-label">Title *</label>
              <input class="form-control" name="title" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Programme *</label>
              <select class="form-select" name="programme_id" required>
                <option value="">Select programme</option>
                <?php foreach ($programmes as $p): ?>
                  <option value="<?php echo (int)$p['id']; ?>">
                    <?php echo htmlspecialchars($p['code'].' - '.$p['title']); ?>
                  </option>
                <?php endforeach; ?>
              </select>

              <div class="form-text">
                Missing a programme?
                <a href="programmes.php?return=units">Create a new programme</a>
              </div>
            </div>

            <div class="col-md-3">
              <label class="form-label">Year *</label>
              <select class="form-select" name="year_of_study" required>
                <?php for ($i=1;$i<=6;$i++): ?>
                  <option value="<?php echo $i; ?>">Year <?php echo $i; ?></option>
                <?php endfor; ?>
              </select>
            </div>

            <div class="col-md-3">
              <label class="form-label">Credits *</label>
              <input type="number" class="form-control" name="credit_hours" value="3" min="1" max="30" required>
            </div>

            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea class="form-control" name="description" rows="3"></textarea>
            </div>
          </div>
        </form>

        <div id="createMsg" class="small text-danger mt-2"></div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary" id="createSubmit">Save</button>
      </div>
    </div>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Edit Unit</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="editForm">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
          <input type="hidden" name="action" value="update_unit">
          <input type="hidden" name="unit_id" id="edit_unit_id">

          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Code *</label>
              <input class="form-control" name="code" id="edit_code" required>
              <div class="form-text" id="editLockHint" style="display:none;">Code/programme locked because unit is already used.</div>
            </div>
            <div class="col-md-8">
              <label class="form-label">Title *</label>
              <input class="form-control" name="title" id="edit_title" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Programme *</label>
              <select class="form-select" name="programme_id" id="edit_programme_id" required>
                <option value="">Select programme</option>
                <?php foreach ($programmes as $p): ?>
                  <option value="<?php echo (int)$p['id']; ?>"><?php echo htmlspecialchars($p['code'].' - '.$p['title']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Year *</label>
              <select class="form-select" name="year_of_study" id="edit_year" required>
                <?php for ($i=1;$i<=6;$i++): ?><option value="<?php echo $i; ?>">Year <?php echo $i; ?></option><?php endfor; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Credits *</label>
              <input type="number" class="form-control" name="credit_hours" id="edit_credits" min="1" max="30" required>
            </div>
            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea class="form-control" name="description" id="edit_desc" rows="3"></textarea>
            </div>
          </div>
        </form>
        <div id="editMsg" class="small text-danger mt-2"></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary" id="editSubmit">Save Changes</button>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const openCreate = <?php echo (int)$openCreate; ?>;
  const prefProgrammeId = <?php echo (int)$prefProgrammeId; ?>;

  if (typeof bootstrap !== 'undefined' && openCreate) {
      const modalEl = document.getElementById('createModal');
      if (modalEl) {
          const createModal = new bootstrap.Modal(modalEl);
          createModal.show();

          if (prefProgrammeId) {
              const progSelect = document.querySelector('#createForm select[name="programme_id"]');
              if (progSelect) progSelect.value = String(prefProgrammeId);
          }

          const codeInput = document.querySelector('#createForm input[name="code"]');
          codeInput?.focus();
      }
  }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', () => {
  if (typeof bootstrap === 'undefined') {
    console.error('Bootstrap JS is not loaded. Edit modal cannot open.');
    return;
  }

  const createModalEl = document.getElementById('createModal');
  const editModalEl   = document.getElementById('editModal');

  if (!createModalEl || !editModalEl) {
    console.error('Modal elements not found in DOM.');
    return;
  }

  const createModal = new bootstrap.Modal(createModalEl);
  const editModal   = new bootstrap.Modal(editModalEl);

  async function postForm(fd) {
    const res = await fetch('', { method: 'POST', body: fd });
    return res.json();
  }

  // CREATE
  const createSubmit = document.getElementById('createSubmit');
  createSubmit?.addEventListener('click', async () => {
    const msg = document.getElementById('createMsg');
    msg.textContent = '';

    const form = document.getElementById('createForm');
    const fd = new FormData(form);

    try {
      const d = await postForm(fd);
      if (d.success) location.reload();
      else msg.textContent = d.message || 'Failed';
    } catch (e) {
      msg.textContent = 'Network/server error';
      console.error(e);
    }
  });

  // EDIT OPEN
  document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', async () => {
      const raw = btn.getAttribute('data-unit');
      if (!raw) return;

      let item;
      try {
        item = JSON.parse(raw);
      } catch (e) {
        console.error('Failed to parse data-unit JSON:', raw);
        return;
      }

      document.getElementById('edit_unit_id').value = item.id;
      document.getElementById('edit_code').value = item.code || '';
      document.getElementById('edit_title').value = item.title || '';
      document.getElementById('edit_programme_id').value = item.programme_id || '';
      document.getElementById('edit_year').value = item.year_of_study || 1;
      document.getElementById('edit_credits').value = item.credit_hours || 3;
      document.getElementById('edit_desc').value = item.description || '';

      // Check used (locks code/programme client-side)
      try {
        const fd = new FormData();
        fd.append('action', 'check_used');
        fd.append('csrf_token', <?php echo json_encode($csrf_token); ?>);
        fd.append('unit_id', item.id);

        const d = await postForm(fd);
        const used = !!d.used;

        document.getElementById('edit_code').disabled = used;
        document.getElementById('edit_programme_id').disabled = used;
        document.getElementById('editLockHint').style.display = used ? 'block' : 'none';
      } catch (e) {
        console.warn('check_used failed; opening modal anyway');
      }

      editModal.show();
    });
  });

  // EDIT SAVE
  const editSubmit = document.getElementById('editSubmit');
  editSubmit?.addEventListener('click', async () => {
    const msg = document.getElementById('editMsg');
    msg.textContent = '';

    const form = document.getElementById('editForm');
    const fd = new FormData(form);

    try {
      const d = await postForm(fd);
      if (d.success) location.reload();
      else msg.textContent = d.message || 'Failed';
    } catch (e) {
      msg.textContent = 'Network/server error';
      console.error(e);
    }
  });

  // TOGGLE ACTIVE
  document.querySelectorAll('.toggle-btn').forEach(btn => {
    btn.addEventListener('click', async () => {
      if (!confirm('Are you sure?')) return;

      const fd = new FormData();
      fd.append('action','toggle_unit');
      fd.append('csrf_token', <?php echo json_encode($csrf_token); ?>);
      fd.append('unit_id', btn.dataset.unitId);
      fd.append('make_active', btn.dataset.makeActive);

      try {
        const d = await postForm(fd);
        if (d.success) location.reload();
        else alert(d.message || 'Failed');
      } catch (e) {
        alert('Network/server error');
        console.error(e);
      }
    });
  });

});
</script>

<?php include 'includes/footer.php'; ?>