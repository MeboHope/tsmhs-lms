<?php
// admin/dashboard.php
$pageTitle = "Admin Dashboard - TSMHS LMS";
require_once 'database.php';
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



requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

// ═══════════════════════════════════════════════════
// EXISTING STATISTICS
// ═══════════════════════════════════════════════════

// Total Users
$stmt = $db->query("SELECT COUNT(*) as total FROM users");
$totalUsers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Students
$stmt = $db->query("SELECT COUNT(*) as total FROM users WHERE role = 'student'");
$totalStudents = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Instructors
$stmt = $db->query("SELECT COUNT(*) as total FROM users WHERE role = 'instructor'");
$totalInstructors = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Courses
$stmt = $db->query("SELECT COUNT(*) as total FROM courses");
$totalCourses = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total Enrollments
$stmt = $db->query("SELECT COUNT(*) as total FROM enrollments");
$totalEnrollments = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Active Quizzes
$stmt = $db->query("SELECT COUNT(*) as total FROM quizzes");
$totalQuizzes = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Recent Users
$stmt = $db->query("SELECT * FROM users ORDER BY created_at DESC LIMIT 5");
$recentUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Recent Enrollments
$stmt = $db->query("
    SELECT e.*, u.first_name, u.last_name, u.email, c.title as course_title 
    FROM enrollments e 
    JOIN users u ON e.student_id = u.id 
    JOIN courses c ON e.course_id = c.id 
    ORDER BY e.enrolled_at DESC LIMIT 5
");
$recentEnrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Users by Department
$stmt = $db->query("SELECT department, COUNT(*) as count FROM users WHERE department IS NOT NULL GROUP BY department");
$usersByDepartment = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Quiz Statistics
$stmt = $db->query("SELECT COUNT(*) as total FROM quiz_submissions");
$totalQuizSubmissions = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Notifications
$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ═══════════════════════════════════════════════════
// ★ NEW: FEE STATISTICS FOR DASHBOARD ★
// ═══════════════════════════════════════════════════
try {
    // Auto-update overdue fees
    $db->query("UPDATE fee_payments SET status = 'overdue' WHERE status = 'unpaid' AND due_date < CURDATE()");

    // Total fees collected
    $stmt = $db->query("SELECT COALESCE(SUM(amount), 0) as total FROM fee_payments WHERE status = 'paid'");
    $totalFeesCollected = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total fees pending (unpaid + overdue)
    $stmt = $db->query("SELECT COALESCE(SUM(amount), 0) as total FROM fee_payments WHERE status IN ('unpaid', 'overdue')");
    $totalFeesPending = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Pending verification count (shown in sidebar badge)
    $stmt = $db->query("SELECT COUNT(*) as total FROM fee_payments WHERE status = 'pending_verification'");
    $pending_fee_count = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Overdue count
    $stmt = $db->query("SELECT COUNT(*) as total FROM fee_payments WHERE status = 'overdue'");
    $overdueFeeCount = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Overall totals for collection rate
    $stmt = $db->query("SELECT COALESCE(SUM(amount), 0) as total FROM fees");
    $totalAllFees = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    $collectionRate = $totalAllFees > 0 ? round(($totalFeesCollected / $totalAllFees) * 100, 1) : 0;

    // Recent pending verifications (for dashboard widget)
    $stmt = $db->query("
        SELECT f.*, CONCAT(u.first_name, ' ', u.last_name) AS student_name, u.email
        FROM fees f
        JOIN users u ON f.student_id = u.id
        WHERE f.status = 'pending_verification'
        ORDER BY f.submitted_at DESC
        LIMIT 5
    ");
    $pendingPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Recent overdue fees
    $stmt = $db->query("
        SELECT f.*, CONCAT(u.first_name, ' ', u.last_name) AS student_name, u.email
        FROM fees f
        JOIN users u ON f.student_id = u.id
        WHERE f.status = 'overdue'
        ORDER BY f.due_date ASC
        LIMIT 5
    ");
    $recentOverdue = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Monthly collection (last 6 months for chart)
    $stmt = $db->query("
        SELECT DATE_FORMAT(payment_date, '%Y-%m') AS month,
               DATE_FORMAT(payment_date, '%b %Y') AS month_label,
               SUM(amount) AS total
        FROM fees 
        WHERE status = 'paid' AND payment_date IS NOT NULL
        GROUP BY month 
        ORDER BY month DESC 
        LIMIT 6
    ");
    $monthlyCollection = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));

    $feeTableExists = true;
} catch (Exception $e) {
    // Fees table doesn't exist yet — set defaults
    $totalFeesCollected = 0;
    $totalFeesPending = 0;
    $pending_fee_count = 0;
    $overdueFeeCount = 0;
    $collectionRate = 0;
    $pendingPayments = [];
    $recentOverdue = [];
    $monthlyCollection = [];
    $feeTableExists = false;
}
?>

<?php include 'sidebar.php'; ?>
<?php include 'topbar.php'; ?>


<!-- Main Content -->
<div class="main-content">
    <!-- Top Navbar -->
    <div class="top-navbar">
        <div class="welcome-text">
            <h5>Welcome back, <?php echo htmlspecialchars($user['first_name']); ?>!</h5>
            <span><i class="fas fa-calendar-alt me-1"></i> <?php echo date('l, F j, Y'); ?></span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <div class="dropdown">
                <button class="btn btn-light position-relative" data-bs-toggle="dropdown">
                    <i class="fas fa-bell"></i>
                    <?php 
                    $total_notif = count($notifications) + $pending_fee_count + $overdueFeeCount;
                    if($total_notif > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                        <?php echo $total_notif; ?>
                    </span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end p-3" style="width: 350px; max-height: 400px; overflow-y: auto;">
                    <h6 class="mb-3">Notifications</h6>

                    <!-- Fee Alerts at Top -->
                    <?php if ($pending_fee_count > 0): ?>
                    <a href="admin_fees.php?tab=pending" class="notification-item unread d-block text-decoration-none" style="border-left: 3px solid #f39c12;">
                        <strong><i class="fas fa-clock text-warning me-1"></i> <?php echo $pending_fee_count; ?> Payment(s) Awaiting Verification</strong>
                        <p class="mb-0 small text-muted">Students have submitted payments that need your review.</p>
                    </a>
                    <?php endif; ?>

                    <?php if ($overdueFeeCount > 0): ?>
                    <a href="admin_fees.php?tab=overdue" class="notification-item unread d-block text-decoration-none" style="border-left: 3px solid #e74c3c;">
                        <strong><i class="fas fa-exclamation-triangle text-danger me-1"></i> <?php echo $overdueFeeCount; ?> Overdue Fee(s)</strong>
                        <p class="mb-0 small text-muted">Some students have passed their payment deadline.</p>
                    </a>
                    <?php endif; ?>

                    <?php foreach($notifications as $notif): ?>
                    <div class="notification-item <?php echo $notif['is_read'] ? '' : 'unread'; ?>">
                        <strong><?php echo htmlspecialchars($notif['title']); ?></strong>
                        <p class="mb-0 small text-muted"><?php echo htmlspecialchars($notif['message']); ?></p>
                    </div>
                    <?php endforeach; ?>

                    <?php if(empty($notifications) && $pending_fee_count == 0 && $overdueFeeCount == 0): ?>
                    <p class="text-muted text-center mb-0">No notifications</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="dropdown">
                <button class="btn btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                    <div class="avatar">
                        <?php echo strtoupper(substr($user['first_name'], 0, 1)); ?>
                    </div>
                    <span><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></span>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a>
                    <a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a>
                    <hr class="dropdown-divider">
                    <a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════ -->
<!-- ★ ENHANCED GLASSMORPHISM STAT CARDS ★             -->
<!-- ═══════════════════════════════════════════════════ -->
<section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-6 mb-10">
    
    <!-- 1. Total Users -->
    <div class="stats-card group hover:shadow-2xl hover:scale-[1.02] transform transition-all duration-300 cursor-pointer" onclick="window.location='users.php'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-4 rounded-2xl bg-gradient-to-br from-purple-400/20 to-indigo-400/20 backdrop-blur-sm border border-purple-200/50 group-hover:shadow-purple-200/50">
                <i class="fas fa-users text-2xl text-purple-600"></i>
            </div>
            <div class="text-3xl font-black text-gray-900 bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text drop-shadow-lg group-hover:scale-110 transition-all">
                <?= number_format($totalUsers) ?>
            </div>
        </div>
        <div class="text-sm font-semibold text-gray-700 tracking-wide uppercase group-hover:text-purple-700 transition-colors">
            Total Users
        </div>
        <div class="w-full bg-gradient-to-r from-purple-100/50 to-indigo-100/50 backdrop-blur-sm rounded-full h-2 mt-3 overflow-hidden">
            <div class="bg-gradient-to-r from-purple-500 to-indigo-600 h-2 rounded-full shadow-lg transition-all" style="width: 92%"></div>
        </div>
    </div>

    <!-- 2. Students -->
    <div class="stats-card group hover:shadow-2xl hover:scale-[1.02] transform transition-all duration-300 cursor-pointer" onclick="window.location='students.php'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-4 rounded-2xl bg-gradient-to-br from-emerald-400/20 to-green-400/20 backdrop-blur-sm border border-emerald-200/50 group-hover:shadow-emerald-200/50">
                <i class="fas fa-user-graduate text-2xl text-emerald-600"></i>
            </div>
            <div class="text-3xl font-black text-gray-900 bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text drop-shadow-lg group-hover:scale-110 transition-all">
                <?= number_format($totalStudents) ?>
            </div>
        </div>
        <div class="text-sm font-semibold text-gray-700 tracking-wide uppercase group-hover:text-emerald-700 transition-colors">
            Active Students
        </div>
        <div class="w-full bg-gradient-to-r from-emerald-100/50 to-green-100/50 backdrop-blur-sm rounded-full h-2 mt-3 overflow-hidden">
            <div class="bg-gradient-to-r from-emerald-500 to-green-600 h-2 rounded-full shadow-lg transition-all" style="width: 78%"></div>
        </div>
    </div>

    <!-- 3. Instructors -->
    <div class="stats-card group hover:shadow-2xl hover:scale-[1.02] transform transition-all duration-300 cursor-pointer" onclick="window.location='instructors.php'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-4 rounded-2xl bg-gradient-to-br from-orange-400/20 to-amber-400/20 backdrop-blur-sm border border-orange-200/50 group-hover:shadow-orange-200/50">
                <i class="fas fa-chalkboard-teacher text-2xl text-orange-600"></i>
            </div>
            <div class="text-3xl font-black text-gray-900 bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text drop-shadow-lg group-hover:scale-110 transition-all">
                <?= number_format($totalInstructors) ?>
            </div>
        </div>
        <div class="text-sm font-semibold text-gray-700 tracking-wide uppercase group-hover:text-orange-700 transition-colors">
            Instructors
        </div>
        <div class="w-full bg-gradient-to-r from-orange-100/50 to-amber-100/50 backdrop-blur-sm rounded-full h-2 mt-3 overflow-hidden">
            <div class="bg-gradient-to-r from-orange-500 to-amber-600 h-2 rounded-full shadow-lg transition-all" style="width: 65%"></div>
        </div>
    </div>

    <!-- 4. Courses -->
    <div class="stats-card group hover:shadow-2xl hover:scale-[1.02] transform transition-all duration-300 cursor-pointer" onclick="window.location='courses.php'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-4 rounded-2xl bg-gradient-to-br from-indigo-400/20 to-purple-400/20 backdrop-blur-sm border border-indigo-200/50 group-hover:shadow-indigo-200/50">
                <i class="fas fa-book-open text-2xl text-indigo-600"></i>
            </div>
            <div class="text-3xl font-black text-gray-900 bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text drop-shadow-lg group-hover:scale-110 transition-all">
                <?= number_format($totalCourses) ?>
            </div>
        </div>
        <div class="text-sm font-semibold text-gray-700 tracking-wide uppercase group-hover:text-indigo-700 transition-colors">
            Published Courses
        </div>
        <div class="w-full bg-gradient-to-r from-indigo-100/50 to-purple-100/50 backdrop-blur-sm rounded-full h-2 mt-3 overflow-hidden">
            <div class="bg-gradient-to-r from-indigo-500 to-purple-600 h-2 rounded-full shadow-lg transition-all" style="width: 84%"></div>
        </div>
    </div>

    <!-- 5. Enrollments -->
    <div class="stats-card group hover:shadow-2xl hover:scale-[1.02] transform transition-all duration-300 cursor-pointer" onclick="window.location='enrollments.php'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-4 rounded-2xl bg-gradient-to-br from-teal-400/20 to-cyan-400/20 backdrop-blur-sm border border-teal-200/50 group-hover:shadow-teal-200/50">
                <i class="fas fa-clipboard-list text-2xl text-teal-600"></i>
            </div>
            <div class="text-3xl font-black text-gray-900 bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text drop-shadow-lg group-hover:scale-110 transition-all">
                <?= number_format($totalEnrollments) ?>
            </div>
        </div>
        <div class="text-sm font-semibold text-gray-700 tracking-wide uppercase group-hover:text-teal-700 transition-colors">
            Active Enrollments
        </div>
        <div class="w-full bg-gradient-to-r from-teal-100/50 to-cyan-100/50 backdrop-blur-sm rounded-full h-2 mt-3 overflow-hidden">
            <div class="bg-gradient-to-r from-teal-500 to-cyan-600 h-2 rounded-full shadow-lg transition-all" style="width: 89%"></div>
        </div>
    </div>

    <!-- 6. Quizzes -->
    <div class="stats-card group hover:shadow-2xl hover:scale-[1.02] transform transition-all duration-300 cursor-pointer" onclick="window.location='quizzes.php'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-4 rounded-2xl bg-gradient-to-br from-rose-400/20 to-red-400/20 backdrop-blur-sm border border-rose-200/50 group-hover:shadow-rose-200/50">
                <i class="fas fa-question-circle text-2xl text-rose-600"></i>
            </div>
            <div class="text-3xl font-black text-gray-900 bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text drop-shadow-lg group-hover:scale-110 transition-all">
                <?= number_format($totalQuizzes) ?>
            </div>
        </div>
        <div class="text-sm font-semibold text-gray-700 tracking-wide uppercase group-hover:text-rose-700 transition-colors">
            Active Quizzes
        </div>
        <div class="w-full bg-gradient-to-r from-rose-100/50 to-red-100/50 backdrop-blur-sm rounded-full h-2 mt-3 overflow-hidden">
            <div class="bg-gradient-to-r from-rose-500 to-red-600 h-2 rounded-full shadow-lg transition-all" style="width: 73%"></div>
        </div>
    </div>
</section>

  <!-- ═══════════════════════════════════════════════════ -->
<!-- ★ GLASSMORPHISM FEE SUMMARY CARDS ★               -->
<!-- ═══════════════════════════════════════════════════ -->
<section class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
    
    <!-- 1. Fees Collected (Green) -->
    <div class="stats-card group border-l-4 border-green-400 hover:shadow-green-200/50 hover:border-green-500 transition-all" onclick="window.location='admin_fees.php?tab=paid'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-3.5 rounded-xl bg-gradient-to-br from-emerald-400/20 via-green-400/10 to-emerald-400/20 backdrop-blur-sm border border-emerald-200/50 shadow-lg">
                <i class="fas fa-check-double text-xl text-emerald-600 group-hover:scale-110 transition-transform"></i>
            </div>
            <div class="text-2xl font-black bg-gradient-to-r from-emerald-600 to-green-700 bg-clip-text drop-shadow-lg">
                KSh <?= number_format($totalFeesCollected, 0) ?>
            </div>
        </div>
        <div class="text-sm font-bold text-gray-900 tracking-wide group-hover:text-emerald-700 transition-colors">
            Fees Collected
        </div>
        <div class="mt-2 flex items-center text-xs text-emerald-700 font-semibold">
            <i class="fas fa-arrow-up mr-1"></i> Excellent
        </div>
    </div>

    <!-- 2. Fees Pending (Red) -->
    <div class="stats-card group border-l-4 border-red-400 hover:shadow-red-200/50 hover:border-red-500 transition-all" onclick="window.location='admin_fees.php?tab=pending'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-3.5 rounded-xl bg-gradient-to-br from-rose-400/20 via-red-400/10 to-rose-400/20 backdrop-blur-sm border border-rose-200/50 shadow-lg">
                <i class="fas fa-clock text-xl text-rose-600 group-hover:scale-110 transition-transform"></i>
            </div>
            <div class="text-2xl font-black bg-gradient-to-r from-red-600 to-rose-700 bg-clip-text drop-shadow-lg">
                KSh <?= number_format($totalFeesPending, 0) ?>
            </div>
        </div>
        <div class="text-sm font-bold text-gray-900 tracking-wide group-hover:text-red-700 transition-colors">
            Fees Pending
        </div>
        <div class="mt-2 flex items-center text-xs text-red-700 font-semibold">
            <i class="fas fa-exclamation-circle mr-1"></i> Priority
        </div>
    </div>

    <!-- 3. Pending Verification (Orange) -->
    <div class="stats-card group border-l-4 border-orange-400 hover:shadow-orange-200/50 hover:border-orange-500 transition-all" onclick="window.location='admin_fees.php?tab=verification'">
        <div class="flex items-center justify-between mb-4">
            <div class="p-3.5 rounded-xl bg-gradient-to-br from-orange-400/20 via-amber-400/10 to-orange-400/20 backdrop-blur-sm border border-orange-200/50 shadow-lg animate-pulse">
                <i class="fas fa-search-dollar text-xl text-orange-600 group-hover:scale-110 transition-transform"></i>
            </div>
            <div class="text-2xl font-black text-gray-900 group-hover:text-orange-700 transition-colors">
                <?= $pending_fee_count ?>
            </div>
        </div>
        <div class="text-sm font-bold text-gray-900 tracking-wide">
            Pending Verification
        </div>
        <div class="mt-2 flex items-center justify-between">
            <span class="text-xs bg-orange-100 text-orange-800 px-2 py-1 rounded-full font-medium text-sm">
                Action Required
            </span>
        </div>
    </div>

    <!-- 4. Collection Rate (Blue) -->
    <div class="stats-card group border-l-4 border-blue-400 hover:shadow-blue-200/50 hover:border-blue-500 transition-all">
        <div class="flex items-center justify-between mb-4">
            <div class="p-3.5 rounded-xl bg-gradient-to-br from-blue-400/20 via-cyan-400/10 to-blue-400/20 backdrop-blur-sm border border-blue-200/50 shadow-lg">
                <i class="fas fa-chart-pie text-xl text-blue-600 group-hover:rotate-[360deg] transition-transform duration-1000"></i>
            </div>
            <div class="text-3xl font-black bg-gradient-to-r from-blue-600 to-cyan-600 bg-clip-text drop-shadow-lg">
                <?= $collectionRate ?>%
            </div>
        </div>
        <div class="text-sm font-bold text-gray-900 tracking-wide group-hover:text-blue-700 transition-colors">
            Collection Rate
        </div>
        <div class="w-full bg-gradient-to-r from-blue-100/50 to-cyan-100/50 backdrop-blur-sm rounded-full h-3 mt-3 shadow-inner overflow-hidden">
            <div class="bg-gradient-to-r from-blue-500 via-cyan-500 to-emerald-500 h-3 rounded-full shadow-lg transition-all duration-1000" 
                 style="width: <?= $collectionRate ?>%">
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════ -->
<!-- ★ ENHANCED FEE PROGRESS BAR ★                     -->
<!-- ═══════════════════════════════════════════════════ -->
<section class="stats-card p-8 shadow-2xl border-2 border-blue-100/50 backdrop-blur-xl mb-10">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between mb-8 gap-4">
        <div>
            <h3 class="text-2xl font-black text-gray-900 mb-2 flex items-center">
                <i class="fas fa-chart-line text-3xl text-blue-600 mr-3 -rotate-3"></i>
                Fee Collection Progress
            </h3>
            <div class="text-4xl font-black bg-gradient-to-r from-emerald-600 to-green-700 bg-clip-text drop-shadow-2xl mb-2">
                <?= $collectionRate ?>% Overall
            </div>
            <div class="flex flex-wrap items-center gap-4 text-sm font-semibold text-gray-700">
                <span><i class="fas fa-check-circle text-emerald-500 mr-1"></i> Collected: KSh <?= number_format($totalFeesCollected, 0) ?></span>
                <span><i class="fas fa-clock text-orange-500 mr-1"></i> Pending: KSh <?= number_format($totalFeesPending, 0) ?></span>
                <span><i class="fas fa-exclamation-triangle text-red-500 mr-1"></i> Overdue: <?= $overdueFeeCount ?></span>
            </div>
        </div>
        <a href="admin_fees.php" class="btn-primary px-8 py-3 text-lg font-bold shadow-xl hover:shadow-2xl transform hover:-translate-y-0.5 transition-all whitespace-nowrap">
            <i class="fas fa-external-link-alt mr-2"></i> Manage Fees
        </a>
    </div>
    
    <!-- Animated Progress Bar -->
    <div class="relative">
        <div class="flex justify-between items-center mb-4 text-sm font-semibold text-gray-700 tracking-wide uppercase">
            <span>Collection Rate</span>
            <span class="text-2xl font-black text-blue-600"><?= $collectionRate ?>%</span>
        </div>
        <div class="w-full bg-gradient-to-r from-gray-200/50 to-gray-100/50 backdrop-blur-sm rounded-2xl h-5 shadow-inner border border-gray-200/50 overflow-hidden">
            <div class="bg-gradient-to-r from-emerald-500 via-green-500 to-blue-600 h-5 rounded-2xl shadow-2xl relative overflow-hidden transition-all duration-1500" 
                 style="width: <?= $collectionRate ?>%" 
                 id="progressBar">
                <div class="absolute inset-0 bg-gradient-to-r from-white/20 via-transparent to-white/10 animate-shimmer"></div>
            </div>
        </div>
        
        <!-- Legend (Your Exact Layout) -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-6 pt-6 border-t-2 border-dashed border-gray-200/50">
            <div class="flex items-center space-x-3">
                <div class="w-4 h-4 bg-emerald-500 rounded-full shadow-md"></div>
                <span class="text-sm font-semibold text-emerald-700">Collected <strong>KSh <?= number_format($totalFeesCollected, 0) ?></strong></span>
            </div>
            <div class="flex items-center space-x-3">
                <div class="w-4 h-4 bg-red-500 rounded-full shadow-md"></div>
                <span class="text-sm font-semibold text-red-700">Pending <strong>KSh <?= number_format($totalFeesPending, 0) ?></strong></span>
            </div>
            <div class="flex items-center space-x-3">
                <div class="w-4 h-4 bg-orange-500 rounded-full shadow-md"></div>
                <span class="text-sm font-semibold text-orange-700">Verifying <strong><?= $pending_fee_count ?></strong></span>
            </div>
            <div class="flex items-center space-x-3">
                <div class="w-4 h-4 bg-gray-500 rounded-full shadow-md"></div>
                <span class="text-sm font-semibold text-gray-700">Overdue <strong><?= $overdueFeeCount ?></strong></span>
            </div>
        </div>
    </div>
</section>

<style>
@keyframes shimmer {
    0% { transform: translateX(-100%); }
    100% { transform: translateX(100%); }
}
.animate-shimmer {
    animation: shimmer 2s infinite linear;
}
</style>

<script>
// Animate progress bar on load
window.addEventListener('load', function() {
    const progressBar = document.getElementById('progressBar');
    if (progressBar) {
        progressBar.style.width = '0%';
        setTimeout(() => {
            progressBar.style.width = '<?= $collectionRate ?>%';
        }, 500);
    }
});
</script>
    <!-- ═══════════════════════════════════════════════════ -->
<!-- ★ GLASSMORPHISM QUICK ACTIONS ★                   -->
<!-- ═══════════════════════════════════════════════════ -->
<section class="stats-card p-8 shadow-2xl mb-10">
    <div class="flex items-center justify-between mb-8">
        <h3 class="text-2xl font-black bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text drop-shadow-lg flex items-center">
            <i class="fas fa-bolt text-3xl text-yellow-500 mr-3 animate-pulse"></i>
            Quick Actions
        </h3>
    </div>
    
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        
        <!-- Add New User -->
        <a href="addUser.php" class="group flex flex-col items-center p-6 border-2 border-dashed border-gray-300 rounded-2xl hover:border-blue-400 hover:bg-gradient-to-br from-blue-50 to-indigo-50 hover:shadow-xl hover:shadow-blue-200/50 transition-all duration-300 hover:scale-105 hover:-translate-y-1">
            <div class="w-16 h-16 bg-gradient-to-br from-blue-500 to-indigo-600 rounded-2xl flex items-center justify-center mb-4 shadow-lg group-hover:shadow-2xl group-hover:scale-110 transition-all">
                <i class="fas fa-user-plus text-2xl text-white"></i>
            </div>
            <div class="text-center">
                <div class="font-bold text-lg text-gray-900 mb-1 group-hover:text-blue-700 transition-colors">Add New User</div>
                <div class="text-sm text-gray-600">Students & Staff</div>
            </div>
        </a>

        <!-- Create Course -->
        <a href="coursess.php" class="group flex flex-col items-center p-6 border-2 border-dashed border-gray-300 rounded-2xl hover:border-emerald-400 hover:bg-gradient-to-br from-emerald-50 to-green-50 hover:shadow-xl hover:shadow-emerald-200/50 transition-all duration-300 hover:scale-105 hover:-translate-y-1">
            <div class="w-16 h-16 bg-gradient-to-br from-emerald-500 to-green-600 rounded-2xl flex items-center justify-center mb-4 shadow-lg group-hover:shadow-2xl group-hover:scale-110 transition-all">
                <i class="fas fa-plus-circle text-2xl text-white"></i>
            </div>
            <div class="text-center">
                <div class="font-bold text-lg text-gray-900 mb-1 group-hover:text-emerald-700 transition-colors">Create Course</div>
                <div class="text-sm text-gray-600">New unit offering</div>
            </div>
        </a>

        <!-- Announcement -->
        <a href="announcement.php" class="group flex flex-col items-center p-6 border-2 border-dashed border-gray-300 rounded-2xl hover:border-amber-400 hover:bg-gradient-to-br from-amber-50 to-orange-50 hover:shadow-xl hover:shadow-amber-200/50 transition-all duration-300 hover:scale-105 hover:-translate-y-1">
            <div class="w-16 h-16 bg-gradient-to-br from-amber-500 to-orange-600 rounded-2xl flex items-center justify-center mb-4 shadow-lg group-hover:shadow-2xl group-hover:scale-110 transition-all">
                <i class="fas fa-bullhorn text-2xl text-white"></i>
            </div>
            <div class="text-center">
                <div class="font-bold text-lg text-gray-900 mb-1 group-hover:text-amber-700 transition-colors">Make Announcement</div>
                <div class="text-sm text-gray-600">Campus-wide alert</div>
            </div>
        </a>

        <!-- ★ NEW FEE ACTIONS ★ -->
        <a href="admin_fees.php?action=add" class="group flex flex-col items-center p-6 border-2 border-dashed border-gray-300 rounded-2xl hover:border-cyan-400 hover:bg-gradient-to-br from-cyan-50 to-blue-50 hover:shadow-xl hover:shadow-cyan-200/50 transition-all duration-300 hover:scale-105 hover:-translate-y-1">
            <div class="w-16 h-16 bg-gradient-to-br from-cyan-500 to-blue-600 rounded-2xl flex items-center justify-center mb-4 shadow-lg group-hover:shadow-2xl group-hover:scale-110 transition-all">
                <i class="fas fa-money-bill-wave text-2xl text-white animate-wave"></i>
            </div>
            <div class="text-center">
                <div class="font-bold text-lg text-gray-900 mb-1 group-hover:text-cyan-700 transition-colors">Add Fee Record</div>
                <div class="text-sm text-gray-600">Manual entry</div>
            </div>
        </a>

        <!-- Pending Payments (Conditional Badge) -->
        <?php if ($pending_fee_count > 0): ?>
        <a href="admin_fees.php?tab=pending" class="group relative flex flex-col items-center p-6 border-2 border-orange-400 rounded-2xl bg-gradient-to-br from-orange-50 to-yellow-50 shadow-lg hover:shadow-2xl hover:shadow-orange-200/50 transition-all duration-300 hover:scale-105 hover:-translate-y-1">
            <div class="w-3 h-3 absolute -top-1 -right-1 bg-red-500 border-3 border-white rounded-full animate-pulse shadow-lg"></div>
            <div class="w-16 h-16 bg-gradient-to-br from-orange-500 to-amber-600 rounded-2xl flex items-center justify-center mb-4 shadow-xl group-hover:shadow-2xl group-hover:scale-110 transition-all">
                <i class="fas fa-search-dollar text-2xl text-white"></i>
            </div>
            <div class="text-center">
                <div class="font-bold text-lg text-gray-900 mb-1 group-hover:text-orange-700 transition-colors">
                    Verify Payments (<?= $pending_fee_count ?>)
                </div>
                <div class="text-sm text-gray-700 font-semibold">Urgent Action</div>
            </div>
        </a>
        <?php else: ?>
        <div class="p-6 border-2 border-dashed border-gray-300 rounded-2xl bg-gradient-to-br from-gray-50 to-gray-100 text-center opacity-60 cursor-not-allowed">
            <i class="fas fa-check-circle text-4xl text-emerald-400 mb-3"></i>
            <div class="text-sm text-gray-600 font-medium">No Pending Payments</div>
        </div>
        <?php endif; ?>

        <!-- Reports -->
        <a href="reports.php" class="group flex flex-col items-center p-6 border-2 border-dashed border-gray-300 rounded-2xl hover:border-purple-400 hover:bg-gradient-to-br from-purple-50 to-pink-50 hover:shadow-xl hover:shadow-purple-200/50 transition-all duration-300 hover:scale-105 hover:-translate-y-1">
            <div class="w-16 h-16 bg-gradient-to-br from-purple-500 to-pink-600 rounded-2xl flex items-center justify-center mb-4 shadow-lg group-hover:shadow-2xl group-hover:scale-110 transition-all">
                <i class="fas fa-download text-2xl text-white"></i>
            </div>
            <div class="text-center">
                <div class="font-bold text-lg text-gray-900 mb-1 group-hover:text-purple-700 transition-colors">Generate Report</div>
                <div class="text-sm text-gray-600">Excel/PDF Export</div>
            </div>
        </a>

        <!-- Backup -->
        <a href="backup.php" class="group flex flex-col items-center p-6 border-2 border-dashed border-gray-300 rounded-2xl hover:border-gray-400 hover:bg-gradient-to-br from-gray-50 to-slate-100 hover:shadow-xl hover:shadow-gray-200/50 transition-all duration-300 hover:scale-105 hover:-translate-y-1">
            <div class="w-16 h-16 bg-gradient-to-br from-slate-600 to-gray-700 rounded-2xl flex items-center justify-center mb-4 shadow-lg group-hover:shadow-2xl group-hover:scale-110 transition-all">
                <i class="fas fa-database text-2xl text-white"></i>
            </div>
            <div class="text-center">
                <div class="font-bold text-lg text-gray-900 mb-1 group-hover:text-gray-700 transition-colors">Backup Data</div>
                <div class="text-sm text-gray-600">Database safety</div>
            </div>
        </a>
    </div>
</section>

<style>
@keyframes wave {
    0%, 100% { transform: rotate(0deg); }
    25% { transform: rotate(15deg); }
    75% { transform: rotate(-10deg); }
}
.animate-wave {
    animation: wave 2s ease-in-out infinite;
}
</style>

    <div class="row g-4">
        <!-- Recent Users -->
        <div class="col-lg-6">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-user-clock me-2"></i>Recent Users</h5>
                    <a href="users.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-custom">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Department</th>
                                    <th>Joined</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($recentUsers as $u): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="avatar" style="width: 35px; height: 35px; font-size: 14px;">
                                                <?php echo strtoupper(substr($u['first_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($u['first_name'] . ' ' . $u['last_name']); ?></strong>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($u['email']); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-role badge-<?php echo $u['role']; ?>">
                                            <?php echo ucfirst($u['role']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($u['department'] ?? 'N/A'); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($u['created_at'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════ -->
<!-- ★ PREMIUM PENDING FEE VERIFICATIONS ★             -->
<!-- ═══════════════════════════════════════════════════ -->
<section class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-10">
    
    <!-- Pending Fee Verifications (Priority Widget) -->
    <div class="stats-card p-8 shadow-2xl border-2 border-yellow-200/50 lg:col-span-1 animate-slide-in-right">
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center space-x-3">
                <div class="w-12 h-12 bg-gradient-to-br from-orange-400 to-amber-500 rounded-2xl flex items-center justify-center shadow-xl animate-pulse">
                    <i class="fas fa-search-dollar text-xl text-white"></i>
                </div>
                <h3 class="text-xl font-black text-gray-900">
                    Pending Fee Verifications
                </h3>
            </div>
            <?php if ($pending_fee_count > 0): ?>
            <div class="flex -space-x-2">
                <span class="w-8 h-8 bg-gradient-to-br from-orange-500 to-yellow-500 text-white text-xs font-bold rounded-full flex items-center justify-center shadow-lg ring-4 ring-orange-100/50 animate-bounce"><?= $pending_fee_count ?></span>
            </div>
            <?php endif; ?>
        </div>
        
        <?php if (!empty($pendingPayments)): ?>
        <div class="space-y-4 max-h-96 overflow-y-auto">
            <?php foreach ($pendingPayments as $pp): ?>
            <div class="group flex items-center p-5 bg-gradient-to-r from-yellow-50/80 via-orange-50/60 to-yellow-50/80 backdrop-blur-sm border border-yellow-200/50 rounded-2xl hover:shadow-xl hover:shadow-yellow-200/30 transition-all hover:scale-[1.01] hover:border-yellow-300/70">
                <!-- Student Avatar -->
                <div class="flex-shrink-0 w-14 h-14 rounded-2xl bg-gradient-to-br from-orange-400 to-amber-500 flex items-center justify-center text-white font-bold shadow-lg ring-2 ring-white/50 mr-4 group-hover:shadow-2xl group-hover:scale-105 transition-all">
                    <?= strtoupper(substr($pp['student_name'], 0, 1)) ?>
                </div>
                
                <!-- Student Info -->
                <div class="flex-1 min-w-0">
                    <div class="font-bold text-lg text-gray-900 mb-1 truncate group-hover:text-orange-800 transition-colors">
                        <?= htmlspecialchars($pp['student_name']) ?>
                    </div>
                    <div class="text-sm text-gray-600 mb-1"><?= htmlspecialchars($pp['fee_type']) ?></div>
                    <div class="text-xs bg-yellow-100/60 text-yellow-800 px-2.5 py-1 rounded-full font-medium inline-flex items-center">
                        <i class="fas fa-clock mr-1"></i>
                        <?= $pp['submitted_at'] ? date('M d, g:i A', strtotime($pp['submitted_at'])) : 'Just now' ?>
                    </div>
                </div>
                
                <!-- Amount -->
                <div class="text-right ml-4">
                    <div class="text-2xl font-black text-gray-900 bg-gradient-to-r from-orange-600 to-amber-700 bg-clip-text drop-shadow-lg mb-1">
                        KSh <?= number_format($pp['amount'], 0) ?>
                    </div>
                    <div class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Amount</div>
                </div>
                
                <!-- Action Buttons -->
                <div class="flex space-x-2 ml-6 flex-shrink-0">
                    <a href="admin_fees.php?verify=<?= $pp['id'] ?>" 
                       class="w-11 h-11 bg-gradient-to-br from-emerald-500 to-green-600 hover:from-emerald-600 hover:to-green-700 text-white rounded-xl shadow-lg hover:shadow-xl flex items-center justify-center transition-all transform hover:scale-110 active:scale-95" 
                       title="Verify Payment"
                       onclick="if(confirm('Verify this payment?')) return true; else return false;">
                        <i class="fas fa-check text-sm"></i>
                    </a>
                    <a href="admin_fees.php?reject=<?= $pp['id'] ?>" 
                       class="w-11 h-11 bg-gradient-to-br from-rose-500 to-red-600 hover:from-rose-600 hover:to-red-700 text-white rounded-xl shadow-lg hover:shadow-xl flex items-center justify-center transition-all transform hover:scale-110 active:scale-95" 
                       title="Reject Payment"
                       onclick="if(confirm('Reject this payment?')) return true; else return false;">
                        <i class="fas fa-times text-sm"></i>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <?php else: ?>
        <!-- Empty State -->
        <div class="text-center py-16 space-y-6">
            <div class="w-24 h-24 mx-auto bg-gradient-to-br from-emerald-400 to-green-500 rounded-3xl flex items-center justify-center shadow-2xl mb-6 animate-bounce">
                <i class="fas fa-check-double text-3xl text-white"></i>
            </div>
            <div class="space-y-2">
                <h4 class="text-2xl font-black text-gray-900">🎉 All Clear!</h4>
                <p class="text-gray-600 text-lg max-w-md mx-auto leading-relaxed">
                    No payments awaiting verification. You're all caught up!
                </p>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="flex flex-wrap gap-3 mt-6 pt-6 border-t-2 border-dashed border-gray-300/50">
            <a href="admin_fees.php?tab=pending" class="btn-primary px-6 py-2.5 text-sm font-bold shadow-lg hover:shadow-xl whitespace-nowrap">
                <i class="fas fa-list mr-2"></i>View All Pending
            </a>
            <a href="admin_fees.php?tab=overdue" class="btn-secondary px-6 py-2.5 text-sm font-bold shadow-lg hover:shadow-xl whitespace-nowrap">
                <i class="fas fa-exclamation-triangle mr-2 text-red-500"></i><?= $overdueFeeCount ?> Overdue
            </a>
        </div>
    </div>

    <!-- Users by Department (Compact Pie Chart Version) -->
    <div class="stats-card p-8 shadow-2xl lg:col-span-1 animate-slide-in-left">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-black text-gray-900 flex items-center">
                <i class="fas fa-building text-2xl text-indigo-600 mr-2"></i>
                Users by Department
            </h3>
        </div>
        
        <!-- Compact Donut Chart -->
        <div class="relative mb-8">
            <canvas id="deptChart" width="200" height="200" class="w-full max-w-xs mx-auto block"></canvas>
            <div class="absolute inset-0 flex items-center justify-center">
                <div class="text-center">
                    <div class="text-3xl font-black text-gray-900 mb-1"><?= $totalUsers ?></div>
                    <div class="text-sm text-gray-600 font-semibold uppercase tracking-wide">Total Users</div>
                </div>
            </div>
        </div>
        
        <!-- Legend -->
        <div class="space-y-2">
            <?php foreach(array_slice($usersByDepartment, 0, 6) as $dept): ?>
            <div class="flex items-center justify-between group hover:bg-gray-50/50 p-2 rounded-xl transition-all">
                <div class="flex items-center space-x-3">
                    <div class="w-3 h-3 rounded-full bg-gradient-to-r from-indigo-500 to-purple-600 shadow-sm"></div>
                    <span class="text-sm font-semibold text-gray-900 truncate flex-1"><?= htmlspecialchars($dept['department']) ?></span>
                </div>
                <span class="font-bold text-lg text-indigo-600"><?= $dept['count'] ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<script>
// Department Chart
const deptCtx = document.getElementById('deptChart')?.getContext('2d');
if (deptCtx) {
    new Chart(deptCtx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_column($usersByDepartment, 'department')) ?>,
            datasets: [{
                data: <?= json_encode(array_column($usersByDepartment, 'count')) ?>,
                borderWidth: 0,
                backgroundColor: [
                    'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
                    'linear-gradient(135deg, #f093fb 0%, #f5576c 100%)', 
                    'linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)',
                    'linear-gradient(135deg, #43e97b 0%, #38f9d7 100%)',
                    'linear-gradient(135deg, #fa709a 0%, #fee140 100%)',
                    'linear-gradient(135deg, #a8edea 0%, #fed6e3 100%)'
                ],
                cutout: '75%'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { 
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.label + ': ' + context.parsed + ' users';
                        }
                    }
                }
            }
        }
    });
}
</script>

<style>
@keyframes slide-in-right {
    from { opacity: 0; transform: translateX(30px); }
    to { opacity: 1; transform: translateX(0); }
}
@keyframes slide-in-left {
    from { opacity: 0; transform: translateX(-30px); }
    to { opacity: 1; transform: translateX(0); }
}
.animate-slide-in-right { animation: slide-in-right 0.6s ease-out; }
.animate-slide-in-left { animation: slide-in-left 0.6s ease-out; }
</style>

        <!-- ═══════════════════════════════════════════════════ -->
<!-- ★ OVERDUE FEES + CHARTS + ENROLLMENTS (FINAL) ★   -->
<!-- ═══════════════════════════════════════════════════ -->
<section class="grid grid-cols-1 lg:grid-cols-2 gap-8">

    <!-- ★ URGENT: Overdue Fees Alert (Red Priority) ★ -->
    <div class="stats-card p-8 shadow-2xl border-4 border-red-200/50 lg:col-span-1 relative overflow-hidden animate-slide-in-right">
        <!-- Urgent Banner -->
        <?php if ($overdueFeeCount > 0): ?>
        <div class="absolute top-4 right-4 bg-gradient-to-br from-red-500 to-rose-600 px-4 py-2 rounded-xl text-white text-xs font-bold shadow-2xl ring-4 ring-red-100/30 animate-pulse">
            <?= $overdueFeeCount ?> OVERDUE
        </div>
        <?php endif; ?>
        
        <div class="flex items-center justify-between mb-6 relative z-10">
            <div class="flex items-center space-x-3">
                <div class="w-14 h-14 bg-gradient-to-br from-rose-500 to-red-600 rounded-2xl flex items-center justify-center shadow-2xl ring-2 ring-white/50 <?= $overdueFeeCount > 0 ? 'animate-shake' : '' ?>">
                    <i class="fas fa-exclamation-triangle text-2xl text-white"></i>
                </div>
                <h3 class="text-xl font-black bg-gradient-to-r from-gray-900 via-red-900 to-gray-900 bg-clip-text drop-shadow-lg">
                    Overdue Fees Alert
                </h3>
            </div>
            <a href="admin_fees.php?tab=overdue" class="btn-danger px-6 py-2.5 text-sm font-bold shadow-xl hover:shadow-2xl whitespace-nowrap transform hover:-translate-y-0.5 transition-all">
                <i class="fas fa-bolt mr-1"></i>Act Now
            </a>
        </div>
        
        <?php if (!empty($recentOverdue)): ?>
        <div class="space-y-4 max-h-96 overflow-y-auto">
            <?php foreach ($recentOverdue as $od): 
                $days_overdue = floor((time() - strtotime($od['due_date'])) / 86400);
                $urgency = $days_overdue > 30 ? 'critical' : ($days_overdue > 14 ? 'high' : 'medium');
            ?>
            <div class="group flex items-start p-5 bg-gradient-to-br from-red-50/90 to-rose-50/70 backdrop-blur-sm border border-red-200/50 rounded-2xl hover:shadow-2xl hover:shadow-red-200/40 transition-all hover:scale-[1.02] hover:border-red-300/70 relative overflow-hidden">
                <!-- Urgency Badge -->
                <div class="absolute -top-3 -right-4 bg-gradient-to-br from-<?= $urgency == 'critical' ? 'rose' : ($urgency == 'high' ? 'orange' : 'amber') ?>-500 to-red-600 px-4 py-1.5 text-white text-xs font-bold rounded-tl-xl shadow-xl transform rotate-12">
                    <?= $days_overdue ?>d OVERDUE
                </div>
                
                <!-- Student Avatar -->
                <div class="flex-shrink-0 w-16 h-16 rounded-2xl bg-gradient-to-br from-rose-500 to-red-600 flex items-center justify-center text-white font-bold shadow-xl ring-3 ring-red-100/50 mr-4 group-hover:shadow-2xl group-hover:scale-105 transition-all z-10 relative">
                    <?= strtoupper(substr($od['student_name'], 0, 1)) ?>
                </div>
                
                <!-- Details -->
                <div class="flex-1 min-w-0 pt-2">
                    <div class="font-bold text-xl text-gray-900 mb-1 truncate group-hover:text-red-900 transition-colors">
                        <?= htmlspecialchars($od['student_name']) ?>
                    </div>
                    <div class="flex items-center text-sm text-gray-600 mb-2">
                        <i class="fas fa-tag mr-2 text-red-400"></i>
                        <?= htmlspecialchars($od['fee_type']) ?>
                    </div>
                    <div class="inline-flex items-center px-3 py-1.5 bg-red-100/60 text-red-800 text-sm font-bold rounded-full">
                        <i class="fas fa-clock mr-1"></i><?= $days_overdue ?> days overdue
                    </div>
                </div>
                
                <!-- Amount -->
                <div class="text-right ml-6 flex-shrink-0 pt-1">
                    <div class="text-3xl font-black bg-gradient-to-r from-red-600 to-rose-700 bg-clip-text drop-shadow-xl mb-2">
                        KSh <?= number_format($od['amount'], 0) ?>
                    </div>
                    <div class="text-xs font-bold text-gray-700 uppercase tracking-wider">Outstanding</div>
                </div>
                
                <!-- Quick Actions -->
                <div class="flex space-x-2 ml-6 pt-2 flex-shrink-0">
                    <a href="admin_fees.php?id=<?= $od['id'] ?>&remind=true" 
                       class="w-12 h-12 bg-gradient-to-br from-orange-500 to-amber-600 hover:from-orange-600 hover:to-amber-700 text-white rounded-xl shadow-lg hover:shadow-xl flex items-center justify-center transition-all transform hover:scale-110 active:scale-95 group-hover:-rotate-12"
                       title="Send Reminder SMS/Email">
                        <i class="fas fa-paper-plane text-sm"></i>
                    </a>
                    <a href="student-ledger.php?id=<?= $od['student_id'] ?>" 
                       class="w-12 h-12 bg-gradient-to-br from-blue-500 to-cyan-600 hover:from-blue-600 hover:to-cyan-700 text-white rounded-xl shadow-lg hover:shadow-xl flex items-center justify-center transition-all transform hover:scale-110 active:scale-95"
                       title="View Full Ledger">
                        <i class="fas fa-eye text-sm"></i>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <?php else: ?>
        <!-- Success Empty State -->
        <div class="text-center py-20 space-y-6 relative">
            <div class="w-28 h-28 mx-auto bg-gradient-to-br from-emerald-400 to-green-500 rounded-3xl flex items-center justify-center shadow-2xl ring-4 ring-emerald-100/50 mb-8 animate-bounce-slow">
                <i class="fas fa-heart text-4xl text-white shadow-lg"></i>
            </div>
            <div class="space-y-3">
                <h4 class="text-3xl font-black bg-gradient-to-r from-emerald-600 to-green-700 bg-clip-text drop-shadow-lg">🎉 Perfect!</h4>
                <p class="text-xl text-gray-600 max-w-md mx-auto leading-relaxed">
                    No overdue fees detected. All students are financially up to date!
                </p>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Action Buttons -->
        <div class="flex flex-wrap gap-3 mt-8 pt-8 border-t-4 border-dashed border-red-200/50">
            <a href="admin_fees.php?tab=overdue" class="btn-primary px-8 py-3 text-lg font-bold shadow-xl hover:shadow-2xl transform hover:-translate-y-1 whitespace-nowrap">
                <i class="fas fa-list-ul mr-2"></i>View All Overdue (<?= $overdueFeeCount ?>)
            </a>
            <?php if($overdueFeeCount > 0): ?>
            <a href="admin_fees.php?mass-reminder=overdue" class="btn-warning px-8 py-3 text-lg font-bold shadow-xl hover:shadow-2xl transform hover:-translate-y-1 whitespace-nowrap bg-gradient-to-r from-orange-500 to-amber-600 hover:from-orange-600 hover:to-amber-700 text-white">
                <i class="fas fa-bullhorn mr-2"></i>Mass Reminder
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- ★ Monthly Collection Chart ★ -->
    <div class="stats-card p-8 shadow-2xl lg:col-span-1 animate-slide-in-left">
        <div class="flex items-center justify-between mb-8">
            <h3 class="text-xl font-black text-gray-900 flex items-center">
                <i class="fas fa-chart-bar text-2xl text-green-600 mr-2 -rotate-3 animate-bounce"></i>
                Monthly Fee Collection
                <span class="ml-2 px-3 py-1 bg-emerald-100 text-emerald-800 text-xs font-bold rounded-full shadow-md animate-pulse">
                    Live Data
                </span>
            </h3>
        </div>
        
        <div class="relative h-80">
            <canvas id="feeCollectionChart" class="w-full h-full"></canvas>
        </div>
        
        <!-- Chart Legend -->
        <div class="grid grid-cols-2 gap-4 mt-8 pt-6 border-t border-gray-200/50">
            <div class="flex items-center space-x-3 p-3 bg-emerald-50/50 rounded-xl backdrop-blur-sm">
                <div class="w-4 h-3 bg-gradient-to-r from-emerald-500 to-green-600 rounded shadow-sm"></div>
                <span class="font-semibold text-sm text-emerald-800">KES Collected</span>
            </div>
            <div class="flex items-center space-x-3 p-3 bg-gray-50/50 rounded-xl backdrop-blur-sm">
                <div class="w-4 h-3 bg-gradient-to-r from-gray-400 to-gray-600 rounded shadow-sm"></div>
                <span class="font-semibold text-sm text-gray-800">Target</span>
            </div>
        </div>
    </div>
</section>

<!-- Recent Enrollments Table -->
<section class="stats-card p-8 shadow-2xl">
    <div class="flex items-center justify-between mb-8">
        <h3 class="text-xl font-black text-gray-900 flex items-center">
            <i class="fas fa-clipboard-list text-2xl text-blue-600 mr-2"></i>
            Recent Enrollments (<?= $totalEnrollments ?> Active)
        </h3>
        <a href="enrollments.php" class="btn-primary px-6 py-2.5 text-sm font-bold shadow-lg hover:shadow-xl">View All →</a>
    </div>
    
    <div class="overflow-x-auto rounded-2xl">
        <table class="table-custom w-full">
            <thead class="bg-gradient-to-r from-blue-50/80 to-indigo-50/80 backdrop-blur-sm sticky top-0 z-10 shadow-sm rounded-t-2xl">
                <tr>
                    <th class="px-6 py-4 text-left text-xs font-bold text-gray-800 uppercase tracking-wider">Student</th>
                    <th class="px-6 py-4 text-left text-xs font-bold text-gray-800 uppercase tracking-wider">Course</th>
                    <th class="px-6 py-4 text-center text-xs font-bold text-gray-800 uppercase tracking-wider">Enrolled</th>
                    <th class="px-6 py-4 text-center text-xs font-bold text-gray-800 uppercase tracking-wider">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-blue-100/50">
                <?php foreach($recentEnrollments as $enroll): ?>
                <tr class="group hover:bg-gradient-to-r from-blue-50/50 to-indigo-50/30 backdrop-blur-sm transition-all hover:shadow-md mx-1 my-1 rounded-xl p-2">
                    <!-- Student Avatar + Name -->
                    <td class="px-6 py-4">
                        <div class="flex items-center space-x-3">
                            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-bold shadow-lg ring-2 ring-white/50 group-hover:shadow-xl group-hover:scale-105 transition-all">
                                <?= strtoupper(substr($enroll['first_name'], 0, 1)) ?>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-gray-900 group-hover:text-blue-700 truncate"><?= htmlspecialchars($enroll['first_name'] . ' ' . $enroll['last_name']) ?></div>
                                <div class="text-sm text-gray-600 truncate"><?= htmlspecialchars($enroll['email']) ?></div>
                            </div>
                        </div>
                    </td>
                    
                    <!-- Course -->
                    <td class="px-6 py-4">
                        <div class="inline-flex px-4 py-2 bg-gradient-to-r from-emerald-100/50 to-green-100/50 backdrop-blur-sm text-emerald-800 text-sm font-bold rounded-xl border border-emerald-200/50 shadow-sm">
                            <?= htmlspecialchars($enroll['course_title']) ?>
                        </div>
                    </td>
                    
                    <!-- Date -->
                    <td class="px-6 py-4 text-center">
                        <div class="font-bold text-sm text-gray-900"><?= date('M d', strtotime($enroll['enrolled_at'])) ?></div>
                        <div class="text-xs text-gray-600 font-mono"><?= date('H:i', strtotime($enroll['enrolled_at'])) ?></div>
                    </td>
                    
                    <!-- Status Badge -->
                    <td class="px-6 py-4 text-center">
                        <?php if($enroll['completed_at']): ?>
                        <span class="inline-flex px-4 py-2 bg-gradient-to-r from-emerald-500 to-green-600 text-white text-sm font-bold rounded-2xl shadow-lg ring-2 ring-emerald-200/50 animate-pulse">
                            <i class="fas fa-trophy mr-1"></i>Completed
                        </span>
                        <?php else: ?>
                        <span class="inline-flex px-4 py-2 bg-gradient-to-r from-blue-500 to-indigo-600 text-white text-sm font-bold rounded-2xl shadow-lg ring-2 ring-blue-200/50">
                            <i class="fas fa-spinner mr-1 animate-spin"></i>In Progress
                        </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($recentEnrollments)): ?>
                <tr>
                    <td colspan="4" class="text-center py-12 text-gray-500">
                        <i class="fas fa-graduation-cap text-6xl mb-4 opacity-40"></i>
                        <div class="text-lg font-semibold mb-1">No enrollments yet</div>
                        <div class="text-sm">Semester registration opens soon</div>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
// ★ Monthly Fee Collection Chart ★
const feeCtx = document.getElementById('feeCollectionChart')?.getContext('2d');
if (feeCtx) {
    new Chart(feeCtx, {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($monthlyCollection, 'month_label')) ?>,
            datasets: [{
                label: 'KES Collected',
                data: <?= json_encode(array_column($monthlyCollection, 'total')) ?>,
                backgroundColor: 'linear-gradient(180deg, #10b981 0%, #059669 100%)',
                borderRadius: 12,
                borderSkipped: false,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(0,0,0,0.05)' },
                    ticks: { 
                        callback: function(value) { return 'KSh ' + value.toLocaleString(); }
                    }
                },
                x: { grid: { display: false } }
            },
            animation: {
                duration: 2000,
                easing: 'easeOutQuart'
            }
        }
    });
}
</script>

<style>
@keyframes shake {
    0%, 100% { transform: translateX(0); }
    10%, 30%, 50%, 70%, 90% { transform: translateX(-4px); }
    20%, 40%, 60%, 80% { transform: translateX(4px); }
}
@keyframes bounce-slow {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-12px); }
}
.animate-shake { animation: shake 0.8s cubic-bezier(.36,.07,.19,.97) infinite; }
.animate-bounce-slow { animation: bounce-slow 3s infinite; }
.table-custom thead th { 
    @apply bg-gradient-to-r from-blue-50 to-indigo-50 backdrop-blur-sm sticky top-0 z-10 shadow-sm;
}
.table-custom tbody tr:hover { 
    @apply bg-gradient-to-r from-blue-50/50 to-indigo-50/30 backdrop-blur-sm shadow-md rounded-xl mx-1 my-1 p-2;
}
</style>
        

