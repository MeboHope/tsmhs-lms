
<?php
// ══════════════════════════════════════════════════════════════
//  hod/set_current_semester.php  –  FIXED VERSION
// ══════════════════════════════════════════════════════════════

$pageTitle = "Set Current Semester - TSMHS LMS";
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
$user = getCurrentUser();

$message = '';
$error = '';

// ── CRITICAL FIX: Check if semester is already set ─────────────
// Check for current semester in database
$currentSemesterCheck = $db->query("
    SELECT id, CONCAT(academic_year, ' - Semester ', term) as name 
    FROM semesters 
    WHERE is_current = 1 
    LIMIT 1
")->fetch();

// If a semester is already set, show message but DON'T redirect
$semesterAlreadySet = !empty($currentSemesterCheck);

// ── Handle Form Submission ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['semester_id'])) {
    try {
        $semesterId = (int)$_POST['semester_id'];
        
        if ($semesterId <= 0) {
            throw new Exception("Please select a valid semester");
        }
        
        // Begin transaction
        $db->beginTransaction();
        
        // Set all semesters to not current
        $db->query("UPDATE semesters SET is_current = 0");
        
        // Set selected semester to current
        $stmt = $db->prepare("UPDATE semesters SET is_current = 1 WHERE id = ?");
        $stmt->execute([$semesterId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception("Invalid semester selected");
        }
        
        $db->commit();
        
        $message = "Current semester updated successfully!";
        
        // Refresh the current semester data
        $currentSemesterCheck = $db->query("
            SELECT id, CONCAT(academic_year, ' - Semester ', term) as name 
            FROM semesters 
            WHERE is_current = 1 
            LIMIT 1
        ")->fetch();
        $semesterAlreadySet = true;
        
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $error = $e->getMessage();
    }
}

// ── Fetch Data ─────────────────────────────────────────────────
// All semesters for dropdown
$semesters = $db->query("
    SELECT id, academic_year, term, 
           CONCAT(academic_year, ' - Semester ', term) as name,
           start_date, end_date,
           CASE WHEN is_current = 1 THEN 1 ELSE 0 END as is_current
    FROM semesters 
    ORDER BY academic_year DESC, term DESC
")->fetchAll();

// Get currently active semester
$activeSemester = $db->query("
    SELECT id, CONCAT(academic_year, ' - Semester ', term) as full_name,
           academic_year, term, start_date, end_date
    FROM semesters 
    WHERE is_current = 1 
    LIMIT 1
")->fetch();

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf_token = $_SESSION['csrf_token'];

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<!-- MAIN CONTENT -->
<div class="main-content" id="mainContent">
    <div class="container-fluid">
        
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="mb-1"><i class="fas fa-calendar-check me-2 text-primary"></i>Academic Semester Management</h4>
                <p class="text-muted mb-0">Set the active semester for the academic year</p>
            </div>
            <?php if ($semesterAlreadySet): ?>
            <a href="dashboard.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
            </a>
            <?php endif; ?>
        </div>

        <!-- Alerts -->
        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Current Status Card -->
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="content-card h-100 <?php echo $semesterAlreadySet ? 'border-success border-2' : 'border-warning border-2'; ?>">
                    <div class="card-header <?php echo $semesterAlreadySet ? 'bg-success text-white' : 'bg-warning text-dark'; ?>">
                        <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Current Status</h5>
                    </div>
                    <div class="card-body text-center py-5">
                        <?php if ($semesterAlreadySet && $activeSemester): ?>
                        <div class="mb-3">
                            <i class="fas fa-calendar-alt fa-3x text-success mb-3"></i>
                            <h3 class="text-success mb-2"><?php echo htmlspecialchars($activeSemester['full_name']); ?></h3>
                            <span class="badge bg-success px-3 py-2 fs-6">Currently Active</span>
                        </div>
                        <p class="text-muted small mb-0">
                            This semester is currently set as the active period for the system. 
                            All unit assignments and registrations will be tied to this semester.
                        </p>
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="fas fa-clock me-1"></i> 
                                From: <?php echo date('M d, Y', strtotime($activeSemester['start_date'])); ?> - 
                                To: <?php echo date('M d, Y', strtotime($activeSemester['end_date'])); ?>
                            </small>
                        </div>
                        <?php else: ?>
                        <div class="mb-3">
                            <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                            <h4 class="text-warning mb-2">No Active Semester</h4>
                            <span class="badge bg-danger px-3 py-2">Not Set</span>
                        </div>
                        <p class="text-muted small mb-0">
                            No semester is currently marked as active. Please select one from the list below.
                        </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Set Semester Form -->
            <div class="col-lg-8">
                <div class="content-card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i><?php echo $semesterAlreadySet ? 'Change Semester' : 'Select Semester'; ?></h5>
                    </div>
                    <div class="card-body p-0">
                        <form method="POST" action="" id="semesterForm">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center" style="width: 50px;">Select</th>
                                            <th>Academic Year</th>
                                            <th>Term</th>
                                            <th>Duration</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($semesters as $sem): 
                                            $isCurrent = $sem['is_current'] == 1;
                                            $rowClass = $isCurrent ? 'table-success' : '';
                                            $isActive = ($activeSemester && $activeSemester['id'] == $sem['id']);
                                        ?>
                                        <tr class="<?php echo $rowClass; ?>">
                                            <td class="text-center">
                                                <div class="form-check d-flex justify-content-center">
                                                    <input class="form-check-input" type="radio" 
                                                           name="semester_id" 
                                                           value="<?php echo $sem['id']; ?>"
                                                           <?php echo $isActive ? 'checked' : ''; ?>
                                                           required>
                                                </div>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($sem['academic_year']); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-info text-dark">
                                                    Semester <?php echo htmlspecialchars($sem['term']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <small class="text-muted">
                                                    <?php echo date('M d, Y', strtotime($sem['start_date'])); ?> - 
                                                    <?php echo date('M d, Y', strtotime($sem['end_date'])); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <?php if ($isCurrent): ?>
                                                <span class="badge bg-success">
                                                    <i class="fas fa-check me-1"></i>Active
                                                </span>
                                                <?php else: ?>
                                                <span class="badge bg-secondary">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        
                                        <?php if (empty($semesters)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-5 text-muted">
                                                <i class="fas fa-calendar-times fa-2x mb-3 d-block"></i>
                                                No semesters found in the system.
                                                <br><small>Please contact the administrator to add semesters.</small>
                                            </td>
                                        </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <?php if (!empty($semesters)): ?>
                            <div class="p-4 border-top bg-light">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="text-muted small">
                                        <i class="fas fa-info-circle me-1"></i>
                                        <?php if ($semesterAlreadySet): ?>
                                        Selecting a new semester will change the current active period for all departments.
                                        <?php else: ?>
                                        Select one semester to activate it for the current academic period.
                                        <?php endif; ?>
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-lg px-5">
                                        <i class="fas fa-save me-2"></i>
                                        <?php echo $semesterAlreadySet ? 'Update Current Semester' : 'Set as Current Semester'; ?>
                                    </button>
                                </div>
                            </div>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <!-- Quick Info -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="content-card bg-light border-0">
                            <div class="card-body d-flex align-items-center">
                                <div class="flex-shrink-0">
                                    <div class="bg-white rounded-circle p-3 shadow-sm">
                                        <i class="fas fa-lightbulb fa-2x text-warning"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <h6 class="mb-1">What does this do?</h6>
                                    <p class="text-muted small mb-0">Sets the default semester for unit assignments, student registrations, and grade entry across the system.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="content-card bg-light border-0">
                            <div class="card-body d-flex align-items-center">
                                <div class="flex-shrink-0">
                                    <div class="bg-white rounded-circle p-3 shadow-sm">
                                        <i class="fas fa-shield-alt fa-2x text-success"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <h6 class="mb-1">Important Note</h6>
                                    <p class="text-muted small mb-0">Only one semester can be active at a time. Changing this affects the entire department.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Confirmation before changing
document.getElementById('semesterForm').addEventListener('submit', function(e) {
    <?php if ($semesterAlreadySet): ?>
    const selected = document.querySelector('input[name="semester_id"]:checked');
    if (selected) {
        const currentName = "<?php echo $activeSemester['full_name'] ?? ''; ?>";
        if (!confirm('This will change the current active semester from "' + currentName + '" to the selected one. Continue?')) {
            e.preventDefault();
        }
    }
    <?php endif; ?>
});
</script>

<?php include 'includes/footer.php'; ?>
