<?php
// Headers.php - Modern & Clean Version
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Thika School of Medical and Health Sciences - Learning Management System">
    <title>TSMHS | <?php echo $pageTitle ?? 'Home'; ?></title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        .tail-text { font-family: 'Inter', system-ui, sans-serif; }
        .mega-dropdown {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            background: white;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            border-radius: 12px;
            padding: 25px;
            width: 800px;
            z-index: 1000;
        }
        .nav-item:hover .mega-dropdown {
            display: block;
        }
        .top-bar {
            background: #1e40af;
            color: white;
            font-size: 0.9rem;
        }
    </style>
</head>
<body class="tail-text">

<!-- Top Bar -->
<div class="top-bar py-3">
    <div class="max-w-7xl mx-auto px-8 flex justify-between items-center text-sm">
        <div class="flex items-center gap-8">
            <span><i class="fas fa-phone-alt mr-2"></i> +254 717 310-141</span>
            <span><i class="fas fa-envelope mr-2"></i> tsmhs@mombasa.ac.ke</span>
            <span><i class="fas fa-clock mr-2"></i> Mon - Fri: 8:00 AM - 5:00 PM</span>
        </div>
        <div class="flex items-center gap-6">
            <a href="https://www.facebook.com/share/1EtFEKuda2/" class="hover:text-cyan-300"><i class="fab fa-facebook-f"></i></a>
            <a href="#" class="hover:text-cyan-300"><i class="fab fa-twitter"></i></a>
            <a href="https://www.instagram.com/tsmhsmombasa" class="hover:text-cyan-300"><i class="fab fa-instagram"></i></a>
            <a href="https://www.tiktok.com/@tsmhsmombasa" class="hover:text-cyan-300"><i class="fab fa-tiktok"></i></a>
            <a href="#" class="hover:text-cyan-300"><i class="fab fa-youtube"></i></a>
            <div class="flex items-center gap-4 text-xs">
                <a href="alumni.php" class="hover:text-cyan-300">Alumni</a>
                <a href="careers.php" class="hover:text-cyan-300">Careers</a>
                <a href="faq.php" class="hover:text-cyan-300">FAQ</a>
            </div>
        </div>
    </div>
</div>

