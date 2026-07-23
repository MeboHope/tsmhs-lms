<?php
// ══════════════════════════════════════════════════════════════
//  student/resources.php  –  My Reference Library & Download Hub
//  - Displays supplementary learning assets uploaded by unit trainers
//  - Tracks student download counts securely
//  - Restricts access strictly to active course enrollments (Anti-IDOR)
//  - Local includes mapping for student folder configurations
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Learning Resources - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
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
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// Retrieve Active Current Semester
$semStmt = $db->query("SELECT id, academic_year, term FROM semesters WHERE is_current = 1 LIMIT 1");
$currentSem = $semStmt->fetch(PDO::FETCH_ASSOC);
$currentSemesterId = $currentSem ? (int)$currentSem['id'] : null;

// Retrieve selected Course ID filter
$selectedCourseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

// ══════════════════════════════════════════════════════════════
//  POST/GET CONTROLLER: SECURE DOWNLOAD TRACKER (ANTI-IDOR)
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] === 'download') {
    try {
        $materialId = isset($_GET['material_id']) ? (int)$_GET['material_id'] : 0;
        if ($materialId <= 0) {
            throw new Exception("Invalid file requested.");
        }

        // Security check: Verify that this student is actively enrolled in the course associated with the file
        $stmt = $db->prepare("
            SELECT cm.file_path, cm.title 
            FROM course_materials cm
            JOIN enrollments e ON e.course_id = cm.course_id
            WHERE cm.id = ? AND e.student_id = ? AND e.status = 'active' AND cm.is_downloadable = 1
            LIMIT 1
        ");
        $stmt->execute([$materialId, $studentId]);
        $file = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$file) {
            throw new Exception("Access Denied: You do not have permissions to download this academic asset.");
        }

        // Increment the download count in the database
        $up = $db->prepare("UPDATE course_materials SET download_count = download_count + 1 WHERE id = ? LIMIT 1");
        $up->execute([$materialId]);

        // Securely redirect to the file storage path
        header("Location: ../" . $file['file_path']);
        exit();

    } catch (Exception $e) {
        die("<div style='padding:20px; font-family:sans-serif; background:#fee2e2; border:1px solid #fca5a5; color:#991b1b; border-radius:8px; margin:20px;'><strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</div>");
    }
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH ENROLLED CLASSES & MATERIAL LISTINGS
// ══════════════════════════════════════════════════════════════

// 1. Fetch active units the student is enrolled in for the current semester (for filter dropdown)
$myUnits = [];
if ($currentSemesterId) {
    $stmt = $db->prepare("
        SELECT DISTINCT c.id AS course_id, u.code AS unit_code, u.title AS unit_title
        FROM enrollments e
        JOIN courses c ON c.id = e.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        WHERE e.student_id = ? AND e.status = 'active' AND uo.semester_id = ?
        ORDER BY u.code ASC
    ");
    $stmt->execute([$studentId, $currentSemesterId]);
    $myUnits = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Validate selected filter belongs to student's active classes (Anti-IDOR)
$courseDetails = null;
if ($selectedCourseId > 0) {
    foreach ($myUnits as $mu) {
        if ((int)$mu['course_id'] === $selectedCourseId) {
            $courseDetails = $mu;
            break;
        }
    }
    if (!$courseDetails) {
        $selectedCourseId = 0; // Reset on unauthorized parameter bypass
    }
}

// 2. Query Reference Materials matching student's enrolled courses and active filter
$resources = [];
if ($currentSemesterId) {
    $sql = "
        SELECT 
          cm.id AS material_id,
          cm.title AS material_title,
          cm.description AS material_desc,
          cm.file_type,
          cm.file_size,
          cm.uploaded_at,
          u.code AS unit_code,
          u.title AS unit_title,
          cmod.title AS module_title,
          l.title AS lecture_title
        FROM course_materials cm
        JOIN courses c ON c.id = cm.course_id
        JOIN enrollments e ON e.course_id = c.id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        LEFT JOIN course_modules cmod ON cmod.id = cm.module_id
        LEFT JOIN lectures l ON l.id = cm.lecture_id
        WHERE e.student_id = ? 
          AND e.status = 'active' 
          AND uo.semester_id = ? 
          AND uo.is_active = 1
          AND (? = 0 OR c.id = ?)
        ORDER BY u.code ASC, cm.uploaded_at DESC
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$studentId, $currentSemesterId, $selectedCourseId, $selectedCourseId]);
    $resources = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Include Local Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    
    <!-- CONSOLE SELECTOR HEADER -->
    <div class="content-card mb-4">
        <div class="card-body">
            <div class="row align-items-center g-3">
                <div class="col-md-6">
                    <h5 class="mb-1" style="font-weight: 700; color: #1a202c;"><i class="fas fa-file-alt me-2"></i>Reference Library Hub</h5>
                    <p class="text-muted small mb-0">Select one of your registered units below to view supplementary slides, research journals, and clinical guides</p>
                </div>
                <div class="col-md-6 text-end">
                    <form method="GET" action="resources.php" class="d-inline-block text-start" style="min-width: 280px;">
                        <label class="form-label small text-muted font-weight-bold">Filter By Registered Unit</label>
                        <select class="form-select form-select-sm" name="course_id" onchange="this.form.submit();">
                            <option value="0">All Registered Units (Combined)</option>
                            <?php foreach ($myUnits as $mu): ?>
                                <option value="<?php echo $mu['course_id']; ?>" <?php echo $selectedCourseId === (int)$mu['course_id'] ? 'selected' : ''; ?>>[<?php echo htmlspecialchars($mu['unit_code']); ?>] <?php echo htmlspecialchars($mu['unit_title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- MAIN REFERENCE FILES DIRECTORY -->
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-folder-open me-2"></i>Unit Reference Materials</h5>
                <p class="text-muted small mb-0">
                    <?php if ($selectedCourseId > 0 && $courseDetails): ?>
                        Syllabus files and reference documents for <strong><?php echo htmlspecialchars($courseDetails['unit_title']); ?></strong>
                    <?php else: ?>
                        Roster of all references and lecture notes uploaded for your current semester registered units
                    <?php endif; ?>
                </p>
            </div>
            <span class="badge bg-primary rounded-pill px-3 py-2" style="font-weight:700;"><?php echo (int)count($resources); ?> Files Found</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-custom table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Unit / Module</th>
                            <th>Resource Details</th>
                            <th>File Info</th>
                            <th>Date Uploaded</th>
                            <th class="text-end">Download</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resources as $r): 
                            // Dynamic Icon Selection based on file extension
                            $ext = htmlspecialchars($r['file_type'] ?? 'bin');
                            $iconClass = 'fa-file-alt text-secondary';
                            if (in_array($ext, ['pdf'])) $iconClass = 'fa-file-pdf text-danger';
                            elseif (in_array($ext, ['doc', 'docx'])) $iconClass = 'fa-file-word text-primary';
                            elseif (in_array($ext, ['ppt', 'pptx'])) $iconClass = 'fa-file-powerpoint text-warning';
                            elseif (in_array($ext, ['xls', 'xlsx', 'csv'])) $iconClass = 'fa-file-excel text-success';
                            elseif (in_array($ext, ['zip', 'rar', 'tar'])) $iconClass = 'fa-file-archive text-warning';
                            elseif (in_array($ext, ['mp3', 'wav', 'aac'])) $iconClass = 'fa-file-audio text-info';
                            elseif (in_array($ext, ['mp4', 'webm', 'mov'])) $iconClass = 'fa-file-video text-primary';
                            elseif (in_array($ext, ['png', 'jpg', 'jpeg'])) $iconClass = 'fa-file-image text-info';
                        ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($r['unit_code']); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($r['unit_title']); ?></small>
                                    <?php if ($r['module_title']): ?>
                                        <div class="text-primary small" style="font-weight: 600; font-size: 0.75rem;"><i class="fas fa-layer-group me-1"></i><?php echo htmlspecialchars($r['module_title']); ?></div>
                                    <?php endif; ?>
                                    <?php if ($r['lecture_title']): ?>
                                        <div class="text-secondary small" style="font-weight: 500; font-size: 0.72rem;"><i class="fas fa-bookmark me-1"></i>Lec: <?php echo htmlspecialchars($r['lecture_title']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($r['material_title']); ?></strong>
                                    <?php if ($r['material_desc']): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($r['material_desc']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="fas <?php echo $iconClass; ?> fa-2x"></i>
                                        <div>
                                            <span class="badge bg-light text-dark font-monospace text-uppercase" style="font-size: 0.65rem; border:1px solid #cbd5e1;"><?php echo $ext; ?></span>
                                            <small class="text-muted d-block mt-1" style="font-size:0.7rem;"><?php echo formatFileSize($r['file_size']); ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($r['uploaded_at'])); ?></td>
                                <td class="text-end">
                                    <!-- Secure download trigger routing to backend counter increase -->
                                    <a href="resources.php?action=download&material_id=<?php echo $r['material_id']; ?>" class="btn btn-sm btn-primary">
                                        <i class="fas fa-cloud-download-alt me-1"></i> Download
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($resources)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">No reference files or learning assets uploaded for your registered units yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<?php 
// Include local student footer
include 'includes/footer.php'; 
?>