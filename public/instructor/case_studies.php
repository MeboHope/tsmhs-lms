<?php
// ══════════════════════════════════════════════════════════════
//  instructor/case_studies.php  –  Clinical Case Studies Directory
//  - Displays clinical case studies linked to units taught by the instructor
//  - Tracks student attempt metrics and ungraded pending submissions
//  - Features secure publish toggling and secure deletion protection
//  - Strictly secured against cross-instructor IDOR modifications
// ══════════════════════════════════════════════════════════════

$pageTitle = "Case Studies - TSMHS LMS";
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

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PUBLISH TOGGLES & DELETION
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF Token
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');
        $caseId = isset($_POST['case_id']) ? (int)$_POST['case_id'] : 0;

        // Security lookup: Ensure this case study belongs to an assigned course (Anti-IDOR)
        $check = $db->prepare("
            SELECT cs.id, cs.title, cs.is_published 
            FROM case_studies cs
            JOIN courses c ON c.id = cs.course_id
            WHERE cs.id = ? AND c.instructor_id = ?
            LIMIT 1
        ");
        $check->execute([$caseId, $instructorId]);
        $caseStudy = $check->fetch(PDO::FETCH_ASSOC);

        if (!$caseStudy) {
            throw new Exception("Access Denied: Case study not found or unauthorized access.");
        }

        // Action: TOGGLE PUBLISHED STATUS
        if ($action === 'toggle_publish') {
            $newStatus = ((int)$caseStudy['is_published'] === 1) ? 0 : 1;
            $update = $db->prepare("UPDATE case_studies SET is_published = ? WHERE id = ? LIMIT 1");
            $update->execute([$newStatus, $caseId]);

            $_SESSION['flash_msg'] = "Publish status for '" . $caseStudy['title'] . "' updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: case_studies.php");
            exit();
        }

        // Action: CASCADE DELETE CASE STUDY
        elseif ($action === 'delete_case') {
            // Delete record (Submissions will cascade delete on Cascade FK)
            $delete = $db->prepare("DELETE FROM case_studies WHERE id = ? LIMIT 1");
            $delete->execute([$caseId]);

            $_SESSION['flash_msg'] = "Case Study '" . $caseStudy['title'] . "' has been deleted.";
            $_SESSION['flash_type'] = "success";
            header("Location: case_studies.php");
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
//  DATA RESOLUTION: RETRIEVE ALL CLINICAL CASES & STATS
// ══════════════════════════════════════════════════════════════
$sql = "
    SELECT 
      cs.id AS case_id,
      cs.title AS case_title,
      cs.difficulty_level,
      cs.patient_name,
      cs.patient_age,
      cs.patient_gender,
      cs.max_score,
      cs.is_published,
      cs.created_at,
      u.code AS unit_code,
      u.title AS unit_title,
      p.code AS programme_code,
      cm.title AS module_title,
      -- Subqueries to calculate submission metrics
      (SELECT COUNT(*) FROM case_submissions WHERE case_id = cs.id) AS total_submissions,
      (SELECT COUNT(*) FROM case_submissions WHERE case_id = cs.id AND status = 'submitted') AS pending_submissions
    FROM case_studies cs
    JOIN courses c ON c.id = cs.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    JOIN programmes p ON p.id = uo.programme_id
    LEFT JOIN course_modules cm ON cm.id = cs.module_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC, cs.created_at DESC
";
$stmt = $db->prepare($sql);
$stmt->execute([$instructorId]);
$caseStudies = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-briefcase-medical me-2"></i>Clinical Case Studies Directory</h5>
                <p class="text-muted small mb-0">Construct, edit, and evaluate interactive patient case scenarios across your assigned classroom units</p>
            </div>
            <a href="add_case_study.php" class="btn btn-primary btn-sm">
                <i class="fas fa-plus me-1"></i> Add Case Study
            </a>
        </div>
        <div class="card-body">
            
            <!-- Alert Banner System -->
            <?php if ($msg !== ''): ?>
                <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($msg); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle">
                    <thead>
                        <tr>
                            <th>Unit / Module</th>
                            <th>Case Title / Patient</th>
                            <th>Difficulty</th>
                            <th>Maximum Score</th>
                            <th>Ungraded Submissions</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($caseStudies as $c): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($c['unit_code']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($c['unit_title']); ?></small>
                                    <?php if ($l['module_title'] ?? ''): ?>
                                        <div class="text-primary small" style="font-weight:600;"><i class="fas fa-layer-group me-1"></i><?php echo htmlspecialchars($l['module_title']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($c['case_title']); ?></strong>
                                    <?php if ($c['patient_name']): ?>
                                        <br><small class="text-muted font-weight-bold"><i class="fas fa-user-injured me-1"></i>Patient: <?php echo htmlspecialchars($c['patient_name']); ?> (<?php echo (int)$c['patient_age']; ?> &bull; <?php echo ucfirst(htmlspecialchars($c['patient_gender'])); ?>)</small>
                                    <?php else: ?>
                                        <br><small class="text-muted"><i class="fas fa-notes-medical me-1"></i>Generic / Theoretical</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($c['difficulty_level'] === 'advanced'): ?>
                                        <span class="badge bg-danger-light text-danger">Advanced</span>
                                    <?php elseif ($c['difficulty_level'] === 'intermediate'): ?>
                                        <span class="badge bg-warning-light text-warning">Intermediate</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-light text-success">Beginner</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?php echo number_format($c['max_score'], 1); ?> Marks</strong></td>
                                <td>
                                    <?php if ($c['pending_submissions'] > 0): ?>
                                        <span class="badge bg-danger rounded-pill"><i class="fas fa-exclamation-circle me-1"></i><?php echo (int)$c['pending_submissions']; ?> Ungraded</span>
                                    <?php else: ?>
                                        <span class="text-muted small"><i class="fas fa-check-circle text-success me-1"></i>No pending items</span>
                                    <?php endif; ?>
                                    <small class="text-muted d-block mt-1" style="font-size:0.7rem;"><?php echo (int)$c['total_submissions']; ?> total attempts</small>
                                </td>
                                <td>
                                    <?php if ($c['is_published']): ?>
                                        <span class="badge bg-success">Published</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Draft</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <!-- Review student submissions (redirects to central submissions manager) -->
                                        <a href="submissions.php?case_id=<?php echo $c['case_id']; ?>" class="btn btn-sm btn-outline-primary" title="Review Submissions">
                                            <i class="fas fa-tasks me-1"></i> Review
                                        </a>

                                        <!-- Toggle Publish Button -->
                                        <form method="POST" action="" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="toggle_publish">
                                            <input type="hidden" name="case_id" value="<?php echo $c['case_id']; ?>">
                                            <?php if ($c['is_published']): ?>
                                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Retract to Drafts">
                                                    <i class="fas fa-eye-slash"></i>
                                                </button>
                                            <?php else: ?>
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Publish Case Study">
                                                    <i class="fas fa-globe"></i>
                                                </button>
                                            <?php endif; ?>
                                        </form>

                                        <!-- Delete Case Study Button -->
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this case study? All student attempts, diagnostic reasoning notes, and marks logs will be purged. This action cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="delete_case">
                                            <input type="hidden" name="case_id" value="<?php echo $c['case_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Case Study">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($caseStudies)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No case studies found inside your catalog. Click "Add Case Study" to get started.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>