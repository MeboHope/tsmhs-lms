<?php
// student/timetable.php
$pageTitle = "My Timetable";
session_start();

require_once '../database.php';
$database = new Database();
$db = $database->getConnection();

include 'includes/sidebar.php';

// Authentication check
if (!isset($_SESSION['user_id'])) {
    header('Location: ../signin.php');
    exit();
}
$user_id = $_SESSION['user_id'];

// Fetch student profile
$sidebarProfile = [];
try {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $sidebarProfile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {}

// Fetch all timetable entries for the student
$schedule = [];
try {
    // Assuming schedule is linked to the student's course/year or generally available
    $stmt = $db->prepare("SELECT * FROM class_schedule ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), start_time ASC");
    $stmt->execute();
    $schedule = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Calculate Stats
$totalClasses = count($schedule);
$todayName = date('l'); // e.g., "Monday"
$todaysClasses = array_filter($schedule, function($c) use ($todayName) { return $c['day_of_week'] === $todayName; });
$todaysCount = count($todaysClasses);

// Find next upcoming class today
$nextClass = null;
$now = date('H:i:s');
foreach ($todaysClasses as $c) {
    if ($c['start_time'] >= $now) {
        $nextClass = $c;
        break;
    }
}

// Calculate total weekly hours
$totalMinutes = 0;
foreach ($schedule as $c) {
    $start = strtotime($c['start_time']);
    $end = strtotime($c['end_time']);
    $totalMinutes += ($end - $start) / 60;
}
$weeklyHours = round($totalMinutes / 60, 1);

// Group schedule by day for easier rendering
$groupedSchedule = [];
$daysOrder = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
foreach ($daysOrder as $day) {
    $groupedSchedule[$day] = array_filter($schedule, function($c) use ($day) { return $c['day_of_week'] === $day; });
}

// Helper: Day Badge
function dayBadge($day) {
    $colors = [
        'Monday'    => 'primary',
        'Tuesday'   => 'success',
        'Wednesday' => 'info',
        'Thursday'  => 'warning',
        'Friday'    => 'danger',
        'Saturday'  => 'secondary'
    ];
    $c = $colors[$day] ?? 'dark';
    return '<span class="badge bg-'.$c.'">'.$day.'</span>';
}
?>

<!-- ==================== BOOSTRAP CSS ==================== -->
<?php if (!defined('BOOTSTRAP_LOADED')): ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<?php define('BOOTSTRAP_LOADED', true); ?>
<?php endif; ?>

<!-- ==================== CUSTOM CSS ==================== -->
<style>
/* Modal & Layout CSS */
.modal-backdrop { position: fixed; top: 0; left: 0; z-index: 1040; width: 100vw; height: 100vh; background-color: #000; opacity: 0.5; }
.modal { position: fixed; top: 0; left: 0; z-index: 1050; display: none; width: 100%; height: 100%; overflow-x: hidden; overflow-y: auto; outline: 0; }
.modal.show { display: block; }
.modal-dialog { position: relative; width: auto; margin: 0.5rem; pointer-events: none; }
@media (min-width: 576px) { .modal-dialog { max-width: 500px; margin: 1.75rem auto; } }
.modal-content { position: relative; display: flex; flex-direction: column; width: 100%; pointer-events: auto; background-color: #fff; background-clip: padding-box; border: 1px solid rgba(0,0,0,.2); border-radius: 0.3rem; outline: 0; margin-top: 50px; }
.modal-header { display: flex; align-items: center; justify-content: space-between; padding: 1rem; border-bottom: 1px solid #dee2e6; }
.modal-body { position: relative; flex: 1 1 auto; padding: 1rem; }
.modal-footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 0.5rem; padding: 0.75rem; border-top: 1px solid #dee2e6; }
.btn-close { box-sizing: content-box; width: 1em; height: 1em; padding: 0.25em; color: #000; background: transparent url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23000'%3e%3cpath d='M.293.293a1 1 0 011.414 0L8 6.586 14.293.293a1 1 0 111.414 1.414L9.414 8l6.293 6.293a1 1 0 01-1.414 1.414L8 9.414l-6.293 6.293a1 1 0 01-1.414-1.414L6.586 8 .293 1.707a1 1 0 010-1.414z'/%3e%3c/svg%3e") center/1em auto no-repeat; border: 0; border-radius: 0.25rem; opacity: 0.5; cursor: pointer; }
.btn-close:hover { opacity: 0.75; }
body.modal-open { overflow: hidden; padding-right: 15px; }

.top-navbar { display: flex; align-items: center; justify-content: space-between; padding: 12px 24px; background: #fff; border-bottom: 1px solid #e9ecef; margin-bottom: 24px; }
.content-area { padding: 0 24px 40px; }
.content-card { background: #fff; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 24px; }
.content-card .card-header { display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; border-bottom: 1px solid #f0f0f0; background: #fafbfc; }
.content-card .card-header h5 { margin: 0; font-size: 1rem; font-weight: 600; }
.content-card .card-body { padding: 20px; }
.stat-card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); border-left: 4px solid #3498db; transition: transform 0.2s; }
.stat-card:hover { transform: translateY(-2px); }
.stat-card h3 { font-size: 1.4rem; font-weight: 700; margin: 8px 0 4px; }
.stat-card p { margin: 0; color: #888; font-size: 0.85rem; }
.stat-card .icon { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
.stat-card .icon.blue { background: rgba(52,152,219,.1); color: #3498db; }
.stat-card .icon.green { background: rgba(39,174,96,.1); color: #27ae60; }
.stat-card .icon.orange { background: rgba(243,156,18,.1); color: #f39c12; }
.stat-card .icon.purple { background: rgba(155,89,182,.1); color: #9b59b6; }
.table-custom { width: 100%; margin-bottom: 0; }
.table-custom thead th { background: #f8f9fa; border-bottom: 2px solid #dee2e6; font-size: 0.8rem; font-weight: 600; text-transform: uppercase; color: #666; padding: 12px 16px; white-space: nowrap; }
.table-custom tbody td { padding: 12px 16px; vertical-align: middle; border-bottom: 1px solid #f0f0f0; font-size: 0.88rem; }
.table-custom tbody tr:hover { background: rgba(52,152,219,.03); }
.avatar { display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; background: linear-gradient(135deg, #3498db, #2c3e50); color: #fff; font-weight: 600; }
.mobile-sidebar-toggle { background: none; border: none; font-size: 1.2rem; cursor: pointer; padding: 4px 8px; }
.welcome-text h5 { margin: 0; font-size: 1.1rem; font-weight: 600; }
.welcome-text span { font-size: 0.78rem; }

/* Timetable specific */
.time-badge { background: #f0f4ff; color: #2e86c1; padding: 4px 10px; border-radius: 6px; font-size: 0.8rem; font-weight: 600; white-space: nowrap; display: inline-block; }
.active-day { background: rgba(39,174,96,0.05) !important; border-left: 3px solid #27ae60; }
.next-class-badge { animation: pulse 2s infinite; }
@keyframes pulse { 0% { opacity: 1; } 50% { opacity: 0.6; } 100% { opacity: 1; } }
</style>

<!-- ==================== PAGE CONTENT ==================== -->
<div class="top-navbar">
    <div class="d-flex align-items-center gap-3">
        <button class="mobile-sidebar-toggle" onclick="document.getElementById('studentSidebar')?.classList.toggle('mobile-open')">
            <i class="fas fa-bars"></i>
        </button>
        <div class="welcome-text">
            <h5><i class="fas fa-calendar-alt me-2"></i>My Timetable</h5>
            <span>
                <a href="dashboard.php" class="text-decoration-none text-muted">Dashboard</a>
                <i class="fas fa-chevron-right mx-1" style="font-size:.6rem"></i>
                <span>Timetable</span>
            </span>
        </div>
    </div>
    <div class="d-flex align-items-center gap-3">
        <div class="dropdown">
            <button class="btn btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                <div class="avatar" style="width:32px;height:32px;font-size:13px">
                    <?php echo strtoupper(substr($_SESSION['first_name'] ?? 'U', 0, 1)); ?>
                </div>
                <span class="d-none d-md-inline"><?php echo htmlspecialchars($_SESSION['first_name'] ?? 'User'); ?></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a>
                <hr class="dropdown-divider">
                <a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
            </div>
        </div>
    </div>
</div>

<div class="content-area">
    <!-- Summary Cards -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon blue"><i class="fas fa-calendar-week"></i></div>
                <h3><?php echo $totalClasses; ?></h3>
                <p>Weekly Classes</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left:4px solid #27ae60">
                <div class="icon green"><i class="fas fa-calendar-day"></i></div>
                <h3><?php echo $todaysCount; ?></h3>
                <p>Today's Classes</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left:4px solid #f39c12">
                <div class="icon orange"><i class="fas fa-forward"></i></div>
                <h3 style="font-size:<?php echo $nextClass ? '1rem' : '1.4rem'; ?>">
                    <?php echo $nextClass ? date('h:i A', strtotime($nextClass['start_time'])) : 'Done'; ?>
                </h3>
                <p>Next Class</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left:4px solid #9b59b6">
                <div class="icon purple"><i class="fas fa-clock"></i></div>
                <h3><?php echo $weeklyHours; ?>h</h3>
                <p>Weekly Hours</p>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Main Timetable -->
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5><i class="fas fa-th me-2"></i>Class Schedule</h5>
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-primary active" onclick="filterDay('all', this)">All Week</button>
                        <button type="button" class="btn btn-outline-primary" onclick="filterDay('<?php echo $todayName; ?>', this)">Today</button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-custom table-hover mb-0" id="timetableTable">
                            <thead>
                                <tr>
                                    <th>Day</th>
                                    <th>Time</th>
                                    <th>Course</th>
                                    <th>Venue</th>
                                    <th>Lecturer</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($schedule)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5">
                                        <i class="fas fa-calendar-times" style="font-size:2.5rem;color:#ddd;display:block;margin-bottom:10px"></i>
                                        <h6 class="text-muted">No Classes Scheduled</h6>
                                        <p class="text-muted small mb-0">Your timetable has not been published yet. Please check back later.</p>
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($groupedSchedule as $day => $classes): ?>
                                    <?php if (empty($classes)) continue; ?>
                                    <?php foreach ($classes as $class): ?>
                                    <?php 
                                        $isToday = ($day === $todayName); 
                                        $isNext = ($nextClass && $class['id'] === $nextClass['id']);
                                    ?>
                                    <tr class="schedule-row <?php echo $isToday ? 'active-day' : ''; ?>" data-day="<?php echo $day; ?>">
                                        <td>
                                            <?php echo dayBadge($day); ?>
                                            <?php if ($isToday): ?>
                                                <br><small class="text-success" style="font-size:.65rem">Today</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="time-badge">
                                                <?php echo date('h:i A', strtotime($class['start_time'])); ?> - 
                                                <?php echo date('h:i A', strtotime($class['end_time'])); ?>
                                            </span>
                                            <?php if ($isNext): ?>
                                            <br><span class="badge bg-success mt-1 next-class-badge" style="font-size:.6rem">UP NEXT</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($class['course_name']); ?></strong>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($class['course_code'] ?? ''); ?></small>
                                        </td>
                                        <td>
                                            <i class="fas fa-map-marker-alt text-danger me-1"></i>
                                            <?php echo htmlspecialchars($class['venue'] ?? 'TBD'); ?>
                                        </td>
                                        <td>
                                            <i class="fas fa-user-tie text-primary me-1"></i>
                                            <?php echo htmlspecialchars($class['lecturer'] ?? 'TBD'); ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-outline-primary" onclick='viewClass(<?php echo htmlspecialchars(json_encode($class), ENT_QUOTES, "UTF-8"); ?>)'>
                                                <i class="fas fa-eye me-1"></i>View
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Today's Schedule -->
            <div class="content-card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-sun me-2" style="color:#f39c12"></i>Today's Schedule</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($todaysClasses)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-couch" style="font-size:2rem;color:#ddd;margin-bottom:10px"></i>
                        <p class="text-muted small mb-0">No classes today. Enjoy your day off!</p>
                    </div>
                    <?php else: ?>
                    <?php foreach ($todaysClasses as $tc): ?>
                    <div class="d-flex align-items-start gap-3 mb-3 p-2 rounded-3 bg-light">
                        <div class="text-center" style="min-width:50px">
                            <strong style="font-size:.75rem;color:#2e86c1"><?php echo date('h:i A', strtotime($tc['start_time'])); ?></strong>
                        </div>
                        <div>
                            <strong style="font-size:.85rem"><?php echo htmlspecialchars($tc['course_name']); ?></strong>
                            <br><small class="text-muted"><i class="fas fa-map-marker-alt me-1"></i><?php echo htmlspecialchars($tc['venue']); ?></small>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- My Courses -->
            <div class="content-card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-book me-2"></i>My Courses</h5>
                </div>
                <div class="card-body">
                    <?php 
                    $uniqueCourses = [];
                    foreach ($schedule as $c) {
                        $code = $c['course_code'] ?? $c['course_name'];
                        if (!isset($uniqueCourses[$code])) {
                            $uniqueCourses[$code] = $c;
                        }
                    }
                    ?>
                    <?php if (empty($uniqueCourses)): ?>
                    <p class="text-muted small mb-0">No courses assigned.</p>
                    <?php else: ?>
                    <?php foreach ($uniqueCourses as $uc): ?>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="fas fa-graduation-cap text-primary"></i>
                        <span style="font-size:.85rem"><strong><?php echo htmlspecialchars($uc['course_code'] ?? ''); ?></strong> - <?php echo htmlspecialchars($uc['course_name']); ?></span>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Important Notes -->
            <div class="content-card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-info-circle me-2"></i>Timetable Notes</h5>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0" style="font-size:.82rem">
                        <li class="mb-2"><i class="fas fa-check text-success me-2"></i>Arrive <strong>5 minutes</strong> before class</li>
                        <li class="mb-2"><i class="fas fa-exclamation-triangle text-warning me-2"></i><strong>80% attendance</strong> required to sit exams</li>
                        <li class="mb-2"><i class="fas fa-check text-success me-2"></i>Check venue changes daily</li>
                        <li><i class="fas fa-phone text-primary me-2"></i>Help: <strong>+254 717 310-141</strong></li>
                    </ul>
                </div>
            </div>
        </div>
    </div><!-- END ROW -->
</div><!-- END CONTENT AREA -->

<!-- ==================== MODALS ==================== -->

<!-- Class Details Modal -->
<div class="modal" id="classModal" tabindex="-1" aria-labelledby="classModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#3498db,#2c3e50);color:#fff">
                <h5 class="modal-title" id="classModalLabel"><i class="fas fa-chalkboard-teacher me-2"></i>Class Details</h5>
                <button type="button" class="btn-close btn-close-white" onclick="closeModal('classModal')"></button>
            </div>
            <div class="modal-body" id="classDetailsBody">
                <!-- Populated by JS -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('classModal')">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ==================== BOOTSTRAP JS ==================== -->

<!-- ==================== CUSTOM JAVASCRIPT ==================== -->
<script>
// Show modal function
function showModal(modalId) {
    var modal = document.getElementById(modalId);
    if (!modal) { console.error('Modal not found:', modalId); return; }
    var backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop fade show';
    backdrop.id = modalId + '-backdrop';
    document.body.appendChild(backdrop);
    modal.classList.add('show');
    modal.style.display = 'block';
    document.body.classList.add('modal-open');
    modal.setAttribute('data-keyboard', 'true');
    modal.addEventListener('keydown', handleEscape);
    modal.focus();
}

// Hide modal function
function closeModal(modalId) {
    var modal = document.getElementById(modalId);
    var backdrop = document.getElementById(modalId + '-backdrop');
    if (modal) {
        modal.classList.remove('show');
        modal.style.display = 'none';
        modal.removeEventListener('keydown', handleEscape);
    }
    if (backdrop) backdrop.remove();
    document.body.classList.remove('modal-open');
}

// Handle escape key
function handleEscape(e) {
    if (e.key === 'Escape') {
        closeModal(e.currentTarget.id);
    }
}

// View Class Details
function viewClass(cls) {
    var startTime = formatTime(cls.start_time);
    var endTime = formatTime(cls.end_time);

    document.getElementById('classDetailsBody').innerHTML = 
        '<div class="text-center mb-3">' +
            '<div class="bg-light d-inline-flex align-items-center justify-content-center" style="width:80px;height:80px;border-radius:50%">' +
                '<i class="fas fa-book-open" style="font-size:2rem;color:#3498db"></i>' +
            '</div>' +
        '</div>' +
        '<h5 class="text-center mb-1">' + cls.course_name + '</h5>' +
        '<p class="text-center text-muted mb-3">' + (cls.course_code || 'N/A') + '</p>' +
        '<table class="table table-sm table-bordered">' +
            '<tr><td class="text-muted" style="width:40%"><i class="fas fa-calendar me-1"></i> Day</td><td><strong>' + cls.day_of_week + '</strong></td></tr>' +
            '<tr><td class="text-muted"><i class="fas fa-clock me-1"></i> Time</td><td>' + startTime + ' — ' + endTime + '</td></tr>' +
            '<tr><td class="text-muted"><i class="fas fa-map-marker-alt me-1"></i> Venue</td><td>' + (cls.venue || 'To be announced') + '</td></tr>' +
            '<tr><td class="text-muted"><i class="fas fa-user-tie me-1"></i> Lecturer</td><td>' + (cls.lecturer || 'To be announced') + '</td></tr>' +
        '</table>' +
        (cls.notes ? '<div class="mt-3 p-3 bg-light rounded"><strong class="small"><i class="fas fa-sticky-note me-1"></i>Notes</strong><p class="text-muted small mt-1 mb-0">' + cls.notes + '</p></div>' : '');

    showModal('classModal');
}

// Format time string (HH:MM:SS) to readable format
function formatTime(timeStr) {
    if (!timeStr) return 'N/A';
    var parts = timeStr.split(':');
    var h = parseInt(parts[0]);
    var m = parts[1];
    var ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12; if (h === 0) h = 12;
    return h + ':' + m + ' ' + ampm;
}

// Filter timetable by day
function filterDay(day, btn) {
    // Update active button
    var buttons = btn.parentElement.querySelectorAll('.btn');
    buttons.forEach(function(b) { b.classList.remove('active'); });
    btn.classList.add('active');

    // Filter rows
    var rows = document.querySelectorAll('.schedule-row');
    rows.forEach(function(row) {
        if (day === 'all') {
            row.style.display = '';
        } else {
            row.style.display = row.getAttribute('data-day') === day ? '' : 'none';
        }
    });
}

// Close modal on backdrop click
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal-backdrop')) {
        closeModal(e.target.id.replace('-backdrop', ''));
    }
});
</script>

<?php include 'includes/footer.php'; ?>