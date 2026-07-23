<?php
include "header.php";
$conn = new mysqli("localhost", "root", "", "tsmhs_lms");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
if($_POST){
    $stmt = $conn->prepare("INSERT INTO users(username,email,password,first_name,last_name,role,department) VALUES(?,?,?,?,?,?,?)");
    $stmt->bind_param("sssssss", $_POST['username'], $_POST['email'], password_hash($_POST['password'], PASSWORD_BCRYPT), $_POST['first_name'], $_POST['last_name'], $_POST['role'], $_POST['department']);
    $stmt->execute();
    header("Location: users.php");
}
?>
<!DOCTYPE html>
<html>
<head><title>Add User</title></head>
<body>
<h2>Add User</h2>
<form method="POST" class="row g-3">
<div class="col-md-6">
<input name="username" class="form-control" placeholder="Username" required>
</div>
<div class="col-md-6">
<input name="email" type="email" class="form-control" placeholder="Email" required>
</div>
<div class="col-md-6">
<input name="password" type="password" class="form-control" placeholder="Password" required>
</div>
<div class="col-md-6">
<select name="role" class="form-select">
<option value="student">Student</option>
<option value="instructor">Instructor</option>
<option value="admin">Admin</option>
</select>
</div>
<div class="col-12">
<button type="submit" class="btn btn-success">Save</button>
</div>
</form>
<button type="submit">Add User</button>
</form>
</body>
</html>

<?php include 'footer.php'; ?>






<?php
// admin/add_user.php - Add New User (Admin Only)
$pageTitle = "Add New User - TSMHS LMS";
session_start();

// Enable detailed error display for development ONLY (REMOVE IN PRODUCTION)
ini_set('display_errors', 0); // Set to 0 in production for security
ini_set('display_startup_errors', 0);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

require __DIR__ . '/../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// ============================================
// AUTH FUNCTIONS
// ============================================
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: ../unauthorized.php");
        exit();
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

// ============================================
// BOOTSTRAP
// ============================================
require_once '../database.php';
requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();

$errors = [];
$success = '';
$formData = [
    'username'      => '',
    'email'         => '',
    'first_name'    => '',
    'last_name'     => '',
    'id_number'     => '',
    'role'          => 'student',
    'department_id' => '',
    'program_id'    => '',
    'gender'        => 'male',
    'phone'         => ''
];

// ============================================
// CSRF TOKEN
// ============================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ============================================
// FETCH DEPARTMENTS FROM DATABASE
// ============================================
$departments = [];
try {
    $deptStmt = $db->query("SELECT id, name, code FROM departments ORDER BY name");
    while ($row = $deptStmt->fetch(PDO::FETCH_ASSOC)) {
        $departments[$row['id']] = $row['name'];
    }
} catch (PDOException $e) {
    error_log("Failed to load departments: " . $e->getMessage());
}

