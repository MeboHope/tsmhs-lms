<?php
// manage_exams.php - Manage Exams (Exams Officer Only)
session_start();

// ============================================
// SECURITY CHECKS
// ============================================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../signin.php");
    exit();
}

$allowedRoles = ['admin', 'Exams'];
if (!in_array($_SESSION['role'], $allowedRoles)) {
    header("Location: unauthorized.php");
    exit();
}

// ============================================
// DATABASE CONNECTION (FIXED!)
// ============================================
try {
    require_once __DIR__ . '/../database.php';
    $database = new Database();
    $db = $database->getConnection();
    
    if (!$db) {
        $_SESSION['error_msg'] = "Database connection failed!";
        header("Location: dashboard.php");
        exit();
    }
} catch (Exception $e) {
    die("Error: " . htmlspecialchars($e->getMessage()));
}

// Get User Info
$userStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$_SESSION['user_id']]);
$user = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header("Location: ../signin.php");
    exit();
}

// Success/Error Messages
$successMsg = $_SESSION['success_msg'] ?? '';
$errorMessage = $_SESSION['error_msg'] ?? '';
unset($_SESSION['success_msg'], $_SESSION['error_msg']);

// Action Processing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'delete_exam':
            // Delete exam (and related data via CASCADE)
            $examId = (int)$_POST['exam_id'];
            try {
                $stmt = $db->prepare("DELETE FROM courses WHERE id = ? AND instructor_id = ?");
                $stmt->execute([$examId, $user['id']]);
                
                if ($stmt->rowCount() > 0) {
                    $_SESSION['success_msg'] = "Exam deleted successfully!";
                } else {
                    $_SESSION['error_msg'] = "Failed to delete exam.";
                }
            } catch (PDOException $e) {
                $_SESSION['error_msg'] = "Error deleting exam: " . $e->getMessage();
            }
            break;
            
        case 'publish_exam':
            $examId = (int)$_POST['exam_id'];
            try {
                $stmt = $db->prepare("UPDATE courses SET is_published = 1 WHERE id = ?");
                $stmt->execute([$examId]);
                $_SESSION['success_msg'] = "Exam published successfully!";
            } catch (PDOException $e) {
                $_SESSION['error_msg'] = "Error publishing exam.";
            }
            break;
            
        case 'deactivate_exam':
            $examId = (int)$_POST['exam_id'];
            try {
                $stmt = $db->prepare("UPDATE courses SET is_published = 0 WHERE id = ?");
                $stmt->execute([$examId]);
                $_SESSION['success_msg'] = "Exam deactivated!";
            } catch (PDOException $e) {
                $_SESSION['error_msg'] = "Error deactivating exam.";
            }
            break;
    }
    
    header("Location: manage_exams.php");
    exit();
}

