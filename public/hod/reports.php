<?php
// ══════════════════════════════════════════════════════════════
//  hod/reports.php  –  Department Reports & Analytics Dashboard
//  Fully corrected for HOD department resolution logic,
//  with strict GROUP BY compatibility and printable styles.
// ══════════════════════════════════════════════════════════════

$pageTitle = "Department Reports - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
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

requireRole('HoD');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$hodId = (int)$user['id'];

// ══════════════════════════════════════════════════════════════
//  ROBUST DEPARTMENT RESOLVER (FIXED: Resolves the "All Zeros" Bug)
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

$deptId = getHodDepartmentId($db, $hodId);
if (!$deptId) {
    die("Error: HoD not assigned to any department. Please ask an administrator to assign your department mapping.");
}

// --- CURRENT SEMESTER ---
$currentSemester = $db->query("
    SELECT id, academic_year, term, start_date, end_date
    FROM semesters
    WHERE is_current = 1
    ORDER BY id DESC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

$currentSemesterId = $currentSemester ? (int)$currentSemester['id'] : 0;
$currentSemesterName = $currentSemester 
    ? ($currentSemester['academic_year'] . ' - Term ' . $currentSemester['term']) 
    : 'Not Set';

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION METRICS
// ══════════════════════════════════════════════════════════════

// 1. Programmes
$stmt = $db->prepare("SELECT COUNT(*) FROM programmes WHERE department_id = ? AND status = 'active'");
$stmt->execute([$deptId]);
$totalProgrammes = (int)$stmt->fetchColumn();

// 2. Units in Catalog
$stmt = $db->prepare("SELECT COUNT(*) FROM units WHERE department_id = ? AND is_active = 1");
$stmt->execute([$deptId]);
$totalUnits = (int)$stmt->fetchColumn();

// 3. Faculty Count
$stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE role = 'instructor' AND department_id = ? AND is_active = 1");
$stmt->execute([$deptId]);
$totalInstructors = (int)$stmt->fetchColumn();

// 4. Student Count (Enrolled in programmes under this department)
$stmt = $db->prepare("
    SELECT COUNT(DISTINCT s.user_id) 
    FROM students s
    JOIN programmes p ON p.id = s.programme_id
    WHERE p.department_id = ?
");
$stmt->execute([$deptId]);
$totalStudents = (int)$stmt->fetchColumn();

// 5. Active Unit Offerings & Allocation Metrics (Current Semester)
$offeredCount = 0;
$allocatedCount = 0;
$unallocatedCount = 0;

if ($currentSemesterId) {
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) AS offered,
            SUM(CASE WHEN uo.instructor_id IS NOT NULL THEN 1 ELSE 0 END) AS allocated,
            SUM(CASE WHEN uo.instructor_id IS NULL THEN 1 ELSE 0 END) AS unallocated
        FROM unit_offerings uo
        JOIN programmes p ON p.id = uo.programme_id
        WHERE uo.semester_id = ? AND uo.is_active = 1 AND p.department_id = ?
    ");
    $stmt->execute([$currentSemesterId, $deptId]);
    $metrics = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($metrics) {
        $offeredCount = (int)$metrics['offered'];
        $allocatedCount = (int)$metrics['allocated'];
        $unallocatedCount = (int)$metrics['unallocated'];
    }
}

// 6. Outstanding Department Fees Ledger
$stmt = $db->prepare("
    SELECT SUM(sb.balance) 
    FROM student_balances sb
    JOIN students s ON s.user_id = sb.student_id
    JOIN programmes p ON p.id = s.programme_id
    WHERE p.department_id = ?
");
$stmt->execute([$deptId]);
$totalOutstandingDebt = (float)($stmt->fetchColumn() ?: 0.00);

// ══════════════════════════════════════════════════════════════
//  DYNAMIC CHART DATA COMPILATION
// ══════════════════════════════════════════════════════════════

// Chart A: Student Distribution per Programme
$stmt = $db->prepare("
    SELECT p.code AS label, COUNT(s.user_id) AS cnt
    FROM programmes p
    LEFT JOIN students s ON s.programme_id = p.id
    WHERE p.department_id = ? AND p.status = 'active'
    GROUP BY p.id, p.code
    ORDER BY cnt DESC
");
$stmt->execute([$deptId]);
$chartARows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$chartALabels = json_encode(array_column($chartARows, 'label'));
$chartAValues = json_encode(array_map('intval', array_column($chartARows, 'cnt')));

// Chart B: Faculty Load Workload Metrics (Current Sem)
$stmt = $db->prepare("
    SELECT CONCAT(u.first_name, ' ', SUBSTRING(u.last_name, 1, 1), '.') AS label,
           (SELECT COUNT(*) FROM unit_offerings uo WHERE uo.instructor_id = u.id AND uo.semester_id = ? AND uo.is_active = 1) AS cnt
    FROM users u
    WHERE u.role = 'instructor' AND u.department_id = ? AND u.is_active = 1
    HAVING cnt > 0
    ORDER BY cnt DESC
");
$stmt->execute([$currentSemesterId, $deptId]);
$chartBRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$chartBLabels = json_encode(array_column($chartBRows, 'label'));
$chartBValues = json_encode(array_map('intval', array_column($chartBRows, 'cnt')));

// Chart C: Student Financial Clearance Status
$stmt = $db->prepare("
    SELECT 
      SUM(CASE WHEN COALESCE(sb.balance, 0.00) <= 0 THEN 1 ELSE 0 END) AS cleared,
      SUM(CASE WHEN COALESCE(sb.balance, 0.00) > 0 THEN 1 ELSE 0 END) AS pending
    FROM students s
    JOIN programmes p ON p.id = s.programme_id
    LEFT JOIN student_balances sb ON sb.student_id = s.user_id
    WHERE p.department_id = ?
");
$stmt->execute([$deptId]);
$financialMetrics = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['cleared' => 0, 'pending' => 0];
$chartCLabels = json_encode(['Cleared', 'Balances Outstanding']);
$chartCValues = json_encode([(int)$financialMetrics['cleared'], (int)$financialMetrics['pending']]);

// Render layout header
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<style>
/* ─── PRINT-ONLY REPORT STYLING ─── */
@media print {
    body { background: #ffffff !important; color: #000000 !important; font-size: 11pt !important; }
    .sidebar, .top-navbar, .sidebar-toggle, .btn-print, #sidebarToggleBtn, #sidebarOverlay { display: none !important; }
    .main-content { margin-left: 0 !important; width: 100% !important; background: #fff !important; }
    .content-area { padding: 0 !important; width: 100% !important; }
    .content-card { border: none !important; box-shadow: none !important; margin-bottom: 30px !important; }
    .stat-card { border: 1px solid #000 !important; box-shadow: none !important; padding: 10px !important; }
    .table-responsive { overflow: visible !important; }
    .table-custom { min-width: 100% !important; }
    .chart-container-box { page-break-inside: avoid !important; }
}
</style>

<div class="content-area">
    <!-- Header Block -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 btn-print">
        <div>
            <h4 class="mb-1" style="font-weight: 700; color: #1a202c;">Departmental Performance Reports</h4>
            <p class="text-muted small mb-0">Active analytical summary for programmes, faculty metrics, student indexes, and finance ledgers</p>
        </div>
        <button onclick="window.print();" class="btn btn-primary d-flex align-items-center gap-2">
            <i class="fas fa-print"></i> Print Executive Report
        </button>
    </div>

    <!-- STATS SUMMARY GRID -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-sm-6">
            <div class="stat-card">
                <div class="icon orange"><i class="fas fa-sitemap"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalProgrammes; ?></h3>
                    <p>Programmes</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="stat-card">
                <div class="icon blue"><i class="fas fa-book-medical"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalUnits; ?></h3>
                    <p>Catalog Units</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="stat-card">
                <div class="icon green"><i class="fas fa-chalkboard-teacher"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalInstructors; ?></h3>
                    <p>Active Faculty</p>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-sm-6">
            <div class="stat-card">
                <div class="icon purple"><i class="fas fa-user-graduate"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalStudents; ?></h3>
                    <p>Enrolled Students</p>
                </div>
            </div>
        </div>
    </div>

    <!-- METRIC STATS 2ND GRID -->
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="p-3 rounded bg-white border" style="box-shadow: 0 1px 8px rgba(0,0,0,0.05);">
                <span class="text-muted small d-block mb-1">Active Offerings This Semester</span>
                <div class="d-flex align-items-baseline gap-2">
                    <h3 class="mb-0" style="font-weight: 700; color: #1a73e8;"><?php echo $offeredCount; ?></h3>
                    <span class="small text-muted">units offered</span>
                </div>
                <div class="progress-bar-custom mt-2" style="height:6px; background:#edf2f7; border-radius:10px; overflow:hidden;">
                    <div class="progress-bar-fill bg-primary" style="height:100%; width: <?php echo $offeredCount > 0 ? 100 : 0; ?>%"></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-3 rounded bg-white border" style="box-shadow: 0 1px 8px rgba(0,0,0,0.05);">
                <span class="text-muted small d-block mb-1">Assigned Classes</span>
                <div class="d-flex align-items-baseline gap-2">
                    <h3 class="mb-0" style="font-weight: 700; color: #34a853;"><?php echo $allocatedCount; ?></h3>
                    <span class="small text-muted">of <?php echo $offeredCount; ?> units (<?php echo $offeredCount > 0 ? round(($allocatedCount / $offeredCount) * 100, 1) : 0; ?>%)</span>
                </div>
                <div class="progress-bar-custom mt-2" style="height:6px; background:#edf2f7; border-radius:10px; overflow:hidden;">
                    <div class="progress-bar-fill bg-success" style="height:100%; width: <?php echo $offeredCount > 0 ? (($allocatedCount / $offeredCount) * 100) : 0; ?>%"></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-3 rounded bg-white border" style="box-shadow: 0 1px 8px rgba(0,0,0,0.05);">
                <span class="text-muted small d-block mb-1">Outstanding Departmental Fees Ledger</span>
                <div class="d-flex align-items-baseline gap-2">
                    <h3 class="mb-0 text-danger" style="font-weight: 700;">KES <?php echo number_format($totalOutstandingDebt, 2); ?></h3>
                </div>
                <div class="progress-bar-custom mt-2" style="height:6px; background:#edf2f7; border-radius:10px; overflow:hidden;">
                    <div class="progress-bar-fill bg-danger" style="height:100%; width: <?php echo $totalOutstandingDebt > 0 ? 100 : 0; ?>%"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- CHARTS PANEL ROW -->
    <div class="row g-4 mb-4 chart-container-box">
        <!-- Chart 1: Students per Programme -->
        <div class="col-lg-6">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5><i class="fas fa-chart-pie me-2"></i>Students Distribution by Programme</h5>
                </div>
                <div class="card-body">
                    <div style="height: 250px;">
                        <canvas id="chartStudents"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chart 2: Instructor Teaching Workload -->
        <div class="col-lg-6">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5><i class="fas fa-chart-bar me-2"></i>Faculty Workload (Offerings This Semester)</h5>
                </div>
                <div class="card-body">
                    <div style="height: 250px;">
                        <canvas id="chartWorkload"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4 chart-container-box">
        <!-- Chart 3: Financial Clearance Ratio -->
        <div class="col-md-4">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5><i class="fas fa-wallet me-2"></i>Financial Clearance Ratio</h5>
                </div>
                <div class="card-body">
                    <div style="height: 220px;">
                        <canvas id="chartFinance"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Table: Quick Programme Directory -->
        <div class="col-md-8">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5><i class="fas fa-list me-2"></i>Departmental Programme Directory</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Title</th>
                                    <th>Prefix</th>
                                    <th>Duration</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $db->prepare("SELECT * FROM programmes WHERE department_id = ? ORDER BY code ASC");
                                $stmt->execute([$deptId]);
                                $programsList = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($programsList as $p):
                                ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($p['code']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($p['title']); ?></td>
                                        <td><span class="badge bg-light text-dark font-monospace"><?php echo htmlspecialchars($p['admission_prefix'] ?? 'N/A'); ?></span></td>
                                        <td><?php echo (int)$p['duration_years']; ?> Years</td>
                                        <td><span class="badge bg-success">Active</span></td>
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

<!-- ══════════════════════════════════════════════════════════════
  CHART.JS ANALYTICS ENGINE
══════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function () {
    // Shared styling parameters
    const fontParams = { family: "Inter, system-ui, sans-serif" };

    // --- CHART A: STUDENTS DISTRIBUTION ---
    const ctxA = document.getElementById("chartStudents");
    if (ctxA) {
        new Chart(ctxA, {
            type: 'bar',
            data: {
                labels: <?php echo $chartALabels; ?>,
                datasets: [{
                    data: <?php echo $chartAValues; ?>,
                    backgroundColor: "rgba(26, 115, 232, 0.8)", // Primary Blue
                    borderRadius: 6,
                    maxBarThickness: 45
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { font: fontParams, stepSize: 1 } },
                    x: { ticks: { font: { ...fontParams, weight: '600' } } }
                }
            }
        });
    }

    // --- CHART B: FACULTY WORKLOAD ---
    const ctxB = document.getElementById("chartWorkload");
    if (ctxB) {
        new Chart(ctxB, {
            type: 'bar',
            data: {
                labels: <?php echo $chartBLabels; ?>,
                datasets: [{
                    data: <?php echo $chartBValues; ?>,
                    backgroundColor: "rgba(123, 31, 162, 0.8)", // Purple Accent
                    borderRadius: 6,
                    maxBarThickness: 45
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { font: fontParams, stepSize: 1 } },
                    x: { ticks: { font: { ...fontParams, weight: '600' } } }
                }
            }
        });
    }

    // --- CHART C: FINANCIAL CLEARANCE (Doughnut) ---
    const ctxC = document.getElementById("chartFinance");
    if (ctxC) {
        new Chart(ctxC, {
            type: 'doughnut',
            data: {
                labels: <?php echo $chartCLabels; ?>,
                datasets: [{
                    data: <?php echo $chartCValues; ?>,
                    backgroundColor: ["#34a853", "#ea4335"], // Success Green vs Danger Red
                    borderWidth: 2,
                    borderColor: "#ffffff"
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { font: fontParams, boxWidth: 12 }
                    }
                },
                cutout: '70%'
            }
        });
    }
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>