<!-- ═══════════════════════════════════════════════════ -->
<!-- ★ OPTIMIZED FINAL SCRIPTS + FOOTER ★              -->
<!-- ═══════════════════════════════════════════════════ -->

<!-- Core Libraries (Your Existing) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<!-- ★ YOUR FEE COLLECTION CHART (Enhanced) ★ -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // ★ ENHANCED MONTHLY FEE CHART ★
    const feeCtx = document.getElementById('feeCollectionChart');
    if (feeCtx) {
        const monthlyData = <?= json_encode($monthlyCollection) ?>;
        
        // Dynamic gradient based on data
        const createGradient = (ctx) => {
            const gradient = ctx.createLinearGradient(0, 0, 0, 300);
            gradient.addColorStop(0, 'rgba(39, 174, 96, 0.9)');
            gradient.addColorStop(0.5, 'rgba(46, 204, 113, 0.7)');
            gradient.addColorStop(1, 'rgba(39, 174, 96, 0.4)');
            return gradient;
        };
        
        new Chart(feeCtx, {
            type: 'bar',
            data: {
                labels: monthlyData.map(d => d.month_label || d.month),
                datasets: [{
                    label: 'Collection (KSh)',
                    data: monthlyData.map(d => parseFloat(d.total || 0)),
                    backgroundColor: function(ctx) {
                        return createGradient(feeCtx);
                    },
                    borderColor: 'rgba(39, 174, 96, 1)',
                    borderWidth: 2,
                    borderRadius: {
                        top: 12,
                        bottom: 12
                    },
                    borderSkipped: false,
                    barPercentage: 0.75,
                    categoryPercentage: 0.8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index'
                },
                plugins: {
                    legend: { 
                        display: false 
                    },
                    tooltip: {
                        backgroundColor: 'rgba(0,0,0,0.9)',
                        titleColor: 'white',
                        bodyColor: 'white',
                        borderColor: 'rgba(39, 174, 96, 0.5)',
                        borderWidth: 1,
                        cornerRadius: 12,
                        displayColors: false,
                        callbacks: {
                            title: ctx => `Month: ${ctx[0].label}`,
                            label: ctx => `KSh ${ctx.parsed.y.toLocaleString('en-KE', {minimumFractionDigits: 0, maximumFractionDigits: 0})}`,
                            afterLabel: ctx => `\n💰 Total for month`
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { 
                            color: ctx => ctx.tick.value === 0 ? 'transparent' : 'rgba(0,0,0,0.05)',
                            drawBorder: false 
                        },
                        ticks: {
                            callback: val => `KSh ${(val/1000).toLocaleString()}K`,
                            color: 'rgba(0,0,0,0.6)',
                            font: { size: 11, weight: '500' }
                        }
                    },
                    x: {
                        grid: { display: false },
                        ticks: {
                            color: 'rgba(0,0,0,0.6)',
                            font: { size: 11, weight: '600' }
                        }
                    }
                },
                animation: {
                    duration: 2500,
                    easing: 'easeOutElastic',
                    delay: ctx => ctx.dataIndex * 150
                }
            }
        });
    }
});
</script>