// Fetch all active/exams from database
$exams = [];
try {
    $stmt = $db->query("
        SELECT 
            c.id, 
            c.title, 
            c.code, 
            u.first_name || ' ' || u.last_name as instructor_name,
            c.created_at,
            c.is_published,
            (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.status = 'active') as enrolled_count
        FROM courses c 
        LEFT JOIN users u ON c.instructor_id = u.id 
        ORDER BY c.created_at DESC
        LIMIT 50
    ");
    $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $errorMessage = "Error loading exams: " . htmlspecialchars($e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Exams - TSMHS LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f5f6f9; }
        .stat-card { background: white; border-radius: 8px; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .sidebar-nav { position: fixed; top: 56px; bottom: 0; width: 250px; background: #fff; border-right: 1px solid #dee2e6; overflow-y: auto; }
        .main-content { margin-left: 250px; padding: 20px; }
        .card { box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); border: none; }
        .status-badge { font-size: 0.8rem; padding: 0.4em 0.8em; border-radius: 20px; }
        table th { background: #f8f9fa; }
    </style>
</head>
<body>
    <!-- Top Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="#"><i class="fas fa-file-alt"></i> Manage Exams</a>
            <div class="d-flex align-items-center">
                <span class="text-white me-3"><?= htmlspecialchars($user['username']) ?></span>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </nav>

    <!-- Sidebar Navigation (Copy from dashboard.php) -->
    <div class="sidebar-nav">
        <ul class="nav flex-column p-3">
            <li class="nav-item mb-2">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-home me-2"></i> Dashboard</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link active" href="manage_exams.php"><i class="fas fa-calendar-alt me-2"></i> Manage Exams</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link" href="enter_results.php"><i class="fas fa-edit me-2"></i> Enter Results</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link" href="view_results.php"><i class="fas fa-chart-bar me-2"></i> View All Results</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link" href="generate_exam_card.php"><i class="fas fa-id-card me-2"></i> Generate Cards</a>
            </li>
            <li class="mt-auto pt-3">
                <a class="nav-link text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a>
            </li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-calendar-alt"></i> Manage Exams</h2>
            <button class="btn btn-success" onclick="window.location.href='enter_results.php'">
                <i class="fas fa-plus"></i> Add New Exam
            </button>
        </div>

        <?php if ($successMsg): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= htmlspecialchars($successMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?= htmlspecialchars($errorMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Stats Summary -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="stat-card border-start border-4 border-primary">
                    <h4>Total Courses</h4>
                    <h3 class="text-primary"><?= count($exams) ?></h3>
                    <small class="text-muted">Available for exam management</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card border-start border-4 border-success">
                    <h4>Published Exams</h4>
                    <h3 class="text-success">
                        <?php 
                            $publishedCount = 0;
                            foreach ($exams as $exam) {
                                if ($exam['is_published']) $publishedCount++;
                            }
                            echo $publishedCount;
                        ?>
                    </h3>
                    <small class="text-muted">Ready for students</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card border-start border-4 border-warning">
                    <h4>Total Enrolled</h4>
                    <h3 class="text-warning">
                        <?php 
                            $totalCount = 0;
                            foreach ($exams as $exam) {
                                $totalCount += (int)$exam['enrolled_count'];
                            }
                            echo $totalCount;
                        ?>
                    </h3>
                    <small class="text-muted">Students across all exams</small>
                </div>
            </div>
        </div>

        <!-- Exams Table -->
        <div class="card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-list"></i> All Examinations</h5>
                <form method="GET" action="">
                    <input type="text" name="search" class="form-control form-control-sm w-25" placeholder="Search...">
                    <button type="submit" class="btn btn-sm btn-primary ms-2">Search</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Course Code</th>
                            <th>Course Title</th>
                            <th>Instructor</th>
                            <th>Enrolled</th>
                            <th>Status</th>
                            <th>Date Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($exams)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <i class="fas fa-inbox fs-1 text-muted"></i>
                                    <p class="text-muted mt-2">No exams found.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $counter = 1; ?>
                            <?php foreach ($exams as $exam): ?>
                            <tr>
                                <td><?= $counter++ ?></td>
                                <td><strong><?= htmlspecialchars($exam['code'] ?? 'N/A') ?></strong></td>
                                <td><?= htmlspecialchars($exam['title']) ?></td>
                                <td><?= htmlspecialchars($exam['instructor_name'] ?? 'Admin') ?></td>
                                <td>
                                    <span class="badge bg-info">
                                        <i class="fas fa-users"></i> <?= (int)$exam['enrolled_count'] ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($exam['is_published']): ?>
                                        <span class="status-badge bg-success text-white">Published</span>
                                    <?php else: ?>
                                        <span class="status-badge bg-secondary">Draft</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= date('M d, Y', strtotime($exam['created_at'])) ?></td>
                                <td>
                                    <div class="btn-group">
                                        <?php if ($exam['is_published']): ?>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Deactivate this exam?');">
                                                <input type="hidden" name="action" value="deactivate_exam">
                                                <input type="hidden" name="exam_id" value="<?= $exam['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning" title="Deactivate">
                                                    <i class="fas fa-pause"></i>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="action" value="publish_exam">
                                                <input type="hidden" name="exam_id" value="<?= $exam['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Publish">
                                                    <i class="fas fa-check-circle"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <button class="btn btn-sm btn-outline-info" title="View Details" onclick="showExamDetails(<?= $exam['id'] ?>)">
                                            <i class="fas fa-eye"></i>
                                        </button>

                                        <?php if ($exam['instructor_id'] == $user['id']): ?>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this exam permanently?');">
                                                <input type="hidden" name="action" value="delete_exam">
                                                <input type="hidden" name="exam_id" value="<?= $exam['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- JavaScript Modals -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showExamDetails(id) {
            window.open('exam_details.php?id=' + id, '_blank');
        }
        
        // Search functionality hint
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.querySelector('input[name="search"]');
            if (searchInput) {
                searchInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        document.querySelector('form[method="GET"]').submit();
                    }
                });
            }
        });
    </script>
</body>
</html>