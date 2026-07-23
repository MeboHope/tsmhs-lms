<?php
require_once 'database.php';
$message = '';
$success = false;
$token = $_GET['token'] ?? '';

$db = (new Database())->getConnection();

if (empty($token)) {
    $message = "Invalid or missing reset token.";
} else {
    // Verify token
    $stmt = $db->prepare("
        SELECT email FROM password_resets 
        WHERE token = ? 
          AND expires_at > NOW() 
          AND used_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $resetData = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$resetData) {
        $message = "This password reset link is invalid, expired, or has already been used.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($token) && isset($resetData)) {
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 6) {
        $message = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
    } else {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Update user's password
        $stmt = $db->prepare("UPDATE users SET password = ?, must_change_password = 0 WHERE email = ?");
        $stmt->execute([$hashedPassword, $resetData['email']]);

        // Mark token as used
        $stmt = $db->prepare("UPDATE password_resets SET used_at = NOW() WHERE token = ?");
        $stmt->execute([$token]);

        $success = true;
        $message = "Your password has been successfully reset. You can now login with your new password.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - TSMHS LMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .medical-bg {
            background: linear-gradient(rgba(15, 23, 42, 0.75), rgba(15, 23, 42, 0.85)), 
                        url('https://images.unsplash.com/photo-1559757148-5d9a0c4e5c9e?ixlib=rb-4.0.3&auto=format&fit=crop&q=80');
            background-size: cover;
            background-position: center;
        }
        .glass {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(16px);
        }
        .dark .glass { background: rgba(0, 0, 0, 0.35); }
    </style>
</head>
<body class="bg-gray-50 dark:bg-gray-950 transition-all">

<div class="flex min-h-screen">

    <!-- LEFT SIDE -->
    <div class="hidden lg:flex w-1/2 medical-bg items-center justify-center text-white relative">
        <div class="absolute inset-0 bg-gradient-to-br from-indigo-900/70 to-slate-900/70"></div>
        
        <div class="relative z-10 text-center px-12 max-w-md">
            <div class="mb-8 flex justify-center">
                <img src="assets/images/logo.png" 
                     alt="TSMHS Logo" 
                     class="h-28 w-auto drop-shadow-2xl">
            </div>
            <h1 class="text-5xl font-black tracking-tighter mb-3">TSMHS LMS</h1>
            <p class="text-xl font-light">Secure Password Reset</p>
        </div>
    </div>

    <!-- RIGHT SIDE -->
    <div class="flex-1 flex items-center justify-center p-6 lg:p-16">
        <div class="w-full max-w-md">
            <div class="flex justify-between items-center mb-10">
                <div>
                    <h2 class="text-4xl font-bold text-gray-900 dark:text-white">Reset Password</h2>
                    <p class="text-gray-600 dark:text-gray-400 mt-2">Enter your new password below</p>
                </div>
                <button onclick="toggleDarkMode()" class="p-3 rounded-2xl hover:bg-gray-100 dark:hover:bg-gray-800 transition-all">
                    <i id="theme-icon" class="fas fa-moon text-2xl text-gray-700 dark:text-gray-300"></i>
                </button>
            </div>

            <?php if (!empty($message)): ?>
                <?php if ($success): ?>
                <div class="bg-green-100 dark:bg-green-900/30 border border-green-400 text-green-700 dark:text-green-400 px-6 py-4 rounded-2xl mb-6">
                    <?= htmlspecialchars($message) ?>
                    <div class="mt-6">
                        <a href="signin.php" 
                           class="inline-block bg-indigo-600 text-white px-8 py-3 rounded-2xl font-bold hover:bg-indigo-700">
                            Go to Login →
                        </a>
                    </div>
                </div>
                <?php else: ?>
                <div class="bg-red-100 dark:bg-red-900/30 border border-red-400 text-red-700 dark:text-red-400 px-6 py-4 rounded-2xl mb-6">
                    <?= htmlspecialchars($message) ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (!$success): ?>
            <form method="POST" class="glass p-8 rounded-3xl shadow-2xl border border-white/20 dark:border-gray-700">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                <div class="mb-6">
                    <label class="block text-sm font-semibold mb-2 text-gray-700 dark:text-gray-300">New Password</label>
                    <input type="password" name="password" required minlength="6"
                           class="w-full px-5 py-4 rounded-2xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-indigo-500 outline-none">
                </div>

                <div class="mb-8">
                    <label class="block text-sm font-semibold mb-2 text-gray-700 dark:text-gray-300">Confirm New Password</label>
                    <input type="password" name="confirm_password" required minlength="6"
                           class="w-full px-5 py-4 rounded-2xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-indigo-500 outline-none">
                </div>

                <button type="submit" 
                        class="w-full py-4 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-700 hover:to-purple-700 text-white font-bold text-lg rounded-2xl shadow-lg transition-all">
                    Reset Password
                </button>
            </form>
            <?php endif; ?>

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