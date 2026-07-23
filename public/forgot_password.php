<?php
require_once 'database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$message = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $db = (new Database())->getConnection();

    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND is_active = 1");
    $stmt->execute([$email]);
    
    if ($stmt->rowCount() > 0) {
        $token = bin2hex(random_bytes(32));
        $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $stmt = $db->prepare("
            INSERT INTO password_resets (email, token, expires_at, created_at) 
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->execute([$email, $token, $expires_at]);

        $resetLink = "http://localhost/TMSHS_LMS/public/admin/reset_password.php?token=" . $token;

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'yourgmail@gmail.com';        // ← CHANGE
            $mail->Password   = 'your-app-password';          // ← CHANGE (App Password)
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            $mail->setFrom('yourgmail@gmail.com', 'TSMHS LMS');
            $mail->addAddress($email);
            $mail->isHTML(true);
            $mail->Subject = 'Password Reset Request - TSMHS LMS';

            // ================== IMPROVED PROFESSIONAL EMAIL ==================
            $mail->Body = '
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <style>
                    body { margin:0; padding:0; background:#f4f4f4; font-family: Arial, Helvetica, sans-serif; }
                    .container { max-width: 600px; margin: 20px auto; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.08); }
                    .header { background: linear-gradient(135deg, #1e3a8a, #3b82f6); padding: 35px 20px; text-align: center; color: white; }
                    .logo { max-height: 75px; margin-bottom: 15px; }
                    .content { padding: 40px 30px; color: #1e2937; line-height: 1.7; }
                    .button {
                        display: inline-block;
                        background: #1e40af;
                        color: white;
                        padding: 16px 36px;
                        text-decoration: none;
                        border-radius: 8px;
                        font-weight: bold;
                        font-size: 16px;
                        margin: 25px 0;
                    }
                    .warning {
                        background: #fef3c7;
                        border-left: 5px solid #f59e0b;
                        padding: 15px;
                        margin: 20px 0;
                        font-size: 14px;
                    }
                    .footer {
                        background: #f8fafc;
                        padding: 25px;
                        text-align: center;
                        font-size: 13px;
                        color: #64748b;
                        border-top: 1px solid #e2e8f0;
                    }
                </style>
            </head>
            <body>
                <div class="container">
                    <div class="header">
                        <img src="https://yourdomain.com/assets/logo.png" alt="TSMHS Logo" class="logo">
                        <h2 style="margin:0; font-size:26px;">Tom Simba Memorial Health Sciences</h2>
                        <p style="margin:8px 0 0 0; opacity:0.9;">Learning Management System</p>
                    </div>
                    
                    <div class="content">
                        <h3>Dear User,</h3>
                        <p>You have requested to reset your password for your TSMHS LMS account.</p>
                        <p>Please click the secure button below to create a new password:</p>
                        
                        <a href="'.$resetLink.'" class="button">Reset My Password</a>
                        
                        <div class="warning">
                            <strong>⚠️ This link will expire in 1 hour.</strong><br>
                            For security reasons, this link can only be used once.
                        </div>
                        
                        <p>If you did not request this password reset, please ignore this email or contact the LMS Administrator immediately.</p>
                    </div>
                    
                    <div class="footer">
                        <p><strong>Tom Simba Memorial Health Sciences</strong><br>
                        P.O. Box 1234, Momasa, Kenya<br>
                        Tel: +254 700 000 000 | Email: info@tsmhs.ac.ke</p>
                        <p style="margin-top:15px; font-size:12px;">This is an automated message. Please do not reply to this email.</p>
                        <p style="margin-top:10px;">© '.date("Y").' TSMHS LMS. All Rights Reserved.</p>
                    </div>
                </div>
            </body>
            </html>';

            $mail->send();
            $success = true;
            $message = "Password reset instructions have been sent to your email.";
        } catch (Exception $e) {
            $message = "Failed to send email. Please try again later.";
        }
    } else {
        $message = "No account found with that email address.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - TSMHS LMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .medical-bg {
            background: linear-gradient(rgba(15, 23, 42, 0.75), rgba(15, 23, 42, 0.85)), 
                        url('https://images.unsplash.com/photo-1559757148-5d9a0c4e5c9e?ixlib=rb-4.0.3&auto=format&fit=crop&q=80');
            background-size: cover;
            background-position: center;
        }
        .glass { background: rgba(255, 255, 255, 0.15); backdrop-filter: blur(16px); }
        .dark .glass { background: rgba(0, 0, 0, 0.35); }
    </style>
</head>
<body class="bg-gray-50 dark:bg-gray-950 transition-all">

<div class="flex min-h-screen">
    <div class="hidden lg:flex w-1/2 medical-bg items-center justify-center text-white relative">
        <div class="absolute inset-0 bg-gradient-to-br from-indigo-900/70 to-slate-900/70"></div>
        <div class="relative z-10 text-center px-12 max-w-md">
            <div class="mb-8 flex justify-center">
                <img src="assets/images/logo.png" alt="TSMHS Logo" class="h-28 w-auto drop-shadow-2xl">
            </div>
            <h1 class="text-5xl font-black tracking-tighter mb-3">TSMHS LMS</h1>
            <p class="text-xl font-light">Password Recovery</p>
        </div>
    </div>

    <div class="flex-1 flex items-center justify-center p-6 lg:p-16">
        <div class="w-full max-w-md">
            <div class="flex justify-between items-center mb-10">
                <div>
                    <h2 class="text-4xl font-bold text-gray-900 dark:text-white">Forgot Password?</h2>
                    <p class="text-gray-600 dark:text-gray-400 mt-2">Enter your email to receive reset instructions.</p>
                </div>
                <button onclick="toggleDarkMode()" class="p-3 rounded-2xl hover:bg-gray-100 dark:hover:bg-gray-800 transition-all">
                    <i id="theme-icon" class="fas fa-moon text-2xl text-gray-700 dark:text-gray-300"></i>
                </button>
            </div>

            <?php if (!empty($message)): ?>
                <?php if ($success): ?>
                <div class="bg-green-100 dark:bg-green-900/30 border border-green-400 text-green-700 dark:text-green-400 px-6 py-4 rounded-2xl mb-6">
                    <?= htmlspecialchars($message) ?>
                </div>
                <?php else: ?>
                <div class="bg-red-100 dark:bg-red-900/30 border border-red-400 text-red-700 dark:text-red-400 px-6 py-4 rounded-2xl mb-6">
                    <?= htmlspecialchars($message) ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>

            <form method="POST" class="glass p-8 rounded-3xl shadow-2xl border border-white/20 dark:border-gray-700">
                <div class="mb-6">
                    <label class="block text-sm font-semibold mb-2 text-gray-700 dark:text-gray-300">Email Address</label>
                    <input type="email" name="email" required autofocus
                           class="w-full px-5 py-4 rounded-2xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-indigo-500 outline-none">
                </div>

                <button type="submit" 
                        class="w-full py-4 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-700 hover:to-purple-700 text-white font-bold text-lg rounded-2xl shadow-lg transition-all">
                    Send Reset Link
                </button>
            </form>

            <div class="text-center mt-8">
                <a href="signin.php" class="text-indigo-600 dark:text-indigo-400 hover:underline flex items-center justify-center gap-2">
                    <i class="fas fa-arrow-left"></i> Back to Login
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function toggleDarkMode() {
    document.documentElement.classList.toggle('dark');
    const icon = document.getElementById('theme-icon');
    icon.classList.toggle('fa-moon');
    icon.classList.toggle('fa-sun');
    localStorage.setItem('theme', document.documentElement.classList.contains('dark') ? 'dark' : 'light');
}

if (localStorage.getItem('theme') === 'dark') {
    document.documentElement.classList.add('dark');
    document.getElementById('theme-icon').classList.replace('fa-moon', 'fa-sun');
}
</script>

</body>
</html>