<?php
// register.php
session_start();
require_once '../database.php';

$database = new Database();
$db = $database->getConnection();

$errors = [];
$success = '';
$formData = [
    'username' => '',
    'email' => '',
    'first_name' => '',
    'last_name' => '',
    'role' => 'instructor',
    'department' => ''
];

// Define available departments
$departments = [
    'POTT' => 'Perioperative Theatre Technology (POTT)',
    'HRIT' => 'Health Records & Information Technology (HRIT)',
    'Nutrition' => 'Nutrition & Dietetics',
    'Nursing' => 'Nursing',
    'Clinical Medicine' => 'Clinical Medicine',
    'Medical Laboratory' => 'Medical Laboratory Sciences',
    'Public Health' => 'Public Health',
    'Health and Social Sciences' => 'Health and Social Sciences',
    'Counseling Psychology' => 'Counseling Psychology',
    'Radiography' => 'Radiography & Imaging',
    'Physiotherapy' => 'Physiotherapy',
    'Dental Technology' => 'Dental Technology',
    'Community Health' => 'Community Health'
];

// Define available roles for registration
$availableRoles = [
    'student' => 'Student',
    'instructor' => 'Instructor'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and collect form data
    $formData['username'] = trim($_POST['username'] ?? '');
    $formData['email'] = trim($_POST['email'] ?? '');
    $formData['first_name'] = trim($_POST['first_name'] ?? '');
    $formData['last_name'] = trim($_POST['last_name'] ?? '');
    $formData['role'] = $_POST['role'] ?? 'student';
    $formData['department'] = $_POST['department'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $agreeTerms = isset($_POST['agree_terms']);
    
    // Validation
    // Username validation
    if (empty($formData['username'])) {
        $errors['username'] = 'Username is required';
    } elseif (strlen($formData['username']) < 3) {
        $errors['username'] = 'Username must be at least 3 characters';
    } elseif (strlen($formData['username']) > 50) {
        $errors['username'] = 'Username must not exceed 50 characters';
    } elseif (!preg_match('/^[a-zA-Z0-9_. ]+$/', $formData['username'])) {
        $errors['username'] = 'Username can only contain letters, numbers, spaces, dots, and underscores';
    } else {
        // Check if username exists
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$formData['username']]);
        if ($stmt->rowCount() > 0) {
            $errors['username'] = 'This username is already taken';
        }
    }
    
    // Email validation
    if (empty($formData['email'])) {
        $errors['email'] = 'Email is required';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address';
    } else {
        // Check if email exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$formData['email']]);
        if ($stmt->rowCount() > 0) {
            $errors['email'] = 'This email is already registered';
        }
    }
    
    // First name validation
    if (empty($formData['first_name'])) {
        $errors['first_name'] = 'First name is required';
    } elseif (strlen($formData['first_name']) > 50) {
        $errors['first_name'] = 'First name must not exceed 50 characters';
    } elseif (!preg_match('/^[a-zA-Z\s\'-]+$/', $formData['first_name'])) {
        $errors['first_name'] = 'First name contains invalid characters';
    }
    
    // Last name validation
    if (empty($formData['last_name'])) {
        $errors['last_name'] = 'Last name is required';
    } elseif (strlen($formData['last_name']) > 50) {
        $errors['last_name'] = 'Last name must not exceed 50 characters';
    } elseif (!preg_match('/^[a-zA-Z\s\'-]+$/', $formData['last_name'])) {
        $errors['last_name'] = 'Last name contains invalid characters';
    }
    
    // Role validation
    if (!array_key_exists($formData['role'], $availableRoles)) {
        $errors['role'] = 'Please select a valid role';
    }
    
    // Department validation
    if (empty($formData['department'])) {
        $errors['department'] = 'Please select a department';
    } elseif (!array_key_exists($formData['department'], $departments)) {
        $errors['department'] = 'Please select a valid department';
    }
    
    // Password validation
    if (empty($password)) {
        $errors['password'] = 'Password is required';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $errors['password'] = 'Password must contain at least one uppercase letter';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $errors['password'] = 'Password must contain at least one lowercase letter';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Password must contain at least one number';
    }
    
    // Confirm password
    if ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match';
    }
    
    // Terms agreement
    if (!$agreeTerms) {
        $errors['agree_terms'] = 'You must agree to the terms and conditions';
    }
    
    // If no errors, create the user
    if (empty($errors)) {
        try {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            
            $stmt = $db->prepare("
                INSERT INTO users (username, email, password, first_name, last_name, role, department, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $formData['username'],
                $formData['email'],
                $hashedPassword,
                $formData['first_name'],
                $formData['last_name'],
                $formData['role'],
                $formData['department']
            ]);
            
            $newUserId = $db->lastInsertId();
            
            // Create welcome notification
            $stmt = $db->prepare("
                INSERT INTO notifications (user_id, title, message, type, created_at)
                VALUES (?, 'Welcome to TSMHS LMS!', 'Your account has been created successfully. Start exploring courses and enhance your medical education journey.', 'success', NOW())
            ");
            $stmt->execute([$newUserId]);
            
            $success = 'Registration successful! You can now login to your account.';
            
            // Clear form data on success
            $formData = [
                'username' => '',
                'email' => '',
                'first_name' => '',
                'last_name' => '',
                'role' => 'student',
                'department' => ''
            ];
            
        } catch (PDOException $e) {
            $errors['database'] = 'Registration failed. Please try again later.';
            // Log the actual error for debugging
            error_log("Registration error: " . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - TSMHS LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            font-family: 'Poppins', sans-serif;
        }
        
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #1e3a5f 0%, #2c5aa0 50%, #1e3a5f 100%);
            padding: 40px 0;
        }
        
        .register-container {
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            max-width: 1100px;
            margin: 0 auto;
        }
        
        .register-header {
            background: linear-gradient(135deg, #2c5aa0 0%, #1e3a5f 100%);
            padding: 40px;
            color: #fff;
            text-align: center;
        }
        
        .register-header h2 {
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .register-header p {
            opacity: 0.9;
            margin: 0;
        }
        
        .register-body {
            padding: 40px 50px;
        }
        
        .form-label {
            font-weight: 500;
            color: #1e3a5f;
            margin-bottom: 8px;
        }
        
        .form-label .required {
            color: #dc3545;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            transition: all 0.3s ease;
            font-size: 14px;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #2c5aa0;
            box-shadow: 0 0 0 3px rgba(44, 90, 160, 0.1);
        }
        
        .form-control.is-invalid, .form-select.is-invalid {
            border-color: #dc3545;
        }
        
        .invalid-feedback {
            font-size: 12px;
        }
        
        .input-group-text {
            border-radius: 10px 0 0 10px;
            background: #f5f7fa;
            border: 2px solid #e0e0e0;
            border-right: none;
            color: #666;
        }
        
        .input-group .form-control {
            border-radius: 0 10px 10px 0;
            border-left: none;
        }
        
        .input-group:focus-within .input-group-text {
            border-color: #2c5aa0;
        }
        
        .input-group.is-invalid .input-group-text {
            border-color: #dc3545;
        }
        
        .btn-register {
            background: linear-gradient(90deg, #2c5aa0, #1e3a5f);
            border: none;
            border-radius: 10px;
            padding: 14px;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s ease;
        }
        
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(44, 90, 160, 0.4);
        }
        
        .section-title {
            font-size: 16px;
            font-weight: 600;
            color: #1e3a5f;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e0e0e0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .section-title i {
            color: #2c5aa0;
        }
        
        .password-strength {
            height: 5px;
            border-radius: 3px;
            margin-top: 8px;
            background: #e0e0e0;
            overflow: hidden;
        }
        
        .password-strength-bar {
            height: 100%;
            border-radius: 3px;
            transition: all 0.3s ease;
            width: 0%;
        }
        
        .password-strength-bar.weak { width: 25%; background: #dc3545; }
        .password-strength-bar.fair { width: 50%; background: #ffc107; }
        .password-strength-bar.good { width: 75%; background: #17a2b8; }
        .password-strength-bar.strong { width: 100%; background: #28a745; }
        
        .password-requirements {
            font-size: 12px;
            color: #666;
            margin-top: 8px;
        }
        
        .password-requirements li {
            margin-bottom: 3px;
        }
        
        .password-requirements li.valid {
            color: #28a745;
        }
        
        .password-requirements li.valid i {
            color: #28a745;
        }
        
        .role-card {
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .role-card:hover {
            border-color: #2c5aa0;
            background: #f5f7fa;
        }
        
        .role-card.selected {
            border-color: #2c5aa0;
            background: linear-gradient(135deg, rgba(44, 90, 160, 0.1) 0%, rgba(30, 58, 95, 0.1) 100%);
        }
        
        .role-card i {
            font-size: 40px;
            color: #2c5aa0;
            margin-bottom: 10px;
        }
        
        .role-card h6 {
            margin: 0;
            color: #1e3a5f;
            font-weight: 600;
        }
        
        .role-card p {
            margin: 5px 0 0;
            font-size: 12px;
            color: #666;
        }
        
        .role-card input[type="radio"] {
            display: none;
        }
        
        .terms-box {
            background: #f5f7fa;
            border-radius: 10px;
            padding: 15px;
            font-size: 13px;
            max-height: 120px;
            overflow-y: auto;
            margin-bottom: 15px;
            border: 1px solid #e0e0e0;
        }
        
        .form-check-input:checked {
            background-color: #2c5aa0;
            border-color: #2c5aa0;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
        }
        
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
        }
        
        .features-banner {
            background: linear-gradient(135deg, rgba(44, 90, 160, 0.05) 0%, rgba(30, 58, 95, 0.05) 100%);
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
        }
        
        .feature-item {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }
        
        .feature-item:last-child {
            margin-bottom: 0;
        }
        
        .feature-item i {
            width: 35px;
            height: 35px;
            background: linear-gradient(135deg, #2c5aa0, #1e3a5f);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 14px;
        }
        
        .feature-item span {
            font-size: 14px;
            color: #333;
        }
        
        @media (max-width: 768px) {
            .register-body {
                padding: 30px 20px;
            }
            
            .role-card {
                padding: 15px;
            }
            
            .role-card i {
                font-size: 30px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="register-container">
            <!-- Header -->
            <div class="register-header">
                <h2><i class="fas fa-graduation-cap me-2"></i>TSMHS LMS</h2>
                <p>Create your account to start your medical education journey</p>
            </div>
            
            <!-- Body -->
            <div class="register-body">
                <!-- Success Message -->
                <?php if ($success): ?>
                <div class="alert alert-success d-flex align-items-center" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <div>
                        <?php echo $success; ?>
                        <a href="signin.php" class="alert-link ms-2">Click here to login</a>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Error Message -->
                <?php if (isset($errors['database'])): ?>
                <div class="alert alert-danger d-flex align-items-center" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <div><?php echo $errors['database']; ?></div>
                </div>
                <?php endif; ?>
                
                <!-- Features Banner -->
                <div class="features-banner">
                    <div class="row">
                        <div class="col-md-3 col-6">
                            <div class="feature-item">
                                <i class="fas fa-book-medical"></i>
                                <span>Medical Courses</span>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="feature-item">
                                <i class="fas fa-flask"></i>
                                <span>Virtual Labs</span>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="feature-item">
                                <i class="fas fa-stethoscope"></i>
                                <span>Case Studies</span>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="feature-item">
                                <i class="fas fa-certificate"></i>
                                <span>Certifications</span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <form method="POST" action="" id="registerForm" novalidate>
                    <!-- Role Selection -->
                    <div class="section-title">
                        <i class="fas fa-user-tag"></i> Select Your Role
                    </div>
                    
                    <div class="row mb-4">
                        <div class="col-md-6 mb-3 mb-md-0">
                            <label class="role-card <?php echo $formData['role'] === 'student' ? 'selected' : ''; ?>" for="role_student">
                                <input type="radio" name="role" id="role_student" value="student" 
                                    <?php echo $formData['role'] === 'student' ? 'checked' : ''; ?>>
                                <i class="fas fa-user-graduate"></i>
                                <h6>Student</h6>
                                <p>Enroll in courses and learn</p>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="role-card <?php echo $formData['role'] === 'instructor' ? 'selected' : ''; ?>" for="role_instructor">
                                <input type="radio" name="role" id="role_instructor" value="instructor"
                                    <?php echo $formData['role'] === 'instructor' ? 'checked' : ''; ?>>
                                <i class="fas fa-chalkboard-teacher"></i>
                                <h6>Instructor</h6>
                                <p>Create and manage courses</p>
                            </label>
                        </div>
                    </div>
                    <?php if (isset($errors['role'])): ?>
                    <div class="text-danger small mb-3"><?php echo $errors['role']; ?></div>
                    <?php endif; ?>
                    
                    <!-- Personal Information -->
                    <div class="section-title">
                        <i class="fas fa-user"></i> Personal Information
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">First Name <span class="required">*</span></label>
                            <div class="input-group <?php echo isset($errors['first_name']) ? 'is-invalid' : ''; ?>">
                                <span class="input-group-text"><i class="fas fa-user"></i></span>
                                <input type="text" name="first_name" class="form-control <?php echo isset($errors['first_name']) ? 'is-invalid' : ''; ?>" 
                                    placeholder="Enter your first name" value="<?php echo htmlspecialchars($formData['first_name']); ?>" required>
                            </div>
                            <?php if (isset($errors['first_name'])): ?>
                            <div class="invalid-feedback d-block"><?php echo $errors['first_name']; ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Last Name <span class="required">*</span></label>
                            <div class="input-group <?php echo isset($errors['last_name']) ? 'is-invalid' : ''; ?>">
                                <span class="input-group-text"><i class="fas fa-user"></i></span>
                                <input type="text" name="last_name" class="form-control <?php echo isset($errors['last_name']) ? 'is-invalid' : ''; ?>" 
                                    placeholder="Enter your last name" value="<?php echo htmlspecialchars($formData['last_name']); ?>" required>
                            </div>
                            <?php if (isset($errors['last_name'])): ?>
                            <div class="invalid-feedback d-block"><?php echo $errors['last_name']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username <span class="required">*</span></label>
                            <div class="input-group <?php echo isset($errors['username']) ? 'is-invalid' : ''; ?>">
                                <span class="input-group-text"><i class="fas fa-at"></i></span>
                                <input type="text" name="username" class="form-control <?php echo isset($errors['username']) ? 'is-invalid' : ''; ?>" 
                                    placeholder="Choose a username" value="<?php echo htmlspecialchars($formData['username']); ?>" required>
                            </div>
                            <?php if (isset($errors['username'])): ?>
                            <div class="invalid-feedback d-block"><?php echo $errors['username']; ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email Address <span class="required">*</span></label>
                            <div class="input-group <?php echo isset($errors['email']) ? 'is-invalid' : ''; ?>">
                                <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                <input type="email" name="email" class="form-control <?php echo isset($errors['email']) ? 'is-invalid' : ''; ?>" 
                                    placeholder="Enter your email" value="<?php echo htmlspecialchars($formData['email']); ?>" required>
                            </div>
                            <?php if (isset($errors['email'])): ?>
                            <div class="invalid-feedback d-block"><?php echo $errors['email']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label class="form-label">Department <span class="required">*</span></label>
                        <select name="department" class="form-select <?php echo isset($errors['department']) ? 'is-invalid' : ''; ?>" required>
                            <option value="">-- Select Department --</option>
                            <?php foreach ($departments as $key => $value): ?>
                            <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $formData['department'] === $key ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($value); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['department'])): ?>
                        <div class="invalid-feedback"><?php echo $errors['department']; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Security Information -->
                    <div class="section-title">
                        <i class="fas fa-lock"></i> Security Information
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Password <span class="required">*</span></label>
                            <div class="input-group <?php echo isset($errors['password']) ? 'is-invalid' : ''; ?>">
                                <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                <input type="password" name="password" id="password" class="form-control <?php echo isset($errors['password']) ? 'is-invalid' : ''; ?>" 
                                    placeholder="Create a strong password" required>
                                <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="password-strength">
                                <div class="password-strength-bar" id="strengthBar"></div>
                            </div>
                            <?php if (isset($errors['password'])): ?>
                            <div class="invalid-feedback d-block"><?php echo $errors['password']; ?></div>
                            <?php endif; ?>
                            <ul class="password-requirements list-unstyled mt-2" id="passwordRequirements">
                                <li id="req-length"><i class="fas fa-circle me-2" style="font-size: 6px;"></i>At least 8 characters</li>
                                <li id="req-upper"><i class="fas fa-circle me-2" style="font-size: 6px;"></i>One uppercase letter</li>
                                <li id="req-lower"><i class="fas fa-circle me-2" style="font-size: 6px;"></i>One lowercase letter</li>
                                <li id="req-number"><i class="fas fa-circle me-2" style="font-size: 6px;"></i>One number</li>
                            </ul>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Confirm Password <span class="required">*</span></label>
                            <div class="input-group <?php echo isset($errors['confirm_password']) ? 'is-invalid' : ''; ?>">
                                <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                <input type="password" name="confirm_password" id="confirmPassword" class="form-control <?php echo isset($errors['confirm_password']) ? 'is-invalid' : ''; ?>" 
                                    placeholder="Confirm your password" required>
                                <button class="btn btn-outline-secondary" type="button" id="toggleConfirmPassword">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <?php if (isset($errors['confirm_password'])): ?>
                            <div class="invalid-feedback d-block"><?php echo $errors['confirm_password']; ?></div>
                            <?php endif; ?>
                            <div id="passwordMatch" class="small mt-2"></div>
                        </div>
                    </div>
                    
                    <!-- Terms and Conditions -->
                    <div class="section-title">
                        <i class="fas fa-file-contract"></i> Terms and Conditions
                    </div>
                    
                    <div class="terms-box">
                        <h6>TSMHS Learning Management System Terms of Use</h6>
                        <p>By registering for an account on the TSMHS LMS, you agree to the following terms:</p>
                        <ol>
                            <li><strong>Account Responsibility:</strong> You are responsible for maintaining the confidentiality of your account credentials.</li>
                            <li><strong>Academic Integrity:</strong> You agree to uphold academic integrity standards in all coursework and assessments.</li>
                            <li><strong>Content Usage:</strong> Course materials are for personal educational use only and may not be redistributed without permission.</li>
                            <li><strong>Privacy:</strong> Your personal information will be handled in accordance with our privacy policy.</li>
                            <li><strong>Code of Conduct:</strong> You agree to interact respectfully with instructors and fellow students in all forums and communications.</li>
                            <li><strong>Medical Disclaimer:</strong> Educational content is for learning purposes and should not be used as medical advice.</li>
                        </ol>
                    </div>
                    
                    <div class="form-check mb-4">
                        <input type="checkbox" name="agree_terms" class="form-check-input <?php echo isset($errors['agree_terms']) ? 'is-invalid' : ''; ?>" 
                            id="agreeTerms" required>
                        <label class="form-check-label" for="agreeTerms">
                            I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">Terms and Conditions</a> and 
                            <a href="#" data-bs-toggle="modal" data-bs-target="#privacyModal">Privacy Policy</a>
                        </label>
                        <?php if (isset($errors['agree_terms'])): ?>
                        <div class="invalid-feedback"><?php echo $errors['agree_terms']; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Submit Button -->
                    <button type="submit" class="btn btn-primary btn-register w-100 mb-3">
                        <i class="fas fa-user-plus me-2"></i>Create Account
                    </button>
                    
                    <p class="text-center text-muted mb-0">
                        Already have an account? <a href="signin.php" class="text-decoration-none fw-500">Sign In</a>
                    </p>
                </form>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="text-center mt-4">
            <p class="text-white-50 small">
                &copy; <?php echo date('Y'); ?> TSMHS Medical College. All rights reserved.
            </p>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Role card selection
            const roleCards = document.querySelectorAll('.role-card');
            roleCards.forEach(card => {
                card.addEventListener('click', function() {
                    roleCards.forEach(c => c.classList.remove('selected'));
                    this.classList.add('selected');
                    this.querySelector('input[type="radio"]').checked = true;
                });
            });
            
            // Password visibility toggle
            const togglePassword = document.getElementById('togglePassword');
            const password = document.getElementById('password');
            const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
            const confirmPassword = document.getElementById('confirmPassword');
            
            togglePassword.addEventListener('click', function() {
                const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
                password.setAttribute('type', type);
                this.querySelector('i').classList.toggle('fa-eye');
                this.querySelector('i').classList.toggle('fa-eye-slash');
            });
            
            toggleConfirmPassword.addEventListener('click', function() {
                const type = confirmPassword.getAttribute('type') === 'password' ? 'text' : 'password';
                confirmPassword.setAttribute('type', type);
                this.querySelector('i').classList.toggle('fa-eye');
                this.querySelector('i').classList.toggle('fa-eye-slash');
            });
            
            // Password strength checker
            password.addEventListener('input', function() {
                const value = this.value;
                let strength = 0;
                const strengthBar = document.getElementById('strengthBar');
                
                // Check requirements
                const reqLength = document.getElementById('req-length');
                const reqUpper = document.getElementById('req-upper');
                const reqLower = document.getElementById('req-lower');
                const reqNumber = document.getElementById('req-number');
                
                if (value.length >= 8) {
                    strength++;
                    reqLength.classList.add('valid');
                    reqLength.querySelector('i').className = 'fas fa-check me-2';
                } else {
                    reqLength.classList.remove('valid');
                    reqLength.querySelector('i').className = 'fas fa-circle me-2';
                    reqLength.querySelector('i').style.fontSize = '6px';
                }
                
                if (/[A-Z]/.test(value)) {
                    strength++;
                    reqUpper.classList.add('valid');
                    reqUpper.querySelector('i').className = 'fas fa-check me-2';
                } else {
                    reqUpper.classList.remove('valid');
                    reqUpper.querySelector('i').className = 'fas fa-circle me-2';
                    reqUpper.querySelector('i').style.fontSize = '6px';
                }
                
                if (/[a-z]/.test(value)) {
                    strength++;
                    reqLower.classList.add('valid');
                    reqLower.querySelector('i').className = 'fas fa-check me-2';
                } else {
                    reqLower.classList.remove('valid');
                    reqLower.querySelector('i').className = 'fas fa-circle me-2';
                    reqLower.querySelector('i').style.fontSize = '6px';
                }
                
                if (/[0-9]/.test(value)) {
                    strength++;
                    reqNumber.classList.add('valid');
                    reqNumber.querySelector('i').className = 'fas fa-check me-2';
                } else {
                    reqNumber.classList.remove('valid');
                    reqNumber.querySelector('i').className = 'fas fa-circle me-2';
                    reqNumber.querySelector('i').style.fontSize = '6px';
                }
                
                // Update strength bar
                strengthBar.className = 'password-strength-bar';
                if (strength === 1) strengthBar.classList.add('weak');
                else if (strength === 2) strengthBar.classList.add('fair');
                else if (strength === 3) strengthBar.classList.add('good');
                else if (strength === 4) strengthBar.classList.add('strong');
                
                // Check password match
                checkPasswordMatch();
            });
            
            // Password match checker
            confirmPassword.addEventListener('input', checkPasswordMatch);
            
            function checkPasswordMatch() {
                const passwordMatch = document.getElementById('passwordMatch');
                if (confirmPassword.value === '') {
                    passwordMatch.innerHTML = '';
                } else if (password.value === confirmPassword.value) {
                    passwordMatch.innerHTML = '<i class="fas fa-check text-success me-1"></i><span class="text-success">Passwords match</span>';
                } else {
                    passwordMatch.innerHTML = '<i class="fas fa-times text-danger me-1"></i><span class="text-danger">Passwords do not match</span>';
                }
            }
            
            // Form validation
            const form = document.getElementById('registerForm');
            form.addEventListener('submit', function(e) {
                let isValid = true;
                
                // Check password match before submit
                if (password.value !== confirmPassword.value) {
                    isValid = false;
                }
                
                // Check terms agreement
                const agreeTerms = document.getElementById('agreeTerms');
                if (!agreeTerms.checked) {
                    isValid = false;
                }
                
                if (!isValid) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>