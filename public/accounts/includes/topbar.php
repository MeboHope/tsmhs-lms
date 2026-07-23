<?php
// public/accounts/includes/topbar.php
// Safely check if a session is alive; if not, pull empty fallbacks
$top_user_name = isset($_SESSION['first_name']) ? ($_SESSION['first_name'] . ' ' . $_SESSION['last_name']) : 'Accountant User';
$top_user_dept = $_SESSION['department'] ?? 'Finance Office';
?>
<!-- Topbar Header -->
<nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow-sm border-bottom py-3 px-4" style="background: #ffffff; border-color: #e2e8f0 !important;">

    <!-- Sidebar Toggle (Hamburger Menu for Responsive Scaling) -->
    <button id="sidebarToggle" class="btn btn-link d-md-none rounded-circle mr-3 text-secondary">
        <i class="fa fa-bars text-xl"></i>
    </button>

    <!-- Welcome Department Indicator Badge -->
    <div class="d-none d-md-flex align-items-center">
        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2 fw-semibold rounded-pill">
            <i class="fas fa-balance-scale me-1"></i> Department of <?= htmlspecialchars($top_user_dept) ?>
        </span>
    </div>

    <!-- Right Side Header Utility Items -->
    <ul class="navbar-nav ms-auto align-items-center">

        <!-- Live Financial Status Indicator -->
        <li class="nav-item me-3 d-none d-lg-block">
            <span class="text-muted small"><i class="fas fa-circle text-success me-1"></i> Ledger Systems Online</span>
        </li>

        <div class="topbar-divider d-none d-sm-block border-end mx-3" style="height: 24px; border-color: #cbd5e1 !important;"></div>

        <!-- User Profile Dropdown Menu -->
        <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <div class="text-end me-2 d-none d-lg-block">
                    <span class="text-dark d-block fw-bold" style="font-size: 0.9rem; line-height: 1.2;"><?= htmlspecialchars($top_user_name) ?></span>
                    <small class="text-muted" style="font-size: 0.75rem;">Accountant</small>
                </div>
                <!-- Avatar image backup -->
                <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold shadow-sm" style="width: 40px; height: 40px; font-size: 1.1rem; border: 2px solid #ffffff;">
                    <?= strtoupper(substr($_SESSION['first_name'] ?? 'A', 0, 1)) ?>
                </div>
            </a>
            
            <!-- Dropdown Options -->
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2" aria-labelledby="userDropdown" style="border-radius: 8px;">
                <li>
                    <a class="dropdown-item py-2 px-3" href="../dashboard.php">
                        <i class="fas fa-columns fa-sm fa-fw me-2 text-gray-400"></i> Main Portal
                    </a>
                </li>
                <li>
                    <a class="dropdown-item py-2 px-3" href="../profile.php">
                        <i class="fas fa-user fa-sm fa-fw me-2 text-gray-400"></i> My Profile
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item py-2 px-3 text-danger" href="../logout.php">
                        <i class="fas fa-sign-out-alt fa-sm fa-fw me-2"></i> Sign Out
                    </a>
                </li>
            </ul>
        </li>

    </ul>

</nav>

<!-- JavaScript to handle responsive Sidebar Toggling -->
<script>
    document.addEventListener("DOMContentLoaded", function () {
        const sidebarToggle = document.getElementById("sidebarToggle");
        const sidebar = document.getElementById("sidebar");
        
        if (sidebarToggle && sidebar) {
            sidebarToggle.addEventListener("click", function (e) {
                e.preventDefault();
                sidebar.classList.toggle("d-none");
            });
        }
    });
</script>