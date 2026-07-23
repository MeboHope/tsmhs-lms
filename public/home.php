<?php
session_start();
require_once 'database.php';
$pageTitle = "Thika School of Medical and Health Sciences";
include 'Headers.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .hero-bg {
            background: linear-gradient(rgba(15, 23, 42, 0.75), rgba(15, 23, 42, 0.85)), 
                        url('https://images.unsplash.com/photo-1576091160399-112ba8d25d1d?w=1200');
            background-size: cover;
            background-position: center;
        }
        .glass {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(16px);
        }
    </style>
</head>
<body class="font-sans bg-gray-50">


<!-- ====================== HERO ====================== -->
<section class="hero-bg min-h-screen flex items-center text-white">
    <div class="max-w-7xl mx-auto px-8 grid lg:grid-cols-2 gap-16 items-center">
        <div class="space-y-8">
            <h1 class="text-6xl font-bold leading-tight">
                Shaping the Future of <span class="text-cyan-300">Healthcare</span>
            </h1>
            <p class="text-xl text-gray-200">
                Thika School of Medical and Health Sciences - Excellence in medical education since 1999.
            </p>
            <div class="flex gap-4">
                <a href="courses.php" class="bg-white text-indigo-700 px-10 py-4 rounded-3xl font-bold flex items-center gap-3">
                    Explore Programs
                </a>
                <a href="about.php" class="border border-white px-10 py-4 rounded-3xl font-bold">Learn More</a>
            </div>
        </div>
    </div>
</section>

<!-- ====================== QUICK ACCESS ====================== -->
<section class="py-20 bg-white">
    <div class="max-w-7xl mx-auto px-8">
        <h2 class="text-4xl font-bold text-center mb-12">Quick Access</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
            <a href="student_portal.php" class="bg-white border border-gray-200 rounded-3xl p-8 hover:shadow-xl hover:-translate-y-1 transition-all text-center">
                <div class="text-5xl mb-4">👨‍🎓</div>
                <h3 class="font-bold text-lg">Student Portal</h3>
            </a>
            <a href="staff_portal.php" class="bg-white border border-gray-200 rounded-3xl p-8 hover:shadow-xl hover:-translate-y-1 transition-all text-center">
                <div class="text-5xl mb-4">👨‍🏫</div>
                <h3 class="font-bold text-lg">Staff Portal</h3>
            </a>
            <a href="hod_portal.php" class="bg-white border border-gray-200 rounded-3xl p-8 hover:shadow-xl hover:-translate-y-1 transition-all text-center">
                <div class="text-5xl mb-4">👔</div>
                <h3 class="font-bold text-lg">HoD Portal</h3>
            </a>
            <a href="library.php" class="bg-white border border-gray-200 rounded-3xl p-8 hover:shadow-xl hover:-translate-y-1 transition-all text-center">
                <div class="text-5xl mb-4">📚</div>
                <h3 class="font-bold text-lg">Digital Library</h3>
            </a>
        </div>
    </div>
</section>

<!-- ====================== FOOTER ====================== -->
<footer class="bg-gray-900 text-gray-400 py-16">
    <div class="max-w-7xl mx-auto px-8 text-center">
        <p class="text-2xl font-bold text-white mb-2">Thika School of Medical and Health Sciences</p>
        <p class="mb-8">Empowering Healthcare Professionals Since 1999</p>
        <p>+254 717 310 141 | tsmhs@mombasa.ac.ke</p>
        <p class="text-xs mt-12">© <?= date("Y") ?> All Rights Reserved</p>
    </div>
</footer>

</body>
</html>