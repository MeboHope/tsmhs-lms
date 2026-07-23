<?php
// admin/reset_password.php
session_start();

// ============================================
// AUTH FUNCTIONS
// ============================================
function isLoggedIn() { return isset($_SESSION['user_id']); }
function requireLogin() {
    if (!isLoggedIn()) { header("Location: signin.php"); exit(); }
}
function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: unauthorized.php"); exit();
    }
}
function getCurrentUser() {
    return [
        'id'         => $_SESSION['user_id'] ?? null,
        'username'   => $_SESSION['username'] ?? null,
        'email'      => $_SESSION['email'] ?? null,
        'first_name' => $_SESSION['first_name'] ?? null,
        'last_name'  => $_SESSION['last_name'] ?? null,
        'role'       => $_SESSION['role'] ?? null,
        'department' => $_SESSION['department'] ?? null
    ];
}

require_once 'database.php';
requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$currentUser = getCurrentUser();

// ============================================
// CSRF TOKEN
// ============================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ============================================
// ROLE & DISPLAY HELPERS
// ============================================
$roleLabels = [
    'student' => 'Student', 'instructor' => 'Instructor', 'admin' => 'Administrator',
    'exam_officer' => 'Exam Officer', 'accountant' => 'Accountant',
    'librarian' => 'Librarian', 'hod' => 'Head of Department'
];
$roleIcons = [
    'student' => 'user-graduate', 'instructor' => 'chalkboard-teacher', 'admin' => 'user-shield',
    'exam_officer' => 'file-alt', 'accountant' => 'calculator',
    'librarian' => 'book-reader', 'hod' => 'user-tie'
];
$roleColors = [
    'student' => 'success', 'instructor' => 'primary', 'admin' => 'danger',
    'exam_officer' => 'warning', 'accountant' => 'info',
    'librarian' => 'secondary', 'hod' => 'dark'
];

// ============================================
// GET TARGET USER
// ============================================
$targetId = (int)($_GET['id'] ?? 0);
if ($targetId <= 0) {
    header("Location: Userss.php");
    exit();
}

$targetUser = null;
$errors = [];
$success = '';
$newPasswordPlain = ''; // For display after reset

