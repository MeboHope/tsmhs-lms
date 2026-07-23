<?php
/**
 * Advanced Footer Template
 * Medical School LMS
 * Version: 2.0
 */

// Get current user role if logged in
$current_user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : null;
$is_logged_in = isset($_SESSION['user_id']);
$current_year = date('Y');
$user_name = isset($_SESSION['first_name']) ? $_SESSION['first_name'] : '';
?>

<!-- Pre-Footer CTA Section -->
<?php if (!$is_logged_in): ?>
<section class="pre-footer-cta">
    <div class="container">
        <div class="cta-wrapper">
            <div class="cta-content">
                <div class="cta-text">
                    <h3>Ready to Start Your Medical Journey?</h3>
                    <p>Join thousands of medical students advancing their careers with our comprehensive learning platform.</p>
                </div>
                <div class="cta-buttons">
                    <a href="signup.php" class="btn btn-cta-primary">
                        <i class="fas fa-rocket me-2"></i>Get Started Free
                    </a>
                    <a href="/demo" class="btn btn-cta-secondary">
                        <i class="fas fa-play-circle me-2"></i>Watch Demo
                    </a>
                </div>
            </div>
            <div class="cta-decoration">
                <div class="floating-card card-1">
                    <i class="fas fa-certificate"></i>
                </div>
                <div class="floating-card card-2">
                    <i class="fas fa-award"></i>
                </div>
                <div class="floating-card card-3">
                    <i class="fas fa-medal"></i>
                </div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Statistics Section -->
<section class="footer-stats">
    <div class="container">
        <div class="stats-grid">
            <div class="stat-item" data-aos="fade-up" data-aos-delay="100">
                <div class="stat-icon">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <div class="stat-content">
                    <span class="stat-number" data-count="15000">0</span>
                    <span class="stat-label">Active Students</span>
                </div>
            </div>
            <div class="stat-item" data-aos="fade-up" data-aos-delay="200">
                <div class="stat-icon">
                    <i class="fas fa-book-medical"></i>
                </div>
                <div class="stat-content">
                    <span class="stat-number" data-count="500">0</span>
                    <span class="stat-label">Courses Available</span>
                </div>
            </div>
            <div class="stat-item" data-aos="fade-up" data-aos-delay="300">
                <div class="stat-icon">
                    <i class="fas fa-chalkboard-teacher"></i>
                </div>
                <div class="stat-content">
                    <span class="stat-number" data-count="200">0</span>
                    <span class="stat-label">Expert Instructors</span>
                </div>
            </div>
            <div class="stat-item" data-aos="fade-up" data-aos-delay="400">
                <div class="stat-icon">
                    <i class="fas fa-hospital"></i>
                </div>
                <div class="stat-content">
                    <span class="stat-number" data-count="50">0</span>
                    <span class="stat-label">Partner Institutions</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Main Footer -->
