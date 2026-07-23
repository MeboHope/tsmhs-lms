<?php
// ══════════════════════════════════════════════════════════════
//  instructor/materials.php  –  Assigned Course Materials List
//  - Displays, filters, and manages uploaded supplementary materials
//  - Secure unlinking (deletion) of physical assets from storage
//  - Restricts operations strictly to instructor's allocated units
// ══════════════════════════════════════════════════════════════

$pageTitle = "Course Materials - TSMHS LMS";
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

// Helper to format file sizes cleanly
function formatFileSize(?int $bytes): string {
    if ($bytes === null || $bytes <= 0) return '0 Bytes';
    $units = ['Bytes', 'KB', 'MB', 'GB'];
    $pow = floor(log($bytes) / log(1024));
    return round($bytes / pow(1024, $pow), 2) . ' ' . $units[$pow];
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
//  POST CONTROLLER: PROCESS CASCADE REFERENCE DELETIONS
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');
        $materialId = isset($_POST['material_id']) ? (int)$_POST['material_id'] : 0;

        // Security lookup: Ensure this material belongs to a course owned by this instructor
        $check = $db->prepare("
            SELECT cm.id, cm.title, cm.file_path 
            FROM course_materials cm
            JOIN courses c ON c.id = cm.course_id
            WHERE cm.id = ? AND c.instructor_id = ?
            LIMIT 1
        ");
        $check->execute([$materialId, $instructorId]);
        $material = $check->fetch(PDO::FETCH_ASSOC);

        if (!$material) {
            throw new Exception("Access Denied: Resource not found or unauthorized access.");
        }

        // Action: SECURE DELETE MATERIAL (With physical disk unlinking)
        if ($action === 'delete_material') {
            
            // 1. Delete physical file from WAMP disk structure if it exists
            $physicalPath = '../' . $material['file_path'];
            if (!empty($material['file_path']) && file_exists($physicalPath)) {
                unlink($physicalPath); // Unlink the file
            }

            // 2. Remove the database record reference
            $delete = $db->prepare("DELETE FROM course_materials WHERE id = ? LIMIT 1");
            $delete->execute([$materialId]);

            $_SESSION['flash_msg'] = "Material '" . $material['title'] . "' has been deleted from your catalog.";
            $_SESSION['flash_type'] = "success";
            header("Location: materials.php");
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
//  DATA RESOLUTION: FETCH ALL MATERIALS MANAGED BY INSTRUCTOR
// ══════════════════════════════════════════════════════════════
// FIXED: Replaced reserved word alias 'mod' with 'cmod' to prevent SQL syntax crashes
$sql = "
    SELECT 
      cm.id AS material_id,
      cm.title AS material_title,
      cm.description AS material_desc,
      cm.file_path,
      cm.file_name,
      cm.file_type,
      cm.file_size,
      cm.download_count,
      cm.uploaded_at,
      u.code AS unit_code,
      u.title AS unit_title,
      p.code AS programme_code,
      cmod.title AS module_title, -- Updated from mod.title to cmod.title
      l.title AS lecture_title
    FROM course_materials cm
    JOIN courses c ON c.id = cm.course_id
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    JOIN programmes p ON p.id = uo.programme_id
    LEFT JOIN course_modules cmod ON cmod.id = cm.module_id -- Updated alias from 'mod' to 'cmod'
    LEFT JOIN lectures l ON l.id = cm.lecture_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC, cm.uploaded_at DESC
";
$stmt = $db->prepare($sql);
$stmt->execute([$instructorId]);
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Render Layout Headers
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-file-alt me-2"></i>Unit Reference Materials</h5>
                <p class="text-muted small mb-0">View, organize, and manage medical documents and clinical reference assets assigned to your units</p>
            </div>
            <a href="upload_material.php" class="btn btn-primary btn-sm">
                <i class="fas fa-upload me-1"></i> Upload New Material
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
                            <th>Material Details</th>
                            <th>File Info</th>
                            <th>Download Count</th>
                            <th>Uploaded Date</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($materials as $m): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($m['unit_code']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($m['unit_title']); ?></small>
                                    <?php if ($m['module_title']): ?>
                                        <div class="text-primary small" style="font-weight:600;"><i class="fas fa-layer-group me-1"></i><?php echo htmlspecialchars($m['module_title']); ?></div>
                                    <?php endif; ?>
                                    <?php if ($m['lecture_title']): ?>
                                        <div class="text-secondary small" style="font-weight:500;"><i class="fas fa-file-alt me-1"></i>Lec: <?php echo htmlspecialchars($m['lecture_title']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($m['material_title']); ?></strong>
                                    <?php if ($m['material_desc']): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($m['material_desc']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark font-monospace" style="border:1px solid #e2e8f0; font-size: 0.72rem;">
                                        .<?php echo htmlspecialchars($m['file_type'] ?? 'bin'); ?>
                                    </span>
                                    <small class="text-muted d-block mt-1" style="font-size: 0.72rem;"><?php echo formatFileSize($m['file_size']); ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-light text-primary font-weight-bold" style="border:1px solid #e2e8f0;">
                                        <i class="fas fa-download me-1"></i> <?php echo (int)$m['download_count']; ?> times
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($m['uploaded_at'])); ?></td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <!-- Direct Download Preview Link (Prepend path prefix to exit directories safely) -->
                                        <a href="../<?php echo htmlspecialchars($m['file_path']); ?>" download class="btn btn-sm btn-outline-success" title="Download Asset">
                                            <i class="fas fa-download"></i>
                                        </a>

                                        <!-- Delete Material Button -->
                                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this reference file? The physical asset will be purged from server disks. This action cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="delete_material">
                                            <input type="hidden" name="material_id" value="<?php echo $m['material_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Material">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($materials)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No reference materials have been uploaded to your catalog. Click "Upload New Material" to add your first asset.</td>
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