try {
    $stmt = $db->prepare("
        SELECT u.*, d.name AS department_name
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        WHERE u.id = ?
        LIMIT 1
    ");
    $stmt->execute([$targetId]);
    $targetUser = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Fetch target user error: " . $e->getMessage());
}

if (!$targetUser) {
    header("Location: Userss.php");
    exit();
}

// Prevent resetting own password through this page (use profile settings instead)
$isSelf = ((int)$targetId === (int)$currentUser['id']);

$pageTitle = "Reset Password - " . $targetUser['first_name'] . ' ' . $targetUser['last_name'];

// ============================================
// FORM PROCESSING
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die('Security error: Invalid request token.');
    }

    $action = $_POST['action'] ?? 'custom';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $forceChange = isset($_POST['force_change']) ? 1 : 0;
    $sendEmail = isset($_POST['send_email']);

    // ==========================================
    // HANDLE: Generate Random Password
    // ==========================================
    if ($action === 'generate') {
        $upper   = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lower   = 'abcdefghijklmnopqrstuvwxyz';
        $numbers = '0123456789';
        $special = '@$!%*?&';
        $all     = $upper . $lower . $numbers . $special;

        $password = '';
        $password .= $upper[random_int(0, strlen($upper) - 1)];
        $password .= $lower[random_int(0, strlen($lower) - 1)];
        $password .= $numbers[random_int(0, strlen($numbers) - 1)];
        $password .= $special[random_int(0, strlen($special) - 1)];

        for ($i = strlen($password); $i < 14; $i++) {
            $password .= $all[random_int(0, strlen($all) - 1)];
        }

        // Shuffle using Fisher-Yates
        $arr = str_split($password);
        for ($j = count($arr) - 1; $j > 0; $j--) {
            $k = random_int(0, $j);
            $temp = $arr[$j];
            $arr[$j] = $arr[$k];
            $arr[$k] = $temp;
        }
        $password = implode('', $arr);
        $confirmPassword = $password;
        $forceChange = 1; // Always force change for generated passwords

    } elseif ($action === 'custom') {
        // ==========================================
        // HANDLE: Custom Password
        // ==========================================
        if (empty($password)) {
            $errors['password'] = 'Password is required';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters';
        } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])/', $password)) {
            $errors['password'] = 'Must contain uppercase, lowercase, number and special character (@$!%*?&)';
        }

        if ($password !== $confirmPassword) {
            $errors['confirm_password'] = 'Passwords do not match';
        }
    }

    // ==========================================
    // UPDATE PASSWORD (if no errors)
    // ==========================================
    if (empty($errors)) {
        try {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $db->prepare("
                UPDATE users SET 
                    password = ?, 
                    must_change_password = ?,
                    failed_login_attempts = 0,
                    locked_until = NULL,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$hashedPassword, $forceChange, $targetId]);

            // ==========================================
            // LOG THE ACTION
            // ==========================================
            $logStmt = $db->prepare("
                INSERT INTO activity_log (user_id, action, description, model_type, model_id)
                VALUES (?, 'password_reset', ?, 'users', ?)
            ");
            $logDesc = 'Admin reset password for: ' . $targetUser['first_name'] . ' ' . $targetUser['last_name']
                . ' (' . $targetUser['username'] . ')'
                . ' | Method: ' . ($action === 'generate' ? 'Auto-generated' : 'Custom')
                . ' | Force change: ' . ($forceChange ? 'Yes' : 'No');
            $logStmt->execute([$currentUser['id'], $logDesc, $targetId]);

            // ==========================================
            // SEND EMAIL (if checkbox checked)
            // ==========================================
            $emailSent = false;
            if ($sendEmail) {
                try {
                    $roleDisplay = $roleLabels[$targetUser['role']] ?? ucfirst($targetUser['role']);
                    $isStudent = ($targetUser['role'] === 'student');
                    $idLabel = $isStudent ? 'Admission Number' : 'Employment Number';
                    $idValue = $isStudent
                        ? ($targetUser['admission_number'] ?? 'N/A')
                        : ($targetUser['employment_number'] ?? 'N/A');

                    $loginUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
                        . '://' . $_SERVER['HTTP_HOST']
                        . rtrim(dirname($_SERVER['REQUEST_URI']), '/\\')
                        . '/../signin.php';

                    $subject = "TSMHS LMS - Your Password Has Been Reset";

                    $body = '
                    <!DOCTYPE html>
                    <html>
                    <head><meta charset="UTF-8"></head>
                    <body style="font-family:Arial,sans-serif;background:#f4f6f9;margin:0;padding:20px;">
                        <div style="max-width:600px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.08);">
                            <div style="background:linear-gradient(135deg,#e65100,#ff8f00);padding:30px;text-align:center;">
                                <h1 style="color:#fff;margin:0;font-size:24px;">🔐 Password Reset</h1>
                                <p style="color:rgba(255,255,255,0.85);margin:5px 0 0;font-size:14px;">TSMHS Learning Management System</p>
                            </div>
                            <div style="padding:30px;">
                                <p style="font-size:16px;color:#333;">Hello <strong>' . htmlspecialchars($targetUser['first_name']) . '</strong>,</p>
                                <p style="font-size:14px;color:#555;">Your password has been reset by an administrator. Please use the new credentials below to log in.</p>
                                
                                <div style="background:#f0f7ff;border:1px solid #d0e3f7;border-radius:8px;padding:20px;margin:20px 0;">
                                    <table width="100%" cellpadding="8" cellspacing="0" style="border-collapse:collapse;">
                                        <tr style="border-bottom:1px solid #e0e0e0;">
                                            <td style="color:#666;font-weight:bold;font-size:13px;">Username</td>
                                            <td style="color:#333;font-size:14px;font-family:monospace;">' . htmlspecialchars($targetUser['username']) . '</td>
                                        </tr>
                                        <tr>
                                            <td style="color:#666;font-weight:bold;font-size:13px;">' . $idLabel . '</td>
                                            <td style="color:#333;font-size:14px;font-family:monospace;">' . htmlspecialchars($idValue) . '</td>
                                        </tr>
                                    </table>
                                </div>
                                
                                <div style="background:#fff3cd;border:1px solid #ffc107;border-radius:8px;padding:15px;margin:20px 0;text-align:center;">
                                    <p style="margin:0 0 10px;font-weight:bold;color:#856404;">🔑 Your New Password</p>
                                    <div style="font-family:monospace;font-size:18px;font-weight:bold;color:#856404;letter-spacing:2px;">' . htmlspecialchars($password) . '</div>
                                    ' . ($forceChange ? '<small style="color:#856404;display:block;margin-top:8px;">⚠️ You will be required to change this password on your next login.</small>' : '') . '
                                </div>
                                
                                <div style="text-align:center;margin:25px 0;">
                                    <a href="' . $loginUrl . '" style="display:inline-block;background:#e65100;color:#fff;padding:14px 40px;text-decoration:none;border-radius:8px;font-weight:bold;font-size:15px;">Login Now →</a>
                                </div>
                                
                                <div style="background:#f8d7da;border:1px solid #f5c6cb;border-radius:8px;padding:15px;margin:20px 0;">
                                    <p style="color:#721c24;margin:0;font-size:13px;"><strong>🔒 Security Notice:</strong> If you did not request this password reset, please contact the administrator immediately.</p>
                                </div>
                            </div>
                            <div style="background:#f8f9fa;padding:20px 30px;text-align:center;border-top:1px solid #e0e0e0;">
                                <p style="color:#999;font-size:12px;margin:2px 0;"><strong>TSMHS Learning Management System</strong></p>
                                <p style="color:#999;font-size:12px;margin:2px 0;">This is an automated email. Please do not reply.</p>
                            </div>
                        </div>
                    </body>
                    </html>';

                    $headers = [
                        'MIME-Version: 1.0',
                        'Content-type: text/html; charset=UTF-8',
                        'From: TSMHS LMS <noreply@tsmhs-lms.edu>',
                        'Reply-To: admin@tsmhs-lms.edu'
                    ];

                    $emailSent = @mail($targetUser['email'], $subject, $body, implode("\r\n", $headers));

                } catch (Exception $e) {
                    error_log("Password reset email failed: " . $e->getMessage());
                }
            }

            // Store the plain password temporarily for display
            $newPasswordPlain = $password;

            // Build success message
            $success = '✅ Password has been reset for ' . htmlspecialchars($targetUser['first_name'] . ' ' . $targetUser['last_name']) . '.';

            if ($forceChange) {
                $success .= ' User will be required to change password on next login.';
            }

            if ($sendEmail) {
                $success .= $emailSent
                    ? ' 📧 New credentials emailed to ' . htmlspecialchars($targetUser['email']) . '.'
                    : ' ⚠️ Email could not be sent — please share credentials manually.';
            }

        } catch (PDOException $e) {
            $errors['database'] = 'Failed to reset password. Please try again.';
            error_log("Password reset error: " . $e->getMessage());
        } catch (Exception $e) {
            $errors['database'] = 'An unexpected error occurred.';
            error_log("Password reset exception: " . $e->getMessage());
        }
    }
}

