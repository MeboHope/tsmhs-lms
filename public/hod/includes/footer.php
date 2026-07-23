

        <!-- ═══════════════════════════════════════════════════
             STUDENT PORTAL FOOTER
             ═══════════════════════════════════════════════════ -->
        <footer class="student-footer">
            <!-- Footer Top -->
            <div class="footer-top">
                <div class="footer-grid">
                    <!-- Brand Column -->
                    <div class="footer-col">
                        <div class="footer-brand">
                            <div class="footer-logo-icon">
                                <i class="fas fa-heartbeat"></i>
                            </div>
                            <div>
                                <h5>TSMHS Medical College</h5>
                                <span>Learning Management System</span>
                            </div>
                        </div>
                        <p class="footer-desc">
                            Shaping the future of healthcare education through 
                            excellence in teaching, research, and community service.
                        </p>
                        <div class="footer-social">
                            <a href="#" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                            <a href="#" title="Twitter"><i class="fab fa-twitter"></i></a>
                            <a href="#" title="Instagram"><i class="fab fa-instagram"></i></a>
                            <a href="#" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                            <a href="#" title="YouTube"><i class="fab fa-youtube"></i></a>
                        </div>
                    </div>

                    <!-- Quick Links -->
                    <div class="footer-col">
                        <h6>Quick Links</h6>
                        <ul>
                            <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                            <li><a href="my_courses.php"><i class="fas fa-book-open"></i> My Courses</a></li>
                            <li><a href="my_fees.php"><i class="fas fa-money-bill-wave"></i> My Fees</a></li>
                            <li><a href="grades.php"><i class="fas fa-chart-bar"></i> My Grades</a></li>
                            <li><a href="schedule.php"><i class="fas fa-calendar-alt"></i> Schedule</a></li>
                            <li><a href="profile.php"><i class="fas fa-user-edit"></i> My Profile</a></li>
                        </ul>
                    </div>

                    <!-- Resources -->
                    <div class="footer-col">
                        <h6>Resources</h6>
                        <ul>
                            <li><a href="../library.php"><i class="fas fa-book"></i> Digital Library</a></li>
                            <li><a href="../research.php"><i class="fas fa-flask"></i> Research Portal</a></li>
                            <li><a href="../downloads.php"><i class="fas fa-download"></i> Downloads</a></li>
                            <li><a href="../faq.php"><i class="fas fa-question-circle"></i> FAQ</a></li>
                            <li><a href="../helpdesk.php"><i class="fas fa-headset"></i> Help Desk</a></li>
                            <li><a href="../scholarships.php"><i class="fas fa-award"></i> Scholarships</a></li>
                        </ul>
                    </div>

                    <!-- Contact Info -->
                    <div class="footer-col">
                        <h6>Contact Us</h6>
                        <div class="footer-contact-list">
                            <div class="footer-contact-item">
                                <div class="contact-icon"><i class="fas fa-map-marker-alt"></i></div>
                                <div>
                                    <strong>Campus Address</strong>
                                    <span>P.O. Box 90420-80100,<br>Mombasa, Kenya</span>
                                </div>
                            </div>
                            <div class="footer-contact-item">
                                <div class="contact-icon"><i class="fas fa-phone-alt"></i></div>
                                <div>
                                    <strong>Phone</strong>
                                    <span>+254 717 310-141</span>
                                </div>
                            </div>
                            <div class="footer-contact-item">
                                <div class="contact-icon"><i class="fas fa-envelope"></i></div>
                                <div>
                                    <strong>Email</strong>
                                    <span>tsmhs@mombasa.ac.ke</span>
                                </div>
                            </div>
                            <div class="footer-contact-item">
                                <div class="contact-icon"><i class="fas fa-clock"></i></div>
                                <div>
                                    <strong>Office Hours</strong>
                                    <span>Mon – Fri: 8:00 AM – 5:00 PM</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Middle -->
            <div class="footer-middle">
                <div class="footer-middle-content">
                    <div class="footer-badge">
                        <i class="fas fa-user-graduate"></i>
                        <span>Student Portal</span>
                    </div>
                    <div class="footer-middle-text">
                        Logged in as: <strong><?php echo htmlspecialchars(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')); ?></strong>
                        <span class="footer-dot">•</span>
                        <a href="../logout.php" class="footer-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
                    </div>
                    <div class="footer-version-badge">
                        <i class="fas fa-code-branch"></i> LMS v2.0
                    </div>
                </div>
            </div>

            <!-- Footer Bottom -->
            <div class="footer-bottom">
                <div class="footer-bottom-content">
                    <span>&copy; <?php echo date('Y'); ?> TSMHS Medical College. All rights reserved.</span>
                    <div class="footer-bottom-links">
                        <a href="../privacy.php">Privacy Policy</a>
                        <span class="footer-divider">|</span>
                        <a href="../terms.php">Terms of Use</a>
                        <span class="footer-divider">|</span>
                        <a href="../sitemap.php">Sitemap</a>
                        <span class="footer-divider">|</span>
                        <a href="../accessibility.php">Accessibility</a>
                    </div>
                </div>
            </div>
        </footer>

    </div><!-- /.main-content -->

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <!-- Must have Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>


    <script>
    // ── Mobile sidebar close on outside click ────────
    document.addEventListener('click', function(e) {
        const sidebar = document.getElementById('studentSidebar');
        const toggle  = document.querySelector('.mobile-sidebar-toggle');
        if (sidebar && sidebar.classList.contains('mobile-open') &&
            !sidebar.contains(e.target) && 
            toggle && !toggle.contains(e.target)) {
            sidebar.classList.remove('mobile-open');
        }
    });

    // ── Auto-dismiss alerts ──────────────────────────
    setTimeout(() => {
        document.querySelectorAll('.alert-dismissible').forEach(el => {
            try { bootstrap.Alert.getOrCreateInstance(el).close(); } catch(e) {}
        });
    }, 6000);

    // ── Tooltip init ─────────────────────────────────
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
        new bootstrap.Tooltip(el);
    });

    // ── Back to top (if scrolled) ────────────────────
    const backToTop = document.getElementById('backToTopBtn');
    if (backToTop) {
        window.addEventListener('scroll', () => {
            backToTop.style.display = window.scrollY > 300 ? 'flex' : 'none';
        });
        backToTop.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }
    </script>

    <!-- Back to Top Button -->
    <button id="backToTopBtn" title="Back to top" style="
        display: none;
        position: fixed;
        bottom: 24px;
        right: 24px;
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: linear-gradient(135deg, #0a1e3d, #2e86c1);
        color: #fff;
        border: none;
        cursor: pointer;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        z-index: 9999;
        transition: all 0.3s;
    ">
        <i class="fas fa-chevron-up"></i>
    </button>

    <style>
    /* ═══════════════════════════════════════════════════
       STUDENT PORTAL FOOTER STYLES
       ═══════════════════════════════════════════════════ */

    .student-footer {
        background: #ffffff;
        border-top: 3px solid #2e86c1;
        margin-top: 40px;
        margin-left: 260px;
    }
    .student-footer {
        @media (max-width: 768px);
        margin: 0px;
    }

    /* ── Footer Top ── */
    .footer-top {
        padding: 36px 28px 28px;
        border-bottom: 1px solid #f1f3f5;
    }

    .footer-grid {
        display: grid;
        grid-template-columns: 1.5fr 1fr 1fr 1.3fr;
        gap: 32px;
    }

    .footer-col h6 {
        font-size: 0.82rem;
        font-weight: 700;
        color: #0a1e3d;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-bottom: 14px;
        padding-bottom: 8px;
        border-bottom: 2px solid #2e86c1;
        display: inline-block;
    }

    .footer-col ul {
        list-style: none;
        padding: 0;
        margin: 0;
    }
    .footer-col ul li {
        margin-bottom: 8px;
    }
    .footer-col ul li a {
        color: #4a5568;
        font-size: 0.82rem;
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s;
        padding: 3px 0;
    }
    .footer-col ul li a i {
        width: 16px;
        font-size: 0.72rem;
        color: #a0aec0;
        transition: all 0.2s;
    }
    .footer-col ul li a:hover {
        color: #2e86c1;
        padding-left: 6px;
    }
    .footer-col ul li a:hover i {
        color: #2e86c1;
    }

    /* Footer Brand */
    .footer-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 14px;
    }
    .footer-logo-icon {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: linear-gradient(135deg, #0a1e3d, #2e86c1);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
    }
    .footer-brand h5 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 800;
        color: #0a1e3d;
    }
    .footer-brand span {
        font-size: 0.7rem;
        color: #a0aec0;
        display: block;
    }

    .footer-desc {
        color: #718096;
        font-size: 0.8rem;
        line-height: 1.6;
        margin-bottom: 16px;
    }

    /* Footer Social */
    .footer-social {
        display: flex;
        gap: 8px;
    }
    .footer-social a {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        background: #f0f2f5;
        color: #4a5568;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.82rem;
        text-decoration: none;
        transition: all 0.3s;
    }
    .footer-social a:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }
    .footer-social a:nth-child(1):hover { background: #1877f2; color: #fff; }
    .footer-social a:nth-child(2):hover { background: #1da1f2; color: #fff; }
    .footer-social a:nth-child(3):hover { background: #e4405f; color: #fff; }
    .footer-social a:nth-child(4):hover { background: #0077b5; color: #fff; }
    .footer-social a:nth-child(5):hover { background: #ff0000; color: #fff; }

    /* Footer Contact List */
    .footer-contact-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .footer-contact-item {
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }
    .contact-icon {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        background: rgba(46,134,193,0.08);
        color: #2e86c1;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        flex-shrink: 0;
        margin-top: 2px;
    }
    .footer-contact-item strong {
        display: block;
        font-size: 0.75rem;
        color: #2d3748;
        font-weight: 600;
    }
    .footer-contact-item span {
        font-size: 0.78rem;
        color: #718096;
        line-height: 1.4;
    }

    /* ── Footer Middle ── */
    .footer-middle {
        background: #f8f9fa;
        padding: 12px 28px;
        border-bottom: 1px solid #f1f3f5;
    }
    .footer-middle-content {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
    }
    .footer-badge {
        display: flex;
        align-items: center;
        gap: 6px;
        background: linear-gradient(135deg, #0a1e3d, #2e86c1);
        color: #fff;
        padding: 4px 14px;
        border-radius: 20px;
        font-size: 0.72rem;
        font-weight: 600;
    }
    .footer-badge i {
        font-size: 0.7rem;
    }
    .footer-middle-text {
        font-size: 0.78rem;
        color: #718096;
    }
    .footer-dot {
        margin: 0 8px;
        color: #e2e8f0;
    }
    .footer-logout {
        color: #e74c3c;
        text-decoration: none;
        font-weight: 500;
        font-size: 0.78rem;
        transition: all 0.2s;
    }
    .footer-logout:hover {
        color: #c0392b;
        text-decoration: underline;
    }
    .footer-version-badge {
        background: rgba(46,134,193,0.1);
        color: #2e86c1;
        padding: 3px 12px;
        border-radius: 12px;
        font-size: 0.7rem;
        font-weight: 600;
    }

    /* ── Footer Bottom ── */
    .footer-bottom {
        background: #0a1e3d;
        padding: 14px 28px;
    }
    .footer-bottom-content {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .footer-bottom span {
        color: rgba(255,255,255,0.5);
        font-size: 0.75rem;
    }
    .footer-bottom-links {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .footer-bottom-links a {
        color: rgba(255,255,255,0.6);
        font-size: 0.73rem;
        text-decoration: none;
        transition: color 0.2s;
    }
    .footer-bottom-links a:hover {
        color: #7ec8e3;
    }
    .footer-divider {
        color: rgba(255,255,255,0.15) !important;
        font-size: 0.7rem !important;
    }

    /* ── Responsive Footer ── */
    @media (max-width: 992px) {
        .footer-grid {
            grid-template-columns: 1fr 1fr;
        }
    }

    @media (max-width: 768px) {
        .footer-grid {
            grid-template-columns: 1fr;
            gap: 24px;
        }
        .footer-top {
            padding: 24px 16px;
        }
        .footer-col {
            text-align: center;
        }
        .footer-col h6 {
            display: block;
            border-bottom: none;
            padding-bottom: 0;
        }
        .footer-col h6::after {
            content: '';
            display: block;
            width: 30px;
            height: 2px;
            background: #2e86c1;
            margin: 6px auto 0;
        }
        .footer-col ul li a {
            justify-content: center;
        }
        .footer-brand {
            justify-content: center;
        }
        .footer-social {
            justify-content: center;
        }
        .footer-contact-list {
            align-items: center;
        }
        .footer-contact-item {
            text-align: left;
        }
        .footer-middle {
            padding: 12px 16px;
        }
        .footer-middle-content {
            flex-direction: column;
            text-align: center;
        }
        .footer-bottom {
            padding: 14px 16px;
        }
        .footer-bottom-content {
            flex-direction: column;
            text-align: center;
        }
    }

    @media (max-width: 480px) {
        .footer-bottom-links {
            flex-wrap: wrap;
            justify-content: center;
        }
    }

    /* ── Back to Top hover ── */
    #backToTopBtn:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 20px rgba(0,0,0,0.3);
    }

    /* ── Print: hide footer ── */
    @media print {
        .student-footer,
        #backToTopBtn,
        .sidebar { display: none !important; }
        .main-content { margin-left: 0 !important; }
    }
    </style>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>