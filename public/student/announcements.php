<?php
// ══════════════════════════════════════════════════════════════
//  student/announcements.php  –  Central Announcements Board
//  - Displays system-wide and course-specific announcements
//  - Strictly isolates visibility to active student course enrollments
//  - Prioritizes pinned notices and applies clear conditional badges
//  - Hardened with PHP 8.x null-coalescing operators to prevent deprecation warnings
//  - Local includes mapping for student folder configurations
// ══════════════════════════════════════════════════════════════

$pageTitle = "Announcements - TSMHS LMS";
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

if (!function_exists('timeAgo')) {
    function timeAgo($datetime): string {
        if (empty($datetime)) return 'N/A';
        $timestamp = strtotime($datetime);
        if ($timestamp === false || $timestamp <= 0) return 'N/A';
        
        $time = time() - $timestamp;
        if ($time < 0) return 'just now';
        if ($time < 60) return 'just now';
        if ($time < 3600) return floor($time / 60) . 'm ago';
        if ($time < 86400) return floor($time / 3600) . 'h ago';
        return floor($time / 86400) . 'd ago';
    }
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

// ══════════════════════════════════════════════════════════════
//  DATA RESOLUTION: FETCH SECURED STUDENT-TARGETED ANNOUNCEMENTS
// ══════════════════════════════════════════════════════════════
// Fetch only system-wide announcements OR those belonging to courses the student is actively taking
$sql = "
    SELECT 
      a.id AS announcement_id,
      a.title,
      a.content,
      a.priority,
      a.is_pinned,
      a.created_at,
      a.course_id,
      u.code AS unit_code,
      u.title AS unit_title,
      CONCAT(ins.first_name, ' ', ins.last_name) AS instructor_name
    FROM announcements a
    LEFT JOIN courses c ON c.id = a.course_id
    LEFT JOIN unit_offerings uo ON uo.id = c.unit_offering_id
    LEFT JOIN units u ON u.id = uo.unit_id
    LEFT JOIN users ins ON ins.id = a.instructor_id
    LEFT JOIN enrollments e ON e.course_id = a.course_id AND e.student_id = ? AND e.status = 'active'
    WHERE a.is_published = 1
      AND (a.course_id IS NULL OR e.id IS NOT NULL)
    ORDER BY a.is_pinned DESC, a.created_at DESC
";
$stmt = $db->prepare($sql);
$stmt->execute([$studentId]);
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Include Local Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- HEADER BOARD -->
    <div class="mb-4">
        <h4 class="mb-1" style="font-weight: 700; color: #1a202c;"><i class="fas fa-bullhorn me-2 text-primary"></i>Classroom & Campus Announcements</h4>
        <p class="text-muted small mb-0">Important alerts, clinical updates, exam timetables, and proctoring schedules targeted to your registered curriculum units</p>
    </div>

    <!-- ANNOUNCEMENTS LAYOUT FEED -->
    <div class="row g-4">
        <div class="col-12">
            <?php if (empty($announcements)): ?>
                <div class="content-card text-center py-5">
                    <div class="card-body">
                        <i class="far fa-bell-slash fa-3x mb-2 text-muted"></i>
                        <h6>No Active Announcements</h6>
                        <p class="small text-muted mb-0">All clear! There are no active announcements posted to your units feed right now.</p>
                    </div>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($announcements as $a): 
                        // Set card highlight borders dynamically if pinned
                        $cardStyle = $a['is_pinned'] ? 'border-left: 4px solid #f5b041 !important;' : '';
                    ?>
                        <div class="col-12">
                            <div class="content-card mb-0" style="<?php echo $cardStyle; ?>">
                                <div class="card-body p-4">
                                    
                                    <!-- Dynamic Badges -->
                                    <div class="d-flex align-items-center gap-2 mb-2 flex-wrap" style="font-size:0.7rem;">
                                        <!-- Unit Scoping Indicator -->
                                        <?php if ($a['course_id']): ?>
                                            <!-- FIXED: Added PHP 8.x null-coalescing operators to prevent htmlspecialchars deprecation errors -->
                                            <span class="badge bg-light text-primary border font-monospace"><?php echo htmlspecialchars($a['unit_code'] ?? ''); ?></span>
                                            <span class="text-muted small"><?php echo htmlspecialchars($a['unit_title'] ?? ''); ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark border"><i class="fas fa-university me-1"></i>System-Wide Notice</span>
                                        <?php endif; ?>

                                        <!-- Pinned State -->
                                        <?php if ($a['is_pinned']): ?>
                                            <span class="badge bg-warning text-dark" style="font-size:0.65rem;"><i class="fas fa-thumbtack me-1"></i>Pinned Important</span>
                                        <?php endif; ?>

                                        <!-- Priority Badges -->
                                        <?php if ($a['priority'] === 'urgent'): ?>
                                            <span class="badge bg-danger">Urgent</span>
                                        <?php elseif ($a['priority'] === 'high'): ?>
                                            <span class="badge bg-warning text-dark">High Priority</span>
                                        <?php elseif ($a['priority'] === 'normal'): ?>
                                            <span class="badge bg-primary">Normal</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Notice</span>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Announcement Title -->
                                    <h5 class="mb-2" style="font-weight: 700; color: #2d3748;"><?php echo htmlspecialchars($a['title'] ?? ''); ?></h5>

                                    <!-- Content Message -->
                                    <p class="text-muted mb-3" style="font-size: 0.9rem; line-height: 1.6; white-space: pre-line;">
                                        <?php echo htmlspecialchars($a['content'] ?? ''); ?>
                                    </p>

                                    <!-- Footer Data Metas -->
                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 text-muted border-top pt-3" style="font-size: 0.76rem;">
                                        <div>
                                            <i class="fas fa-user-md me-1"></i>Posted by: 
                                            <strong><?php echo htmlspecialchars($a['instructor_name'] ?? 'College Administration'); ?></strong>
                                        </div>
                                        <div>
                                            <i class="far fa-clock me-1"></i><?php echo date('M d, Y', strtotime($a['created_at'])); ?> 
                                            <span class="small font-weight-bold">(<?php echo timeAgo($a['created_at']); ?>)</span>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php 
// Include local student footer
include 'includes/footer.php'; 
?>