include 'sidebar.php';
?>
<?php include 'topbar.php'; ?>

<!-- ============================================ -->
<!-- MAIN CONTENT                                  -->
<!-- ============================================ -->
<div class="main-content">
    <div class="top-navbar">
        <div class="welcome-text">
            <h5>
                <i class="fas fa-key me-2"></i>Reset Password
                <a href="view_profile.php?id=<?= $targetId ?>" class="btn btn-sm btn-outline-secondary ms-3">
                    <i class="fas fa-eye me-1"></i>View Profile
                </a>
                <a href="edit_user.php?id=<?= $targetId ?>" class="btn btn-sm btn-outline-secondary ms-2">
                    <i class="fas fa-edit me-1"></i>Edit User
                </a>
                <a href="Userss.php" class="btn btn-sm btn-outline-secondary ms-2">
                    <i class="fas fa-arrow-left me-1"></i>Back
                </a>
            </h5>
            <span>Reset password for <?= htmlspecialchars($targetUser['first_name'] . ' ' . $targetUser['last_name']) ?></span>
        </div>
    </div>

    <div class="row">
        <!-- ============================== -->
        <!-- LEFT: FORM                      -->
        <!-- ============================== -->
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-key me-2"></i>Set New Password</h5>
                </div>
                <div class="card-body">

                    <!-- SUCCESS -->
                    <?php if (!empty($success)): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <i class="fas fa-check-circle me-2"></i>
                        <span><?= $success ?></span>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>

                    <!-- ✅ SHOW GENERATED PASSWORD (copy-friendly) -->
                    <?php if (!empty($newPasswordPlain)): ?>
                    <div class="alert alert-info d-flex align-items-center justify-content-between">
                        <div>
                            <i class="fas fa-clipboard me-2"></i>
                            <strong>New Password:</strong>
                            <code id="newPasswordDisplay" class="ms-2 fs-6"><?= htmlspecialchars($newPasswordPlain) ?></code>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-info" onclick="copyPassword()">
                            <i class="fas fa-copy me-1"></i>Copy
                        </button>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>

                    <!-- ERRORS -->
                    <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <strong><i class="fas fa-exclamation-triangle me-2"></i>Please fix the following:</strong>
                        <ul class="mb-0 mt-2">
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <?php endif; ?>

                    <?php if ($isSelf): ?>
                    <!-- SELF-RESET WARNING -->
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>You are resetting your own password.</strong>
                        Consider using your profile settings to change your password instead.
                    </div>
                    <?php endif; ?>

                    <!-- ========== OPTION 1: AUTO-GENERATE ========== -->
                    <div class="content-card border-primary mb-4">
                        <div class="card-header bg-primary bg-opacity-10">
                            <h6 class="mb-0 text-primary">
                                <i class="fas fa-magic me-2"></i>Option 1: Auto-Generate Password
                            </h6>
                        </div>
                        <div class="card-body">
                            <p class="text-muted small mb-3">
                                Generate a strong random password automatically. The user will be required to change it on their next login.
                            </p>
                            <form method="POST" action="reset_password.php?id=<?= $targetId ?>">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="generate">

                                <div class="form-check mb-3">
                                    <input type="checkbox" name="send_email" class="form-check-input" id="sendEmailGen" checked>
                                    <label class="form-check-label" for="sendEmailGen">
                                        <i class="fas fa-envelope me-1"></i>Email new credentials to user
                                    </label>
                                </div>

                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-magic me-2"></i>Generate & Reset Password
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- DIVIDER -->
                    <div class="d-flex align-items-center my-4">
                        <hr class="flex-grow-1">
                        <span class="px-3 text-muted small fw-bold">OR</span>
                        <hr class="flex-grow-1">
                    </div>

                    <!-- ========== OPTION 2: CUSTOM PASSWORD ========== -->
                    <div class="content-card border-secondary">
                        <div class="card-header bg-secondary bg-opacity-10">
                            <h6 class="mb-0">
                                <i class="fas fa-edit me-2"></i>Option 2: Set Custom Password
                            </h6>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="reset_password.php?id=<?= $targetId ?>" id="customPasswordForm">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="custom">

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">New Password <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-key"></i></span>
                                            <input type="password" name="password" id="password"
                                                   class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                                   placeholder="Enter strong password">
                                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('password')">
                                                <i class="fas fa-eye" id="eye_password"></i>
                                            </button>
                                        </div>
                                        <!-- Strength meter -->
                                        <div class="mt-2" id="password_strength_container" style="display:none;">
                                            <div class="progress" style="height:6px;">
                                                <div class="progress-bar" id="password_strength_bar" role="progressbar" style="width:0%"></div>
                                            </div>
                                            <small id="password_strength_text" class="form-text"></small>
                                        </div>
                                        <!-- Requirements -->
                                        <div id="password_requirements" class="mt-1" style="display:none;">
                                            <small class="d-block" id="req_length"><i class="fas fa-times text-danger"></i> At least 8 characters</small>
                                            <small class="d-block" id="req_upper"><i class="fas fa-times text-danger"></i> One uppercase letter</small>
                                            <small class="d-block" id="req_lower"><i class="fas fa-times text-danger"></i> One lowercase letter</small>
                                            <small class="d-block" id="req_number"><i class="fas fa-times text-danger"></i> One number</small>
                                            <small class="d-block" id="req_special"><i class="fas fa-times text-danger"></i> One special character (@$!%*?&)</small>
                                        </div>
                                        <?php if (isset($errors['password'])): ?>
                                        <div class="text-danger small mt-1"><?= htmlspecialchars($errors['password']) ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-check-double"></i></span>
                                            <input type="password" name="confirm_password" id="confirm_password"
                                                   class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                                                   placeholder="Confirm password">
                                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm_password')">
                                                <i class="fas fa-eye" id="eye_confirm"></i>
                                            </button>
                                        </div>
                                        <small id="match_feedback" class="form-text"></small>
                                        <?php if (isset($errors['confirm_password'])): ?>
                                        <div class="text-danger small mt-1"><?= htmlspecialchars($errors['confirm_password']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="generatePassword()">
                                        <i class="fas fa-key me-1"></i>Auto-fill Strong Password
                                    </button>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <div class="form-check form-switch">
                                            <input type="checkbox" name="force_change" class="form-check-input" id="forceChange"
                                                   value="1" checked>
                                            <label class="form-check-label" for="forceChange">
                                                <i class="fas fa-exclamation-circle text-warning me-1"></i>
                                                Force password change on next login
                                            </label>
                                        </div>
                                        <small class="text-muted">Recommended for security.</small>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <div class="form-check form-switch">
                                            <input type="checkbox" name="send_email" class="form-check-input" id="sendEmailCustom" checked>
                                            <label class="form-check-label" for="sendEmailCustom">
                                                <i class="fas fa-envelope text-primary me-1"></i>
                                                Email new credentials to user
                                            </label>
                                        </div>
                                        <small class="text-muted">Send to: <?= htmlspecialchars($targetUser['email']) ?></small>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-warning btn-lg">
                                    <i class="fas fa-key me-2"></i>Reset Password
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================== -->
        <!-- RIGHT: SIDEBAR                  -->
        <!-- ============================== -->
        <div class="col-lg-4">

            <!-- Target User Card -->
            <div class="content-card mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-user me-2"></i>Target User</h6>
                </div>
                <div class="card-body text-center">
                    <!-- Avatar -->
                    <div class="rounded-circle mx-auto d-flex align-items-center justify-content-center mb-3"
                         style="width:80px;height:80px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;font-size:1.5rem;font-weight:bold;">
                        <?= strtoupper(substr($targetUser['first_name'], 0, 1) . substr($targetUser['last_name'], 0, 1)) ?>
                    </div>

                    <h6 class="mb-1"><?= htmlspecialchars($targetUser['first_name'] . ' ' . $targetUser['last_name']) ?></h6>
                    <p class="text-muted small mb-2">@<?= htmlspecialchars($targetUser['username']) ?></p>

                    <span class="badge bg-<?= $roleColors[$targetUser['role']] ?? 'secondary' ?> px-3 py-2 mb-2">
                        <i class="fas fa-<?= $roleIcons[$targetUser['role']] ?? 'user' ?> me-1"></i>
                        <?= $roleLabels[$targetUser['role']] ?? ucfirst($targetUser['role']) ?>
                    </span>

                    <!-- Smart ID -->
                    <?php
                    $tIsStudent = ($targetUser['role'] === 'student');
                    $tIdValue = $tIsStudent
                        ? ($targetUser['admission_number'] ?? null)
                        : ($targetUser['employment_number'] ?? null);
                    ?>
                    <?php if ($tIdValue): ?>
                    <div class="mt-2">
                        <small class="text-muted"><?= $tIsStudent ? 'Admission' : 'Employment' ?>:</small>
                        <code><?= htmlspecialchars($tIdValue) ?></code>
                    </div>
                    <?php endif; ?>

                    <div class="mt-2">
                        <small class="text-muted">Email:</small>
                        <span class="small"><?= htmlspecialchars($targetUser['email']) ?></span>
                    </div>

                    <div class="mt-2">
                        <small class="text-muted">Department:</small>
                        <span class="small"><?= htmlspecialchars($targetUser['department_name'] ?? $targetUser['department'] ?? 'N/A') ?></span>
                    </div>
                </div>
            </div>

            <!-- Password Status -->
            <div class="content-card mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-shield-alt me-2"></i>Password Status</h6>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <small class="text-muted">Must Change Password</small>
                            <?php if (($targetUser['must_change_password'] ?? 0) == 1): ?>
                                <span class="badge bg-warning">Yes</span>
                            <?php else: ?>
                                <span class="badge bg-success">No</span>
                            <?php endif; ?>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <small class="text-muted">Failed Attempts</small>
                            <?php
                            $failed = $targetUser['failed_login_attempts'] ?? 0;
                            $failedColor = $failed >= 5 ? 'danger' : ($failed >= 3 ? 'warning' : 'success');
                            ?>
                            <span class="badge bg-<?= $failedColor ?>"><?= $failed ?></span>
                        </div>
                        <?php if (!empty($targetUser['locked_until'])): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <small class="text-muted">Locked Until</small>
                            <span class="small text-danger"><?= date('M d, Y h:i A', strtotime($targetUser['locked_until'])) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <small class="text-muted">Account Status</small>
                            <?php
                            $accColors = ['active'=>'success','pending'=>'warning','suspended'=>'danger','rejected'=>'dark'];
                            $accColor = $accColors[$targetUser['account_status'] ?? 'pending'] ?? 'secondary';
                            ?>
                            <span class="badge bg-<?= $accColor ?>"><?= ucfirst($targetUser['account_status'] ?? 'pending') ?></span>
                        </div>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <small class="text-muted">2FA Enabled</small>
                            <?php if (($targetUser['two_factor_enabled'] ?? 0) == 1): ?>
                                <span class="badge bg-success">Yes</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">No</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Security Tips -->
            <div class="content-card">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-lightbulb me-2"></i>Security Tips</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <small class="text-muted">
                            <i class="fas fa-check text-success me-1"></i>
                            <strong>Auto-generate</strong> is the most secure option
                        </small>
                    </div>
                    <div class="mb-3">
                        <small class="text-muted">
                            <i class="fas fa-check text-success me-1"></i>
                            Always enable <strong>Force password change</strong>
                        </small>
                    </div>
                    <div class="mb-3">
                        <small class="text-muted">
                            <i class="fas fa-check text-success me-1"></i>
                            <strong>Email credentials</strong> so only the user sees the password
                        </small>
                    </div>
                    <div>
                        <small class="text-muted">
                            <i class="fas fa-check text-success me-1"></i>
                            Resetting clears <strong>failed login attempts</strong> and <strong>unlocks</strong> the account
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- CSS                                           -->
<!-- ============================================ -->
<style>
    .content-card {
        background: #fff;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        border: 1px solid #e9ecef;
        overflow: hidden;
    }
    .content-card .card-header {
        background: none;
        border-bottom: 1px solid #e9ecef;
        padding: 16px 20px;
    }
    .content-card .card-body { padding: 20px; }
    .list-group-item {
        border-left: none;
        border-right: none;
        padding: 10px 20px;
    }
    .list-group-item:first-child { border-top: none; }
    .border-primary { border-color: #0d6efd !important; }
    .border-secondary { border-color: #6c757d !important; }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT                                    -->
<!-- ============================================ -->
<script>
// ============================================
// PASSWORD VISIBILITY TOGGLE
// ============================================
function togglePassword(fieldId) {
    var field = document.getElementById(fieldId);
    var iconId = (fieldId === 'password') ? 'eye_password' : 'eye_confirm';
    var icon = document.getElementById(iconId);
    if (!field) return;
    if (field.type === 'password') {
        field.type = 'text';
        if (icon) { icon.classList.remove('fa-eye'); icon.classList.add('fa-eye-slash'); }
    } else {
        field.type = 'password';
        if (icon) { icon.classList.remove('fa-eye-slash'); icon.classList.add('fa-eye'); }
    }
}

// ============================================
// PASSWORD STRENGTH (real-time)
// ============================================
document.getElementById('password').addEventListener('input', function() {
    var pwd = this.value;
    var container = document.getElementById('password_strength_container');
    var bar = document.getElementById('password_strength_bar');
    var text = document.getElementById('password_strength_text');
    var reqs = document.getElementById('password_requirements');

    if (pwd.length === 0) {
        if (container) container.style.display = 'none';
        if (reqs) reqs.style.display = 'none';
        return;
    }

    var checks = {
        length: pwd.length >= 8,
        upper: /[A-Z]/.test(pwd),
        lower: /[a-z]/.test(pwd),
        number: /[0-9]/.test(pwd),
        special: /[@$!%*?&]/.test(pwd)
    };

    if (reqs) {
        reqs.style.display = 'block';
        var labels = {
            length: 'At least 8 characters', upper: 'One uppercase letter',
            lower: 'One lowercase letter', number: 'One number',
            special: 'One special character (@$!%*?&)'
        };
        Object.keys(checks).forEach(function(key) {
            var el = document.getElementById('req_' + key);
            if (el) {
                el.innerHTML = (checks[key]
                    ? '<i class="fas fa-check text-success"></i>'
                    : '<i class="fas fa-times text-danger"></i>') + ' ' + labels[key];
                el.className = 'd-block ' + (checks[key] ? 'text-success' : 'text-muted');
            }
        });
    }

    if (container && bar) {
        container.style.display = 'block';
        var score = Object.values(checks).filter(Boolean).length;
        var levels = [
            {min:0,max:1,label:'Very Weak',color:'danger',width:'20%'},
            {min:2,max:2,label:'Weak',color:'warning',width:'40%'},
            {min:3,max:3,label:'Fair',color:'info',width:'60%'},
            {min:4,max:4,label:'Strong',color:'primary',width:'80%'},
            {min:5,max:5,label:'Very Strong',color:'success',width:'100%'}
        ];
        var level = levels.find(function(l) { return score >= l.min && score <= l.max; });
        bar.style.width = level.width;
        bar.className = 'progress-bar bg-' + level.color;
        if (text) { text.textContent = level.label; text.className = 'form-text text-' + level.color; }
    }

    var cf = document.getElementById('confirm_password');
    if (cf && cf.value.length > 0) checkPasswordMatch();
});

// ============================================
// PASSWORD MATCH
// ============================================
function checkPasswordMatch() {
    var p = document.getElementById('password').value;
    var c = document.getElementById('confirm_password').value;
    var f = document.getElementById('match_feedback');
    if (!f) return;
    if (c.length === 0) { f.innerHTML = ''; return; }
    if (p === c) {
        f.innerHTML = '<i class="fas fa-check-circle text-success"></i> Passwords match';
        f.className = 'form-text text-success';
    } else {
        f.innerHTML = '<i class="fas fa-times-circle text-danger"></i> Passwords do not match';
        f.className = 'form-text text-danger';
    }
}
document.getElementById('confirm_password').addEventListener('input', checkPasswordMatch);

// ============================================
// GENERATE PASSWORD (client-side preview)
// ============================================
function generatePassword() {
    var upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    var lower = 'abcdefghijklmnopqrstuvwxyz';
    var numbers = '0123456789';
    var special = '@$!%*?&';
    var all = upper + lower + numbers + special;

    var pwd = '';
    pwd += upper[Math.floor(Math.random() * upper.length)];
    pwd += lower[Math.floor(Math.random() * lower.length)];
    pwd += numbers[Math.floor(Math.random() * numbers.length)];
    pwd += special[Math.floor(Math.random() * special.length)];

    for (var i = pwd.length; i < 14; i++) {
        pwd += all[Math.floor(Math.random() * all.length)];
    }

    // Fisher-Yates shuffle
    var arr = pwd.split('');
    for (var j = arr.length - 1; j > 0; j--) {
        var k = Math.floor(Math.random() * (j + 1));
        var temp = arr[j]; arr[j] = arr[k]; arr[k] = temp;
    }
    pwd = arr.join('');

    document.getElementById('password').value = pwd;
    document.getElementById('confirm_password').value = pwd;

    // Show passwords
    document.getElementById('password').type = 'text';
    document.getElementById('confirm_password').type = 'text';
    document.getElementById('eye_password').classList.replace('fa-eye', 'fa-eye-slash');
    document.getElementById('eye_confirm').classList.replace('fa-eye', 'fa-eye-slash');

    // Trigger strength check
    document.getElementById('password').dispatchEvent(new Event('input'));
}

// ============================================
// COPY PASSWORD TO CLIPBOARD
// ============================================
function copyPassword() {
    var el = document.getElementById('newPasswordDisplay');
    if (!el) return;

    var text = el.textContent || el.innerText;

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function() {
            showCopySuccess();
        }).catch(function() {
            fallbackCopy(text);
        });
    } else {
        fallbackCopy(text);
    }
}

function fallbackCopy(text) {
    var textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    try {
        document.execCommand('copy');
        showCopySuccess();
    } catch (e) {
        alert('Copy failed. Please select and copy the password manually.');
    }
    document.body.removeChild(textarea);
}

function showCopySuccess() {
    var btn = document.querySelector('[onclick="copyPassword()"]');
    if (btn) {
        var originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-check me-1"></i>Copied!';
        btn.classList.remove('btn-outline-info');
        btn.classList.add('btn-success');
        setTimeout(function() {
            btn.innerHTML = originalHtml;
            btn.classList.remove('btn-success');
            btn.classList.add('btn-outline-info');
        }, 2000);
    }
}
</script>

<?php include '../includes/footer.php'; ?>