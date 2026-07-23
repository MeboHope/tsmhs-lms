<?php
// ══════════════════════════════════════════════════════════════
//  instructor/upload_material.php  –  Upload Unit Material (FINAL)
//  - Strictly restricts references to assigned instructor classes
//  - Features dynamic AJAX cascading dropdowns for modules/lectures
//  - Fully secured file processing, paths, and CSRF token bounds
//  - Added: Support for CSV, Audios (mp3, wav), and Videos (mp4, webm)
// ══════════════════════════════════════════════════════════════

$pageTitle = "Upload Material - TSMHS LMS";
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
//  DYNAMIC AJAX LISTENER: FETCH MODULES & LECTURES ON UNIT SELECT
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] === 'get_course_elements') {
    header('Content-Type: application/json');
    try {
        $courseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

        // Security check: Verify that this course actually belongs to this instructor
        $chk = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $chk->execute([$courseId, $instructorId]);
        if ((int)$chk->fetchColumn() === 0) {
            throw new Exception("Unauthorized access.");
        }

        // Fetch active modules
        $modStmt = $db->prepare("SELECT id, title FROM course_modules WHERE course_id = ? AND is_published = 1 ORDER BY sort_order ASC");
        $modStmt->execute([$courseId]);
        $modules = $modStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch active lectures
        $lecStmt = $db->prepare("SELECT id, title FROM lectures WHERE course_id = ? AND is_published = 1 ORDER BY sort_order ASC, created_at DESC");
        $lecStmt->execute([$courseId]);
        $lectures = $lecStmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success'  => true,
            'modules'  => $modules,
            'lectures' => $lectures
        ]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS REFERENCE FILE UPLOAD
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;
        $moduleId = isset($_POST['module_id']) && (int)$_POST['module_id'] > 0 ? (int)$_POST['module_id'] : null;
        $lectureId = isset($_POST['lecture_id']) && (int)$_POST['lecture_id'] > 0 ? (int)$_POST['lecture_id'] : null;
        $title = cleanStr($_POST['title'] ?? '');
        $description = cleanStr($_POST['description'] ?? '');
        $isDownloadable = isset($_POST['is_downloadable']) ? 1 : 0;

        // Validation checks
        if ($courseId <= 0) {
            throw new Exception("Please select an assigned class unit.");
        }
        if ($title === '') {
            throw new Exception("Material title is required.");
        }
        if (empty($_FILES['material_file']['name'])) {
            throw new Exception("Please select a file to upload.");
        }

        // Security check: Verify that this course belongs to this instructor
        $checkCourse = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $checkCourse->execute([$courseId, $instructorId]);
        if ((int)$checkCourse->fetchColumn() === 0) {
            throw new Exception("Unauthorized unit selection.");
        }

        // Verify module ownership if selected
        if ($moduleId !== null) {
            $checkMod = $db->prepare("SELECT COUNT(*) FROM course_modules WHERE id = ? AND course_id = ?");
            $checkMod->execute([$moduleId, $courseId]);
            if ((int)$checkMod->fetchColumn() === 0) {
                throw new Exception("Invalid module selected.");
            }
        }

        // Verify lecture ownership if selected
        if ($lectureId !== null) {
            $checkLec = $db->prepare("SELECT COUNT(*) FROM lectures WHERE id = ? AND course_id = ?");
            $checkLec->execute([$lectureId, $courseId]);
            if ((int)$checkLec->fetchColumn() === 0) {
                throw new Exception("Invalid lecture selected.");
            }
        }

        // ──────────────────────────────────────────────────
        // SECURE UPLOAD PROCESSOR
        // ──────────────────────────────────────────────────
        $file = $_FILES['material_file'];
        $originalName = cleanStr($file['name']);
        
        // Clean original name to prevent directory traversal or script injection
        $sanitizedOriginalName = preg_replace('/[^a-zA-Z0-9\._-]/', '', $originalName);
        
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        // FIXED: Expanded allow-list to support CSVs, Audios, and Video uploads
        $allowedExts = [
            // Standard Documents & Archives
            'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'png', 'jpg', 'jpeg', 'txt',
            // CSV Sheets
            'csv',
            // Audio Formats
            'mp3', 'wav', 'ogg', 'm4a', 'aac',
            // Video Formats
            'mp4', 'm4v', 'webm', 'avi', 'mov', 'mkv'
        ];
        
        if (!in_array($ext, $allowedExts)) {
            throw new Exception("Unsupported file format. Allowed types: " . implode(', ', $allowedExts));
        }

        // File size check (Max 50MB)
        $maxBytes = 52428800;
        if ($file['size'] > $maxBytes) {
            throw new Exception("File size is too large. Maximum allowed size is 50MB.");
        }

        // Target directories verification
        $uploadDir = '../uploads/materials/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Generate non-clashing unique system name on WAMP disk
        $systemFileName = uniqid('mat_') . '.' . $ext;
        $destination = $uploadDir . $systemFileName;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new Exception("Failed to move the uploaded file. Check server write permissions.");
        }

        $savedFilePath = 'uploads/materials/' . $systemFileName;

        // ──────────────────────────────────────────────────
        // DATABASE INSERTION
        // ──────────────────────────────────────────────────
        $sql = "
            INSERT INTO course_materials (
                course_id, module_id, lecture_id, title, description, 
                file_path, file_name, file_type, file_size, is_downloadable
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $courseId, $moduleId, $lectureId, $title, $description,
            $savedFilePath, $sanitizedOriginalName, $ext, $file['size'], $isDownloadable
        ]);

        $_SESSION['flash_msg'] = "Material reference '$title' uploaded successfully!";
        $_SESSION['flash_type'] = "success";
        header("Location: materials.php");
        exit();

    } catch (Exception $e) {
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: ASSIGNED CLASSES
// ══════════════════════════════════════════════════════════════
$stmt = $db->prepare("
    SELECT c.id AS course_id, c.title AS course_title, u.code AS unit_code
    FROM courses c
    JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    JOIN units u ON u.id = uo.unit_id
    WHERE c.instructor_id = ? AND uo.is_active = 1
    ORDER BY u.code ASC
");
$stmt->execute([$instructorId]);
$myCourses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">
    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5><i class="fas fa-upload me-2"></i>Upload Reference Material</h5>
                <p class="text-muted small mb-0">Upload supplementary slides, research papers, clinical journals, or lab worksheets to your units</p>
            </div>
            <a href="materials.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to Materials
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

            <!-- Form Frame (Form bounds structurally unified) -->
            <form id="uploadMaterialForm" method="POST" action="upload_material.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div class="row g-3">
                    <!-- Course/Unit Selection -->
                    <div class="col-md-4">
                        <label class="form-label font-weight-bold">Assigned Unit Class *</label>
                        <select class="form-select" name="course_id" id="courseSelect" required>
                            <option value="">-- Choose Unit --</option>
                            <?php foreach ($myCourses as $mc): ?>
                                <option value="<?php echo $mc['course_id']; ?>">[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Dynamic Module Selection -->
                    <div class="col-md-4">
                        <label class="form-label">Course Module (Optional)</label>
                        <select class="form-select" name="module_id" id="moduleSelect" disabled>
                            <option value="">-- Select a unit first --</option>
                        </select>
                    </div>

                    <!-- Dynamic Lecture Selection -->
                    <div class="col-md-4">
                        <label class="form-label">Specific Lecture (Optional)</label>
                        <select class="form-select" name="lecture_id" id="lectureSelect" disabled>
                            <option value="">-- Select a unit first --</option>
                        </select>
                    </div>

                    <!-- Material Title -->
                    <div class="col-md-8">
                        <label class="form-label">Material Title *</label>
                        <input class="form-control" name="title" maxlength="255" required placeholder="e.g., Clinical Guidelines for Dietetic Operations">
                    </div>

                    <!-- Download Options -->
                    <div class="col-md-4 d-flex align-items-end pb-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_downloadable" id="is_downloadable" checked value="1">
                            <label class="form-check-label" for="is_downloadable">Allow Students to Download File</label>
                        </div>
                    </div>

                    <!-- Description -->
                    <div class="col-12">
                        <label class="form-label">Description / Student Instructions</label>
                        <textarea class="form-control" name="description" rows="2" placeholder="Describe how students should use this material (e.g., pre-reading for next lab)..."></textarea>
                    </div>

                    <!-- Reference File Upload Input -->
                    <div class="col-12">
                        <label class="form-label">Select Document / Archive / Audio / Video File (Max 50MB) *</label>
                        <input type="file" class="form-control" name="material_file" id="fileInput" required>
                        <!-- FIXED: Dynamic prompt helper string expanded inside interface view -->
                        <div class="form-text text-muted">Supported formats: pdf, doc, docx, ppt, pptx, xls, xlsx, csv, zip, images, audios (mp3, wav, m4a), videos (mp4, webm)</div>
                    </div>

                    <!-- Submission buttons -->
                    <div class="col-12 pt-3 border-top text-end">
                        <button type="submit" class="btn btn-primary px-4"><i class="fas fa-cloud-upload-alt me-1"></i> Upload Reference</button>
                    </div>

                </div>
            </form>

        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CLIENT-SIDE INTERACTIVE DYNAMIC MULTI-SELECTOR CONTROLLER
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const courseSelect = document.getElementById("courseSelect");
    const moduleSelect = document.getElementById("moduleSelect");
    const lectureSelect = document.getElementById("lectureSelect");
    
    // --- DYNAMIC AJAX COURSE RELATIONSHIP LOADER ---
    courseSelect.addEventListener("change", function () {
        const courseId = this.value;
        if (!courseId) {
            moduleSelect.innerHTML = '<option value="">-- Select a unit first --</option>';
            moduleSelect.disabled = true;
            lectureSelect.innerHTML = '<option value="">-- Select a unit first --</option>';
            lectureSelect.disabled = true;
            return;
        }

        moduleSelect.innerHTML = '<option value="">Loading Modules...</option>';
        moduleSelect.disabled = true;
        lectureSelect.innerHTML = '<option value="">Loading Lectures...</option>';
        lectureSelect.disabled = true;

        fetch(`upload_material.php?action=get_course_elements&course_id=${courseId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    // 1. Populate Modules Dropdown
                    let modHtml = '<option value="">-- Optional Module --</option>';
                    data.modules.forEach(m => {
                        modHtml += `<option value="${m.id}">${escapeHtml(m.title)}</option>`;
                    });
                    moduleSelect.innerHTML = modHtml;
                    moduleSelect.disabled = false;

                    // 2. Populate Lectures Dropdown
                    let lecHtml = '<option value="">-- Optional Lecture --</option>';
                    data.lectures.forEach(l => {
                        lecHtml += `<option value="${l.id}">Lec: ${escapeHtml(l.title)}</option>`;
                    });
                    lectureSelect.innerHTML = lecHtml;
                    lectureSelect.disabled = false;
                } else {
                    moduleSelect.innerHTML = '<option value="">Error loading elements</option>';
                    lectureSelect.innerHTML = '<option value="">Error loading elements</option>';
                }
            })
            .catch(() => {
                moduleSelect.innerHTML = '<option value="">Network error</option>';
                lectureSelect.innerHTML = '<option value="">Network error</option>';
            });
    });

    // Helper to sanitize AJAX string outputs
    function escapeHtml(str) {
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
});
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>