<!-- ★ DASHBOARD CONTROLLER (All Interactions) ★ -->
<script>
// Global Dashboard Controller
class TSMHSDashboard {
    constructor() {
        this.init();
    }
    
    init() {
        this.enhanceStatsCards();
        this.initTooltips();
        this.addPrintOptimization();
        this.hideLoading();
    }
    
    enhanceStatsCards() {
        // Hover animations for stat cards
        document.querySelectorAll('.stat-card, .stats-card').forEach((card, index) => {
            card.style.animationDelay = `${index * 50}ms`;
            card.classList.add('animate-fade-in-up');
            
            card.addEventListener('mouseenter', () => {
                card.style.transform = 'translateY(-8px) scale(1.02)';
                card.style.boxShadow = '0 25px 50px -12px rgba(0, 0, 0, 0.15)';
            });
            
            card.addEventListener('mouseleave', () => {
                card.style.transform = 'translateY(0) scale(1)';
                card.style.boxShadow = '';
            });
        });
    }
    
    initTooltips() {
        // Enhance Bootstrap tooltips
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[title]'));
        tooltipTriggerList.map(function(tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl, {
                trigger: 'hover focus',
                boundary: 'window',
                customClass: 'tsmhs-tooltip'
            });
        });
    }
    
    addPrintOptimization() {
        window.addEventListener('beforeprint', () => {
            document.body.classList.add('printing');
            document.querySelectorAll('.stats-card').forEach(card => {
                card.style.transform = 'none';
                card.style.boxShadow = 'none';
            });
        });
        
        window.addEventListener('afterprint', () => {
            document.body.classList.remove('printing');
        });
    }
    
    hideLoading() {
        const loading = document.getElementById('loading');
        if (loading) {
            setTimeout(() => {
                loading.style.opacity = '0';
                loading.style.visibility = 'hidden';
            }, 1200);
        }
    }
}