// ============================================
// FETCH PROGRAMMES FROM DATABASE
// ============================================
$programs = [];
try {
    $progStmt = $db->query("
        SELECT p.id, p.title, p.code, p.duration_years, d.name AS dept_name
        FROM programmes p
        JOIN departments d ON p.department_id = d.id AND p.status = 'active'
        ORDER BY d.name, p.title
    ");
    while ($row = $progStmt->fetch(PDO::FETCH_ASSOC)) {
        $programs[(int)$row['id']] = [
            'title'     => $row['title'],
            'code'      => $row['code'],
            'dept_name' => $row['dept_name'],
            'duration'  => $row['duration_years'],
            'label'     => $row['title'] . ' (' . $row['dept_name'] . ')'
        ];
    }
} catch (PDOException $e) {
    error_log("Failed to load programmes: " . $e->getMessage());
}

// ============================================
// AVAILABLE ROLES (ALIGNED WITH DB ENUMS)
// IMPORTANT: Keys must match DB ENUM values exactly (HoD, Exams, Accounts)
// ============================================
$availableRoles = [
    'student'      => 'Student',
    'instructor'   => 'Instructor',
    'admin'        => 'Administrator',
    'HoD'          => 'Head of Department',
    'Exams'        => 'Exam Officer',
    'Accounts'     => 'Accountant',
    'Librarian'    => 'Librarian',
];

// Role icons mapping
$roleIcons = [
    'student'      => 'user-graduate',
    'instructor'   => 'chalkboard-teacher',
    'admin'        => 'user-shield',
    'HoD'          => 'user-tie',
    'Exams'        => 'file-alt',
    'Accounts'     => 'calculator',
    'Librarian'    => 'book-reader'
];

// Role colors mapping
$roleColors = [
    'student'      => 'success',
    'instructor'   => 'primary',
    'admin'        => 'danger',
    'HoD'          => 'dark',
    'Exams'        => 'warning',
    'Accounts'     => 'info',
    'Librarian'    => 'secondary'
];

// Role descriptions mapping
$roleDescriptions = [
    'student'      => ['icon' => 'user-graduate',      'color' => 'success',   'desc' => 'Enroll in courses, access materials, take quizzes, and participate in forums.',           'requires' => 'Admission Number + Program'],
    'instructor'   => ['icon' => 'chalkboard-teacher',  'color' => 'primary',   'desc' => 'Create courses, upload materials, create quizzes, and manage enrolled students.',          'requires' => 'Employment Number'],
    'admin'        => ['icon' => 'user-shield',         'color' => 'danger',    'desc' => 'Full access to manage users, courses, and system settings.',                               'requires' => 'Employment Number'],
    'HoD'          => ['icon' => 'user-tie',            'color' => 'dark',      'desc' => 'Head of Department — manage department instructors, units, and curriculum.',                'requires' => 'Employment Number'],
    'Exams'        => ['icon' => 'file-alt',            'color' => 'warning',   'desc' => 'Manage examinations, grades, and academic records.',                                       'requires' => 'Employment Number'],
    'Accounts'     => ['icon' => 'calculator',          'color' => 'info',      'desc' => 'Manage fee structures, payments, and financial records.',                                  'requires' => 'Employment Number'],
    'Librarian'    => ['icon' => 'book-reader',         'color' => 'secondary', 'desc' => 'Manage library books, borrowing records, and digital resources.',                          'requires' => 'Employment Number']
];

// ============================================
// EMAIL HELPER FUNCTION (OPTIONAL)
// ============================================
function sendCredentialsEmail($db, $userData) {
    try {
        $mail = new PHPMailer(true);
        
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';       
        $mail->SMTPAuth   = true;
        $mail->Username   = 'your_email@gmail.com'; 
        $mail->Password   = 'your_app_password';    
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('noreply@tsmhs-lms.edu', 'TSMHS LMS');
        $mail->addAddress($userData['email'], $userData['first_name']);
        $mail->Subject = 'Welcome to TSMHS LMS - Your Account Credentials';

        $body = generateEmailBody($userData);
        $mail->Body = $body;

        return $mail->send();
        
    } catch (Exception $e) {
        error_log("Email Send Error (SMTP): " . $mail->ErrorInfo);
        return false;
    }
}

function generateEmailBody($userData) {
    $firstName = htmlspecialchars($userData['first_name']);
    $lastName = htmlspecialchars($userData['last_name']);
    $username = htmlspecialchars($userData['username']);
    $plainPassword = htmlspecialchars($userData['password']);
    $role = htmlspecialchars($userData['role']);
    
    if ($userData['role'] === 'student') {
        $idLabel = 'Admission Number';
        $idValue = htmlspecialchars($userData['admission_number'] ?? 'Pending');
    } else {
        $idLabel = 'Employment Number';
        $idValue = htmlspecialchars($userData['employment_number'] ?? 'Pending');
    }

    $loginUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST']
        . rtrim(dirname($_SERVER['REQUEST_URI']), '/\\')
        . '/../signin.php';

    $roleNames = [
        'student'      => 'Student',
        'instructor'   => 'Instructor',
        'admin'        => 'Administrator',
        'HoD'          => 'Head of Department',
        'Exams'        => 'Exam Officer',
        'Accounts'     => 'Accountant',
        'Librarian'    => 'Librarian',
    ];
    $roleDisplay = $roleNames[$userData['role']] ?? ucfirst($userData['role']);

    return '
    <!DOCTYPE html>
    <html>
    <head><meta charset="UTF-8"></head>
    <body style="font-family:Arial,sans-serif;background:#f4f6f9;margin:0;padding:20px;">
        <div style="max-width:600px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.08);">
            <div style="background:linear-gradient(135deg,#1a73e8,#0d47a1);padding:30px;text-align:center;">
                <h1 style="color:#fff;margin:0;font-size:24px;">🏥 TSMHS LMS</h1>
                <p style="color:rgba(255,255,255,0.85);margin:5px 0 0;font-size:14px;">Learning Management System</p>
            </div>
            <div style="padding:30px;">
                <p style="font-size:16px;color:#333;">Hello <strong>' . $firstName . '</strong>,</p>
                <p style="font-size:14px;color:#555;">Welcome to TSMHS Learning Management System! Your <strong>' . $roleDisplay . '</strong> account has been created successfully.</p>
                
                <div style="background:#f0f7ff;border:1px solid #d0e3f7;border-radius:8px;padding:20px;margin:20px 0;">
                    <h3 style="color:#1a73e8;margin:0 0 15px;font-size:16px;">📋 Your Account Details</h3>
                    <table width="100%" cellpadding="8" cellspacing="0" style="border-collapse:collapse;">
                        <tr style="border-bottom:1px solid #e0e0e0;">
                            <td style="color:#666;font-weight:bold;font-size:13px;">Name</td>
                            <td style="color:#333;font-size:14px;">' . $firstName . ' ' . htmlspecialchars($lastName) . '</td>
                        </tr>
                        <tr style="border-bottom:1px solid #e0e0e0;">
                            <td style="color:#666;font-weight:bold;font-size:13px;">Role</td>
                            <td style="color:#333;font-size:14px;">' . $roleDisplay . '</td>
                        </tr>
                        <tr style="border-bottom:1px solid #e0e0e0;">
                            <td style="color:#666;font-weight:bold;font-size:13px;">' . $idLabel . '</td>
                            <td style="color:#333;font-size:14px;font-family:monospace;">' . $idValue . '</td>
                        </tr>
                        <tr>
                            <td style="color:#666;font-weight:bold;font-size:13px;">Username</td>
                            <td style="color:#333;font-size:14px;font-family:monospace;">' . $username . '</td>
                        </tr>
                    </table>
                </div>
                
                <div style="background:#fff3cd;border:1px solid #ffc107;border-radius:8px;padding:15px;margin:20px 0;text-align:center;">
                    <p style="margin:0 0 10px;font-weight:bold;color:#856404;">🔑 Your Temporary Password</p>
                    <div style="font-family:monospace;font-size:18px;font-weight:bold;color:#856404;letter-spacing:2px;">' . $plainPassword . '</div>
                    <small style="color:#856404;">⚠️ You will be required to change this password on your first login.</small>
                </div>
                
                <div style="text-align:center;margin:25px 0;">
                    <a href="' . $loginUrl . '" style="display:inline-block;background:#1a73e8;color:#fff;padding:14px 40px;text-decoration:none;border-radius:8px;font-weight:bold;font-size:15px;">Login to Your Account →</a>
                </div>
                
                <div style="background:#f8d7da;border:1px solid #f5c6cb;border-radius:8px;padding:15px;margin:20px 0;">
                    <p style="color:#721c24;margin:0;font-size:13px;"><strong>🔒 Security Notice:</strong> Please change your password immediately after your first login. Do not share your credentials with anyone.</p>
                </div>
            </div>
            <div style="background:#f8f9fa;padding:20px 30px;text-align:center;border-top:1px solid #e0e0e0;">
                <p style="color:#999;font-size:12px;margin:2px 0;"><strong>TSMHS Learning Management System</strong></p>
                <p style="color:#999;font-size:12px;margin:2px 0;">This is an automated email. Please do not reply.</p>
            </div>
        </div>
    </body>
    </html>';
}

// ============================================
// SMS HELPER FUNCTION (AFRICA'S TALKING / TWILIO)
// ============================================
function sendCredentialsSMS($db, $userData) {
    // UPDATE THESE CONFIGURATIONS WITH YOUR SMS PROVIDER SETTINGS!
    $smsApiKey = get_option_value($db, 'sms_api_key'); // Read from system_settings table
    $smsFromNumber = get_option_value($db, 'sms_sender_number'); 
    
    $phoneNumber = trim($userData['phone']);
    if (empty($phoneNumber)) {
        error_log("SMS failed: No phone number provided for " . $userData['username']);
        return false;
    }

    // Format phone number (remove leading zeros if needed)
    $formattedPhone = str_replace(['+', ' ', '-'], '', $phoneNumber);
    
    if (strpos($formattedPhone, '254') === 0 || strpos($formattedPhone, '255') === 0) {
        // Already formatted for East Africa (Kenya/Tanzania etc.)
    } else {
        $formattedPhone = '254' . ltrim($formattedPhone, '0');
    }

    $firstName = htmlspecialchars($userData['first_name']);
    $lastName = htmlspecialchars($userData['last_name']);
    $username = htmlspecialchars($userData['username']);
    $password = htmlspecialchars($userData['password']);
    $role = htmlspecialchars($userData['role']);

    // Generate short verification OTP
    $otp = rand(1000, 9999);
    
    // Store OTP in database temporarily for verification (optional)
    storeTemporaryOTP($db, $userData['email'], $otp);

    $message = "🎓 *TSMHS LMS* Greetings {$firstName} {$lastName}! \n\n";
    $message .= "Your {$role} account has been created.\n";
    $message .= "Username: {$username}\n";
    $message .= "Password: {$password}\n";
    $message .= "Verification OTP: {$otp}\n\n";
    $message .= "🔒 Change your password upon first login. Contact support for help.";

    // Try sending via Africa's Talking (Popular in Kenya/East Africa)
    if (class_exists('\AfricasTalking\API\SMS')) {
        try {
            $ats = new \AfricasTalking\API\SMS($smsApiKey);
            $response = $ats->sendMessage([
                'to' => [$formattedPhone],
                'body' => $message
            ]);
            return $response['SMSMessageRecord']['TotalCount'] > 0;
        } catch (Exception $e) {
            error_log("Africa's Talking SMS Error: " . $e->getMessage());
        }
    }

    // Fallback: Twilio (If configured)
    if (defined('TWILIO_SID') && defined('TWILIO_TOKEN')) {
        try {
            $twilioClient = new \Twilio\RestClient(TWILIO_SID, TWILIO_TOKEN);
            $message_obj = $twilioClient->messages->create(
                "+{$formattedPhone}",
                [
                    'from' => $smsFromNumber,
                    'body' => $message
                ]
            );
            return true;
        } catch (Exception $e) {
            error_log("Twilio SMS Error: " . $e->getMessage());
        }
    }

    // Final Fallback: Log message for manual forwarding
    error_log("SMS Failed - Logged: Phone={$formattedPhone}, Msg={$message}");
    logSMSActivity($db, $userName, $formattedPhone, $message, 'SMS attempted - Manual Check Needed');
    return false;
}

// Helper function to fetch system settings value (if column exists in system_settings)
function get_option_value($db, $setting_key) {
    try {
        $stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$setting_key]);
        $result = $stmt->fetchColumn();
        return $result !== false ? $result : '';
    } catch (Exception $e) {
        error_log("System Settings Error: " . $e->getMessage());
        return '';
    }
}