<footer class="main-footer">
    <!-- Wave Decoration -->
    <div class="footer-wave">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320" preserveAspectRatio="none">
            <path fill="currentColor" fill-opacity="1" d="M0,96L48,112C96,128,192,160,288,186.7C384,213,480,235,576,213.3C672,192,768,128,864,128C960,128,1056,192,1152,208C1248,224,1344,192,1392,176L1440,160L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path>
        </svg>
    </div>

    <div class="footer-content">
        <div class="container">
            <div class="row g-4">
                <!-- Brand Section -->
                <div class="col-xl-4 col-lg-4 col-md-6">
                    <div class="footer-brand">
                        <a href="/" class="brand-logo">
                            <div class="logo-icon">
                                <i class="fas fa-heartbeat"></i>
                            </div>
                            <div class="logo-text">
                                <span class="logo-title">Thika School of Medical and Health Sciences</span>
                                <span class="logo-subtitle">Learning Management System</span>
                            </div>
                        </a>
                        <p class="brand-description">
                            Empowering the next generation of healthcare professionals with cutting-edge 
                            virtual labs, interactive case studies, and comprehensive medical education resources.
                        </p>
                        
                        <!-- Newsletter Subscription -->
                        <div class="newsletter-box">
                            <h6><i class="fas fa-envelope-open-text me-2"></i>Subscribe to Newsletter</h6>
                            <form class="newsletter-form" id="newsletterForm">
                                <div class="input-group">
                                    <input type="email" class="form-control" placeholder="Enter your email" required>
                                    <button type="submit" class="btn btn-newsletter">
                                        <i class="fas fa-paper-plane"></i>
                                    </button>
                                </div>
                                <div class="newsletter-feedback"></div>
                            </form>
                            <small class="text-muted">Get weekly updates on new courses and features</small>
                        </div>

                        <!-- Social Links -->
                        <div class="social-links">
                            <a href="#" class="social-link" data-tooltip="Facebook">
                                <i class="fab fa-facebook-f"></i>
                            </a>
                            <a href="#" class="social-link" data-tooltip="Twitter">
                                <i class="fab fa-twitter"></i>
                            </a>
                            <a href="#" class="social-link" data-tooltip="LinkedIn">
                                <i class="fab fa-linkedin-in"></i>
                            </a>
                            <a href="#" class="social-link" data-tooltip="YouTube">
                                <i class="fab fa-youtube"></i>
                            </a>
                            <a href="#" class="social-link" data-tooltip="Instagram">
                                <i class="fab fa-instagram"></i>
                            </a>
                            <a href="#" class="social-link" data-tooltip="Discord">
                                <i class="fab fa-discord"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Quick Links Section -->
                <div class="col-xl-2 col-lg-2 col-md-6">
                    <div class="footer-links">
                        <h5 class="footer-title">
                            <span class="title-icon"><i class="fas fa-link"></i></span>
                            Quick Links
                        </h5>
                        <ul class="links-list">
                            <?php if (!$is_logged_in): ?>
                                <li><a href="index.php"><i class="fas fa-chevron-right"></i>Home</a></li>
                                <li><a href="/about"><i class="fas fa-chevron-right"></i>About Us</a></li>
                                <li><a href="courses.php"><i class="fas fa-chevron-right"></i>Courses</a></li>
                                <li><a href="login.php"><i class="fas fa-chevron-right"></i>Login</a></li>
                                <li><a href="signup"><i class="fas fa-chevron-right"></i>Register</a></li>
                            <?php else: ?>
                                <li><a href="/<?php echo $current_user_role; ?>/dashboard"><i class="fas fa-chevron-right"></i>Dashboard</a></li>
                                <?php if ($current_user_role === 'student'): ?>
                                    <li><a href="/student/courses"><i class="fas fa-chevron-right"></i>My Courses</a></li>
                                    <li><a href="/student/courses/browse"><i class="fas fa-chevron-right"></i>Browse Courses</a></li>
                                    <li><a href="/student/grades"><i class="fas fa-chevron-right"></i>My Grades</a></li>
                                    <li><a href="/student/progress"><i class="fas fa-chevron-right"></i>Progress Report</a></li>
                                <?php elseif ($current_user_role === 'instructor'): ?>
                                    <li><a href="/instructor/courses"><i class="fas fa-chevron-right"></i>My Courses</a></li>
                                    <li><a href="/instructor/courses/create"><i class="fas fa-chevron-right"></i>Create Course</a></li>
                                    <li><a href="/instructor/students"><i class="fas fa-chevron-right"></i>Students</a></li>
                                    <li><a href="/instructor/analytics"><i class="fas fa-chevron-right"></i>Analytics</a></li>
                                <?php elseif ($current_user_role === 'admin'): ?>
                                    <li><a href="/admin/users"><i class="fas fa-chevron-right"></i>Manage Users</a></li>
                                    <li><a href="/admin/courses"><i class="fas fa-chevron-right"></i>Manage Courses</a></li>
                                    <li><a href="/admin/reports"><i class="fas fa-chevron-right"></i>Reports</a></li>
                                    <li><a href="/admin/settings"><i class="fas fa-chevron-right"></i>Settings</a></li>
                                <?php endif; ?>
                            <?php endif; ?>
                            <li><a href="/contact"><i class="fas fa-chevron-right"></i>Contact Us</a></li>
                        </ul>
                    </div>
                </div>

                <!-- Departments Section -->
                <div class="col-xl-2 col-lg-2 col-md-6">
                    <div class="footer-links">
                        <h5 class="footer-title">
                            <span class="title-icon"><i class="fas fa-hospital-user"></i></span>
                            Departments
                        </h5>
                        <ul class="links-list">
                            <li><a href="/departments/POTT"><i class="fas fa-chevron-right"></i>Perioperative Theatre Technology</a></li>
                            <li><a href="/departments/Health_Science"><i class="fas fa-chevron-right"></i>Health and Social Sciences</a></li>
                            <li><a href="/departments/Nutrition"><i class="fas fa-chevron-right"></i>Human Nutrition & Dietetics</a></li>
                            <li><a href="/departments/HRIT"><i class="fas fa-chevron-right"></i>Health Records & IT</a></li>
                            <li><a href="/departments/counseling"><i class="fas fa-chevron-right"></i>Counseling Psychology</a></li>
                            <li><a href="/departments/microbiology"><i class="fas fa-chevron-right"></i>Microbiology</a></li>
                            <li><a href="/departments/exams"><i class="fas fa-chevron-right"></i>Examination</a></li>
                        </ul>
                    </div>
                </div>

                <!-- Resources Section -->
                <div class="col-xl-2 col-lg-2 col-md-6">
                    <div class="footer-links">
                        <h5 class="footer-title">
                            <span class="title-icon"><i class="fas fa-book-reader"></i></span>
                            Resources
                        </h5>
                        <ul class="links-list">
                            <li><a href="/help"><i class="fas fa-chevron-right"></i>Help Center</a></li>
                            <li><a href="/faq"><i class="fas fa-chevron-right"></i>FAQ</a></li>
                            <li><a href="/tutorials"><i class="fas fa-chevron-right"></i>Video Tutorials</a></li>
                            <li><a href="/documentation"><i class="fas fa-chevron-right"></i>Documentation</a></li>
                            <li><a href="/blog"><i class="fas fa-chevron-right"></i>Blog</a></li>
                            <li><a href="/webinars"><i class="fas fa-chevron-right"></i>Webinars</a></li>
                            <li><a href="/research"><i class="fas fa-chevron-right"></i>Research Papers</a></li>
                        </ul>
                    </div>
                </div>

                <!-- Contact Section -->
                <div class="col-xl-2 col-lg-2 col-md-6">
                    <div class="footer-contact">
                        <h5 class="footer-title">
                            <span class="title-icon"><i class="fas fa-headset"></i></span>
                            Contact Us
                        </h5>
                        <ul class="contact-list">
                            <li>
                                <div class="contact-icon">
                                    <i class="fas fa-map-marker-alt"></i>
                                </div>
                                <div class="contact-info">
                                    <span>123 Medical Campus Drive</span>
                                    <span>Medical City, MC 12345</span>
                                </div>
                            </li>
                            <li>
                                <div class="contact-icon">
                                    <i class="fas fa-phone-alt"></i>
                                </div>
                                <div class="contact-info">
                                    <a href="tel:+1234567890">+(254) 0717 310 141</a>
                                    <span>Mon-Fri: 8AM - 5PM</span>
                                </div>
                            </li>
                            <li>
                                <div class="contact-icon">
                                    <i class="fas fa-envelope"></i>
                                </div>
                                <div class="contact-info">
                                    <a href="mailto:support@tsmhs-lms.edu">support@tsmhs-lms.edu</a>
                                    <a href="mailto:info@tsmhs-lms.edu">info@tsmhs-lms.edu</a>
                                </div>
                            </li>
                        </ul>

                        <!-- App Download Badges -->
                        <div class="app-downloads">
                            <h6>Download Our App</h6>
                            <div class="app-badges">
                                <a href="#" class="app-badge">
                                    <img src="/assets/images/app-store-badge.svg" alt="Download on App Store">
                                </a>
                                <a href="#" class="app-badge">
                                    <img src="/assets/images/google-play-badge.svg" alt="Get it on Google Play">
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Partners & Certifications -->
            <div class="footer-partners">
                <div class="partners-header">
                    <h6>Accredited By & Partners</h6>
                </div>
                <div class="partners-logos">
                    <div class="partner-logo" data-tooltip="World Health Organization">
                        <i class="fas fa-globe-americas"></i>
                        <span>WHO</span>
                    </div>
                    <div class="partner-logo" data-tooltip="American Medical Association">
                        <i class="fas fa-staff-aesculapius"></i>
                        <span>AMA</span>
                    </div>
                    <div class="partner-logo" data-tooltip="Medical Council">
                        <i class="fas fa-university"></i>
                        <span>LCME</span>
                    </div>
                    <div class="partner-logo" data-tooltip="Healthcare Education Board">
                        <i class="fas fa-shield-alt"></i>
                        <span>HEB</span>
                    </div>
                    <div class="partner-logo" data-tooltip="International Medical Graduate">
                        <i class="fas fa-certificate"></i>
                        <span>ECFMG</span>
                    </div>
                    <div class="partner-logo" data-tooltip="National Board of Medical Examiners">
                        <i class="fas fa-award"></i>
                        <span>NBME</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer Bottom -->
    <div class="footer-bottom">
        <div class="container">
            <div class="bottom-content">
                <div class="copyright">
                    <p>
                        &copy; <?php echo $current_year; ?> <strong>Thika School of Medical and Health Sciences (TSMHS) Campus LMS</strong>. All Rights Reserved. 
                        <span class="separator">|</span>
                        Made with <i class="fas fa-heart text-danger pulse"></i> for Medical Education
                    </p>
                </div>
                <div class="legal-links">
                    <a href="/privacy-policy">Privacy Policy</a>
                    <a href="/terms-of-service">Terms of Service</a>
                    <a href="/cookie-policy">Cookie Policy</a>
                    <a href="/accessibility">Accessibility</a>
                    <a href="/sitemap">Sitemap</a>
                    <?php if ($is_logged_in && $current_user_role === 'admin'): ?>
                        <a href="/admin/settings" class="admin-link">
                            <i class="fas fa-cog"></i> Admin Settings
                        </a>
                    <?php endif; ?>
                </div>
                <div class="language-selector">
                    <div class="dropdown">
                        <button class="btn btn-language dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <i class="fas fa-globe me-2"></i>English (US)
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="#"><span class="fi fi-us me-2"></span>English (US)</a></li>
                            <li><a class="dropdown-item" href="#"><span class="fi fi-gb me-2"></span>English (UK)</a></li>
                            <li><a class="dropdown-item" href="#"><span class="fi fi-es me-2"></span>Español</a></li>
                            <li><a class="dropdown-item" href="#"><span class="fi fi-fr me-2"></span>Français</a></li>
                            <li><a class="dropdown-item" href="#"><span class="fi fi-de me-2"></span>Deutsch</a></li>
                            <li><a class="dropdown-item" href="#"><span class="fi fi-cn me-2"></span>中文</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</footer>

