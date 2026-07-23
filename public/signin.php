<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/database.php';

$error = '';

function clientIp(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function redirectByRole(string $role): void {
    switch ($role) {
        case 'admin':       header("Location: admin/dashboard.php"); exit;
        case 'instructor':  header("Location: instructor/dashboard.php"); exit;
        case 'student':     header("Location: student/dashboard.php"); exit;
        case 'HoD':         header("Location: hod/dashboard.php"); exit;
        case 'Exams':       header("Location: exams/dashboard.php"); exit;
        case 'Accounts':    header("Location: accounts/dashboard.php"); exit;
        case 'Librarian':   header("Location: librarian/dashboard.php"); exit;
        default:            header("Location: unauthorized.php"); exit;
    }
}

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    redirectByRole((string)$_SESSION['role']);
}

$database = new Database();
$db = $database->getConnection();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = "Email and password are required.";
    } else {
        try {
            $stmt = $db->prepare("
                SELECT id, username, email, password, first_name, last_name, role,
                       department, department_id, status, is_active
                FROM users
                WHERE email = ?
                LIMIT 1
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            $success = false;
            $failureReason = null;

            if (!$user) {
                $failureReason = 'user_not_found';
                $error = "Invalid email or password.";
            } elseif (!password_verify($password, $user['password'])) {
                $failureReason = 'invalid_password';
                $error = "Invalid email or password.";
            } elseif ((int)$user['is_active'] !== 1 || ($user['status'] ?? '') !== 'active') {
                $failureReason = 'account_inactive';
                $error = "Your account is inactive. Contact the administrator.";
            } else {
                $success = true;
            }

            $stmt = $db->prepare("
                INSERT INTO login_attempts (email, ip_address, user_agent, success, failure_reason)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $email,
                clientIp(),
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                $success ? 1 : 0,
                $success ? null : $failureReason
            ]);

            if ($success) {
                session_regenerate_id(true);

                $_SESSION['user_id']   = (int)$user['id'];
                $_SESSION['username']  = $user['username'];
                $_SESSION['email']     = $user['email'];
                $_SESSION['first_name']= $user['first_name'] ?? '';
                $_SESSION['last_name'] = $user['last_name'] ?? '';
                $_SESSION['role']      = $user['role'];
                $_SESSION['department']= $user['department'] ?? null;
                $_SESSION['department_id'] = $user['department_id'] ?? null;
                $_SESSION['status']    = $user['status'] ?? null;
                $_SESSION['is_active'] = (int)$user['is_active'];

                if (empty($_SESSION['csrf_token'])) {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                }

                $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")
                   ->execute([(int)$user['id']]);

                redirectByRole((string)$user['role']);
            }
        } catch (Throwable $e) {
            $error = "Login failed due to a server error.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - TSMHS LMS</title>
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

    <!-- LEFT SIDE - School Logo + Medical Theme -->
    <div class="hidden lg:flex w-1/2 medical-bg items-center justify-center text-white relative">
        <div class="absolute inset-0 bg-gradient-to-br from-indigo-900/70 to-slate-900/70"></div>
        
        <div class="relative z-10 text-center px-12 max-w-md">
            <!-- ================== SCHOOL LOGO ================== -->
            <div class="mb-8 flex justify-center">
                <img src="assets/images/logo.png" 
                     alt="TSMHS Logo" 
                     class="h-28 w-auto drop-shadow-2xl">
            </div>
            <!-- ================================================= -->

            <h1 class="text-5xl font-black tracking-tighter mb-3">TSMHS LMS</h1>
            <p class="text-xl font-light mb-8">Thika School of Medical and Health Sciences</p>
            
            <p class="text-lg opacity-90 leading-relaxed">
                Excellence in Healthcare Education
            </p>
        </div>
    </div>

    <!-- RIGHT SIDE - Login Form -->
    <div class="flex-1 flex items-center justify-center p-6 lg:p-16">
        <div class="w-full max-w-md">
            <div class="flex justify-between items-center mb-10">
                <div>
                    <h2 class="text-4xl font-bold text-gray-900 dark:text-white">Welcome Back</h2>
                    <p class="text-gray-600 dark:text-gray-400 mt-1">Sign in to access your portal</p>
                </div>
                <button onclick="toggleDarkMode()" class="p-3 rounded-2xl hover:bg-gray-100 dark:hover:bg-gray-800 transition-all">
                    <i id="theme-icon" class="fas fa-moon text-2xl text-gray-700 dark:text-gray-300"></i>
                </button>
            </div>

            <?php if (!empty($error)): ?>
            <div class="bg-red-100 dark:bg-red-900/30 border border-red-400 text-red-700 dark:text-red-400 px-6 py-4 rounded-2xl mb-6">
                <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <form method="POST" class="glass p-8 rounded-3xl shadow-2xl border border-white/20 dark:border-gray-700">
                <div class="mb-6">
                    <label class="block text-sm font-semibold mb-2 text-gray-700 dark:text-gray-300">Email Address</label>
                    <input type="email" name="email" required autofocus
                           class="w-full px-5 py-4 rounded-2xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-indigo-500 outline-none">
                </div>

                <div class="mb-6">
                    <label class="block text-sm font-semibold mb-2 text-gray-700 dark:text-gray-300">Password</label>
                    <input type="password" name="password" required
                           class="w-full px-5 py-4 rounded-2xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 focus:border-indigo-500 outline-none">
                </div>

                <div class="flex justify-between items-center mb-8">
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" class="w-4 h-4 accent-indigo-600">
                        <span class="text-gray-600 dark:text-gray-400">Remember me</span>
                    </label>
                    <a href="forgot_password.php" class="text-indigo-600 dark:text-indigo-400 hover:underline text-sm font-medium">
                        Forgot Password?
                    </a>
                </div>

                <button type="submit" 
                        class="w-full py-4 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-700 hover:to-purple-700 text-white font-bold text-lg rounded-2xl shadow-lg transition-all">
                    Sign In
                </button>
            </form>

            <p class="text-center text-xs text-gray-500 dark:text-gray-400 mt-8">
                © <?= date("Y") ?> Thika School of Medical and Health Sciences
            </p>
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

// Load saved theme
if (localStorage.getItem('theme') === 'dark') {
    document.documentElement.classList.add('dark');
    document.getElementById('theme-icon').classList.replace('fa-moon', 'fa-sun');
}
</script>

</body>
</html>