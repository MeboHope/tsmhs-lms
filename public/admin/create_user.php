<?php
// admin/create_user.php
session_start();

// === AUTHENTICATION & AUTHORIZATION ===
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

require_once '..database.php';
require_once '../includes/EmailHelper.php';

requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

// === CSRF TOKEN ===
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// === FETCH PROGRAMS FOR DROPDOWN ===
$programs = [];
try {
    $stmt = $db->query("SELECT id, name, code FROM programs ORDER BY name");
    $programs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Failed to fetch programs: " . $e->getMessage());
}

// === FORM DATA & VALIDATION ===
$errors = [];
$success = '';
$formData = [
    'username' => '',
    'email' => '',
    'first_name' => '',
    'last_name' => '',
    'id_number' => '',
    'role' => 'student',
    'department' => '',
    'program_id' => '',
    'gender' => 'male'
];

$departments = [
    'Administration' => 'Administration',
    'POTT' => 'Pharmacy & Operating Theatre Technology (POTT)',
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

$availableRoles = [
    'student' => 'Student',
    'instructor' => 'Instructor',
    'admin' => 'Administrator',
    'exam_officer' => 'Exam Officer',
    'accountant' => 'Accountant',
    'librarian' => 'Librarian',
    'hod' => 'HOD'
];

// === POST HANDLING ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Validation
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        die('CSRF validation failed');
    }
    
    // Regenerate CSRF token
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    
    // Collect form data
    $formData['username'] = trim($_POST['username'] ?? '');
    $formData['email'] = trim($_POST['email'] ?? '');
    $formData['first_name'] = trim($_POST['first_name'] ?? '');
    $formData['last_name'] = trim($_POST['last_name'] ?? '');
    $formData['id_number'] = trim($_POST['id_number'] ?? '');
    $formData['role'] = $_POST['role'] ?? 'student';
    $formData['department'] = $_POST['department'] ?? '';
    $formData['program_id'] = $_POST['program_id'] ?? '';
    $formData['gender'] = $_POST['gender'] ?? 'male';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $sendEmail = isset($_POST['send_email']);
    
    // Validation
    if (empty($formData['username'])) {
        $errors['username'] = 'Username is required';
    } elseif (strlen($formData['username']) < 3) {
        $errors['username'] = 'Username must be at least 3 characters';
    } else {
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$formData['username']]);
        if ($stmt->rowCount() > 0) {
            $errors['username'] = 'Username already taken';
        }
    }
    
    if (empty($formData['email'])) {
        $errors['email'] = 'Email is required';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address';
    } else {
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$formData['email']]);
        if ($stmt->rowCount() > 0) {
            $errors['email'] = 'Email already registered';
        }
    }
    
    if (empty($formData['first_name'])) $errors['first_name'] = 'First name is required';
    if (empty($formData['last_name'])) $errors['last_name'] = 'Last name is required';
    if (empty($formData['department'])) $errors['department'] = 'Please select a department';
    if (!array_key_exists($formData['role'], $availableRoles)) $errors['role'] = 'Invalid role selected';
    
    // Role-based ID validation
    if (empty($formData['id_number'])) {
        $errors['id_number'] = ($formData['role'] === 'student') 
            ? 'Admission Number is required' 
            : 'Employment Number is required';
    }
    
    // Program validation for students
    if ($formData['role'] === 'student' && empty($formData['program_id'])) {
        $errors['program_id'] = 'Please select a program for the student';
    }
    
    // Password validation
    if (empty($password)) {
        $errors['password'] = 'Password is required';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters';
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/', $password)) {
        $errors['password'] = 'Password must contain uppercase, lowercase, number and special character (@$!%*?&)';
    }
    
    if ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match';
    }
    
    // Create user if no errors
    if (empty($errors)) {
        try {
            // Hash password
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            
            // Determine ID numbers
            $admissionNumber = ($formData['role'] === 'student') ? $formData['id_number'] : null;
            $employmentNumber = ($formData['role'] !== 'student') ? $formData['id_number'] : null;
            
            // Program ID (only for students)
            $programId = ($formData['role'] === 'student' && !empty($formData['program_id'])) 
                ? (int)$formData['program_id'] 
                : null;
            
            // Call stored procedure with 12 parameters
            $stmt = $db->prepare("CALL sp_admin_create_user(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $user['id'],              // p_created_by
                $formData['username'],    // p_username
                $formData['email'],       // p_email
                $hashedPassword,          // p_password (HASHED)
                $formData['first_name'],  // p_first_name
                $formData['last_name'],   // p_last_name
                $admissionNumber,         // p_admission_number
                $employmentNumber,        // p_employment_number
                $formData['role'],        // p_role
                $formData['department'],  // p_department
                $programId,               // p_program_id
                $formData['gender']       // p_gender
            ]);
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor(); // IMPORTANT for stored procedures
            
            $newUserId = $result['new_user_id'] ?? null;
            $success = 'User created successfully! User ID: ' . $newUserId;
            
            // Send email if requested
            if ($sendEmail && $newUserId) {
                $emailSent = EmailHelper::sendUserCredentials(
                    $formData['email'],
                    $formData['username'],
                    $password, // Plain text password for email
                    $formData['first_name']
                );
                
                if ($emailSent) {
                    $success .= ' Login credentials sent to email.';
                } else {
                    $success .= ' Note: Failed to send email. Please inform the user manually.';
                }
            }
            
            // Reset form
            $formData = [
                'username' => '', 'email' => '', 'first_name' => '', 'last_name' => '',
                'id_number' => '', 'role' => 'student', 'department' => '', 
                'program_id' => '', 'gender' => 'male'
            ];
            
        } catch (PDOException $e) {
            $errorMsg = $e->getMessage();
            
            // Parse SP error messages
            if (strpos($errorMsg, 'Admission Number already exists') !== false) {
                $errors['id_number'] = 'This Admission Number is already registered';
            } elseif (strpos($errorMsg, 'Employment Number already exists') !== false) {
                $errors['id_number'] = 'This Employment Number is already registered';
            } elseif (strpos($errorMsg, 'Only active administrators') !== false) {
                $errors['database'] = 'Unauthorized: Only active admins can create users';
            } else {
                $errors['database'] = 'Failed to create user: ' . $errorMsg;
            }
            
            error_log("User creation error: " . $e->getMessage());
        }
    }
}
?>

