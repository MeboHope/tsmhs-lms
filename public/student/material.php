<?php
$pageTitle = "Study Materials - TSMHS LMS";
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

requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();


// Fetch materials from enrolled courses only
$stmt = $db->prepare("
    SELECT cm.*, c.title as course_title, u.first_name, u.last_name
    FROM course_materials cm
    JOIN courses c ON cm.course_id = c.id
    JOIN users u ON c.instructor_id = u.id
    JOIN enrollments e ON c.id = e.course_id
    WHERE e.student_id = ?
    ORDER BY cm.uploaded_at DESC
");
$stmt->execute([$user['id']]);
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

include 'includes/sidebar.php';
include 'includes/topbar.php';
?>


<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-file-alt me-2"></i>Study Materials</h5>
            <span>Download materials from your enrolled courses</span>
        </div>
    </div>

    <div class="content-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5>Available Materials</h5>
            <span class="badge bg-primary"><?php echo count($materials); ?> files</span>
        </div>
        <div class="card-body">
            <?php if (empty($materials)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-folder-open fa-3x mb-3"></i>
                    <p>No materials available yet.</p>
                    <p class="small">Materials will appear here when your instructors upload them.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-custom table-hover">
                        <thead>
                            <tr>
                                <th>Material</th>
                                <th>Course</th>
                                <th>Instructor</th>
                                <th>Type</th>
                                <th>Uploaded</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($materials as $m): ?>
                            <tr>
                                <td>
                                    <i class="fas fa-file-<?php 
                                        echo match(strtolower($m['file_type'] ?? '')) {
                                            'pdf' => 'pdf text-danger',
                                            'doc', 'docx' => 'word text-primary',
                                            'ppt', 'pptx' => 'powerpoint text-warning',
                                            default => 'alt text-secondary'
                                        };
                                    ?> me-2"></i>
                                    <strong><?php echo htmlspecialchars($m['title']); ?></strong>
                                    <?php if ($m['description']): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars(substr($m['description'], 0, 60)); ?>...</small>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($m['course_title']); ?></span></td>
                                <td><?php echo $m['first_name'] . ' ' . $m['last_name']; ?></td>
                                <td><span class="badge bg-info"><?php echo strtoupper($m['file_type'] ?? 'FILE'); ?></span></td>
                                <td><?php echo date('M d, Y', strtotime($m['uploaded_at'])); ?></td>
                                <td>
                                    <div class="btn-group btn-group-sm">
                                        <a href="../<?php echo htmlspecialchars($m['file_path']); ?>" class="btn btn-outline-primary" target="_blank" title="View">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="../<?php echo htmlspecialchars($m['file_path']); ?>" class="btn btn-outline-success" download title="Download">
                                            <i class="fas fa-download"></i>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>