// Helper function to store temporary OTP for verification (optional)
function storeTemporaryOTP($db, $email, $otp) {
    try {
        $stmt = $db->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))");
        $stmt->execute([$email, $otp]);
    } catch (Exception $e) {
        error_log("OTP Storage Error: " . $e->getMessage());
    }
}

// Helper function to log SMS activity (for audit trail)
function logSMSActivity($db, $userName, $phoneNumber, $message, $status) {
    try {
        $stmt = $db->prepare("INSERT INTO sms_activity_logs (user_id, action, description, status, created_at) 
            VALUES (NULL, 'credentials_sent', CONCAT('SMS to ', ?, ': ', ?), ?, NOW())");
        $stmt->execute([$phoneNumber, $userName, $status]);
    } catch (Exception $e) {
        error_log("SMS Logging Error: " . $e->getMessage());
    }
}

// ============================================
// FORM PROCESSING
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die('Security error: Invalid request token.');
    }

    // ---- Collect form data ----
    $formData['username']      = trim($_POST['username'] ?? '');
    $formData['email']         = trim($_POST['email'] ?? '');
    $formData['first_name']    = trim($_POST['first_name'] ?? '');
    $formData['last_name']     = trim($_POST['last_name'] ?? '');
    $formData['id_number']     = trim($_POST['id_number'] ?? '');
    $formData['role']          = $_POST['role'] ?? 'student';
    $formData['department_id'] = $_POST['department_id'] ?? '';
    $formData['program_id']    = $_POST['program_id'] ?? null;
    $formData['gender']        = $_POST['gender'] ?? 'male';
    $formData['phone']         = trim($_POST['phone'] ?? '');
    $password                  = trim($_POST['password'] ?? '');
    $confirmPassword           = trim($_POST['confirm_password'] ?? '');
    $sendEmail                 = isset($_POST['send_email']);
    $sendSMS                   = isset($_POST['send_sms']); // NEW SMS OPTION

    // Validate Role Keys to ensure they match DB Enum
    $validRoleKeys = array_keys($availableRoles);
    if (!in_array($formData['role'], $validRoleKeys)) {
        $formData['role'] = 'student'; // Fallback
    }

    // ==========================================
    // VALIDATION (FIXED PASSWORD REGEX)
    // ==========================================

    // Username
    if (empty($formData['username'])) {
        $errors['username'] = 'Username is required';
    } elseif (strlen($formData['username']) < 3) {
        $errors['username'] = 'Username must be at least 3 characters';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]+$/', $formData['username'])) {
        $errors['username'] = 'Username can only contain letters, numbers, dots, dashes and underscores';
    }

    // Email
    if (empty($formData['email'])) {
        $errors['email'] = 'Email is required';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address';
    }

    // Names
    if (empty($formData['first_name'])) $errors['first_name'] = 'First name is required';
    if (empty($formData['last_name']))  $errors['last_name']  = 'Last name is required';

    // Role
    if (!array_key_exists($formData['role'], $availableRoles)) {
        $errors['role'] = 'Invalid role selected';
    }

    // Department
    if (empty($formData['department_id']) || !array_key_exists((int)$formData['department_id'], $departments)) {
        $errors['department_id'] = 'Please select a department';
    }

    // Role-specific validation
    if ($formData['role'] === 'student') {
        if (empty($formData['id_number'])) {
            $errors['id_number'] = 'Admission Number is required for students';
        }
        if (empty($formData['program_id']) || !array_key_exists((int)$formData['program_id'], $programs)) {
            $errors['program_id'] = 'Program is required for students';
        }
    } else {
        if (empty($formData['id_number'])) {
            $errors['id_number'] = 'Employment Number is required for staff';
        }
    }

    // FIXED PASSWORD VALIDATION (ESCAPED SPECIAL CHARS)
    if (empty($password)) {
        $errors['password'] = 'Password is required';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters';
    } 
    elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\Q@$!%*?&\E])/', $password)) {
        $errors['password'] = 'Must contain uppercase, lowercase, number and special character (@$!%*?&)';
    }

    if ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match';
    }

    // ==========================================
    // CREATE USER
    // ==========================================
    if (empty($errors)) {
        try {
            // Hash password BEFORE sending to stored procedure
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            // Resolve department name from ID
            $departmentName = $departments[(int)$formData['department_id']] ?? '';

            // Build parameters based on role
            $admissionNumber  = ($formData['role'] === 'student') ? $formData['id_number'] : null;
            $employmentNumber = ($formData['role'] !== 'student') ? $formData['id_number'] : null;
            $programId        = ($formData['role'] === 'student') ? (int)$formData['program_id'] : null;

            // Call stored procedure
            $stmt = $db->prepare("CALL sp_admin_create_user(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $user['id'],            // 1. p_created_by
                $formData['username'],  // 2. p_username
                $formData['email'],     // 3. p_email
                $hashedPassword,        // 4. p_password (HASHED)
                $formData['first_name'],// 5. p_first_name
                $formData['last_name'], // 6. p_last_name
                $admissionNumber,       // 7. p_admission_no
                $employmentNumber,      // 8. p_employment_number
                $formData['role'],      // 9. p_role (DB ENUM match)
                $departmentName,        // 10. p_department
                $programId,             // 11. p_program_id
                $formData['gender']     // 12. p_gender
            ]);

            // Get result
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            while ($stmt->nextRowset()) {}

            $newUserId = $result['new_user_id'] ?? null;
            if (!$newUserId) {
                $lastIdStmt = $db->query("SELECT LAST_INSERT_ID() AS new_user_id");
                $lastResult = $lastIdStmt->fetch(PDO::FETCH_ASSOC);
                $newUserId = $lastResult['new_user_id'] ?? null;
            }

            if ($newUserId) {
                // SEND EMAIL
                $emailSent = false;
                
                // SEND SMS (NEW FEATURE!)
                $smsSent = false;
                $smsStatusText = '';

                // Attempt Email (Optional)
                if ($sendEmail) {
                    try {
                        // Only attempt if PHPMailer works
                        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                            $emailSent = sendCredentialsEmail($db, [
                                'email'             => $formData['email'],
                                'first_name'        => $formData['first_name'],
                                'last_name'         => $formData['last_name'],
                                'username'          => $formData['username'],
                                'password'          => $password, // Plain text only for email
                                'role'              => $formData['role'],
                                'admission_number'  => $admissionNumber,
                                'employment_number' => $employmentNumber
                            ]);
                            if ($emailSent) {
                                $emailStatusText = ' | 📧 Email Sent Successfully';
                            } else {
                                $emailStatusText = ' | ⚠️ Email Skipped (Configuration Required)';
                            }
                        } else {
                            error_log("Email skipped: PHPMailer not loaded.");
                            $emailStatusText = ' | ⚠️ Email Disabled (Not Configured)';
                        }
                    } catch (Exception $e) {
                        error_log("Email sending failed: " . $e->getMessage());
                        $emailStatusText = ' | ⚠️ Email Failed';
                    }
                } else {
                    $emailStatusText = '';
                }

                // Attempt SMS (Primary Method Now)
                if ($sendSMS) {
                    try {
                        $userDataForSMS = [
                            'username'          => $formData['username'],
                            'password'          => $password,
                            'email'             => $formData['email'],
                            'first_name'        => $formData['first_name'],
                            'last_name'         => $formData['last_name'],
                            'role'              => $formData['role'],
                            'admission_number'  => $admissionNumber,
                            'employment_number' => $employmentNumber,
                            'phone'             => $formData['phone']
                        ];
                        
                        $smsSent = sendCredentialsSMS($db, $userDataForSMS);
                        
                        if ($smsSent) {
                            $smsStatusText = ' | 📱 SMS Sent Successfully';
                        } else {
                            $smsStatusText = ' | ⚠️ SMS Skipped (Configuration Required)';
                        }
                    } catch (Exception $e) {
                        error_log("SMS sending failed: " . $e->getMessage());
                        $smsStatusText = ' | ⚠️ SMS Failed';
                    }
                } else {
                    $smsStatusText = '';
                }

                // SUCCESS MESSAGE
                $idType = ($formData['role'] === 'student') ? 'Admission' : 'Employment';
                $idNum  = $formData['id_number'];
                $roleDisplay = $availableRoles[$formData['role']] ?? $formData['role'];

                $success = '✅ ' . htmlspecialchars($formData['first_name'] . ' ' . $formData['last_name'])
                    . ' has been created as ' . $roleDisplay
                    . ' | ' . $idType . ': ' . htmlspecialchars($idNum);

                // Combine Status Messages
                if (!empty($emailStatusText)) {
                    $success .= $emailStatusText;
                }
                if (!empty($smsStatusText)) {
                    $success .= $smsStatusText;
                }

                // Reset form data
                $formData = [
                    'username' => '', 'email' => '', 'first_name' => '',
                    'last_name' => '', 'id_number' => '', 'role' => 'student',
                    'department_id' => '', 'program_id' => '',
                    'gender' => 'male', 'phone' => ''
                ];

            } else {
                $errors['database'] = 'User may have been created but confirmation failed. Please check the users list.';
            }

        } catch (PDOException $e) {
            // DEBUG MODE: Show full error details on screen
            echo "<div style='background:red;color:white;padding:20px;font-family:monospace;'>";
            echo "<h3>🚨 DATABASE ERROR (SHOWING DETAILS)</h3>";
            echo "<strong>Error Message:</strong><br>" . htmlspecialchars($e->getMessage()) . "<br><br>";
            echo "</div>";
            error_log("USER CREATION FAILED: " . $e->getMessage());
            $errors['database'] = 'Database error occurred. Check logs for details.';
        } catch (Exception $e) {
            $errors['database'] = 'An unexpected error occurred. Please try again.';
            error_log("User creation exception: " . $e->getMessage());
        }
    }
}
?>
<!-- Page Structure -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>
    <!-- Include Bootstrap and FontAwesome -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f5f6f9; }
        .content-card { box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); border: none; margin-bottom: 20px; }
        .card-header { background-color: white; border-bottom: 1px solid #eee; font-weight: 600; }
        .form-check-input:checked + label { color: #1a73e8; font-weight: bold; }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <?php include 'topbar.php'; ?>

    <div class="main-content container-fluid mt-4">
        <!-- Top Navbar -->
        <div class="top-navbar mb-4 d-flex justify-content-between align-items-center">
            <div class="welcome-text">
                <h5 class="mb-0"><i class="fas fa-user-plus me-2"></i>Add New User</h5>
                <small class="text-muted">Create a new user account for the LMS</small>
            </div>
            <div class="d-flex align-items-center gap-3">
                <a href="users.php" class="btn btn-outline-primary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Users
                </a>
            </div>
        </div>

        <div class="row">
            <!-- LEFT COLUMN: FORM -->
            <div class="col-lg-8">
                <div class="content-card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-user-plus me-2"></i>User Information</h5>
                    </div>
                    <div class="card-body">

                        <!-- SUCCESS -->
                        <?php if (!empty($success)): ?>
                        <div class="alert alert-success d-flex align-items-center alert-dismissible fade show">
                            <i class="fas fa-check-circle me-2"></i>
                            <span><?= $success ?></span>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        
                        <!-- MANUAL CREDENTIAL DISPLAY (if notifications fail) -->
                        <?php if (!empty($success) && (strpos($success, 'Skipped') !== false || strpos($success, 'Failed') !== false || strpos($success, 'Disabled') !== false)): ?>
                        <div class="mt-3 bg-light p-3 rounded">
                            <h6><strong>👤 Manual Credentials Required:</strong></h6>
                            <div class="input-group mb-2">
                                <span class="input-group-text">Email</span>
                                <input type="text" class="form-control" value="<?= htmlspecialchars($formData['email']) ?>" readonly>
                                <button class="btn btn-outline-secondary" onclick="copyToClipboard('<?= htmlspecialchars($formData['email']) ?>')">
                                    <i class="fas fa-copy"></i> Copy
                                </button>
                            </div>
                            <div class="input-group mb-2">
                                <span class="input-group-text">Password</span>
                                <input type="password" class="form-control" id="temp_password" value="<?= htmlspecialchars($password) ?>" readonly>
                                <button class="btn btn-outline-secondary" onclick="toggleTempPass()">
                                    <i class="fas fa-eye"></i> Show
                                </button>
                                <button class="btn btn-outline-secondary" onclick="copyToClipboard('<?= htmlspecialchars($password) ?>')">
                                    <i class="fas fa-copy"></i> Copy
                                </button>
                            </div>
                            <div class="input-group mb-2">
                                <span class="input-group-text">Phone</span>
                                <input type="text" class="form-control" value="<?= htmlspecialchars($formData['phone'] ?? '') ?>" readonly>
                                <button class="btn btn-outline-secondary" onclick="copyToClipboard('<?= htmlspecialchars($formData['phone'] ?? '') ?>')">
                                    <i class="fas fa-copy"></i> Copy
                                </button>
                            </div>
                            <small class="text-muted">Share these credentials securely with the new user.</small>
                        </div>
                        <script>
                        window.toggleTempPass = function() {
                            const input = document.getElementById('temp_password');
                            input.type = input.type === 'password' ? 'text' : 'password';
                        };
                        window.copyToClipboard = function(text) {
                            navigator.clipboard.writeText(text);
                            alert('Copied: ' + text);
                        };
                        </script>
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

                        <form method="POST" action="" id="createUserForm">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                            <!-- ROLE SELECTION -->
                            <div class="mb-4">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-user-tag me-1 text-primary"></i>User Role
                                    <span class="text-danger">*</span>
                                </label>
                                <div class="row g-2">
                                    <?php foreach ($availableRoles as $roleKey => $roleLabel): ?>
                                    <div class="col-md-4 col-6">
                                        <div class="form-check role-check-card p-3 rounded border text-center"
                                             id="role_card_<?= $roleKey ?>">
                                            <input class="form-check-input d-none" type="radio" name="role"
                                                id="role_<?= $roleKey ?>"
                                                value="<?= htmlspecialchars($roleKey) ?>"
                                                <?= $formData['role'] === $roleKey ? 'checked' : ''; ?>>
                                            <label class="form-check-label d-block" style="cursor:pointer;" for="role_<?= $roleKey ?>">
                                                <i class="fas fa-<?= $roleIcons[$roleKey] ?? 'user' ?> fa-2x text-<?= $roleColors[$roleKey] ?> mb-2 d-block"></i>
                                                <span class="fw-500 small"><?= $roleLabel ?></span>
                                            </label>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <hr class="my-4">

                            <!-- ID NUMBER FIELD -->
                            <div class="mb-3">
                                <label id="id_label" class="form-label fw-bold">
                                    <i class="fas fa-id-card me-1 text-primary"></i>
                                    <span id="id_label_text">Admission Number</span>
                                    <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text" id="id_prefix">
                                        <i class="fas fa-graduation-cap" id="id_icon"></i>
                                    </span>
                                    <input type="text" name="id_number" id="id_number"
                                           class="form-control <?= isset($errors['id_number']) ? 'is-invalid' : '' ?>"
                                           value="<?= htmlspecialchars($formData['id_number']) ?>"
                                           placeholder="e.g. TSMHS/2026/001"
                                           aria-describedby="id_help">
                                </div>
                                <small id="id_help" class="form-text text-muted">
                                    Students get an Admission Number. Staff get an Employment Number.
                                </small>
                                <?php if (isset($errors['id_number'])): ?>
                                <div class="text-danger small mt-1"><?= htmlspecialchars($errors['id_number']) ?></div>
                                <?php endif; ?>
                            </div>

                            <!-- PERSONAL INFO -->
                            <h6 class="text-primary fw-bold mb-3 mt-4">
                                <i class="fas fa-user me-2"></i>Personal Information
                            </h6>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">First Name <span class="text-danger">*</span></label>
                                    <input type="text" name="first_name"
                                           class="form-control <?= isset($errors['first_name']) ? 'is-invalid' : '' ?>"
                                           value="<?= htmlspecialchars($formData['first_name']) ?>"
                                           placeholder="Enter first name">
                                    <?php if (isset($errors['first_name'])): ?>
                                    <div class="invalid-feedback"><?= htmlspecialchars($errors['first_name']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Last Name <span class="text-danger">*</span></label>
                                    <input type="text" name="last_name"
                                           class="form-control <?= isset($errors['last_name']) ? 'is-invalid' : '' ?>"
                                           value="<?= htmlspecialchars($formData['last_name']) ?>"
                                           placeholder="Enter last name">
                                    <?php if (isset($errors['last_name'])): ?>
                                    <div class="invalid-feedback"><?= htmlspecialchars($errors['last_name']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Username <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-at"></i></span>
                                        <input type="text" name="username" id="username"
                                               class="form-control <?= isset($errors['username']) ? 'is-invalid' : '' ?>"
                                               value="<?= htmlspecialchars($formData['username']) ?>"
                                               placeholder="e.g. john.doe">
                                    </div>
                                    <?php if (isset($errors['username'])): ?>
                                    <div class="text-danger small mt-1"><?= htmlspecialchars($errors['username']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email Address <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                        <input type="email" name="email"
                                               class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                                               value="<?= htmlspecialchars($formData['email']) ?>"
                                               placeholder="e.g. user@example.com">
                                    </div>
                                    <?php if (isset($errors['email'])): ?>
                                    <div class="text-danger small mt-1"><?= htmlspecialchars($errors['email']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Phone Number <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        <input type="tel" name="phone"
                                               class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                                               value="<?= htmlspecialchars($formData['phone'] ?? '') ?>"
                                               placeholder="e.g. 0700 000 000">
                                    </div>
                                    <small class="form-text text-muted">Required for SMS Notifications</small>
                                    <?php if (isset($errors['phone'])): ?>
                                    <div class="text-danger small mt-1"><?= htmlspecialchars($errors['phone']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Gender</label>
                                    <select name="gender" class="form-select">
                                        <option value="male" <?= ($formData['gender'] ?? 'male') === 'male' ? 'selected' : '' ?>>Male</option>
                                        <option value="female" <?= ($formData['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                                        <option value="other" <?= ($formData['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
                                    </select>
                                </div>
                            </div>

                            <!-- DEPARTMENT & PROGRAM -->
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-building me-1 text-primary"></i>Department
                                        <span class="text-danger">*</span>
                                    </label>
                                    <select name="department_id" id="department_id"
                                            class="form-select <?= isset($errors['department_id']) ? 'is-invalid' : ''; ?>">
                                        <option value="">-- Select Department --</option>
                                        <?php foreach ($departments as $deptId => $deptName): ?>
                                        <option value="<?= $deptId ?>"
                                            <?= (isset($formData['department_id']) && (int)$formData['department_id'] === (int)$deptId) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($deptName) ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (isset($errors['department_id'])): ?>
                                    <div class="invalid-feedback"><?= htmlspecialchars($errors['department_id']) ?></div>
                                    <?php endif; ?>
                                </div>

                                <div class="col-md-6 mb-3" id="program_field">
                                    <label class="form-label">
                                        <i class="fas fa-graduation-cap me-1 text-primary"></i>Program
                                        <span class="text-danger" id="program_required">*</span>
                                    </label>
                                    <select name="program_id" id="program_id"
                                            class="form-select <?= isset($errors['program_id']) ? 'is-invalid' : ''; ?>">
                                        <option value="">-- Select Program --</option>
                                        <?php foreach ($programs as $progId => $progInfo): ?>
                                        <option value="<?= $progId ?>"
                                            <?= (isset($formData['program_id']) && (int)$formData['program_id'] === (int)$progId) ? 'selected' : '' ?>
                                            data-dept="<?= htmlspecialchars($progInfo['dept_name']) ?>">
                                            <?= htmlspecialchars($progInfo['label']) ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted" id="program_help">
                                        Select the program the student will be enrolled in.
                                    </small>
                                    <?php if (isset($errors['program_id'])): ?>
                                    <div class="invalid-feedback"><?= htmlspecialchars($errors['program_id']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <hr class="my-4">

                            <!-- SECURITY INFO -->
                            <h6 class="text-primary fw-bold mb-3">
                                <i class="fas fa-lock me-2"></i>Security Information
                            </h6>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Password <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-key"></i></span>
                                        <input type="password" name="password" id="password"
                                               class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                               placeholder="Enter strong password">
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('password')">
                                            <i class="fas fa-eye" id="eye_password"></i>
                                        </button>
                                    </div>
                                    <div class="mt-2" id="password_strength_container" style="display:none;">
                                        <div class="progress" style="height:6px;">
                                            <div class="progress-bar bg-primary" id="password_strength_bar" role="progressbar" style="width:0%"></div>
                                        </div>
                                        <small id="password_strength_text" class="form-text"></small>
                                    </div>
                                    <div id="password_requirements" class="mt-1" style="display:none;">
                                        <small class="d-block" id="req_length"><i class="fas fa-times text-danger"></i> At least 8 characters</small>
                                        <small class="d-block" id="req_upper"><i class="fas fa-times text-danger"></i> One uppercase letter</small>
                                        <small class="d-block" id="req_lower"><i class="fas fa-times text-danger"></i> One lowercase letter</small>
                                        <small class="d-block" id="req_number"><i class="fas fa-times text-danger"></i> One number</small>
                                        <small class="d-block" id="req_special"><i class="fas fa-times text-danger"></i> Special character (@$!%*?&)</small>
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
                                    <i class="fas fa-key me-1"></i>Generate Strong Password
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-info ms-2" onclick="generateUsername()">
                                    <i class="fas fa-magic me-2"></i>Auto-generate Username
                                </button>
                            </div>

                            <!-- OPTIONS -->
                            <h6 class="text-primary fw-bold mb-3">
                                <i class="fas fa-cog me-2"></i>Notification Options
                            </h6>

                            <div class="form-check mb-2">
                                <input type="checkbox" name="send_email" class="form-check-input" id="sendEmail" checked>
                                <label class="form-check-label" for="sendEmail">
                                    <i class="fas fa-envelope me-1"></i>Email (Fallback if SMS fails)
                                </label>
                            </div>
                            
                            <div class="form-check mb-2">
                                <input type="checkbox" name="send_sms" class="form-check-input" id="sendSms" checked>
                                <label class="form-check-label" for="sendSms">
                                    <i class="fas fa-sms me-1"></i>SMS/OTP (Preferred - Requires Configuration)
                                </label>
                            </div>

                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary btn-lg" id="submitBtn">
                                    <i class="fas fa-user-plus me-2"></i>Create User
                                </button>
                                <button type="button" class="btn btn-secondary" onclick="resetFormState()">
                                    <i class="fas fa-redo me-2"></i>Reset Form
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: SIDEBAR -->
            <div class="col-lg-4">
                <!-- Role Guide -->
                <div class="content-card mb-4">
                    <div class="card-header">
                        <h5><i class="fas fa-info-circle me-2"></i>Role Guide</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php foreach ($roleDescriptions as $rKey => $rInfo): ?>
                            <div class="list-group-item" id="guide_<?= $rKey ?>" style="display: none;">
                                <h6 class="text-<?= $rInfo['color'] ?> mb-1">
                                    <i class="fas fa-<?= $rInfo['icon'] ?> me-2"></i><?= htmlspecialchars($availableRoles[$rKey] ?? $rKey) ?>
                                </h6>
                                <p class="small text-muted mb-1"><?= $rInfo['desc'] ?></p>
                                <small class="text-muted">
                                    <i class="fas fa-id-card me-1"></i>Requires: <?= $rInfo['requires'] ?>
                                </small>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JAVASCRIPT LOGIC -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
document.addEventListener("DOMContentLoaded", function() {
    const roleInputs = document.querySelectorAll('input[name="role"]');
    const programField = document.getElementById('program_field');
    const idLabel = document.getElementById('id_label_text');
    const idIcon = document.getElementById('id_icon');
    
    // Toggle Visibility Based on Role
    roleInputs.forEach(input => {
        input.addEventListener('change', function() {
            const role = this.value;
            
            // Hide all guides first
            document.querySelectorAll('.list-group-item').forEach(item => item.style.display = 'none');
            // Show specific guide
            document.getElementById('guide_' + role).style.display = 'block';
            
            // Handle ID Field Label
            if (role === 'student') {
                idLabel.textContent = 'Admission Number';
                idIcon.className = 'fas fa-graduation-cap';
                programField.style.display = 'block';
                document.getElementById('program_required').textContent = '*';
            } else {
                idLabel.textContent = 'Employment Number';
                idIcon.className = 'fas fa-id-card';
                programField.style.display = 'none';
                document.getElementById('program_required').textContent = '';
            }
        });
        
        // Trigger once on load
        if(input.checked) input.dispatchEvent(new Event('change'));
    });

    // Toggle Password Visibility
    window.togglePassword = function(id) {
        const input = document.getElementById(id);
        const eyeIcon = document.getElementById('eye_' + id);
        if (input.type === 'password') {
            input.type = 'text';
            eyeIcon.classList.remove('fa-eye');
            eyeIcon.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            eyeIcon.classList.remove('fa-eye-slash');
            eyeIcon.classList.add('fa-eye');
        }
    };

    // 🔥 FIXED: Generate VALID Password (Always Passes Backend Check)
    window.generatePassword = function() {
        const upperChars = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
        const lowerChars = "abcdefghijklmnopqrstuvwxyz";
        const numberChars = "0123456789";
        const specialChars = "$!%*?&@"; // MUST MATCH BACKEND REGEX!
        
        let password = "";
        
        // Add one required character from each category
        password += upperChars.charAt(Math.floor(Math.random() * upperChars.length));
        password += lowerChars.charAt(Math.floor(Math.random() * lowerChars.length));
        password += numberChars.charAt(Math.floor(Math.random() * numberChars.length));
        password += specialChars.charAt(Math.floor(Math.random() * specialChars.length));
        
        // Fill remaining 8 characters with any allowed chars (total 12)
        const allChars = upperChars + lowerChars + numberChars + specialChars;
        for (let i = 0; i < 8; i++) {
            password += allChars.charAt(Math.floor(Math.random() * allChars.length));
        }
        
        // Shuffle password to mix up positions
        password = password.split('').sort(() => Math.random() - 0.5).join('');
        
        document.getElementById('password').value = password;
        document.getElementById('confirm_password').value = password;
        
        // Update strength display immediately
        updateStrength(password);
    };

    // Real-time Password Strength Checker (Matches Backend Rules)
    document.getElementById('password').addEventListener('input', function() {
        updateStrength(this.value);
    });

    function updateStrength(password) {
        if (!password) return;
        
        const hasLength = password.length >= 8;
        const hasUpper = /[A-Z]/.test(password);
        const hasLower = /[a-z]/.test(password);
        const hasNumber = /[0-9]/.test(password);
        const hasSpecial = /[\$!%*?&@]/.test(password);
        
        const checks = [hasLength, hasUpper, hasLower, hasNumber, hasSpecial];
        const passedCount = checks.filter(Boolean).length;
        const percentage = (passedCount / 5) * 100;
        
        document.getElementById('password_strength_container').style.display = 'block';
        document.getElementById('password_requirements').style.display = 'block';
        
        const progressBar = document.getElementById('password_strength_bar');
        progressBar.style.width = percentage + '%';
        
        if (percentage === 100) {
            progressBar.className = 'progress-bar bg-success';
        } else if (percentage >= 60) {
            progressBar.className = 'progress-bar bg-warning';
        } else {
            progressBar.className = 'progress-bar bg-danger';
        }
        
        document.getElementById('req_length').innerHTML = hasLength ? '<i class="fas fa-check text-success"></i> At least 8 characters' : '<i class="fas fa-times text-danger"></i> At least 8 characters';
        document.getElementById('req_upper').innerHTML = hasUpper ? '<i class="fas fa-check text-success"></i> One uppercase letter' : '<i class="fas fa-times text-danger"></i> One uppercase letter';
        document.getElementById('req_lower').innerHTML = hasLower ? '<i class="fas fa-check text-success"></i> One lowercase letter' : '<i class="fas fa-times text-danger"></i> One lowercase letter';
        document.getElementById('req_number').innerHTML = hasNumber ? '<i class="fas fa-check text-success"></i> One number' : '<i class="fas fa-times text-danger"></i> One number';
        document.getElementById('req_special').innerHTML = hasSpecial ? '<i class="fas fa-check text-success"></i> Special character (@$!%*?&)' : '<i class="fas fa-times text-danger"></i> Special character (@$!%*?&)';
    }

    // Auto-generate Username
    window.generateUsername = function() {
        const firstName = document.querySelector('input[name="first_name"]').value.toLowerCase().trim();
        const lastName = document.querySelector('input[name="last_name"]').value.toLowerCase().trim();
        if(firstName && lastName) {
            document.getElementById('username').value = `${firstName}.${lastName}`;
        }
    };

    // Reset Form
    window.resetFormState = function() {
        document.getElementById('createUserForm').reset();
        updateStrength('');
        idLabel.textContent = 'Admission Number';
        idIcon.className = 'fas fa-graduation-cap';
        programField.style.display = 'block';
        document.getElementById('program_required').textContent = '*';
    };
});
</script>
</body>
</html>