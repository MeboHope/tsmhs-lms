<?php

if (!isset($_SESSION['user_id'])) {
    header("Location: signin.php");
    exit;
}

$conn = new mysqli("localhost", "root", "", "lms1");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
include 'sidebar.php';

$user_id = isset($_GET['id']) ? intval($_GET['id']) : $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

// If not found, redirect
if (!$user) {
    header("Location: users.php?error=user_not_found");
    exit;
}

// Get Student Details if applicable
$student_detail = null;
if ($user['role'] === 'student') {
    $stmt = $conn->prepare("SELECT s.*, p.title as programme_name FROM students s JOIN programmes p ON s.programme_id = p.id WHERE s.user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $student_detail = $stmt->get_result()->fetch_assoc();
}

// Get Enrollment Stats
$enrollments_count = 0;
$enrolled_courses = [];
if ($user['role'] === 'student') {
    $stmt = $conn->prepare("SELECT c.title FROM enrollments e JOIN courses c ON e.course_id = c.id WHERE e.student_id = ? AND e.status = 'active'");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $enrolled_courses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $enrollments_count = count($enrolled_courses);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= htmlspecialchars($user['first_name']) ?>'s Profile | TSMHS LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .profile-avatar {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2.5rem;
            font-weight: bold;
            margin: 0 auto 1rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .card {
            border-radius: 1rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border: none;
        }
        .section-title {
            border-left: 4px solid #6366f1;
            padding-left: 1rem;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body class="bg-light">
    <?php include 'sidebar.php'; ?>
    
    <div class="container mt-4">
        <?php include 'topbar.php'; ?>
        
        <!-- Profile Header -->
        <div class="text-center mb-5 pt-4">
            <div class="profile-avatar mb-3">
                <?= strtoupper(substr($user['first_name'], 0, 1)) ?>
            </div>
            <h2 class="fw-bold"><?= htmlspecialchars($user['first_name']) ?> <?= htmlspecialchars($user['last_name']) ?></h2>
            <p class="text-muted">@<?= htmlspecialchars($user['username'] ?? 'no-username') ?></p>
            
            <div class="d-flex justify-content-center gap-3 mt-3">
                <span class="badge bg-purple-100 text-purple-700 px-3 py-2 rounded-pill">
                    <i class="fas fa-user-tag me-1"></i><?= ucfirst($user['role']) ?>
                </span>
                <span class="badge bg-<?= $user['is_active'] == 1 ? 'success' : 'danger' ?> px-3 py-2 rounded-pill">
                    <i class="fas fa-circle me-1"></i><?= $user['is_active'] == 1 ? 'Active' : 'Inactive' ?>
                </span>
            </div>
        </div>
        
        <div class="row g-4">
            <!-- Left Column - Account Info -->
            <div class="col-lg-4">
                <div class="card p-4">
                    <h5 class="section-title text-primary"><i class="fas fa-user-lock me-2"></i>Account Information</h5>
                    
                    <div class="mb-3">
                        <label class="text-muted small text-uppercase fw-bold">Full Name</label>
                        <p class="fw-semibold"><?= htmlspecialchars($user['first_name']) ?> <?= htmlspecialchars($user['last_name']) ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="text-muted small text-uppercase fw-bold">Username</label>
                        <p><code>@<?= htmlspecialchars($user['username'] ?? 'N/A') ?></code></p>
                    </div>
                    <div class="mb-3">
                        <label class="text-muted small text-uppercase fw-bold">Email Address</label>
                        <p><a href="mailto:<?= htmlspecialchars($user['email']) ?>" class="text-decoration-none text-primary"><?= htmlspecialchars($user['email']) ?></a></p>
                    </div>
                    <div class="mb-3">
                        <label class="text-muted small text-uppercase fw-bold">Phone Number</label>
                        <p><?= htmlspecialchars($user['phone'] ?? '<i class="fas fa-minus text-muted"></i>') ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="text-muted small text-uppercase fw-bold">Department</label>
                        <p><?= htmlspecialchars($user['department'] ?? 'General Administration') ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="text-muted small text-uppercase fw-bold">Member Since</label>
                        <p><?= date('F d, Y \a\t h:i A', strtotime($user['created_at'])) ?></p>
                    </div>
                    <div class="mb-3">
                        <label class="text-muted small text-uppercase fw-bold">Last Login</label>
                        <p><?= $user['last_login'] ? date('M d, Y \a\t h:i A', strtotime($user['last_login'])) : 'Never Logged In' ?></p>
                    </div>
                    
                    <hr>
                    
                    <div class="d-grid gap-2">
                        <a href="edit_user.php?id=<?= $user['id'] ?>" class="btn btn-warning">
                            <i class="fas fa-edit me-2"></i>Edit Profile
                        </a>
                        <button onclick="window.print()" class="btn btn-outline-secondary">
                            <i class="fas fa-print me-2"></i>Print Profile
                        </button>
                        <a href="users.php" class="btn btn-outline-primary">
                            <i class="fas fa-arrow-left me-2"></i>Back to Users
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Right Column - Additional Info -->
            <div class="col-lg-8">
                <?php if ($user['role'] === 'student' && $student_detail): ?>
                <div class="card p-4 mb-4">
                    <h5 class="section-title text-success"><i class="fas fa-graduation-cap me-2"></i>Academic Details</h5>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="text-muted small text-uppercase fw-bold">Admission Number</label>
                            <p><strong class="font-monospace"><?= htmlspecialchars($student_detail['admission_no']) ?></strong></p>
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small text-uppercase fw-bold">Programme</label>
                            <p><?= htmlspecialchars($student_detail['programme_name']) ?></p>
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small text-uppercase fw-bold">Current Year</label>
                            <p><span class="badge bg-success">Year <?= $student_detail['current_year'] ?></span></p>
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small text-uppercase fw-bold">Enrolled Courses</label>
                            <p class="text-primary"><?= $enrollments_count ?> Active Course(s)</p>
                        </div>
                    </div>
                    
                    <?php if (!empty($enrolled_courses)): ?>
                    <hr>
                    <h6 class="mb-3">Currently Enrolled Courses:</h6>
                    <ul class="list-group list-group-flush">
                        <?php foreach($enrolled_courses as $course): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <?= htmlspecialchars($course['title']) ?>
                            <span class="badge bg-primary rounded-pill">Active</span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <?php if (in_array($user['role'], ['instructor', 'HoD'])): ?>
                <div class="card p-4">
                    <h5 class="section-title text-orange-600"><i class="fas fa-chalkboard-teacher me-2"></i>Staff Information</h5>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="text-muted small text-uppercase fw-bold">Employment Number</label>
                            <p><code><?= htmlspecialchars($user['employment_number'] ?? 'Not Assigned') ?></code></p>
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small text-uppercase fw-bold">Assigned By</label>
                            <p><?= htmlspecialchars($user['created_by_name'] ?? 'System') ?></p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Activity Log Preview (Optional) -->
                <div class="card p-4">
                    <h5 class="section-title text-info"><i class="fas fa-history me-2"></i>Recent Activity</h5>
                    <?php
                    $activityStmt = $conn->prepare("SELECT action, description, created_at FROM activity_log WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
                    $activityStmt->bind_param("i", $user_id);
                    $activityStmt->execute();
                    $activities = $activityStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    ?>
                    <?php if (empty($activities)): ?>
                    <p class="text-muted text-center py-4"><i class="fas fa-inbox text-4xl mb-3 d-block opacity-50"></i>No recent activity</p>
                    <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach($activities as $activity): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-start">
                            <div class="ms-2 me-auto">
                                <div class="fw-bold"><?= htmlspecialchars($activity['action']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($activity['description']) ?></small>
                            </div>
                            <span class="badge bg-light text-dark"><?= date('M d, H:i', strtotime($activity['created_at'])) ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Delete Confirmation (If admin) -->
        <?php if ($_SESSION['role'] === 'admin'): ?>
        <div class="mt-4 text-end">
            <form method="POST" action="delete_user.php" style="display:inline;" onsubmit="return confirm('⚠️ Are you sure you want to delete this account? This cannot be undone!')">
                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                <button type="submit" class="btn btn-danger">
                    <i class="fas fa-trash-alt me-2"></i>Delete Account
                </button>
            </form>
        </div>
        <?php endif; ?>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>


<?php include 'footer.php'; ?>