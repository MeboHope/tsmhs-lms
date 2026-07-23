<?php
// ══════════════════════════════════════════════════════════════
//  student/schedule.php  –  My Class Timetable & Academic Schedule
//  - Compiles chronological live sessions (Zoom, Meet) and academic events
//  - Restricts schedules strictly to active student course enrollments
//  - High-end responsive UI with platform icon mapping and timelines
//  - Local includes mapping for student folder configurations
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Schedule - TSMHS LMS";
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
//  DATA RESOLUTION: FETCH TARGETED LIVE CLASSES & DEADLINES
// ══════════════════════════════════════════════════════════════
$upcomingClasses = [];
$upcomingEvents = [];

if ($currentSemesterId) {
    // 1. Fetch upcoming Live Online Sessions (Zoom / Meet / Teams) for enrolled courses
    $stmt = $db->prepare("
        SELECT 
          lc.id AS class_id,
          lc.title AS session_title,
          lc.description AS session_desc,
          lc.platform,
          lc.meeting_link,
          lc.start_datetime,
          lc.end_datetime,
          u.code AS unit_code,
          u.title AS unit_title,
          CONCAT(ins.first_name, ' ', ins.last_name) AS instructor_name
        FROM live_classes lc
        JOIN courses c ON c.id = lc.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        JOIN enrollments e ON e.course_id = c.id
        LEFT JOIN users ins ON ins.id = lc.instructor_id
        WHERE e.student_id = ? 
          AND e.status = 'active'
          AND uo.semester_id = ?
          AND lc.is_published = 1
          AND lc.start_datetime >= NOW()
        ORDER BY lc.start_datetime ASC
    ");
    $stmt->execute([$studentId, $currentSemesterId]);
    $upcomingClasses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Fetch upcoming Academic Deadlines and Calendar Events for enrolled courses
    $stmt = $db->prepare("
        SELECT 
          ce.id AS event_id,
          ce.title AS event_title,
          ce.description AS event_desc,
          ce.event_type,
          ce.start_datetime,
          ce.end_datetime,
          ce.location,
          ce.color,
          u.code AS unit_code,
          u.title AS unit_title
        FROM calendar_events ce
        JOIN courses c ON c.id = ce.course_id
        JOIN unit_offerings uo ON uo.id = c.unit_offering_id
        JOIN units u ON u.id = uo.unit_id
        JOIN enrollments e ON e.course_id = c.id
        WHERE e.student_id = ? 
          AND e.status = 'active'
          AND uo.semester_id = ?
          AND ce.start_datetime >= NOW()
        ORDER BY ce.start_datetime ASC
    ");
    $stmt->execute([$studentId, $currentSemesterId]);
    $upcomingEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Include Local Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- PAGE HEADER -->
    <div class="mb-4">
        <h4 class="mb-1" style="font-weight: 700; color: #1a202c;"><i class="fas fa-calendar-alt me-2 text-primary"></i>My Semester Schedule</h4>
        <p class="text-muted small mb-0">Track upcoming live online lectures, proctored test schedules, assignment deadlines, and practical clinical lab dates</p>
    </div>

    <div class="row g-4">
        <!-- LEFT: UPCOMING LIVE ONLINE LECTURES -->
        <div class="col-lg-6">
            <div class="content-card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-video me-2"></i>Live Online Lectures (Zoom / Google Meet)</h5>
                    <span class="badge bg-primary rounded-pill"><?php echo count($upcomingClasses); ?> Upcoming</span>
                </div>
                <div class="card-body">
                    <?php if (empty($upcomingClasses)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-video-slash fa-3x mb-3" style="color: #cbd5e1;"></i>
                            <h6>No Scheduled Live Classes</h6>
                            <p class="small mb-0">No upcoming live clinical lectures are scheduled on your current calendar.</p>
                        </div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($upcomingClasses as $lc): 
                                // Map platform specific icon classes and badges
                                $platformName = 'Other Link';
                                $platformClass = 'bg-secondary';
                                $platformIcon = 'fa-link';
                                
                                $pf = strtolower($lc['platform'] ?? 'other');
                                if ($pf === 'zoom') {
                                    $platformName = 'Zoom Meeting';
                                    $platformClass = 'bg-primary';
                                    $platformIcon = 'fa-video';
                                } elseif ($pf === 'google_meet') {
                                    $platformName = 'Google Meet';
                                    $platformClass = 'bg-success';
                                    $platformIcon = 'fa-video-slash';
                                } elseif ($pf === 'teams') {
                                    $platformName = 'Microsoft Teams';
                                    $platformClass = 'bg-info text-dark';
                                    $platformIcon = 'fa-users';
                                }
                            ?>
                                <div class="col-12">
                                    <div class="p-3 border rounded bg-light" style="box-shadow: 0 1px 6px rgba(0,0,0,0.01);">
                                        <div class="d-flex justify-content-between align-items-baseline mb-2">
                                            <span class="badge bg-light text-primary border font-monospace" style="font-size: 0.72rem;"><?php echo htmlspecialchars($lc['unit_code'] ?? ''); ?></span>
                                            <span class="badge <?php echo $platformClass; ?>" style="font-size: 0.7rem;"><i class="fas <?php echo $platformIcon; ?> me-1"></i><?php echo $platformName; ?></span>
                                        </div>

                                        <h6 class="mb-1" style="font-weight: 700; color: #2d3748;"><?php echo htmlspecialchars($lc['session_title'] ?? ''); ?></h6>
                                        <p class="text-muted small mb-3" style="line-height:1.4;"><?php echo htmlspecialchars($lc['session_desc'] ?? 'No session description provided.'); ?></p>

                                        <!-- Class Time and Join button row -->
                                        <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-2 flex-wrap gap-2" style="font-size: 0.78rem;">
                                            <div class="text-muted">
                                                <i class="far fa-calendar-alt me-1 text-primary"></i> 
                                                <strong><?php echo date('M d, Y h:i A', strtotime($lc['start_datetime'])); ?></strong>
                                                <br><small><i class="far fa-user me-1"></i> Dr. <?php echo htmlspecialchars($lc['instructor_name'] ?? 'Assigned Trainer'); ?></small>
                                            </div>
                                            <!-- Opens link safely in a new browser tab -->
                                            <a href="<?php echo htmlspecialchars($lc['meeting_link']); ?>" target="_blank" class="btn btn-sm btn-primary px-3 fw-bold">
                                                <i class="fas fa-external-link-alt me-1"></i> Join Class
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- RIGHT: CHRONOLOGICAL DEADLINES & CALENDAR EVENTS -->
        <div class="col-lg-6">
            <div class="content-card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-calendar-day me-2"></i>Upcoming Deadlines & Milestones</h5>
                    <span class="badge bg-primary rounded-pill"><?php echo count($upcomingEvents); ?> Deadlines</span>
                </div>
                <div class="card-body">
                    <?php if (empty($upcomingEvents)): ?>
                        <div class="text-center text-muted py-5">
                            <i class="far fa-calendar-check fa-3x mb-3" style="color: #cbd5e1;"></i>
                            <h6>All Caught Up!</h6>
                            <p class="small mb-0">No upcoming academic deadlines, quiz windows, or clinical lab dates logged.</p>
                        </div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($upcomingEvents as $e): 
                                // Color assignment based on event type
                                $type = strtolower($e['event_type'] ?? 'other');
                                $badgeClass = 'bg-secondary';
                                if ($type === 'exam') $badgeClass = 'bg-danger';
                                elseif ($type === 'quiz') $badgeClass = 'bg-warning text-dark';
                                elseif ($type === 'assignment') $badgeClass = 'bg-primary';
                                elseif ($type === 'class') $badgeClass = 'bg-success';
                            ?>
                                <div class="col-12">
                                    <div class="p-3 border rounded bg-light" style="box-shadow: 0 1px 6px rgba(0,0,0,0.01); border-left: 4px solid <?php echo htmlspecialchars($e['color'] ?? '#718096'); ?> !important;">
                                        <div class="d-flex justify-content-between align-items-baseline mb-2">
                                            <span class="badge bg-light text-dark border font-monospace" style="font-size: 0.72rem;"><?php echo htmlspecialchars($e['unit_code'] ?? ''); ?></span>
                                            <span class="badge <?php echo $badgeClass; ?> text-uppercase" style="font-size: 0.65rem; font-weight:700;"><?php echo htmlspecialchars($e['event_type']); ?></span>
                                        </div>

                                        <h6 class="mb-1" style="font-weight: 700; color: #2d3748;"><?php echo htmlspecialchars($e['event_title'] ?? ''); ?></h6>
                                        <?php if ($e['event_desc']): ?>
                                            <p class="text-muted small mb-2"><?php echo htmlspecialchars($e['event_desc']); ?></p>
                                        <?php endif; ?>

                                        <!-- Date details -->
                                        <div class="text-muted small border-top pt-2 mt-2" style="font-size:0.75rem;">
                                            <i class="far fa-clock me-1 text-primary"></i> 
                                            <strong>Deadline / Start:</strong> <?php echo date('M d, Y h:i A', strtotime($e['start_datetime'])); ?>
                                            <?php if ($e['location']): ?>
                                                <br><i class="fas fa-map-marker-alt me-1 text-danger mt-1"></i> <strong>Location:</strong> <?php echo htmlspecialchars($e['location']); ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</div>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>