<!-- Back to Top Button -->
<button id="backToTop" class="back-to-top" aria-label="Back to top">
    <i class="fas fa-arrow-up"></i>
    <svg class="progress-ring" width="46" height="46">
        <circle class="progress-ring-circle" stroke="#007bff" stroke-width="3" fill="transparent" r="20" cx="23" cy="23"/>
    </svg>
</button>

<!-- Live Chat Widget -->
<div class="chat-widget" id="chatWidget">
    <button class="chat-toggle" id="chatToggle" aria-label="Toggle chat">
        <span class="chat-icon">
            <i class="fas fa-comments"></i>
        </span>
        <span class="chat-close">
            <i class="fas fa-times"></i>
        </span>
        <span class="chat-notification">1</span>
    </button>
    <div class="chat-box" id="chatBox">
        <div class="chat-header">
            <div class="chat-avatar">
                <img src="/assets/images/support-avatar.png" alt="Support">
                <span class="status-dot online"></span>
            </div>
            <div class="chat-title">
                <h6>Support Team</h6>
                <span>We typically reply within 5 mins</span>
            </div>
            <button class="chat-minimize" id="chatMinimize">
                <i class="fas fa-minus"></i>
            </button>
        </div>
        <div class="chat-messages" id="chatMessages">
            <div class="message bot">
                <div class="message-avatar">
                    <img src="/assets/images/bot-avatar.png" alt="Bot">
                </div>
                <div class="message-content">
                    <p>👋 Hello<?php echo $user_name ? ', ' . htmlspecialchars($user_name) : ''; ?>! How can we help you today?</p>
                    <span class="message-time">Just now</span>
                </div>
            </div>
            <div class="quick-replies">
                <button class="quick-reply" data-message="I need help with courses">Course Help</button>
                <button class="quick-reply" data-message="Technical support needed">Technical Support</button>
                <button class="quick-reply" data-message="Billing question">Billing</button>
                <button class="quick-reply" data-message="Other inquiry">Other</button>
            </div>
        </div>
        <div class="chat-input">
            <form id="chatForm">
                <input type="text" placeholder="Type your message..." id="chatInput">
                <button type="submit" class="send-btn">
                    <i class="fas fa-paper-plane"></i>
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Cookie Consent Banner -->
<div class="cookie-consent" id="cookieConsent">
    <div class="cookie-content">
        <div class="cookie-icon">
            <i class="fas fa-cookie-bite"></i>
        </div>
        <div class="cookie-text">
            <p>We use cookies to enhance your learning experience and analyze our traffic. By continuing to use our site, you consent to our use of cookies.</p>
        </div>
        <div class="cookie-actions">
            <button class="btn btn-cookie-settings" id="cookieSettings">
                <i class="fas fa-cog me-1"></i>Settings
            </button>
            <button class="btn btn-cookie-accept" id="cookieAccept">
                <i class="fas fa-check me-1"></i>Accept All
            </button>
        </div>
    </div>
