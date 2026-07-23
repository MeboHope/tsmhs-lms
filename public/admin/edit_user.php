<?php
session_start();
require_once 'database.php';

// Security Check
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: signin.php");
    exit;
}

$database = new Database();
$db = $database->getConnection();

$success_msg = '';
$error_msg = '';

// Get user ID
$profile_user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($profile_user_id <= 0) {
    header("Location: users.php?error=invalid_id");
    exit;
}

try {
    // Fetch current user data
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$profile_user_id]);
    $profile_user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$profile_user) {
        header("Location: users.php?error=user_not_found");
        exit;
    }
    
    // ⚠️ FIX: Provide safe defaults for ANY NULL value
    $profile_user = array_merge([
        'is_active' => 1,
        'department' => '',
        'phone' => '',
        'employment_number' => '',
        'first_name' => '',
        'last_name' => '',
        'username' => '',
        'email' => ''
    ], $profile_user);
    
    // Fetch student details
    $student_detail = null;
    try {
        $stmt = $db->prepare("SELECT * FROM students WHERE user_id = ?");
        $stmt->execute([$profile_user_id]);
        $student_detail = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(Exception $e) {}
    
    // Fetch programmes
    $programmes = $db->query("SELECT id, title FROM programmes WHERE status = 'active'")->fetchAll(PDO::FETCH_ASSOC);
    
    // Fetch departments
    $departments = $db->query("SELECT name FROM departments ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    
} catch(PDOException $e) {
    $error_msg = "Error loading data: " . $e->getMessage();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $username = trim($_POST['username']);
    $email = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL);
    $phone = trim($_POST['phone']);
    $department = trim($_POST['department']);
    $role = $_POST['role'];
    $employment_number = $role !== 'student' ? trim($_POST['employment_number']) : null;
    $is_active = isset($_POST['is_active']) && $_POST['is_active'] == 'on' ? 1 : 0;
    $password = trim($_POST['password']);
    
    $errors = [];
    if (empty($first_name)) $errors[] = "First Name required";
    if (empty($last_name)) $errors[] = "Last Name required";
    if (!$email) $errors[] = "Valid email required";
    if (!empty($password) && strlen($password) < 6) $errors[] = "Password minimum 6 characters";
    
    if (empty($errors)) {
        try {
            $hashed_password = !empty($password) ? password_hash($password, PASSWORD_BCRYPT) : $profile_user['password'];
            
            $stmt = $db->prepare("UPDATE users SET first_name=?, last_name=?, username=?, email=?, phone=?, department=?, role=?, employment_number=?, is_active=?, password=? WHERE id=?");
            $stmt->execute([
                $first_name, $last_name, $username, $email, $phone, 
                $department, $role, $employment_number, $is_active, 
                $hashed_password, $profile_user_id
            ]);
            
            if ($role === 'student') {
                $admission_no = trim($_POST['admission_no']);
                $programme_id = trim($_POST['programme_id']);
                $current_year = trim($_POST['current_year']);
                
                if ($student_detail) {
                    $stmt = $db->prepare("UPDATE students SET admission_no=?, programme_id=?, current_year=? WHERE user_id=?");
                    $stmt->execute([$admission_no, $programme_id, $current_year, $profile_user_id]);
                } else {
                    $stmt = $db->prepare("INSERT INTO students (user_id, admission_no, programme_id, current_year) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$profile_user_id, $admission_no, $programme_id, $current_year]);
                }
            }
            
            $success_msg = "✅ Profile updated successfully!";
            
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$profile_user_id]);
            $profile_user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($role === 'student') {
                $stmt = $db->prepare("SELECT * FROM students WHERE user_id = ?");
                $stmt->execute([$profile_user_id]);
                $student_detail = $stmt->fetch(PDO::FETCH_ASSOC);
            }
            
        } catch(PDOException $e) {
            $error_msg = "Error saving: " . $e->getMessage();
        }
    } else {
        $error_msg = implode("<br>", $errors);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - TSMHS LMS</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root { --primary: #6366f1; --sidebar-width: 260px; }
        body { font-family: 'Poppins', sans-serif; background: #f3f4f6; min-height: 100vh; }
        .wrapper { display: flex; min-height: 100vh; }
        .sidebar { width: var(--sidebar-width); background: linear-gradient(180deg, #1f2937, #111827); color: white; position: fixed; top: 0; left: 0; height: 100vh; z-index: 1000; }
        .main-content { flex: 1; margin-left: var(--sidebar-width); min-height: 100vh; display: flex; flex-direction: column; }
        .topbar { height: 70px; background: white; border-bottom: 1px solid rgba(0,0,0,0.05); display: flex; align-items: center; justify-content: space-between; padding: 0 2rem; position: sticky; top: 0; z-index: 900; }
        .page-content { flex: 1; padding: 2rem; max-width: 1400px; margin: 0 auto; width: 100%; }
        .glass-card { background: white; border-radius: 1.5rem; box-shadow: 0 20px 60px rgba(0,0,0,0.1); padding: 2.5rem; }
        .form-section { margin-bottom: 2rem; padding-bottom: 2rem; border-bottom: 1px solid #e5e7eb; }
        .form-group { margin-bottom: 1.5rem; }
        .form-label { display: block; font-size: 0.875rem; font-weight: 600; color: #1f2937; margin-bottom: 0.5rem; }
        .required::after { content: "*"; color: #ef4444; margin-left: 0.25rem; }
        .form-control, .form-select { width: 100%; padding: 0.75rem 1rem; border: 2px solid #e5e7eb; border-radius: 10px; font-size: 1rem; }
        .form-control:focus, .form-select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(99,102,241,0.1); }
        .row { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem; margin-bottom: 1.5rem; }
        @media (max-width: 768px) { .row { grid-template-columns: 1fr; } }
        .btn { padding: 0.875rem 2rem; border: none; border-radius: 12px; font-weight: 600; cursor: pointer; transition: all 0.3s ease; display: inline-flex; align-items: center; gap: 0.5rem; text-decoration: none; }
        .btn-primary { background: linear-gradient(135deg, var(--primary), #8b5cf6); color: white; }
        .btn-secondary { background: #f3f4f6; color: #1f2937; }
        .alert { padding: 1rem 1.5rem; border-radius: 12px; margin-bottom: 2rem; display: flex; align-items: center; gap: 0.75rem; }
        .alert-success { background: #d1fae5; color: #065f46; }
        .alert-danger { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
    
    <div class="wrapper">
        
        <?php include __DIR__ . '/sidebar.php'; ?>
        
        <div class="main-content">
            
            <?php include __DIR__ . '/topbar.php'; ?>
            
            <div class="page-content mt-0">
                
                <?php if ($success_msg): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_msg) ?></div>
                <?php endif; ?>
                
                <?php if ($error_msg): ?>
                <div class="alert alert-danger"><i class="fas fa-exclamation-triangle"></i> <?= nl2br(htmlspecialchars($error_msg)) ?></div>
                <?php endif; ?>
                
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:2rem;">
                    <div>
                        <h1 style="font-size:2rem;font-weight:700;color:#1f2937;margin-bottom:0.25rem;">Edit User Profile</h1>
                        <p style="color:#6b7280;"><?= htmlspecialchars($profile_user['first_name'] ?? '') ?> <?= htmlspecialchars($profile_user['last_name'] ?? '') ?></p>
                    </div>
                    <a href="view_profile.php?id=<?= $profile_user['id'] ?? 0 ?>" class="btn btn-secondary">← Back to Profile</a>
                </div>
                
                <form method="POST" class="glass-card">
                    
                    <!-- Account Information -->
                    <div class="form-section">
                        <h5 style="font-size:1.25rem;font-weight:600;color:#1f2937;margin-bottom:1.5rem;display:flex;align-items:center;gap:0.75rem;">
                            <i class="fas fa-user-shield" style="color:var(--primary)"></i> Account Information
                        </h5>
                        
                        <div class="row">
                            <div class="form-group">
                                <label class="form-label required">First Name</label>
                                <input type="text" class="form-control" name="first_name" value="<?= htmlspecialchars($profile_user['first_name'] ?? '') ?>" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label required">Last Name</label>
                                <input type="text" class="form-control" name="last_name" value="<?= htmlspecialchars($profile_user['last_name'] ?? '') ?>" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="form-group">
                                <label class="form-label required">Username</label>
                                <input type="text" class="form-control" name="username" value="<?= htmlspecialchars($profile_user['username'] ?? '') ?>" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label required">Email</label>
                                <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($profile_user['email'] ?? '') ?>" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="form-group">
                                <label class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" name="phone" value="<?= htmlspecialchars($profile_user['phone'] ?? '') ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label required">Department</label>
                                <select class="form-select" name="department">
                                    <option value="">Select...</option>
                                    <?php foreach($departments as $dept): ?>
                                    <option value="<?= htmlspecialchars($dept) ?>" <?= ($profile_user['department'] ?? '') == $dept ? 'selected' : '' ?>><?= htmlspecialchars($dept) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="form-group">
                                <label class="form-label required">Role</label>
                                <select class="form-select" name="role" onchange="toggleStudentFields()">
                                    <option value="admin" <?= ($profile_user['role'] ?? 'admin') == 'admin' ? 'selected' : '' ?>>Administrator</option>
                                    <option value="instructor" <?= ($profile_user['role'] ?? '') == 'instructor' ? 'selected' : '' ?>>Instructor</option>
                                    <option value="student" <?= ($profile_user['role'] ?? '') == 'student' ? 'selected' : '' ?>>Student</option>
                                    <option value="HoD" <?= ($profile_user['role'] ?? '') == 'HoD' ? 'selected' : '' ?>>Head of Department</option>
                                    <option value="Exams" <?= ($profile_user['role'] ?? '') == 'Exams' ? 'selected' : '' ?>>Exams Officer</option>
                                </select>
                            </div>
                            <div class="form-group" id="employment_field" style="display:<?= ($profile_user['role'] ?? '') != 'student' ? 'block' : 'none' ?>;">
                                <label class="form-label">Employment Number</label>
                                <input type="text" class="form-control" name="employment_number" value="<?= htmlspecialchars($profile_user['employment_number'] ?? '') ?>">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Student Information -->
                    <div class="form-section" id="student_fields" style="display:<?= ($profile_user['role'] ?? '') == 'student' ? 'block' : 'none' ?>;">
                        <h5 style="font-size:1.25rem;font-weight:600;color:#1f2937;margin-bottom:1.5rem;display:flex;align-items:center;gap:0.75rem;">
                            <i class="fas fa-graduation-cap" style="color:green"></i> Student Information
                        </h5>
                        
                        <div class="row">
                            <div class="form-group">
                                <label class="form-label required">Admission Number</label>
                                <input type="text" class="form-control" name="admission_no" value="<?= htmlspecialchars($student_detail['admission_no'] ?? '') ?>" <?= ($profile_user['role'] ?? '') == 'student' ? 'required' : '' ?>>
                            </div>
                            <div class="form-group">
                                <label class="form-label required">Programme</label>
                                <select class="form-select" name="programme_id" <?= ($profile_user['role'] ?? '') == 'student' ? 'required' : '' ?>>
                                    <option value="">Select...</option>
                                    <?php foreach($programmes as $prog): ?>
                                    <option value="<?= $prog['id'] ?>" <?= (($student_detail['programme_id'] ?? 0) == $prog['id']) ? 'selected' : '' ?>><?= htmlspecialchars($prog['title'] ?? '') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="form-group">
                                <label class="form-label">Current Year</label>
                                <select class="form-select" name="current_year">
                                    <option value="1" <?= (($student_detail['current_year'] ?? 1) == 1) ? 'selected' : '' ?>>Year 1</option>
                                    <option value="2" <?= (($student_detail['current_year'] ?? 1) == 2) ? 'selected' : '' ?>>Year 2</option>
                                    <option value="3" <?= (($student_detail['current_year'] ?? 1) == 3) ? 'selected' : '' ?>>Year 3</option>
                                    <option value="4" <?= (($student_detail['current_year'] ?? 1) == 4) ? 'selected' : '' ?>>Year 4</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Password & Status -->
                    <div class="form-section">
                        <h5 style="font-size:1.25rem;font-weight:600;color:#1f2937;margin-bottom:1.5rem;display:flex;align-items:center;gap:0.75rem;">
                            <i class="fas fa-lock" style="color:orange"></i> Password & Account Status
                        </h5>
                        
                        <div class="row">
                            <div class="form-group">
                                <label class="form-label">New Password</label>
                                <input type="password" class="form-control" name="password" placeholder="Leave blank to keep current">
                                <small style="color:#6b7280;">Minimum 6 characters</small>
                            </div>
                            <div class="form-group">
                                <label class="form-label">&nbsp;</label>
                                <div style="display:flex;align-items:center;gap:1rem;padding:1rem;background:#f3f4f6;border-radius:12px;">
                                    <input type="checkbox" class="form-check-input" name="is_active" id="is_active_check" <?= ($profile_user['is_active'] ?? 1) == 1 ? 'checked' : '' ?> style="width:1.25rem;height:1.25rem;">
                                    <label class="form-check-label fw-bold" for="is_active_check" style="color:#1f2937;">Account Active</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:2rem;">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                        <a href="view_profile.php?id=<?= $profile_user['id'] ?? 0 ?>" class="btn btn-secondary"><i class="fas fa-times"></i> Cancel</a>
                    </div>
                    
                </form>
                
            </div>
            
        </div>
        
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleStudentFields() {
            const role = document.querySelector('select[name="role"]').value;
            document.getElementById('student_fields').style.display = role === 'student' ? 'block' : 'none';
            document.getElementById('employment_field').style.display = role === 'student' ? 'none' : 'block';
        }
        document.addEventListener('DOMContentLoaded', toggleStudentFields);
    </script>
</body>
</html>