<!-- Main Header -->
<header class="bg-white shadow-md sticky top-0 z-50">
    <div class="max-w-7xl mx-auto px-8">
        <div class="flex items-center justify-between h-20">
            
            <!-- Logo -->
            <a href="home.php" class="flex items-center gap-3">
                <div class="w-10 h-10 bg-indigo-600 text-white rounded-2xl flex items-center justify-center text-2xl">
                    🫀
                </div>
                <div>
                    <span class="font-bold text-2xl text-gray-900">TSMHS</span>
                    <p class="text-[10px] text-gray-500 -mt-1 tracking-widest">THIKA SCHOOL OF MEDICAL & HEALTH SCIENCES</p>
                </div>
            </a>

            <!-- Desktop Navigation -->
            <nav class="hidden lg:flex items-center gap-8 text-sm font-medium">
                <a href="home.php" class="hover:text-indigo-600 transition-colors">Home</a>
                
                <div class="relative group">
                    <a href="about.php" class="flex items-center gap-1 hover:text-indigo-600 transition-colors">
                        About <i class="fas fa-chevron-down text-xs"></i>
                    </a>
                    <div class="mega-dropdown absolute hidden group-hover:block bg-white shadow-xl rounded-2xl p-8 w-[700px] mt-4 border">
                        <div class="grid grid-cols-3 gap-8">
                            <div>
                                <h4 class="font-bold text-indigo-600 mb-4">Institution</h4>
                                <ul class="space-y-2 text-sm">
                                    <li><a href="about.php" class="hover:text-indigo-600">About Us</a></li>
                                    <li><a href="mission.php" class="hover:text-indigo-600">Mission & Vision</a></li>
                                    <li><a href="history.php" class="hover:text-indigo-600">Our History</a></li>
                                    <li><a href="accreditation.php" class="hover:text-indigo-600">Accreditation</a></li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-bold text-indigo-600 mb-4">Campus</h4>
                                <ul class="space-y-2 text-sm">
                                    <li><a href="facilities.php" class="hover:text-indigo-600">Facilities</a></li>
                                    <li><a href="virtual_tour.php" class="hover:text-indigo-600">Virtual Tour</a></li>
                                    <li><a href="campus_map.php" class="hover:text-indigo-600">Campus Map</a></li>
                                    <li><a href="hostel.php" class="hover:text-indigo-600">Accommodation</a></li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-bold text-indigo-600 mb-4">Governance</h4>
                                <ul class="space-y-2 text-sm">
                                    <li><a href="leadership.php" class="hover:text-indigo-600">Leadership Team</a></li>
                                    <li><a href="board.php" class="hover:text-indigo-600">Board of Directors</a></li>
                                    <li><a href="policies.php" class="hover:text-indigo-600">Policies</a></li>
                                    <li><a href="reports.php" class="hover:text-indigo-600">Annual Reports</a></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative group">
                    <a href="courses.php" class="flex items-center gap-1 hover:text-indigo-600 transition-colors">
                        Courses <i class="fas fa-chevron-down text-xs"></i>
                    </a>
                    <div class="dropdown-menu absolute hidden group-hover:block bg-white shadow-xl rounded-2xl p-6 w-64 mt-4">
                        <a href="courses.php?cat=mbbs" class="block py-2 hover:text-indigo-600">MBBS</a>
                        <a href="courses.php?cat=bds" class="block py-2 hover:text-indigo-600">BDS</a>
                        <a href="courses.php?cat=nursing" class="block py-2 hover:text-indigo-600">Nursing</a>
                        <a href="courses.php?cat=pharmacy" class="block py-2 hover:text-indigo-600">Pharmacy</a>
                        <a href="courses.php?cat=public-health" class="block py-2 hover:text-indigo-600">Public Health</a>
                        <a href="courses.php?cat=postgraduate" class="block py-2 hover:text-indigo-600">Postgraduate</a>
                        <a href="courses.php?cat=diploma" class="block py-2 hover:text-indigo-600">Diplomas</a>
                    </div>
                </div>

                <div class="relative group">
                    <a href="#" class="flex items-center gap-1 hover:text-indigo-600 transition-colors">
                        Portals <i class="fas fa-chevron-down text-xs"></i>
                    </a>
                    <div class="dropdown-menu absolute hidden group-hover:block bg-white shadow-xl rounded-2xl p-6 w-64 mt-4">
                        <a href="student_portal.php" class="block py-2 hover:text-indigo-600">Student Portal</a>
                        <a href="staff_portal.php" class="block py-2 hover:text-indigo-600">Staff Portal</a>
                        <a href="admin/dashboard.php" class="block py-2 hover:text-indigo-600">Admin Portal</a>
                        <a href="parent_portal.php" class="block py-2 hover:text-indigo-600">Parent Portal</a>
                    </div>
                </div>

                <a href="fee.php" class="hover:text-indigo-600 transition-colors">Fee</a>
                <a href="contact.php" class="hover:text-indigo-600 transition-colors">Contact</a>
            </nav>

            <!-- Right Side Actions -->
            <div class="flex items-center gap-6">
                <button onclick="toggleSearch()" class="text-gray-600 hover:text-indigo-600">
                    <i class="fas fa-search text-xl"></i>
                </button>
                <a href="signin.php" 
                   class="bg-indigo-600 text-white px-8 py-3 rounded-2xl font-semibold hover:bg-indigo-700 transition-all">
                    Login
                </a>
            </div>
        </div>
    </div>
</header>

<!-- Search Overlay -->
<div id="searchOverlay" class="hidden fixed inset-0 bg-black/70 flex items-center justify-center z-[2000]">
    <div class="bg-white rounded-3xl w-full max-w-2xl mx-4 p-8">
        <div class="relative">
            <i class="fas fa-search absolute left-5 top-5 text-gray-400"></i>
            <input type="text" id="searchInput" 
                   class="w-full pl-12 pr-6 py-5 rounded-3xl border border-gray-200 focus:border-indigo-500 outline-none text-lg"
                   placeholder="Search courses, faculty, resources...">
        </div>
        <div class="mt-6">
            <p class="text-xs text-gray-500 mb-3">POPULAR SEARCHES</p>
            <div class="flex flex-wrap gap-3">
                <a href="#" class="text-sm bg-gray-100 hover:bg-gray-200 px-5 py-2 rounded-2xl">MBBS 2025</a>
                <a href="#" class="text-sm bg-gray-100 hover:bg-gray-200 px-5 py-2 rounded-2xl">Scholarships</a>
                <a href="#" class="text-sm bg-gray-100 hover:bg-gray-200 px-5 py-2 rounded-2xl">Fee Structure</a>
                <a href="#" class="text-sm bg-gray-100 hover:bg-gray-200 px-5 py-2 rounded-2xl">Exam Results</a>
            </div>
        </div>
        <button onclick="toggleSearch()" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600">
            <i class="fas fa-times text-2xl"></i>
        </button>
    </div>
</div>

<script>
function toggleSearch() {
    const overlay = document.getElementById('searchOverlay');
    overlay.classList.toggle('hidden');
    if (!overlay.classList.contains('hidden')) {
        document.getElementById('searchInput').focus();
    }
}
</script>