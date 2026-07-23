<?php
$pageTitle = "Course Details - TSMHS LMS";
require_once '../database.php';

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

requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

$course_id = (int)($_GET['id'] ?? 0);

// Verify ownership
$stmt = $db->prepare("SELECT * FROM courses WHERE id = ? AND instructor_id = ?");
$stmt->execute([$course_id, $user['id']]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    $_SESSION['error'] = "Course not found or access denied.";
    header("Location: my_courses.php");
    exit();
}

// Get enrolled students
$stmt = $db->prepare("
    SELECT u.*, e.enrolled_at, e.completed_at
    FROM users u
    JOIN enrollments e ON u.id = e.student_id
    WHERE e.course_id = ?
    ORDER BY e.enrolled_at DESC
");
$stmt->execute([$course_id]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get lectures
$stmt = $db->prepare("SELECT * FROM lectures WHERE course_id = ? ORDER BY created_at DESC");
$stmt->execute([$course_id]);
$lectures = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get quizzes with submission stats
$stmt = $db->prepare("
    SELECT q.*, 
        (SELECT COUNT(*) FROM quiz_submissions WHERE quiz_id = q.id) as submission_count,
        (SELECT AVG(percentage) FROM quiz_submissions WHERE quiz_id = q.id) as avg_score
    FROM quizzes q
    WHERE q.course_id = ?
    ORDER BY q.created_at DESC
");
$stmt->execute([$course_id]);
$quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get materials
$stmt = $db->prepare("SELECT * FROM course_materials WHERE course_id = ? ORDER BY uploaded_at DESC");
$stmt->execute([$course_id]);
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get case studies
$stmt = $db->prepare("
    SELECT cs.*, 
        (SELECT COUNT(*) FROM case_submissions WHERE case_id = cs.id) as submission_count
    FROM case_studies cs
    WHERE cs.course_id = ?
    ORDER BY cs.created_at DESC
");
$stmt->execute([$course_id]);
$caseStudies = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get virtual labs
$stmt = $db->prepare("
    SELECT vl.*, 
        (SELECT COUNT(*) FROM lab_attempts WHERE lab_id = vl.id) as attempt_count
    FROM virtual_labs vl
    WHERE vl.course_id = ?
    ORDER BY vl.created_at DESC
");
$stmt->execute([$course_id]);
$virtualLabs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get announcements
$stmt = $db->prepare("SELECT * FROM announcements WHERE course_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$course_id]);
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get forum threads
$stmt = $db->prepare("
    SELECT ft.*, u.first_name, u.last_name,
        (SELECT COUNT(*) FROM forum_replies WHERE thread_id = ft.id) as reply_count
    FROM forum_threads ft
    JOIN users u ON ft.user_id = u.id
    WHERE ft.course_id = ?
    ORDER BY ft.created_at DESC
    LIMIT 5
");
$stmt->execute([$course_id]);
$forumThreads = $stmt->fetchAll(PDO::FETCH_ASSOC);


include 'includes/sidebar.php';
include 'includes/topbar.php';
?>


<div class="main-content">
    <!-- Top Navbar -->
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><?php echo htmlspecialchars($course['title']); ?></h5>
            <span><i class="fas fa-building me-1"></i><?php echo htmlspecialchars($course['department'] ?? 'General'); ?></span>
        </div>
        <div class="d-flex gap-2">
            <a href="edit_course.php?id=<?php echo $course_id; ?>" class="btn btn-warning">
                <i class="fas fa-edit me-2"></i>Edit Course
            </a>
            <a href="my_courses.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left me-2"></i>Back
            </a>
        </div>
    </div>

    <!-- Course Overview Stats -->
    <div class="row g-4 mb-4">
        <div class="col-lg-2 col-md-4 col-6">
            <div class="stat-card text-center">
                <div class="icon green mx-auto">
                    <i class="fas fa-users"></i>
                </div>
                <h3><?php echo count($students); ?></h3>
                <p>Students</p>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6">
            <div class="stat-card text-center">
                <div class="icon blue mx-auto">
                    <i class="fas fa-video"></i>
                </div>
                <h3><?php echo count($lectures); ?></h3>
                <p>Lectures</p>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6">
            <div class="stat-card text-center">
                <div class="icon orange mx-auto">
                    <i class="fas fa-question-circle"></i>
                </div>
                <h3><?php echo count($quizzes); ?></h3>
                <p>Quizzes</p>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6">
            <div class="stat-card text-center">
                <div class="icon purple mx-auto">
                    <i class="fas fa-file-alt"></i>
                </div>
                <h3><?php echo count($materials); ?></h3>
                <p>Materials</p>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6">
            <div class="stat-card text-center">
                <div class="icon teal mx-auto">
                    <i class="fas fa-briefcase-medical"></i>
                </div>
                <h3><?php echo count($caseStudies); ?></h3>
                <p>Cases</p>
            </div>
        </div>
        <div class="col-lg-2 col-md-4 col-6">
            <div class="stat-card text-center">
                <div class="icon red mx-auto">
                    <i class="fas fa-flask"></i>
                </div>
                <h3><?php echo count($virtualLabs); ?></h3>
                <p>Labs</p>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="content-card mb-4">
        <div class="card-header">
            <h5><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2">
                <a href="add_lecture.php?course_id=<?php echo $course_id; ?>" class="btn btn-primary">
                    <i class="fas fa-video me-2"></i>Add Lecture
                </a>
                <a href="create_quiz.php?course_id=<?php echo $course_id; ?>" class="btn btn-warning">
                    <i class="fas fa-question-circle me-2"></i>Create Quiz
                </a>
                <a href="upload_material.php?course_id=<?php echo $course_id; ?>" class="btn btn-success">
                    <i class="fas fa-upload me-2"></i>Upload Material
                </a>
                <a href="add_case_study.php?course_id=<?php echo $course_id; ?>" class="btn btn-info text-white">
                    <i class="fas fa-briefcase-medical me-2"></i>Add Case Study
                </a>
                <a href="add_virtual_lab.php?course_id=<?php echo $course_id; ?>" class="btn btn-secondary">
                    <i class="fas fa-flask me-2"></i>Add Virtual Lab
                </a>
                <a href="create_announcement.php?course_id=<?php echo $course_id; ?>" class="btn btn-danger">
                    <i class="fas fa-bullhorn me-2"></i>Post Announcement
                </a>
            </div>
        </div>
    </div>

    <!-- Tabs Navigation -->
    <ul class="nav nav-tabs mb-4" id="courseTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#lectures-tab">
                <i class="fas fa-video me-1"></i>Lectures
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#quizzes-tab">
                <i class="fas fa-question-circle me-1"></i>Quizzes
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#materials-tab">
                <i class="fas fa-file-alt me-1"></i>Materials
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#students-tab">
                <i class="fas fa-users me-1"></i>Students
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#cases-tab">
                <i class="fas fa-briefcase-medical me-1"></i>Cases
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#labs-tab">
                <i class="fas fa-flask me-1"></i>Labs
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#forum-tab">
                <i class="fas fa-comments me-1"></i>Forum
            </button>
        </li>
    </ul>

    <!-- Tab Content -->
    <div class="tab-content">
        <!-- Lectures Tab -->
        <div class="tab-pane fade show active" id="lectures-tab">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Lectures</h5>
                    <a href="add_lecture.php?course_id=<?php echo $course_id; ?>" class="btn btn-sm btn-primary">
                        <i class="fas fa-plus me-1"></i>Add Lecture
                    </a>
                </div>
                <div class="card-body">
                    <?php if (empty($lectures)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-video fa-2x mb-2"></i>
                            <p>No lectures added yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-custom table-hover">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Title</th>
                                        <th>Duration</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($lectures as $index => $lecture): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($lecture['title']); ?></strong>
                                            <?php if ($lecture['description']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars(substr($lecture['description'], 0, 50)); ?>...</small>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge bg-info"><?php echo $lecture['duration'] ?? 'N/A'; ?> mins</span></td>
                                        <td><?php echo date('M d, Y', strtotime($lecture['created_at'])); ?></td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="edit_lecture.php?id=<?php echo $lecture['id']; ?>" class="btn btn-outline-warning" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="delete_lecture.php?id=<?php echo $lecture['id']; ?>" class="btn btn-outline-danger" title="Delete" onclick="return confirm('Delete this lecture?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Quizzes Tab -->
        <div class="tab-pane fade" id="quizzes-tab">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Quizzes</h5>
                    <a href="create_quiz.php?course_id=<?php echo $course_id; ?>" class="btn btn-sm btn-primary">
                        <i class="fas fa-plus me-1"></i>Create Quiz
                    </a>
                </div>
                <div class="card-body">
                    <?php if (empty($quizzes)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-question-circle fa-2x mb-2"></i>
                            <p>No quizzes created yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-custom table-hover">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Total Marks</th>
                                        <th>Duration</th>
                                        <th>Submissions</th>
                                        <th>Avg Score</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($quizzes as $quiz): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($quiz['title']); ?></strong></td>
                                        <td><?php echo $quiz['total_marks']; ?></td>
                                        <td><?php echo $quiz['duration']; ?> mins</td>
                                        <td><span class="badge bg-primary"><?php echo $quiz['submission_count']; ?></span></td>
                                        <td>
                                            <?php if ($quiz['avg_score']): ?>
                                                <span class="badge <?php echo $quiz['avg_score'] >= 50 ? 'bg-success' : 'bg-danger'; ?>">
                                                    <?php echo number_format($quiz['avg_score'], 1); ?>%
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="manage_quiz.php?id=<?php echo $quiz['id']; ?>" class="btn btn-outline-primary" title="Manage Questions">
                                                    <i class="fas fa-list"></i>
                                                </a>
                                                <a href="quiz_results.php?id=<?php echo $quiz['id']; ?>" class="btn btn-outline-success" title="View Results">
                                                    <i class="fas fa-chart-bar"></i>
                                                </a>
                                                <a href="edit_quiz.php?id=<?php echo $quiz['id']; ?>" class="btn btn-outline-warning" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="delete_quiz.php?id=<?php echo $quiz['id']; ?>" class="btn btn-outline-danger" title="Delete" onclick="return confirm('Delete this quiz?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Materials Tab -->
        <div class="tab-pane fade" id="materials-tab">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Course Materials</h5>
                    <a href="upload_material.php?course_id=<?php echo $course_id; ?>" class="btn btn-sm btn-primary">
                        <i class="fas fa-upload me-1"></i>Upload Material
                    </a>
                </div>
                <div class="card-body">
                    <?php if (empty($materials)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-file-alt fa-2x mb-2"></i>
                            <p>No materials uploaded yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-custom table-hover">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Type</th>
                                        <th>Uploaded</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($materials as $material): ?>
                                    <tr>
                                        <td>
                                            <i class="fas fa-file-<?php echo strtolower($material['file_type']) === 'pdf' ? 'pdf text-danger' : 'alt text-secondary'; ?> me-2"></i>
                                            <?php echo htmlspecialchars($material['title']); ?>
                                        </td>
                                        <td><span class="badge bg-info"><?php echo strtoupper($material['file_type'] ?? 'FILE'); ?></span></td>
                                        <td><?php echo date('M d, Y', strtotime($material['uploaded_at'])); ?></td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="../<?php echo $material['file_path']; ?>" class="btn btn-outline-primary" target="_blank" title="View">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="delete_material.php?id=<?php echo $material['id']; ?>" class="btn btn-outline-danger" title="Delete" onclick="return confirm('Delete this material?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Students Tab -->
        <div class="tab-pane fade" id="students-tab">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Enrolled Students</h5>
                    <span class="badge bg-primary"><?php echo count($students); ?> students</span>
                </div>
                <div class="card-body">
                    <?php if (empty($students)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-users fa-2x mb-2"></i>
                            <p>No students enrolled yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-custom table-hover">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Department</th>
                                        <th>Enrolled</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $student): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="avatar" style="width:35px;height:35px;font-size:12px;">
                                                    <?php echo strtoupper(substr($student['first_name'],0,1).substr($student['last_name'],0,1)); ?>
                                                </div>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></strong>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($student['email']); ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($student['department'] ?? 'N/A'); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($student['enrolled_at'])); ?></td>
                                        <td>
                                            <?php if ($student['completed_at']): ?>
                                                <span class="badge bg-success">Completed</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning">In Progress</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="student_progress.php?student_id=<?php echo $student['id']; ?>&course_id=<?php echo $course_id; ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-chart-line"></i> Progress
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Case Studies Tab -->
        <div class="tab-pane fade" id="cases-tab">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Case Studies</h5>
                    <a href="add_case_study.php?course_id=<?php echo $course_id; ?>" class="btn btn-sm btn-primary">
                        <i class="fas fa-plus me-1"></i>Add Case Study
                    </a>
                </div>
                <div class="card-body">
                    <?php if (empty($caseStudies)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-briefcase-medical fa-2x mb-2"></i>
                            <p>No case studies added yet.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($caseStudies as $case): ?>
                        <div class="notification-item mb-3">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h6><?php echo htmlspecialchars($case['title']); ?></h6>
                                    <p class="text-muted small mb-1"><?php echo htmlspecialchars(substr($case['description'] ?? '', 0, 100)); ?>...</p>
                                    <span class="badge bg-info"><?php echo $case['submission_count']; ?> submissions</span>
                                </div>
                                <div class="btn-group btn-group-sm">
                                    <a href="edit_case_study.php?id=<?php echo $case['id']; ?>" class="btn btn-outline-warning"><i class="fas fa-edit"></i></a>
                                    <a href="delete_case_study.php?id=<?php echo $case['id']; ?>" class="btn btn-outline-danger" onclick="return confirm('Delete?');"><i class="fas fa-trash"></i></a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Virtual Labs Tab -->
        <div class="tab-pane fade" id="labs-tab">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Virtual Labs</h5>
                    <a href="add_virtual_lab.php?course_id=<?php echo $course_id; ?>" class="btn btn-sm btn-primary">
                        <i class="fas fa-plus me-1"></i>Add Virtual Lab
                    </a>
                </div>
                <div class="card-body">
                    <?php if (empty($virtualLabs)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-flask fa-2x mb-2"></i>
                            <p>No virtual labs added yet.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($virtualLabs as $lab): ?>
                        <div class="notification-item mb-3">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h6><?php echo htmlspecialchars($lab['title']); ?></h6>
                                    <p class="text-muted small mb-1"><?php echo htmlspecialchars(substr($lab['description'] ?? '', 0, 100)); ?>...</p>
                                    <span class="badge bg-info"><?php echo $lab['attempt_count']; ?> attempts</span>
                                </div>
                                <div class="btn-group btn-group-sm">
                                    <a href="edit_virtual_lab.php?id=<?php echo $lab['id']; ?>" class="btn btn-outline-warning"><i class="fas fa-edit"></i></a>
                                    <a href="delete_virtual_lab.php?id=<?php echo $lab['id']; ?>" class="btn btn-outline-danger" onclick="return confirm('Delete?');"><i class="fas fa-trash"></i></a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Forum Tab -->
        <div class="tab-pane fade" id="forum-tab">
            <div class="content-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Forum Discussions</h5>
                    <a href="forum.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (empty($forumThreads)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-comments fa-2x mb-2"></i>
                            <p>No discussions yet.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($forumThreads as $thread): ?>
                        <div class="notification-item mb-3">
                            <h6>
                                <a href="view_thread.php?id=<?php echo $thread['id']; ?>" class="text-decoration-none">
                                    <?php echo htmlspecialchars($thread['title']); ?>
                                </a>
                            </h6>
                            <p class="text-muted small mb-1"><?php echo htmlspecialchars(substr($thread['content'], 0, 80)); ?>...</p>
                            <small class="text-muted">
                                By <?php echo $thread['first_name'] . ' ' . $thread['last_name']; ?>
                                | <span class="badge bg-info"><?php echo $thread['reply_count']; ?> replies</span>
                            </small>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'includes/footer.php'; ?>