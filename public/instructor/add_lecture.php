<?php
// ══════════════════════════════════════════════════════════════
//  instructor/add_lecture.php  –  Add New Lecture (FINAL FIXED)
//  - Fully corrected paths, secure file uploaders, and AJAX
//  - Strictly limits selections to instructor's assigned units
//  - Support for Live Classes (Zoom, Google Meet, Teams, etc.)
// ══════════════════════════════════════════════════════════════

$pageTitle = "Add Lecture - TSMHS LMS";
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
//  DYNAMIC AJAX LISTENER: FETCH MODULES ON COURSE CHANGE
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] === 'get_modules') {
    header('Content-Type: application/json');
    try {
        $courseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
        
        // Security Check: Verify that this course belongs to the instructor
        $chk = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $chk->execute([$courseId, $instructorId]);
        if ((int)$chk->fetchColumn() === 0) {
            throw new Exception("Unauthorized access.");
        }

        $stmt = $db->prepare("SELECT id, title FROM course_modules WHERE course_id = ? AND is_published = 1 ORDER BY sort_order ASC");
        $stmt->execute([$courseId]);
        $modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'modules' => $modules]);
        exit();
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
}

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROCESS LECTURE SUBMISSION & FILE UPLOADS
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
        $title = cleanStr($_POST['title'] ?? '');
        $description = cleanStr($_POST['description'] ?? '');
        $contentType = cleanStr($_POST['content_type'] ?? 'video');
        $videoUrl = cleanStr($_POST['video_url'] ?? '');
        $textContent = cleanStr($_POST['text_content'] ?? '');
        $duration = isset($_POST['duration_mins']) ? (int)$_POST['duration_mins'] * 60 : null; // Store in seconds
        $sortOrder = isset($_POST['sort_order']) ? (int)$_POST['sort_order'] : 0;
        $isPublished = isset($_POST['is_published']) ? 1 : 0;
        $isPreview = isset($_POST['is_preview']) ? 1 : 0;

        // 1. Validation Checks
        if ($courseId <= 0) {
            throw new Exception("Please select an assigned class unit.");
        }
        if ($title === '') {
            throw new Exception("Lecture title is required.");
        }

        // Security check: Verify that this course actually belongs to this instructor
        $checkCourse = $db->prepare("SELECT COUNT(*) FROM courses WHERE id = ? AND instructor_id = ?");
        $checkCourse->execute([$courseId, $instructorId]);
        if ((int)$checkCourse->fetchColumn() === 0) {
            throw new Exception("Unauthorized course selection.");
        }

        // Verify module ownership if selected
        if ($moduleId !== null) {
            $checkMod = $db->prepare("SELECT COUNT(*) FROM course_modules WHERE id = ? AND course_id = ?");
            $checkMod->execute([$moduleId, $courseId]);
            if ((int)$checkMod->fetchColumn() === 0) {
                throw new Exception("Invalid module selected.");
            }
        }

        // Initialize file upload variables
        $videoPath = null;

        // 2. FILE UPLOAD HANDLING (Strict validation for video or document assets)
        if (($contentType === 'video' || $contentType === 'document') && !empty($_FILES['lecture_file']['name'])) {
            $file = $_FILES['lecture_file'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            // Define allowable file types
            $allowedVideoExts = ['mp4', 'm4v', 'webm'];
            $allowedDocExts = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip'];
            $allowedExts = ($contentType === 'video') ? $allowedVideoExts : $allowedDocExts;

            if (!in_array($ext, $allowedExts)) {
                throw new Exception("Unsupported file format inside your uploaded files. Allowed: " . implode(', ', $allowedExts));
            }

            if ($file['size'] > 52428800) { // 50MB Limit
                throw new Exception("File size too large. Maximum allowed is 50MB.");
            }

            // Create target upload directories safely
            $uploadDir = '../uploads/lectures/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            // Generate non-clashing unique system filename
            $newFileName = uniqid('lect_') . '.' . $ext;
            $destination = $uploadDir . $newFileName;

            if (!move_uploaded_file($file['tmp_name'], $destination)) {
                throw new Exception("Failed to move the uploaded file. Check server write permissions.");
            }

            $videoPath = 'uploads/lectures/' . $newFileName;
        }

        // 3. LIVE CLASS VALUE ASSIGNMENTS (Stored inside text_content & video_url)
        if ($contentType === 'live_class') {
            $platform = cleanStr($_POST['live_platform'] ?? 'google_meet');
            $meetLink = cleanStr($_POST['live_meeting_link'] ?? '');
            $startTime = cleanStr($_POST['live_start_time'] ?? '');

            if (empty($meetLink) || filter_var($meetLink, FILTER_VALIDATE_URL) === false) {
                throw new Exception("Please enter a valid, absolute meeting URL link (e.g. https://zoom.us/j/...).");
            }
            if (empty($startTime)) {
                throw new Exception("Please select a scheduled start date & time for the live class.");
            }

            // Map live details to our existing columns (Prevents destructive schema alterations)
            $videoUrl = $meetLink;
            $textContent = json_encode([
                'platform' => $platform,
                'scheduled_at' => $startTime
            ]);
        }

        // 4. EXECUTE INSERT OPERATION
        $sql = "
            INSERT INTO lectures (
                course_id, module_id, title, description, content_type, 
                video_path, video_url, text_content, duration, 
                sort_order, is_published, is_preview
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $courseId, $moduleId, $title, $description, $contentType,
            $videoPath, ($videoUrl === '' ? null : $videoUrl), ($textContent === '' ? null : $textContent),
            $duration, $sortOrder, $isPublished, $isPreview
        ]);

        $_SESSION['flash_msg'] = "Lecture '$title' added successfully!";
        $_SESSION['flash_type'] = "success";
        header("Location: lectures.php");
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
                <h5><i class="fas fa-plus-circle me-2"></i>Add New Lecture</h5>
                <p class="text-muted small mb-0">Construct a new learning resource, upload media, or add clinical documentation files</p>
            </div>
            <a href="lectures.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to Lectures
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
            <form id="addLectureForm" method="POST" action="add_lecture.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div class="row g-3">
                    <!-- Course/Unit Selection -->
                    <div class="col-md-6">
                        <label class="form-label font-weight-bold">Assigned Unit Class *</label>
                        <select class="form-select" name="course_id" id="courseSelect" required>
                            <option value="">-- Choose Unit --</option>
                            <?php foreach ($myCourses as $mc): ?>
                                <option value="<?php echo $mc['course_id']; ?>">[<?php echo htmlspecialchars($mc['unit_code']); ?>] <?php echo htmlspecialchars($mc['course_title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Dynamic Module Selection -->
                    <div class="col-md-6">
                        <label class="form-label">Course Module</label>
                        <select class="form-select" name="module_id" id="moduleSelect" disabled>
                            <option value="">-- Select a unit first --</option>
                        </select>
                    </div>

                    <!-- Lecture Title -->
                    <div class="col-md-8">
                        <label class="form-label">Lecture Title *</label>
                        <input class="form-control" name="title" maxlength="255" required placeholder="e.g., Introduction to Cardiovascular Systems">
                    </div>

                    <!-- Sort Order -->
                    <div class="col-md-4">
                        <label class="form-label">Sort Index Order</label>
                        <input type="number" class="form-control" name="sort_order" min="0" value="0" placeholder="0">
                    </div>

                    <!-- Description -->
                    <div class="col-12">
                        <label class="form-label">Lecture Summary Description</label>
                        <textarea class="form-control" name="description" rows="2" placeholder="Brief outline of lesson learning outcomes..."></textarea>
                    </div>

                    <!-- Content Type Switching Selector -->
                    <div class="col-md-4">
                        <label class="form-label">Lecture Content Type *</label>
                        <select class="form-select" name="content_type" id="typeSelect" required>
                            <option value="video">Video Lesson</option>
                            <option value="document">PDF / Document File</option>
                            <option value="embed">Embed Frame Code</option>
                            <option value="text">Rich Text / Essay</option>
                            <option value="live_class">Live Online Class (Zoom/Meet)</option> <!-- Added Live Class Option -->
                        </select>
                    </div>

                    <!-- Expected Duration -->
                    <div class="col-md-4" id="durationContainer">
                        <label class="form-label">Expected Duration (Minutes)</label>
                        <input type="number" class="form-control" name="duration_mins" min="1" placeholder="e.g. 45">
                    </div>

                    <!-- Options Switches -->
                    <div class="col-md-4 d-flex align-items-end gap-3 pb-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_published" id="is_published" checked>
                            <label class="form-check-label" for="is_published">Publish Now</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_preview" id="is_preview">
                            <label class="form-check-label" for="is_preview" title="Allows student preview without active registration">Public Preview</label>
                        </div>
                    </div>

                    <!-- DYNAMIC CONTAINER FIELDS -->
                    
                    <!-- 1. Video URL (Video Option) -->
                    <div class="col-12 type-field type-video" style="display:block;">
                        <label class="form-label">Video Streaming Link (YouTube / Vimeo / External URL)</label>
                        <input class="form-control" name="video_url" maxlength="500" placeholder="https://www.youtube.com/watch?v=...">
                    </div>

                    <!-- 2. File Upload (Video or Document Option) -->
                    <div class="col-12 type-field type-video type-document" style="display:block;">
                        <label class="form-label" id="fileLabel">Upload Video Asset File (Max 50MB) *</label>
                        <input type="file" class="form-control" name="lecture_file" id="fileInput">
                        <div class="form-text text-muted" id="fileHelp">Supported: mp4, webm</div>
                    </div>

                    <!-- 3. Embed Frame (Embed Option) -->
                    <div class="col-12 type-field type-embed" style="display:none;">
                        <label class="form-label">External Embed HTML Frame Code (e.g. &lt;iframe&gt;) *</label>
                        <textarea class="form-control font-monospace" name="text_content" id="embedArea" rows="4" placeholder='<iframe src="https://..."></iframe>'></textarea>
                    </div>

                    <!-- 4. Rich Text Box (Text Option) -->
                    <div class="col-12 type-field type-text" style="display:none;">
                        <label class="form-label">Lecture Content Text *</label>
                        <textarea class="form-control" name="text_content" id="textArea" rows="6" placeholder="Type your lesson text content here..."></textarea>
                    </div>

                    <!-- 5. Live Online Class Fields (Live Class Option) -->
                    <div class="row g-3 type-field type-live" style="display:none; margin: 0; padding: 0; width: 100%;">
                        <div class="col-md-4">
                            <label class="form-label">Meeting Platform *</label>
                            <select class="form-select" name="live_platform" id="livePlatform">
                                <option value="google_meet">Google Meet</option>
                                <option value="zoom">Zoom Video Communications</option>
                                <option value="teams">Microsoft Teams</option>
                                <option value="other">Other platform link</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Meeting Start Date & Time *</label>
                            <input type="datetime-local" class="form-control" name="live_start_time" id="liveStartTime">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Active Meeting Invitation URL Link *</label>
                            <input class="form-control font-monospace" name="live_meeting_link" id="liveMeetingLink" placeholder="https://zoom.us/j/... or https://meet.google.com/...">
                        </div>
                    </div>

                    <!-- Submission buttons -->
                    <div class="col-12 pt-3 border-top text-end">
                        <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> Save Lecture</button>
                    </div>

                </div>
            </form>

        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
  CLIENT-SIDE INTERACTIVE DYNAMIC TYPE-SWITCH CONTROLLER
══════════════════════════════════════════════════════════════ -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const courseSelect = document.getElementById("courseSelect");
    const moduleSelect = document.getElementById("moduleSelect");
    const typeSelect = document.getElementById("typeSelect");
    
    // --- 1. DYNAMIC AJAX MODULE LOADER ---
    courseSelect.addEventListener("change", function () {
        const courseId = this.value;
        if (!courseId) {
            moduleSelect.innerHTML = '<option value="">-- Select a unit first --</option>';
            moduleSelect.disabled = true;
            return;
        }

        moduleSelect.innerHTML = '<option value="">Loading Modules...</option>';
        moduleSelect.disabled = true;

        fetch(`add_lecture.php?action=get_modules&course_id=${courseId}`)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    let html = '<option value="">-- Optional Module --</option>';
                    data.modules.forEach(m => {
                        html += `<option value="${m.id}">${escapeHtml(m.title)}</option>`;
                    });
                    moduleSelect.innerHTML = html;
                    moduleSelect.disabled = false;
                } else {
                    moduleSelect.innerHTML = '<option value="">Could not load modules</option>';
                }
            })
            .catch(() => {
                moduleSelect.innerHTML = '<option value="">Network error</option>';
            });
    });

    // --- 2. DYNAMIC INPUT INTERACTIVE SWITCH ---
    typeSelect.addEventListener("change", function () {
        const type = this.value;

        // Hide all fields first
        document.querySelectorAll(".type-field").forEach(el => {
            el.style.display = "none";
        });

        // Set inputs to optional by default
        document.getElementById("fileInput").required = false;
        document.getElementById("embedArea").required = false;
        document.getElementById("textArea").required = false;
        document.getElementById("liveMeetingLink").required = false;
        document.getElementById("liveStartTime").required = false;
        document.getElementById("durationContainer").style.display = "block";

        // Display selected parameters
        if (type === "video") {
            document.querySelector(".type-video").style.display = "block";
            document.getElementById("fileLabel").textContent = "Upload Video Asset File (Max 50MB)";
            document.getElementById("fileHelp").textContent = "Supported formats: mp4, webm";
        } 
        else if (type === "document") {
            document.querySelector(".type-document").style.display = "block";
            document.getElementById("fileLabel").textContent = "Upload Course Document *";
            document.getElementById("fileHelp").textContent = "Supported formats: pdf, doc, docx, ppt, pptx, zip";
            document.getElementById("fileInput").required = true;
        } 
        else if (type === "embed") {
            document.querySelector(".type-embed").style.display = "block";
            document.getElementById("embedArea").required = true;
        } 
        else if (type === "text") {
            document.querySelector(".type-text").style.display = "block";
            document.getElementById("textArea").required = true;
        }
        else if (type === "live_class") {
            document.querySelector(".type-live").style.display = "flex";
            document.getElementById("liveMeetingLink").required = true;
            document.getElementById("liveStartTime").required = true;
            document.getElementById("durationContainer").style.display = "none"; // Duration is defined by class schedules
        }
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