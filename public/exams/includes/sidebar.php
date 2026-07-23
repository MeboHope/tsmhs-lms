<?php
// public/exams/includes/sidebar.php

$currentPage = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? '';

if (!function_exists('activeExamNav')) {
    function activeExamNav($page, $currentPage) {
        return $page === $currentPage ? 'active' : '';
    }
}
?>

<div class="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-logo">
            <i class="fas fa-graduation-cap"></i>
        </div>
        <div class="sidebar-title">
            <h5>TSMHS LMS</h5>
            <span>Exams Center</span>
        </div>
    </div>

    <div class="sidebar-menu">
        <span class="menu-heading">Main Menu</span>

        <ul class="nav-list">
            <?php if (in_array($role, ['admin', 'Exams'], true)): ?>
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link <?php echo activeExamNav('dashboard.php', $currentPage); ?>">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
            <?php endif; ?>

            <li class="nav-item">
                <a href="marks_entry.php" class="nav-link <?php echo activeExamNav('marks_entry.php', $currentPage); ?>">
                    <i class="fas fa-edit"></i>
                    <span>Mark Entry</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="practical_assessment.php" class="nav-link <?php echo activeExamNav('practical_assessment.php', $currentPage); ?>">
                    <i class="fas fa-vials"></i>
                    <span>Practical Assessment</span>
                </a>
            </li>

            <li class="nav-item">
                <a href="results.php" class="nav-link <?php echo activeExamNav('results.php', $currentPage); ?>">
                    <i class="fas fa-list"></i>
                    <span>Results</span>
                </a>
            </li>
        </ul>

        <?php if (in_array($role, ['admin', 'Exams'], true)): ?>
            <span class="menu-heading">Processing</span>

            <ul class="nav-list">
                <li class="nav-item">
                    <a href="approve_results.php" class="nav-link <?php echo activeExamNav('approve_results.php', $currentPage); ?>">
                        <i class="fas fa-check-double"></i>
                        <span>Approve Results</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="exam_timetable.php" class="nav-link <?php echo activeExamNav('exam_timetable.php', $currentPage); ?>">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Exam Timetable</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="transcripts.php" class="nav-link <?php echo in_array($currentPage, ['transcripts.php', 'view_transcript.php'], true) ? 'active' : ''; ?>">
                        <i class="fas fa-file-contract"></i>
                        <span>Transcripts</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="manage_cards.php" class="nav-link <?php echo activeExamNav('manage_cards.php', $currentPage); ?>">
                        <i class="fas fa-id-badge"></i>
                        <span>Exam Cards</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="supplementary.php" class="nav-link <?php echo activeExamNav('supplementary.php', $currentPage); ?>">
                        <i class="fas fa-tools"></i>
                        <span>Supplementary</span>
                    </a>
                </li>
            </ul>

            <span class="menu-heading">Analytics & Reports</span>

            <ul class="nav-list">
                <li class="nav-item">
                    <a href="analytics.php" class="nav-link <?php echo activeExamNav('analytics.php', $currentPage); ?>">
                        <i class="fas fa-chart-line"></i>
                        <span>Analytics</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="reports.php" class="nav-link <?php echo activeExamNav('reports.php', $currentPage); ?>">
                        <i class="fas fa-chart-pie"></i>
                        <span>Reports</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="export_results.php" class="nav-link <?php echo activeExamNav('export_results.php', $currentPage); ?>">
                        <i class="fas fa-file-export"></i>
                        <span>Export Results</span>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="grading_policy.php" class="nav-link <?php echo activeExamNav('grading_policy.php', $currentPage); ?>">
                        <i class="fas fa-scale-balanced"></i>
                        <span>Grading Policy</span>
                    </a>
                </li>
            </ul>
        <?php endif; ?>

        <span class="menu-heading">Account</span>

        <ul class="nav-list">
            <li class="nav-item">
                <a href="profile.php" class="nav-link <?php echo activeExamNav('profile.php', $currentPage); ?>">
                    <i class="fas fa-user"></i>
                    <span>Profile</span>
                </a>
            </li>
        </ul>

        <hr class="nav-divider">

        <ul class="nav-list">
            <?php if ($role === 'admin'): ?>
                <li class="nav-item">
                    <a href="../admin/dashboard.php" class="nav-link text-warning">
                        <i class="fas fa-arrow-left"></i>
                        <span>Main Admin Portal</span>
                    </a>
                </li>
            <?php elseif ($role === 'instructor'): ?>
                <li class="nav-item">
                    <a href="../instructor/dashboard.php" class="nav-link text-warning">
                        <i class="fas fa-arrow-left"></i>
                        <span>Instructor Portal</span>
                    </a>
                </li>
            <?php else: ?>
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link text-warning">
                        <i class="fas fa-home"></i>
                        <span>Exams Home</span>
                    </a>
                </li>
            <?php endif; ?>
        </ul>
    </div>
</div>