// Initialize on DOM Ready
document.addEventListener('DOMContentLoaded', () => {
    new TSMHSDashboard();
    
    // Notification enhancements
    document.querySelectorAll('.notification-item').forEach(item => {
        item.addEventListener('click', function() {
            this.style.opacity = '0.6';
            this.style.transform = 'scale(0.98)';
        });
    });
    
    // Smooth scrolling for internal links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });
});

// Page Load Complete
window.addEventListener('load', () => {
    // Fade out loading screen
    const loading = document.getElementById('loading');
    if (loading) {
        loading.style.transition = 'opacity 0.5s ease-out';
        loading.style.opacity = '0';
        setTimeout(() => loading.remove(), 500);
    }
    
    // Initialize any remaining charts
    if (typeof Chart !== 'undefined') {
        // Re-trigger chart animations
        document.querySelectorAll('canvas').forEach(canvas => {
            const chartInstance = Chart.getChart(canvas);
            if (chartInstance) {
                chartInstance.update('none');
                setTimeout(() => chartInstance.update(), 100);
            }
        });
    }
});
</script>

<!-- Tailwind CSS (Lightweight CDN - Loads Fast) -->
<script src="https://cdn.tailwindcss.com"></script>
<script>
// Tailwind Configuration for Medical Theme
tailwind.config = {
    theme: {
        extend: {
            animation: {
                'fade-in-up': 'fadeInUp 0.8s ease-out',
                'slide-in-left': 'slideInLeft 0.6s ease-out',
                'slide-in-right': 'slideInRight 0.6s ease-out',
                'bounce-slow': 'bounceSlow 3s infinite'
            },
            keyframes: {
                fadeInUp: {
                    '0%': { opacity: 0, transform: 'translateY(30px)' },
                    '100%': { opacity: 1, transform: 'translateY(0)' }
                },
                slideInLeft: {
                    '0%': { opacity: 0, transform: 'translateX(-50px)' },
                    '100%': { opacity: 1, transform: 'translateX(0)' }
                },
                slideInRight: {
                    '0%': { opacity: 0, transform: 'translateX(50px)' },
                    '100%': { opacity: 1, transform: 'translateX(0)' }
                },
                bounceSlow: {
                    '0%, 100%': { transform: 'translateY(0)' },
                    '50%': { transform: 'translateY(-10px)' }
                }
            },
            colors: {
                medical: {
                    blue: '#1e3a8a',
                    green: '#10b981',
                    red: '#ef4444'
                }
            }
        }
    }
}
</script>

<!-- Custom Medical Theme CSS -->
<style>
/* Medical Glassmorphism */
.stats-card, .content-card {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

/* Print Optimization */
@media print {
    .no-print, .stats-card { 
        box-shadow: none !important;
        transform: none !important;
        background: white !important;
    }
    .btn-primary { background: #007bff !important; }
}

/* Loading Screen */
#loading {
    transition: opacity 0.5s ease-out;
}

/* Custom Badge Animations */
.badge-role {
    animation: pulse 2s infinite;
}

/* Table Hover Effects */
.table-custom tbody tr {
    transition: all 0.3s ease;
}
.table-custom tbody tr:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
}

/* Fee Urgency Animations */
.urgent-overdue { animation: shake 1s infinite; }
@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-3px); }
    75% { transform: translateX(3px); }
}
</style>

<!-- Your Footer Include -->
<?php include 'footer.php'; ?>

</body>
</html>