</div>

<!-- Footer Styles -->
<style>
    :root {
        --footer-bg: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
        --footer-text: #b8c5d6;
        --footer-heading: #ffffff;
        --footer-link: #8892b0;
        --footer-link-hover: #64ffda;
        --footer-accent: #007bff;
        --footer-accent-secondary: #00d4ff;
        --footer-border: rgba(255, 255, 255, 0.1);
        --glass-bg: rgba(255, 255, 255, 0.05);
        --glass-border: rgba(255, 255, 255, 0.1);
    }

    /* Pre-Footer CTA Section */
    .pre-footer-cta {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        padding: 60px 0;
        position: relative;
        overflow: hidden;
    }

    .pre-footer-cta::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
    }

    .cta-wrapper {
        display: flex;
        align-items: center;
        justify-content: space-between;
        position: relative;
        z-index: 1;
    }

    .cta-content {
        display: flex;
        align-items: center;
        gap: 40px;
        flex-wrap: wrap;
    }

    .cta-text h3 {
        color: #fff;
        font-size: 1.8rem;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .cta-text p {
        color: rgba(255, 255, 255, 0.8);
        margin: 0;
        font-size: 1.1rem;
    }

    .cta-buttons {
        display: flex;
        gap: 15px;
    }

    .btn-cta-primary {
        background: #fff;
        color: #764ba2;
        padding: 14px 30px;
        border-radius: 50px;
        font-weight: 600;
        transition: all 0.3s ease;
        border: none;
        text-decoration: none;
    }

    .btn-cta-primary:hover {
        background: #f8f9fa;
        transform: translateY(-3px);
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        color: #764ba2;
    }

    .btn-cta-secondary {
        background: transparent;
        color: #fff;
        padding: 14px 30px;
        border-radius: 50px;
        font-weight: 600;
        transition: all 0.3s ease;
        border: 2px solid rgba(255, 255, 255, 0.5);
        text-decoration: none;
    }

    .btn-cta-secondary:hover {
        background: rgba(255, 255, 255, 0.1);
        border-color: #fff;
        color: #fff;
    }

    .cta-decoration {
        position: absolute;
        right: 0;
        top: 50%;
        transform: translateY(-50%);
    }

    .floating-card {
        position: absolute;
        width: 60px;
        height: 60px;
        background: rgba(255, 255, 255, 0.15);
        backdrop-filter: blur(10px);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 24px;
        animation: float 3s ease-in-out infinite;
    }

    .floating-card.card-1 {
        right: 50px;
        top: -30px;
        animation-delay: 0s;
    }

    .floating-card.card-2 {
        right: 130px;
        top: 20px;
        animation-delay: 0.5s;
    }

    .floating-card.card-3 {
        right: 80px;
        top: 70px;
        animation-delay: 1s;
    }

    @keyframes float {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-15px); }
    }

    /* Statistics Section */
    .footer-stats {
        background: linear-gradient(180deg, #f8f9fa 0%, #e9ecef 100%);
        padding: 50px 0;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 30px;
    }

    .stat-item {
        display: flex;
        align-items: center;
        gap: 20px;
        padding: 25px 30px;
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
        transition: all 0.3s ease;
    }

    .stat-item:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 40px rgba(0, 0, 0, 0.1);
    }

    .stat-icon {
        width: 70px;
        height: 70px;
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 28px;
        flex-shrink: 0;
    }

    .stat-content {
        display: flex;
        flex-direction: column;
    }

    .stat-number {
        font-size: 2.2rem;
        font-weight: 800;
        color: #1a1a2e;
        line-height: 1;
    }

    .stat-number::after {
        content: '+';
    }

    .stat-label {
        color: #6c757d;
        font-size: 0.95rem;
        font-weight: 500;
        margin-top: 5px;
    }

    /* Main Footer */
    .main-footer {
        position: relative;
        background: var(--footer-bg);
        color: var(--footer-text);
        overflow: hidden;
    }

    .footer-wave {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        transform: translateY(-99%);
        color: #1a1a2e;
    }

    .footer-wave svg {
        display: block;
        width: 100%;
        height: 80px;
    }

    .footer-content {
        padding: 80px 0 40px;
        position: relative;
        z-index: 1;
    }

    .footer-content::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: radial-gradient(circle at 20% 50%, rgba(0, 123, 255, 0.1) 0%, transparent 50%),
                    radial-gradient(circle at 80% 20%, rgba(100, 255, 218, 0.05) 0%, transparent 30%);
        pointer-events: none;
    }

    /* Brand Section */
    .footer-brand {
        padding-right: 40px;
    }

    .brand-logo {
        display: flex;
        align-items: center;
        gap: 15px;
        text-decoration: none;
        margin-bottom: 20px;
    }

    .logo-icon {
        width: 55px;
        height: 55px;
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 26px;
        transition: all 0.3s ease;
    }

    .brand-logo:hover .logo-icon {
        transform: rotate(10deg) scale(1.05);
    }

    .logo-text {
        display: flex;
        flex-direction: column;
    }

    .logo-title {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--footer-heading);
    }

    .logo-subtitle {
        font-size: 0.75rem;
        color: var(--footer-text);
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .brand-description {
        color: var(--footer-text);
        line-height: 1.7;
        margin-bottom: 25px;
    }

    /* Newsletter */
    .newsletter-box {
        background: var(--glass-bg);
        backdrop-filter: blur(10px);
        border: 1px solid var(--glass-border);
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 25px;
    }

    .newsletter-box h6 {
        color: var(--footer-heading);
        font-weight: 600;
        margin-bottom: 15px;
    }

    .newsletter-form .input-group {
        background: rgba(255, 255, 255, 0.1);
        border-radius: 50px;
        padding: 5px;
    }

    .newsletter-form .form-control {
        background: transparent;
        border: none;
        color: #fff;
        padding: 12px 20px;
    }

    .newsletter-form .form-control::placeholder {
        color: rgba(255, 255, 255, 0.5);
    }

    .newsletter-form .form-control:focus {
        box-shadow: none;
        background: transparent;
    }

    .btn-newsletter {
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        color: #fff;
        border-radius: 50px !important;
        padding: 12px 20px;
        border: none;
        transition: all 0.3s ease;
    }

    .btn-newsletter:hover {
        transform: scale(1.05);
        box-shadow: 0 5px 20px rgba(0, 123, 255, 0.4);
        color: #fff;
    }

    .newsletter-box small {
        display: block;
        margin-top: 10px;
        color: rgba(255, 255, 255, 0.5);
    }

    .newsletter-feedback {
        margin-top: 10px;
        font-size: 0.85rem;
    }

    .newsletter-feedback.success {
        color: #28a745;
    }

    .newsletter-feedback.error {
        color: #dc3545;
    }

    /* Social Links */
    .social-links {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
    }

    .social-link {
        width: 42px;
        height: 42px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--glass-bg);
        border: 1px solid var(--glass-border);
        border-radius: 10px;
        color: var(--footer-text);
        font-size: 1rem;
        transition: all 0.3s ease;
        position: relative;
    }

    .social-link:hover {
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        border-color: transparent;
        color: #fff;
        transform: translateY(-3px);
    }

    .social-link[data-tooltip]::after {
        content: attr(data-tooltip);
        position: absolute;
        bottom: 100%;
        left: 50%;
        transform: translateX(-50%);
        background: #333;
        color: #fff;
        padding: 5px 10px;
        border-radius: 5px;
        font-size: 0.75rem;
        white-space: nowrap;
        opacity: 0;
        visibility: hidden;
        transition: all 0.3s ease;
        margin-bottom: 8px;
    }

    .social-link[data-tooltip]:hover::after {
        opacity: 1;
        visibility: visible;
    }

    /* Footer Links */
    .footer-links, .footer-contact {
        padding-left: 20px;
    }

    .footer-title {
        color: var(--footer-heading);
        font-size: 1.1rem;
        font-weight: 600;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .title-icon {
        width: 35px;
        height: 35px;
        background: linear-gradient(135deg, rgba(0, 123, 255, 0.2) 0%, rgba(0, 212, 255, 0.2) 100%);
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--footer-accent-secondary);
        font-size: 0.9rem;
    }

    .links-list {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .links-list li {
        margin-bottom: 12px;
    }

    .links-list a {
        color: var(--footer-link);
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 10px;
        transition: all 0.3s ease;
        font-size: 0.95rem;
    }

    .links-list a i {
        font-size: 0.6rem;
        transition: transform 0.3s ease;
        color: var(--footer-accent);
    }

    .links-list a:hover {
        color: var(--footer-link-hover);
        padding-left: 5px;
    }

    .links-list a:hover i {
        transform: translateX(3px);
    }

    /* Contact List */
    .contact-list {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .contact-list li {
        display: flex;
        gap: 15px;
        margin-bottom: 20px;
    }

    .contact-icon {
        width: 40px;
        height: 40px;
        background: var(--glass-bg);
        border: 1px solid var(--glass-border);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--footer-accent-secondary);
        font-size: 1rem;
        flex-shrink: 0;
    }

    .contact-info {
        display: flex;
        flex-direction: column;
        font-size: 0.9rem;
    }

    .contact-info a {
        color: var(--footer-text);
        text-decoration: none;
        transition: color 0.3s ease;
    }

    .contact-info a:hover {
        color: var(--footer-link-hover);
    }

    .contact-info span {
        color: var(--footer-link);
        font-size: 0.85rem;
    }

    /* App Downloads */
    .app-downloads {
        margin-top: 25px;
        padding-top: 20px;
        border-top: 1px solid var(--footer-border);
    }

    .app-downloads h6 {
        color: var(--footer-heading);
        font-size: 0.95rem;
        margin-bottom: 15px;
    }

    .app-badges {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .app-badge img {
        height: 38px;
        transition: transform 0.3s ease;
    }

    .app-badge:hover img {
        transform: scale(1.05);
    }

    /* Partners Section */
    .footer-partners {
        margin-top: 50px;
        padding-top: 40px;
        border-top: 1px solid var(--footer-border);
    }

    .partners-header h6 {
        color: var(--footer-text);
        text-align: center;
        text-transform: uppercase;
        letter-spacing: 2px;
        font-size: 0.85rem;
        margin-bottom: 30px;
    }

    .partners-logos {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 40px;
        flex-wrap: wrap;
    }

    .partner-logo {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        color: var(--footer-link);
        opacity: 0.6;
        transition: all 0.3s ease;
        cursor: pointer;
        position: relative;
    }

    .partner-logo i {
        font-size: 2rem;
    }

    .partner-logo span {
        font-size: 0.75rem;
        font-weight: 600;
        letter-spacing: 1px;
    }

    .partner-logo:hover {
        opacity: 1;
        color: var(--footer-link-hover);
        transform: translateY(-3px);
    }

    .partner-logo[data-tooltip]::after {
        content: attr(data-tooltip);
        position: absolute;
        bottom: 100%;
        left: 50%;
        transform: translateX(-50%);
        background: #333;
        color: #fff;
        padding: 8px 15px;
        border-radius: 8px;
        font-size: 0.8rem;
        white-space: nowrap;
        opacity: 0;
        visibility: hidden;
        transition: all 0.3s ease;
        margin-bottom: 10px;
    }

    .partner-logo[data-tooltip]:hover::after {
        opacity: 1;
        visibility: visible;
    }

    /* Footer Bottom */
    .footer-bottom {
        background: rgba(0, 0, 0, 0.3);
        padding: 20px 0;
    }

    .bottom-content {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 20px;
    }

    .copyright p {
        margin: 0;
        color: var(--footer-link);
        font-size: 0.9rem;
    }

    .copyright strong {
        color: var(--footer-heading);
    }

    .copyright .separator {
        margin: 0 10px;
        color: var(--footer-border);
    }

    .copyright .pulse {
        animation: pulse 1.5s ease infinite;
    }

    @keyframes pulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.2); }
    }

    .legal-links {
        display: flex;
        gap: 20px;
        flex-wrap: wrap;
    }

    .legal-links a {
        color: var(--footer-link);
        text-decoration: none;
        font-size: 0.85rem;
        transition: color 0.3s ease;
        position: relative;
    }

    .legal-links a::after {
        content: '';
        position: absolute;
        bottom: -2px;
        left: 0;
        width: 0;
        height: 1px;
        background: var(--footer-link-hover);
        transition: width 0.3s ease;
    }

    .legal-links a:hover {
        color: var(--footer-link-hover);
    }

    .legal-links a:hover::after {
        width: 100%;
    }

    .legal-links .admin-link {
        color: var(--footer-accent);
        font-weight: 500;
    }

    /* Language Selector */
    .btn-language {
        background: var(--glass-bg);
        border: 1px solid var(--glass-border);
        color: var(--footer-text);
        font-size: 0.85rem;
        padding: 8px 15px;
        border-radius: 8px;
        transition: all 0.3s ease;
    }

    .btn-language:hover {
        background: rgba(255, 255, 255, 0.1);
        color: var(--footer-heading);
    }

    .language-selector .dropdown-menu {
        background: #1a1a2e;
        border: 1px solid var(--glass-border);
        border-radius: 10px;
        padding: 8px;
    }

    .language-selector .dropdown-item {
        color: var(--footer-text);
        border-radius: 6px;
        padding: 10px 15px;
    }

    .language-selector .dropdown-item:hover {
        background: var(--glass-bg);
        color: var(--footer-heading);
    }

    /* Back to Top Button */
    .back-to-top {
        position: fixed;
        bottom: 100px;
        right: 30px;
        width: 46px;
        height: 46px;
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        border: none;
        border-radius: 50%;
        color: #fff;
        cursor: pointer;
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 999;
        transition: all 0.3s ease;
        box-shadow: 0 4px 15px rgba(0, 123, 255, 0.4);
    }

    .back-to-top:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 25px rgba(0, 123, 255, 0.5);
    }

    .back-to-top.visible {
        display: flex;
    }

    .back-to-top .progress-ring {
        position: absolute;
        transform: rotate(-90deg);
    }

    .back-to-top .progress-ring-circle {
        stroke-dasharray: 125.6;
        stroke-dashoffset: 125.6;
        transition: stroke-dashoffset 0.1s linear;
    }

    /* Chat Widget */
    .chat-widget {
        position: fixed;
        bottom: 30px;
        right: 30px;
        z-index: 1000;
    }

    .chat-toggle {
        width: 60px;
        height: 60px;
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        border: none;
        border-radius: 50%;
        color: #fff;
        cursor: pointer;
        box-shadow: 0 4px 20px rgba(0, 123, 255, 0.4);
        transition: all 0.3s ease;
        position: relative;
    }

    .chat-toggle:hover {
        transform: scale(1.05);
        box-shadow: 0 8px 30px rgba(0, 123, 255, 0.5);
    }

    .chat-toggle .chat-icon,
    .chat-toggle .chat-close {
        font-size: 1.5rem;
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        transition: all 0.3s ease;
    }

    .chat-toggle .chat-close {
        opacity: 0;
        transform: translate(-50%, -50%) scale(0);
    }

    .chat-widget.active .chat-toggle .chat-icon {
        opacity: 0;
        transform: translate(-50%, -50%) scale(0);
    }

    .chat-widget.active .chat-toggle .chat-close {
        opacity: 1;
        transform: translate(-50%, -50%) scale(1);
    }

    .chat-notification {
        position: absolute;
        top: -5px;
        right: -5px;
        width: 22px;
        height: 22px;
        background: #dc3545;
        border-radius: 50%;
        font-size: 0.75rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 2px solid #fff;
    }

    .chat-box {
        position: absolute;
        bottom: 80px;
        right: 0;
        width: 360px;
        background: #fff;
        border-radius: 20px;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
        overflow: hidden;
        display: none;
        flex-direction: column;
    }

    .chat-widget.active .chat-box {
        display: flex;
        animation: slideUp 0.3s ease;
    }

    @keyframes slideUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .chat-header {
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        padding: 15px 20px;
        display: flex;
        align-items: center;
        gap: 12px;
        color: #fff;
    }

    .chat-avatar {
        position: relative;
    }

    .chat-avatar img {
        width: 45px;
        height: 45px;
        border-radius: 50%;
        border: 2px solid rgba(255, 255, 255, 0.5);
    }

    .status-dot {
        position: absolute;
        bottom: 2px;
        right: 2px;
        width: 12px;
        height: 12px;
        border-radius: 50%;
        border: 2px solid #fff;
    }

    .status-dot.online {
        background: #28a745;
    }

    .chat-title h6 {
        margin: 0;
        font-weight: 600;
    }

    .chat-title span {
        font-size: 0.8rem;
        opacity: 0.8;
    }

    .chat-minimize {
        margin-left: auto;
        background: rgba(255, 255, 255, 0.2);
        border: none;
        width: 30px;
        height: 30px;
        border-radius: 50%;
        color: #fff;
        cursor: pointer;
        transition: background 0.3s ease;
    }

    .chat-minimize:hover {
        background: rgba(255, 255, 255, 0.3);
    }

    .chat-messages {
        flex: 1;
        padding: 20px;
        min-height: 250px;
        max-height: 350px;
        overflow-y: auto;
        background: #f8f9fa;
    }

    .message {
        display: flex;
        gap: 10px;
        margin-bottom: 15px;
    }

    .message-avatar img {
        width: 35px;
        height: 35px;
        border-radius: 50%;
    }

    .message-content {
        background: #fff;
        padding: 12px 15px;
        border-radius: 15px;
        border-top-left-radius: 5px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        max-width: 80%;
    }

    .message-content p {
        margin: 0;
        font-size: 0.9rem;
        color: #333;
    }

    .message-time {
        font-size: 0.75rem;
        color: #999;
        margin-top: 5px;
        display: block;
    }

    .quick-replies {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 15px;
    }

    .quick-reply {
        background: #fff;
        border: 1px solid #007bff;
        color: #007bff;
        padding: 8px 15px;
        border-radius: 20px;
        font-size: 0.85rem;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .quick-reply:hover {
        background: #007bff;
        color: #fff;
    }

    .chat-input {
        padding: 15px;
        background: #fff;
        border-top: 1px solid #eee;
    }

    .chat-input form {
        display: flex;
        gap: 10px;
    }

    .chat-input input {
        flex: 1;
        border: 1px solid #ddd;
        border-radius: 25px;
        padding: 12px 20px;
        font-size: 0.9rem;
        outline: none;
        transition: border-color 0.3s ease;
    }

    .chat-input input:focus {
        border-color: #007bff;
    }

    .send-btn {
        width: 45px;
        height: 45px;
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        border: none;
        border-radius: 50%;
        color: #fff;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .send-btn:hover {
        transform: scale(1.05);
    }

    /* Cookie Consent */
    .cookie-consent {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: #1a1a2e;
        padding: 20px;
        z-index: 9999;
        transform: translateY(100%);
        transition: transform 0.5s ease;
        box-shadow: 0 -5px 30px rgba(0, 0, 0, 0.2);
    }

    .cookie-consent.show {
        transform: translateY(0);
    }

    .cookie-content {
        max-width: 1200px;
        margin: 0 auto;
        display: flex;
        align-items: center;
        gap: 20px;
        flex-wrap: wrap;
    }

    .cookie-icon {
        font-size: 2.5rem;
        color: #f4a261;
    }

    .cookie-text {
        flex: 1;
        min-width: 300px;
    }

    .cookie-text p {
        margin: 0;
        color: #b8c5d6;
        font-size: 0.9rem;
        line-height: 1.6;
    }

    .cookie-actions {
        display: flex;
        gap: 10px;
    }

    .btn-cookie-settings {
        background: transparent;
        border: 1px solid rgba(255, 255, 255, 0.3);
        color: #fff;
        padding: 10px 20px;
        border-radius: 8px;
        transition: all 0.3s ease;
    }

    .btn-cookie-settings:hover {
        background: rgba(255, 255, 255, 0.1);
        border-color: rgba(255, 255, 255, 0.5);
        color: #fff;
    }

    .btn-cookie-accept {
        background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%);
        border: none;
        color: #fff;
        padding: 10px 25px;
        border-radius: 8px;
        font-weight: 500;
        transition: all 0.3s ease;
    }

    .btn-cookie-accept:hover {
        transform: scale(1.02);
        box-shadow: 0 5px 20px rgba(0, 123, 255, 0.4);
        color: #fff;
    }

    /* Responsive Styles */
    @media (max-width: 1199px) {
        .stats-grid {
            grid-template-columns: repeat(2, 1fr);
        }

        .footer-brand {
            padding-right: 0;
        }

        .footer-links, .footer-contact {
            padding-left: 0;
        }
    }

    @media (max-width: 991px) {
        .cta-content {
            flex-direction: column;
            text-align: center;
        }

        .cta-buttons {
            justify-content: center;
        }

        .cta-decoration {
            display: none;
        }

        .footer-content {
            padding: 60px 0 30px;
        }

        .bottom-content {
            justify-content: center;
            text-align: center;
        }

        .legal-links {
            justify-content: center;
        }
    }

    @media (max-width: 767px) {
        .pre-footer-cta {
            padding: 40px 0;
        }

        .cta-text h3 {
            font-size: 1.4rem;
        }

        .cta-buttons {
            flex-direction: column;
            width: 100%;
        }

        .cta-buttons .btn {
            width: 100%;
        }

        .stats-grid {
            grid-template-columns: 1fr;
        }

        .stat-item {
            padding: 20px;
        }

        .stat-number {
            font-size: 1.8rem;
        }

        .partners-logos {
            gap: 25px;
        }

        .chat-box {
            width: calc(100vw - 30px);
            right: -15px;
        }

        .back-to-top {
            right: 15px;
            bottom: 90px;
        }

        .chat-widget {
            right: 15px;
        }

        .cookie-content {
            flex-direction: column;
            text-align: center;
        }

        .cookie-icon {
            display: none;
        }

        .cookie-actions {
            width: 100%;
            justify-content: center;
        }
    }

    @media (max-width: 576px) {
        .newsletter-form .input-group {
            flex-direction: column;
            background: transparent;
            padding: 0;
            gap: 10px;
        }

        .newsletter-form .form-control {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50px;
            text-align: center;
        }

        .btn-newsletter {
            width: 100%;
            padding: 15px;
        }

        .social-links {
            justify-content: center;
        }

        .app-badges {
            justify-content: center;
        }
    }