<?php include 'sidebar.php'; ?>
<?php include 'topbar.php'; ?>

<!-- Main Content -->
<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text">
            <h5><i class="fas fa-user-plus me-2"></i>Add New User</h5>
            <span>Create a new user account</span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <a href="users.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left me-2"></i>Back to Users
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-user-plus me-2"></i>User Information</h5>
                </div>
                <div class="card-body">

                    <?php if (!empty($success)): ?>
                    <div class="alert alert-success d-flex align-items-center">
                        <i class="fas fa-check-circle me-2"></i> <?= $success ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <!-- CSRF Token -->
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        
                        <!-- Role Selection -->
                        <div class="mb-4">
                            <label class="form-label fw-500">User Role <span class="text-danger">*</span></label>
                            <div class="row g-3">
                                <?php foreach ($availableRoles as $roleKey => $roleLabel): ?>
                                <div class="col-md-4">
                                    <div class="form-check role-check-card p-3 rounded border <?= $formData['role'] === $roleKey ? 'border-primary bg-light' : ''; ?>">
                                        <input class="form-check-input" type="radio" name="role" id="role_<?= $roleKey ?>" 
                                            value="<?= $roleKey ?>" <?= $formData['role'] === $roleKey ? 'checked' : ''; ?> onchange="updateFormFields()">
                                        <label class="form-check-label d-flex align-items-center gap-2" for="role_<?= $roleKey ?>">
                                            <i class="fas fa-<?= $roleKey === 'student' ? 'user-graduate' : ($roleKey === 'instructor' ? 'chalkboard-teacher' : 'user-shield') ?> text-primary"></i>
                                            <?= $roleLabel ?>
                                        </label>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- ID Number Field -->
                        <div class="mb-3">
                            <label id="id_label" class="form-label">Admission Number <span class="text-danger">*</span></label>
                            <input type="text" name="id_number" id="id_number" 
                                   class="form-control <?= isset($errors['id_number']) ? 'is-invalid' : '' ?>" 
                                   value="<?= htmlspecialchars($formData['id_number']) ?>" 
                                   placeholder="Select role first">
                            <?php if (isset($errors['id_number'])): ?>
                                <div class="invalid-feedback"><?= $errors['id_number'] ?></div>
                            <?php endif; ?>
                        </div>

                        <!-- Program Field (Students Only) -->
                        <div class="mb-3 <?= $formData['role'] !== 'student' ? 'd-none' : '' ?>" id="program_field">
                            <label class="form-label">Program <span class="text-danger">*</span></label>
                            <select name="program_id" id="program_id" class="form-select <?= isset($errors['program_id']) ? 'is-invalid' : '' ?>">
                                <option value="">-- Select Program --</option>
                                <?php foreach ($programs as $prog): ?>
                                <option value="<?= $prog['id'] ?>" <?= $formData['program_id'] == $prog['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($prog['name']) ?> (<?= htmlspecialchars($prog['code']) ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['program_id'])): ?>
                                <div class="invalid-feedback"><?= $errors['program_id'] ?></div>
                            <?php endif; ?>
                        </div>

                        <!-- Personal Information -->
                        <h6 class="text-primary mb-3"><i class="fas fa-user me-2"></i>Personal Information</h6>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">First Name <span class="text-danger">*</span></label>
                                <input type="text" name="first_name" class="form-control <?= isset($errors['first_name']) ? 'is-invalid' : '' ?>" 
                                    value="<?= htmlspecialchars($formData['first_name']) ?>" placeholder="Enter first name">
                                <?php if (isset($errors['first_name'])): ?>
                                <div class="invalid-feedback"><?= $errors['first_name'] ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Last Name <span class="text-danger">*</span></label>
                                <input type="text" name="last_name" class="form-control <?= isset($errors['last_name']) ? 'is-invalid' : '' ?>" 
                                    value="<?= htmlspecialchars($formData['last_name']) ?>" placeholder="Enter last name">
                                <?php if (isset($errors['last_name'])): ?>
                                <div class="invalid-feedback"><?= $errors['last_name'] ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Username <span class="text-danger">*</span></label>
                                <input type="text" name="username" class="form-control <?= isset($errors['username']) ? 'is-invalid' : '' ?>" 
                                    value="<?= htmlspecialchars($formData['username']) ?>" placeholder="Enter username">
                                <?php if (isset($errors['username'])): ?>
                                <div class="invalid-feedback"><?= $errors['username'] ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" 
                                    value="<?= htmlspecialchars($formData['email']) ?>" placeholder="Enter email address">
                                <?php if (isset($errors['email'])): ?>
                                <div class="invalid-feedback"><?= $errors['email'] ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Department & Gender -->
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Department <span class="text-danger">*</span></label>
                                <select name="department" class="form-select <?= isset($errors['department']) ? 'is-invalid' : ''; ?>">
                                    <option value="">-- Select Department --</option>
                                    <?php foreach ($departments as $key => $value): ?>
                                    <option value="<?= htmlspecialchars($key) ?>" <?= $formData['department'] === $key ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($value) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['department'])): ?>
                                <div class="invalid-feedback"><?= $errors['department'] ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Gender</label>
                                <select name="gender" class="form-select">
                                    <option value="male" <?= $formData['gender'] === 'male' ? 'selected' : '' ?>>Male</option>
                                    <option value="female" <?= $formData['gender'] === 'female' ? 'selected' : '' ?>>Female</option>
                                    <option value="other" <?= $formData['gender'] === 'other' ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Security Information -->
                        <h6 class="text-primary mb-3"><i class="fas fa-lock me-2"></i>Security Information</h6>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" name="password" id="password" 
                                           class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" 
                                           placeholder="Enter strong password">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('password')">
                                        <i class="fas fa-eye" id="eye_password"></i>
                                    </button>
                                </div>
                                <small id="password_feedback" class="form-text"></small>
                                <?php if (isset($errors['password'])): ?>
                                <div class="text-danger small mt-1"><?= $errors['password'] ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" name="confirm_password" id="confirm_password" 
                                           class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>" 
                                           placeholder="Confirm password">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm_password')">
                                        <i class="fas fa-eye" id="eye_confirm_password"></i>
                                    </button>
                                </div>
                                <?php if (isset($errors['confirm_password'])): ?>
                                <div class="text-danger small mt-1"><?= $errors['confirm_password'] ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="generatePassword()">
                                <i class="fas fa-key me-1"></i>Generate Strong Password
                            </button>
                        </div>

                        <hr class="my-4">

                        <!-- Options -->
                        <h6 class="text-primary mb-3"><i class="fas fa-cog me-2"></i>Options</h6>
                        
                        <div class="form-check mb-3">
                            <input type="checkbox" name="send_email" class="form-check-input" id="sendEmail" checked>
                            <label class="form-check-label" for="sendEmail">
                                Send login credentials to user's email
                            </label>
                        </div>
                        
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-user-plus me-2"></i>Create User
                            </button>
                            <button type="reset" class="btn btn-secondary">
                                <i class="fas fa-redo me-2"></i>Reset Form
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Sidebar -->
        <div class="col-lg-4">
            <div class="content-card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-info-circle me-2"></i>Quick Guide</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <h6 class="text-primary"><i class="fas fa-user-graduate me-2"></i>Student</h6>
                        <p class="small text-muted mb-0">Requires Admission Number and Program selection.</p>
                    </div>
                    <div class="mb-3">
                        <h6 class="text-primary"><i class="fas fa-chalkboard-teacher me-2"></i>Staff</h6>
                        <p class="small text-muted mb-0">Requires Employment Number. Program not needed.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Update form fields based on role
