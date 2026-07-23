<?php
// enter_results.php - Enter Exam Results (Exams Officer Only)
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
        $_SESSION['error_msg'] = "Database connection failed! Please check credentials.";
        header("Location: dashboard.php");
        exit();
    }
} catch (Exception $e) {
    die("Connection Error: " . htmlspecialchars($e->getMessage()));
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

// Process Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token (if implemented)
    // For now, we'll process the form data directly
    
    // Collect form data safely
    $studentId = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
    $courseCode = trim($_POST['course_code'] ?? '');
    $courseTitle = trim($_POST['course_title'] ?? '');
    $examScore = isset($_POST['exam_score']) ? (float)$_POST['exam_score'] : 0;
    $assignmentScore = isset($_POST['assignment_score']) ? (float)$_POST['assignment_score'] : 0;
    $caScore = isset($_POST['ca_score']) ? (float)$_POST['ca_score'] : 0;
    
    // Validate input data
    $validationErrors = [];
    
    if ($studentId <= 0) {
        $validationErrors[] = "Invalid student selected.";
    }
    if (empty($courseCode)) {
        $validationErrors[] = "Course code is required.";
    }
    if ($examScore < 0 || $examScore > 100) {
        $validationErrors[] = "Exam score must be between 0-100%.";
    }
    if ($assignmentScore < 0) {
        $validationErrors[] = "Assignment score cannot be negative.";
    }
    if ($caScore < 0) {
        $validationErrors[] = "Continuous assessment cannot be negative.";
    }
    
    if (empty($validationErrors)) {
        try {
            // Calculate total score
            $totalScore = $examScore + $assignmentScore + $caScore;
            $passFail = $totalScore >= 50 ? 'PASS' : 'FAIL';
            $grade = ($totalScore >= 80) ? 'A' 
                   : (($totalScore >= 70) ? 'B' 
                      : (($totalScore >= 60) ? 'C' 
                         : (($totalScore >= 50) ? 'D' : 'F')));
            
            // Insert result into database
            $sql = "INSERT INTO exam_results 
                (student_id, course_code, course_title, exam_score, assignment_score, continuous_assessment, 
                 total_score, grade, pass_fail, graded_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $db->prepare($sql);
            $result = $stmt->execute([
                $studentId,
                $courseCode,
                $courseTitle,
                $examScore,
                $assignmentScore,
                $caScore,
                $totalScore,
                $grade,
                $passFail,
                $user['id']
            ]);
            
            if ($result && $stmt->rowCount() > 0) {
                $_SESSION['success_msg'] = "Result entered successfully! Score: {$totalScore}% | Status: {$passFail}";
                header("Location: enter_results.php");
                exit();
            } else {
                $_SESSION['error_msg'] = "Failed to save result.";
            }
            
        } catch (PDOException $e) {
            $_SESSION['error_msg'] = "Database Error: " . htmlspecialchars($e->getMessage());
        }
    } else {
        // Combine validation errors
        $allErrors = "";
        foreach ($validationErrors as $err) {
            $allErrors .= "<li>" . htmlspecialchars($err) . "</li>";
        }
        $errorMessage = "<ul class='mb-0 mt-2'>{$allErrors}</ul>";
    }
}

// Fetch students for dropdown
$students = [];
try {
    $stmt = $db->prepare("
        SELECT s.user_id, u.first_name, u.last_name, u.admission_no, p.title as programme
        FROM students s
        JOIN users u ON s.user_id = u.id
        JOIN programmes p ON s.programme_id = p.id
        WHERE u.role = 'student' AND u.status = 'active'
        ORDER BY u.last_name, u.first_name
    ");
    $stmt->execute();
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error loading students: " . $e->getMessage());
    $errorMessage = "Error loading students: " . htmlspecialchars($e->getMessage());
}

// Fetch courses for dropdown
$courses = [];
try {
    $stmt = $db->prepare("
        SELECT id, code, title, instructor_id 
        FROM courses 
        WHERE is_published = 1 
        ORDER BY title
    ");
    $stmt->execute();
    $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error loading courses: " . $e->getMessage());
    $errorMessage = "Error loading courses: " . htmlspecialchars($e->getMessage());
}

// Display last few results for reference
$recentResults = [];
try {
    $stmt = $db->query("
        SELECT r.*, u.first_name, u.last_name, c.code, c.title as course_title
        FROM exam_results r
        JOIN students s ON r.student_id = s.user_id
        JOIN users u ON s.user_id = u.id
        LEFT JOIN courses c ON c.code = r.course_code
        ORDER BY r.graded_at DESC
        LIMIT 5
    ");
    $recentResults = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Ignore error for this display-only query
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enter Results - TSMHS LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f5f6f9; }
        .sidebar-nav { position: fixed; top: 56px; bottom: 0; width: 250px; background: #fff; border-right: 1px solid #dee2e6; overflow-y: auto; }
        .main-content { margin-left: 250px; padding: 20px; }
        .stat-card { background: white; border-radius: 8px; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .form-control:focus { border-color: #2c5aa0; box-shadow: 0 0 0 0.2rem rgba(44,90,160,.25); }
    </style>
</head>
<body>
    <!-- Top Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="enter_results.php"><i class="fas fa-edit"></i> Enter Results</a>
            <div class="d-flex align-items-center">
                <span class="text-white me-3"><?= htmlspecialchars($user['username']) ?></span>
                <a href="../logout.php" class="btn btn-outline-light btn-sm"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </nav>

    <!-- Sidebar Navigation -->
    <div class="sidebar-nav">
        <ul class="nav flex-column p-3">
            <li class="nav-item mb-2">
                <a class="nav-link" href="dashboard.php"><i class="fas fa-home me-2"></i> Dashboard</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link" href="manage_exams.php"><i class="fas fa-calendar-alt me-2"></i> Manage Exams</a>
            </li>
            <li class="nav-item mb-2">
                <a class="nav-link active" href="enter_results.php"><i class="fas fa-edit me-2"></i> Enter Results</a>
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
        <h2 class="mb-4"><i class="fas fa-pen-to-square"></i> Enter Examination Results</h2>

        <?php if ($successMsg): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?= $successMsg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?= $errorMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="row">
            <!-- Form Section -->
            <div class="col-md-8">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-user-check"></i> Student Result Entry Form</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="resultForm" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold"><i class="fas fa-user me-1"></i> Select Student *</label>
                                <select name="student_id" id="student_id" class="form-select" required onchange="updateSelectedStudentInfo()">
                                    <option value="">-- Choose Student --</option>
                                    <?php foreach ($students as $s): ?>
                                    <option value="<?= $s['user_id'] ?>" 
                                            data-name="<?= htmlspecialchars("$s[first_name] $s[last_name]") ?>"
                                            data-admission="<?= htmlspecialchars($s['admission_no']) ?>"
                                            data-programme="<?= htmlspecialchars($s['programme']) ?>">
                                        <?= htmlspecialchars("$s[admission_no] - $s[first_name] $s[last_name] ($s[programme])") ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <div id="student_info" class="mt-2 text-muted small" style="display:none;"></div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold"><i class="fas fa-book-open me-1"></i> Course Code *</label>
                                <input type="text" name="course_code" id="course_code" class="form-control" required placeholder="e.g., DHRIT/3101">
                                <small class="text-muted">Enter course code from existing courses list.</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold"><i class="fas fa-scroll me-1"></i> Course Title *</label>
                                <input type="text" name="course_title" id="course_title" class="form-control" required placeholder="e.g., Database Systems SQL">
                            </div>

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold"><i class="fas fa-file-alt me-1"></i> Exam Score (%) *</label>
                                    <input type="number" name="exam_score" id="exam_score" class="form-control" min="0" max="100" step="0.01" required oninput="calculateTotal()">
                                    <small class="text-muted">0-100%</small>
                                </div>
                                
                                <div class="col-md-4">
                                    <label class="form-label fw-bold"><i class="fas fa-folder-open me-1"></i> Assignment (%)</label>
                                    <input type="number" name="assignment_score" id="assignment_score" class="form-control" min="0" max="100" step="0.01" oninput="calculateTotal()">
                                    <small class="text-muted">Optional</small>
                                </div>
                                
                                <div class="col-md-4">
                                    <label class="form-label fw-bold"><i class="fas fa-tasks me-1"></i> Continuous Assessment (%)</label>
                                    <input type="number" name="ca_score" id="ca_score" class="form-control" min="0" max="100" step="0.01" oninput="calculateTotal()">
                                    <small class="text-muted">Optional</small>
                                </div>
                            </div>

                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <div class="card bg-light">
                                        <div class="card-body text-center">
                                            <h6>Total Score</h6>
                                            <h3 id="total_score_display" class="text-primary">0.00%</h3>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="card bg-light">
                                        <div class="card-body text-center">
                                            <h6>Grade</h6>
                                            <h3 id="grade_display" class="text-warning">-</h3>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="card bg-light">
                                        <div class="card-body text-center">
                                            <h6>Status</h6>
                                            <h3 id="status_display" class="text-secondary">-</h3>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4">
                            
                            <div class="d-flex justify-content-end gap-2">
                                <button type="reset" class="btn btn-outline-secondary">
                                    <i class="fas fa-redo me-1"></i> Clear Form
                                </button>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i> Save Result
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Recent Results Section -->
            <div class="col-md-4">
                <div class="card shadow-sm mb-4">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-clock me-1"></i> Recent Entries</h6>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recentResults)): ?>
                            <p class="text-muted text-center">No results recorded yet.</p>
                        <?php else: ?>
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentResults as $r): ?>
                                    <tr>
                                        <td>
                                            <small><?= htmlspecialchars("$r[first_name] $r[last_name]") ?></small>
                                        </td>
                                        <td>
                                            <strong><?= number_format($r['total_score'], 2) ?>%</strong>
                                        </td>
                                        <td>
                                            <?php if ($r['pass_fail'] == 'PASS'): ?>
                                                <span class="badge bg-success">PASS</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">FAIL</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <div class="text-center mt-3">
                                <a href="view_results.php" class="btn btn-sm btn-outline-primary">View All</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card border-info">
                    <div class="card-header bg-info text-white">
                        <h6 class="mb-0"><i class="fas fa-info-circle me-1"></i> Tips</h6>
                    </div>
                    <div class="card-body">
                        <ul class="mb-0 small">
                            <li>Ensure all scores sum up correctly.</li>
                            <li>Total must be exactly 100%.</li>
                            <li>Double-check before submitting.</li>
                            <li>Contact admin for corrections.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Update student info display
    function updateSelectedStudentInfo() {
        const select = document.getElementById('student_id');
        const selectedOption = select.options[select.selectedIndex];
        
        if (selectedOption.value) {
            const studentInfo = document.getElementById('student_info');
            studentInfo.innerHTML = `
                Name: <strong>${selectedOption.dataset.name}</strong><br>
                Admission No: ${selectedOption.dataset.admission}<br>
                Programme: ${selectedOption.dataset.programme}
            `;
            studentInfo.style.display = 'block';
        } else {
            document.getElementById('student_info').style.display = 'none';
        }
    }

    // Calculate total automatically
    function calculateTotal() {
        const examScore = parseFloat(document.getElementById('exam_score').value) || 0;
        const assignmentScore = parseFloat(document.getElementById('assignment_score').value) || 0;
        const caScore = parseFloat(document.getElementById('ca_score').value) || 0;
        
        const total = examScore + assignmentScore + caScore;
        let grade = '-';
        let status = '-';
        
        if (total >= 50) {
            status = '<span class="text-success">PASS</span>';
            if (total >= 80) grade = '<span class="text-success">A</span>';
            else if (total >= 70) grade = '<span class="text-success">B</span>';
            else if (total >= 60) grade = '<span class="text-warning">C</span>';
            else grade = '<span class="text-warning">D</span>';
        } else {
            status = '<span class="text-danger">FAIL</span>';
            grade = '<span class="text-danger">F</span>';
        }
        
        document.getElementById('total_score_display').innerHTML = `<strong>${total.toFixed(2)}%</strong>`;
        document.getElementById('grade_display').innerHTML = grade;
        document.getElementById('status_display').innerHTML = status;
    }

    // Form validation before submit
    document.getElementById('resultForm').addEventListener('submit', function(e) {
        const studentId = document.getElementById('student_id').value;
        const courseCode = document.getElementById('course_code').value.trim();
        const examScore = document.getElementById('exam_score').value;
        
        if (!studentId) {
            e.preventDefault();
            alert('Please select a student.');
            return false;
        }
        if (!courseCode) {
            e.preventDefault();
            alert('Please enter course code.');
            return false;
        }
        if (!examScore || examScore < 0 || examScore > 100) {
            e.preventDefault();
            alert('Please enter valid exam score (0-100%).');
            return false;
        }
    });
    </script>
</body>
</html>