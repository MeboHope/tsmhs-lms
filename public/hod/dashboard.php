<?php
// ══════════════════════════════════════════════════════════════
//  hod/dashboard.php  –  HoD Dashboard (FINAL)
//  Uses unit_offerings as truth for allocation status
// ══════════════════════════════════════════════════════════════

$pageTitle = "HoD Dashboard - TSMHS LMS";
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


if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

function timeAgo($datetime): string {
    if (empty($datetime)) return '';
    $time = time() - strtotime($datetime);
    if ($time < 60) return 'just now';
    if ($time < 3600) return floor($time / 60) . 'm ago';
    if ($time < 86400) return floor($time / 3600) . 'h ago';
    return floor($time / 86400) . 'd ago';
}


$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

$hodId = $user['id'];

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
$deptWarning = $deptId ? null : "HoD not assigned to any department. Please ask admin to assign your department.";

/* ── Current Semester ───────────────────────────────────────── */
function getCurrentSemester(PDO $db): ?array {
    $stmt = $db->query("
        SELECT id, academic_year, term, start_date, end_date, is_current
        FROM semesters
        WHERE is_current = 1
        ORDER BY id DESC
        LIMIT 1
    ");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) return $row;

    $stmt = $db->query("
        SELECT id, academic_year, term, start_date, end_date, is_current
        FROM semesters
        WHERE start_date IS NOT NULL AND end_date IS NOT NULL
          AND CURDATE() BETWEEN start_date AND end_date
        ORDER BY start_date DESC
        LIMIT 1
    ");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

$currentSemester = getCurrentSemester($db);
$currentSemesterId = $currentSemester ? (int)$currentSemester['id'] : null;
$currentSemesterName = $currentSemester
    ? ($currentSemester['academic_year'] . ' - Term ' . $currentSemester['term'])
    : 'Not set';

/* ── Mark notifications read ────────────────────────────────── */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'mark_read' &&
    !empty($_POST['csrf_token']) &&
    hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")
       ->execute([$hodId]);
    header("Location: dashboard.php");
    exit();
}

/* ── Notifications ───────────────────────────────────────────── */
$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->execute([$hodId]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
$unreadCount = count(array_filter($notifications, fn($n) => empty($n['is_read'])));

/* ── Stats ───────────────────────────────────────────────────── */
$stats = [
    'programmes' => 0,
    'units' => 0,
    'instructors' => 0,
    'students' => 0,
    'offered_units' => 0,
    'allocated_units' => 0,
    'unallocated_units' => 0,
];

if ($deptId) {
    $stmt = $db->prepare("SELECT COUNT(*) FROM programmes WHERE department_id = ? AND status='active'");
    $stmt->execute([$deptId]);
    $stats['programmes'] = (int)$stmt->fetchColumn();

    // Units owned by this department (catalog)
    $stmt = $db->prepare("SELECT COUNT(*) FROM units WHERE department_id = ? AND is_active=1");
    $stmt->execute([$deptId]);
    $stats['units'] = (int)$stmt->fetchColumn();

    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE role='instructor' AND is_active=1 AND department_id = ?");
    $stmt->execute([$deptId]);
    $stats['instructors'] = (int)$stmt->fetchColumn();

    // Students in programmes under this HoD department
    $stmt = $db->prepare("
        SELECT COUNT(DISTINCT s.user_id)
        FROM students s
        JOIN programmes p ON p.id = s.programme_id
        WHERE p.department_id = ?
    ");
    $stmt->execute([$deptId]);
    $stats['students'] = (int)$stmt->fetchColumn();

    if ($currentSemesterId) {
        // Offered = offerings for this semester for programmes under HoD dept
        $stmt = $db->prepare("
            SELECT
              COUNT(*) AS offered,
              SUM(CASE WHEN uo.instructor_id IS NOT NULL THEN 1 ELSE 0 END) AS allocated,
              SUM(CASE WHEN uo.instructor_id IS NULL THEN 1 ELSE 0 END) AS unallocated
            FROM unit_offerings uo
            JOIN programmes p ON p.id = uo.programme_id
            WHERE uo.semester_id = ?
              AND uo.is_active = 1
              AND p.department_id = ?
        ");
        $stmt->execute([$currentSemesterId, $deptId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['offered'=>0,'allocated'=>0,'unallocated'=>0];

        $stats['offered_units'] = (int)$r['offered'];
        $stats['allocated_units'] = (int)$r['allocated'];
        $stats['unallocated_units'] = (int)$r['unallocated'];
    }

  } else {
    // SECURE FALLBACK: If the HoD has no assigned department, do not leak global statistics.
    // Keep stats at 0 and let the $deptWarning display on their screen.
    $stats['programmes']  = 0;
    $stats['units']       = 0;
    $stats['instructors'] = 0;
    $stats['students']    = 0;
}

/* ── Recent allocations (uses instructor_allocations timestamp) ─ */
$recentAllocations = [];
if ($currentSemesterId && $deptId) {
    $sql = "
        SELECT
          ia.assigned_at,
          u.code AS unit_code, u.title AS unit_title,
          p.code AS programme_code, p.title AS programme_title,
          ins.first_name AS ins_first, ins.last_name AS ins_last
        FROM instructor_allocations ia
        JOIN unit_offerings uo ON uo.id = ia.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        JOIN programmes p ON p.id = uo.programme_id
        JOIN users ins ON ins.id = ia.instructor_user_id
        WHERE uo.semester_id = ?
          AND p.department_id = ?
        ORDER BY ia.assigned_at DESC
        LIMIT 6
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$currentSemesterId, $deptId]);
    $recentAllocations = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ── Needs allocation (from unit_offerings truth) ────────────── */
$unallocatedOfferings = [];
if ($currentSemesterId && $deptId) {
    $sql = "
        SELECT uo.id, u.code, u.title, p.code AS programme_code
        FROM unit_offerings uo
        JOIN programmes p ON p.id = uo.programme_id
        JOIN units u ON u.id = uo.unit_id
        WHERE uo.semester_id = ?
          AND uo.is_active = 1
          AND p.department_id = ?
          AND uo.instructor_id IS NULL
        ORDER BY p.code, u.code
        LIMIT 8
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$currentSemesterId, $deptId]);
    $unallocatedOfferings = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ── Chart: offerings by programme (Strict-Mode Hardened) ────── */
$chartLabels = json_encode([]);
$chartValues = json_encode([]);

if ($currentSemesterId && $deptId) {
    $sql = "
      SELECT p.code AS label, COUNT(*) AS cnt
      FROM unit_offerings uo
      JOIN programmes p ON p.id = uo.programme_id
      WHERE uo.semester_id = ?
        AND uo.is_active = 1
        AND p.department_id = ?
      GROUP BY p.id, p.code -- Fixed: Added p.code to satisfy strict GROUP BY rules
      ORDER BY cnt DESC
      LIMIT 8
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$currentSemesterId, $deptId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $chartLabels = json_encode(array_column($rows, 'label'));
    $chartValues = json_encode(array_map('intval', array_column($rows, 'cnt')));
}

/* ── Layout ─────────────────────────────────────────────────── */
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <?php if (!empty($deptWarning)): ?>
        <div class="alert alert-warning"><?php echo htmlspecialchars($deptWarning); ?></div>
    <?php endif; ?>

    <!-- STATS -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon blue"><i class="fas fa-layer-group"></i></div>
                <div class="stat-info">
                    <h3><?php echo (int)$stats['programmes']; ?></h3>
                    <p>Programmes</p>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon purple"><i class="fas fa-book-medical"></i></div>
                <div class="stat-info">
                    <h3><?php echo (int)$stats['units']; ?></h3>
                    <p>Units</p>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon green"><i class="fas fa-chalkboard-teacher"></i></div>
                <div class="stat-info">
                    <h3><?php echo (int)$stats['instructors']; ?></h3>
                    <p>Instructors</p>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon orange"><i class="fas fa-user-graduate"></i></div>
                <div class="stat-info">
                    <h3><?php echo (int)$stats['students']; ?></h3>
                    <p>Students</p>
                </div>
            </div>
        </div>
    </div>

    <!-- QUICK ACTIONS + CURRENT SEMESTER -->
    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                    <div style="font-size:.85rem;color:#718096;">
                        Current Semester: <strong><?php echo htmlspecialchars($currentSemesterName); ?></strong>
                    </div>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2">
                        <a href="set_current_semester.php" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-calendar-check me-1"></i>Set Current Semester
                        </a>
                        <a href="unit_offerings.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-calendar-plus me-1"></i>Offer Units (Semester)
                        </a>
                        <a href="allocate_instructors.php" class="btn btn-success btn-sm">
                            <i class="fas fa-user-tie me-1"></i>Allocate Instructors
                        </a>
                        <a href="curriculum.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-sitemap me-1"></i>Curriculum
                        </a>
                        <a href="reports.php" class="btn btn-outline-dark btn-sm">
                            <i class="fas fa-chart-pie me-1"></i>Reports
                        </a>
                    </div>

                    <!-- Display Set Current Semester ONLY if the logged-in user is a global Admin -->
<?php if ($user['role'] === 'admin'): ?>
    <a href="set_current_semester.php" class="btn btn-outline-primary btn-sm">
        <i class="fas fa-calendar-check me-1"></i>Set Current Semester
    </a>
<?php endif; ?>

                    <?php if ($currentSemesterId): ?>
                        <hr>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="p-3 rounded" style="background:#f7fafc;border:1px solid #e2e8f0;">
                                    <div style="font-weight:700;"><?php echo (int)$stats['offered_units']; ?></div>
                                    <div style="font-size:.8rem;color:#718096;">Offered units (this semester)</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="p-3 rounded" style="background:#f7fafc;border:1px solid #e2e8f0;">
                                    <div style="font-weight:700;"><?php echo (int)$stats['allocated_units']; ?></div>
                                    <div style="font-size:.8rem;color:#718096;">Allocated units</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="p-3 rounded" style="background:#fff5f5;border:1px solid #fed7d7;">
                                    <div style="font-weight:700;"><?php echo (int)$stats['unallocated_units']; ?></div>
                                    <div style="font-size:.8rem;color:#c53030;">Unallocated units</div>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <hr>
                        <div class="text-muted small">
                            No semester found. Please set the current semester.
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-exclamation-triangle me-2"></i>Needs Allocation</h5>
                    <span class="badge bg-danger rounded-pill"><?php echo (int)count($unallocatedOfferings); ?></span>
                </div>
                <div class="card-body">
                    <?php if (!$currentSemesterId): ?>
                        <div class="text-muted small">Set the current semester to view offerings.</div>
                    <?php elseif (empty($unallocatedOfferings)): ?>
                        <div class="text-muted small">All offered units have instructors allocated.</div>
                    <?php else: ?>
                        <?php foreach ($unallocatedOfferings as $o): ?>
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                <div style="min-width:0;">
                                    <div style="font-weight:600;"><?php echo htmlspecialchars($o['code']); ?></div>
                                    <div class="text-muted small" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                        <?php echo htmlspecialchars($o['title']); ?> • <?php echo htmlspecialchars($o['programme_code']); ?>
                                    </div>
                                </div>
                                <a class="btn btn-sm btn-outline-success"
                                   href="allocate_instructors.php?unit_offering_id=<?php echo (int)$o['id']; ?>">
                                    Allocate
                                </a>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- RECENT ALLOCATIONS + CHART -->
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-user-check me-2"></i>Recent Instructor Allocations</h5>
                    <a href="allocate_instructors.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (empty($recentAllocations)): ?>
                        <div class="text-muted small">No allocations found for the current semester.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-striped align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Unit</th>
                                        <th>Programme</th>
                                        <th>Instructor</th>
                                        <th>When</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentAllocations as $a): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($a['unit_code'] . ' - ' . $a['unit_title']); ?></td>
                                            <td><?php echo htmlspecialchars($a['programme_code']); ?></td>
                                            <td><?php echo htmlspecialchars(trim(($a['ins_first'] ?? '') . ' ' . ($a['ins_last'] ?? ''))); ?></td>
                                            <td><?php echo htmlspecialchars(timeAgo($a['assigned_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-chart-bar me-2"></i>Offerings by Programme</h5>
                </div>
                <div class="card-body">
                    <div style="height:260px;">
                        <canvas id="offeringsChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const ctx = document.getElementById('offeringsChart');
if (ctx) {
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: <?php echo $chartLabels; ?>,
      datasets: [{
        label: 'Units Offered',
        data: <?php echo $chartValues; ?>,
        backgroundColor: 'rgba(26, 115, 232, 0.8)',
        borderRadius: 6,
        maxBarThickness: 40
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true } }
    }
  });
}
</script>

<?php include 'includes/footer.php'; ?>