</style>

<!-- Footer Scripts -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    
    // Animated Counter
    function animateCounters() {
        const counters = document.querySelectorAll('.stat-number');
        const speed = 200;

        counters.forEach(counter => {
            const target = +counter.getAttribute('data-count');
            const count = +counter.innerText;
            const increment = target / speed;

            if (count < target) {
                counter.innerText = Math.ceil(count + increment);
                setTimeout(() => animateCounters(), 1);
            } else {
                counter.innerText = target.toLocaleString();
            }
        });
    }

    // Intersection Observer for Counter Animation
    const statsSection = document.querySelector('.footer-stats');
    let hasAnimated = false;

    const statsObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting && !hasAnimated) {
                hasAnimated = true;
                animateCounters();
            }
        });
    }, { threshold: 0.5 });

    if (statsSection) {
        statsObserver.observe(statsSection);
    }

    // Back to Top Button with Scroll Progress
    const backToTop = document.getElementById('backToTop');
    const progressCircle = document.querySelector('.progress-ring-circle');
    const circumference = 2 * Math.PI * 20;

    if (progressCircle) {
        progressCircle.style.strokeDasharray = circumference;
    }

    window.addEventListener('scroll', function() {
        const scrollTop = window.pageYOffset;
        const docHeight = document.documentElement.scrollHeight - window.innerHeight;
        const scrollPercent = scrollTop / docHeight;

        // Show/hide button
        if (scrollTop > 300) {
            backToTop.classList.add('visible');
        } else {
            backToTop.classList.remove('visible');
        }

        // Update progress circle
        if (progressCircle) {
            const offset = circumference - (scrollPercent * circumference);
            progressCircle.style.strokeDashoffset = offset;
        }
    });

    backToTop.addEventListener('click', function() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    });

    // Newsletter Form Submission
    const newsletterForm = document.getElementById('newsletterForm');
    const newsletterFeedback = document.querySelector('.newsletter-feedback');

    if (newsletterForm) {
        newsletterForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const email = this.querySelector('input[type="email"]').value;

            // Simulate form submission
            newsletterFeedback.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Subscribing...';
            newsletterFeedback.className = 'newsletter-feedback';

            setTimeout(() => {
                newsletterFeedback.innerHTML = '<i class="fas fa-check-circle me-2"></i>Successfully subscribed!';
                newsletterFeedback.className = 'newsletter-feedback success';
                newsletterForm.reset();

                setTimeout(() => {
                    newsletterFeedback.innerHTML = '';
                }, 3000);
            }, 1500);
        });
    }

    // Chat Widget
    const chatWidget = document.getElementById('chatWidget');
    const chatToggle = document.getElementById('chatToggle');
    const chatMinimize = document.getElementById('chatMinimize');
    const chatForm = document.getElementById('chatForm');
    const chatInput = document.getElementById('chatInput');
    const chatMessages = document.getElementById('chatMessages');
    const quickReplies = document.querySelectorAll('.quick-reply');

    if (chatToggle) {
        chatToggle.addEventListener('click', function() {
            chatWidget.classList.toggle('active');
            // Remove notification when opened
            const notification = this.querySelector('.chat-notification');
            if (notification && chatWidget.classList.contains('active')) {
                notification.style.display = 'none';
            }
        });
    }

    if (chatMinimize) {
        chatMinimize.addEventListener('click', function() {
            chatWidget.classList.remove('active');
        });
    }

    // Quick Replies
    quickReplies.forEach(btn => {
        btn.addEventListener('click', function() {
            const message = this.getAttribute('data-message');
            addUserMessage(message);
            
            // Hide quick replies
            document.querySelector('.quick-replies').style.display = 'none';
            
            // Simulate bot response
            setTimeout(() => {
                addBotMessage("Thank you for your message. A support agent will be with you shortly. In the meantime, you can browse our FAQ section for quick answers.");
            }, 1000);
        });
    });

    // Chat Form Submission
    if (chatForm) {
        chatForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const message = chatInput.value.trim();
            
            if (message) {
                addUserMessage(message);
                chatInput.value = '';
                
                // Simulate typing indicator and response
                setTimeout(() => {
                    addBotMessage("Thank you for your message! Our team will respond shortly.");
                }, 1500);
            }
        });
    }

    function addUserMessage(text) {
        const messageDiv = document.createElement('div');
        messageDiv.className = 'message user';
        messageDiv.style.justifyContent = 'flex-end';
        messageDiv.innerHTML = `
            <div class="message-content" style="background: linear-gradient(135deg, #007bff 0%, #00d4ff 100%); color: #fff; border-radius: 15px; border-top-right-radius: 5px; border-top-left-radius: 15px;">
                <p>${escapeHtml(text)}</p>
                <span class="message-time" style="color: rgba(255,255,255,0.7);">Just now</span>
            </div>
        `;
        chatMessages.appendChild(messageDiv);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    function addBotMessage(text) {
        const messageDiv = document.createElement('div');
        messageDiv.className = 'message bot';
        messageDiv.innerHTML = `
            <div class="message-avatar">
                <img src="/assets/images/bot-avatar.png" alt="Bot" onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22%3E%3Ccircle cx=%2250%22 cy=%2250%22 r=%2250%22 fill=%22%23007bff%22/%3E%3Ctext x=%2250%22 y=%2255%22 font-size=%2235%22 text-anchor=%22middle%22 fill=%22white%22%3E🤖%3C/text%3E%3C/svg%3E'">
            </div>
            <div class="message-content">
                <p>${text}</p>
                <span class="message-time">Just now</span>
            </div>
        `;
        chatMessages.appendChild(messageDiv);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Cookie Consent
    const cookieConsent = document.getElementById('cookieConsent');
    const cookieAccept = document.getElementById('cookieAccept');
    const cookieSettings = document.getElementById('cookieSettings');

    // Check if consent already given
    if (!localStorage.getItem('cookieConsent')) {
        setTimeout(() => {
            cookieConsent.classList.add('show');
        }, 2000);
    }

    if (cookieAccept) {
        cookieAccept.addEventListener('click', function() {
            localStorage.setItem('cookieConsent', 'accepted');
            cookieConsent.classList.remove('show');
        });
    }

    if (cookieSettings) {
        cookieSettings.addEventListener('click', function() {
            // Open cookie settings modal or page
            window.location.href = '/cookie-settings';
        });
    }

    // Smooth Scroll for Footer Links
    document.querySelectorAll('.footer a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });

    // Footer Animation on Scroll
    const footerElements = document.querySelectorAll('.footer-brand, .footer-links, .footer-contact');
    
    const elementObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry, index) => {
            if (entry.isIntersecting) {
                setTimeout(() => {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }, index * 100);
            }
        });
    }, { threshold: 0.1 });

    footerElements.forEach(el => {
        el.style.opacity = '0';
        el.style.transform = 'translateY(30px)';
        el.style.transition = 'all 0.6s ease';
        elementObserver.observe(el);
    });

});
</script>

<!-- Required External Resources (add to head if not already included) -->
<!--
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
-->

</body>
</html>