function updateFormFields() {
    const role = document.querySelector('input[name="role"]:checked').value;
    const idLabel = document.getElementById('id_label');
    const idInput = document.getElementById('id_number');
    const programField = document.getElementById('program_field');
    
    // Update ID field
    if (role === 'student') {
        idLabel.innerHTML = 'Admission Number <span class="text-danger">*</span>';
        idInput.placeholder = 'e.g. TSMHS/2026/045';
        programField.classList.remove('d-none');
    } else {
        idLabel.innerHTML = 'Employment Number <span class="text-danger">*</span>';
        idInput.placeholder = 'e.g. EMP/2025/012';
        programField.classList.add('d-none');
    }
    
    // Update card styling
    document.querySelectorAll('.role-check-card').forEach(card => {
        card.classList.remove('border-primary', 'bg-light');
    });
    const selectedCard = document.querySelector(`#role_${role}`)?.closest('.role-check-card');
    if (selectedCard) {
        selectedCard.classList.add('border-primary', 'bg-light');
    }
}

// Toggle password visibility
function togglePassword(fieldId) {
    const field = document.getElementById(fieldId);
    const icon = document.getElementById('eye_' + fieldId);
    
    if (field.type === "password") {
        field.type = "text";
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        field.type = "password";
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

// Generate strong password
function generatePassword() {
    const chars = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789@$!%*?&";
    const length = 12;
    const array = new Uint32Array(length);
    crypto.getRandomValues(array);
    
    let password = "";
    for (let i = 0; i < length; i++) {
        password += chars.charAt(array[i] % chars.length);
    }
    
    document.getElementById('password').value = password;
    document.getElementById('confirm_password').value = password;
    
    const feedback = document.getElementById('password_feedback');
    feedback.innerHTML = '<span class="text-success">Strong password generated ✓</span>';
    
    navigator.clipboard.writeText(password);
}

// Password strength feedback
document.getElementById('password')?.addEventListener('input', function() {
    const pwd = this.value;
    const feedback = document.getElementById('password_feedback');
    
    if (pwd.length === 0) {
        feedback.innerHTML = '';
        return;
    }
    
    const regex = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/;
    if (regex.test(pwd)) {
        feedback.innerHTML = '<span class="text-success">Strong password ✓</span>';
    } else {
        feedback.innerHTML = '<span class="text-danger">Must contain uppercase, lowercase, number & special character</span>';
    }
});

// Initialize
document.addEventListener('DOMContentLoaded', updateFormFields);
</script>

<?php include '../includes/footer.php'; ?>