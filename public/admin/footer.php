        </div><!-- /.last content row -->

    </div><!-- /.main-content -->

    <!-- ═══════════════════════════════════════════════════
         ADMIN PORTAL FOOTER
         ═══════════════════════════════════════════════════ -->
    <footer class="admin-footer">
        <!-- Footer Top -->
        <div class="admin-footer-top">
            <div class="admin-footer-grid">
                <!-- Brand Column -->
                <div class="admin-footer-col">
                    <div class="admin-footer-brand">
                        <div class="admin-footer-logo">
                            <i class="fas fa-heartbeat"></i>
                        </div>
                        <div>
                            <h5>TSMHS Medical College</h5>
                            <span>Admin Portal — LMS</span>
                        </div>
                    </div>
                    <p class="admin-footer-desc">
                        Comprehensive learning management system for administering 
                        academic programs, student records, finances, and institutional operations.
                    </p>
                    <div class="admin-footer-social">
                        <a href="#" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" title="Twitter"><i class="fab fa-twitter"></i></a>
                        <a href="#" title="Instagram"><i class="fab fa-instagram"></i></a>
                        <a href="#" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#" title="YouTube"><i class="fab fa-youtube"></i></a>
                    </div>
                </div>

                <!-- Admin Quick Links -->
                <div class="admin-footer-col">
                    <h6><i class="fas fa-th-large me-1"></i> Admin Modules</h6>
                    <ul>
                        <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                        <li><a href="users.php"><i class="fas fa-users"></i> User Management</a></li>
                        <li><a href="courses.php"><i class="fas fa-book"></i> Courses</a></li>
                        <li><a href="admin_fees.php"><i class="fas fa-money-bill-wave"></i> Fee Management</a></li>
                        <li><a href="enrollments.php"><i class="fas fa-user-plus"></i> Enrollments</a></li>
                        <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                    </ul>
                </div>

                <!-- System Links -->
                <div class="admin-footer-col">
                    <h6><i class="fas fa-cogs me-1"></i> System</h6>
                    <ul>
                        <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
                        <li><a href="announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a></li>
                        <li><a href="departments.php"><i class="fas fa-building"></i> Departments</a></li>
                        <li><a href="backup.php"><i class="fas fa-database"></i> Backup & Restore</a></li>
                        <li><a href="audit_log.php"><i class="fas fa-history"></i> Audit Log</a></li>
                        <li><a href="../home.php"><i class="fas fa-globe"></i> Main Website</a></li>
                    </ul>
                </div>

                <!-- Contact & Support -->
                <div class="admin-footer-col">
                    <h6><i class="fas fa-headset me-1"></i> Support</h6>
                    <div class="admin-footer-contacts">
                        <div class="admin-contact-item">
                            <div class="admin-contact-icon"><i class="fas fa-map-marker-alt"></i></div>
                            <div>
                                <strong>Campus</strong>
                                <span>P.O. Box 90420-80100,<br>Mombasa, Kenya</span>
                            </div>
                        </div>
                        <div class="admin-contact-item">
                            <div class="admin-contact-icon"><i class="fas fa-phone-alt"></i></div>
                            <div>
                                <strong>Phone</strong>
                                <span>+254 717 310-141</span>
                            </div>
                        </div>
                        <div class="admin-contact-item">
                            <div class="admin-contact-icon"><i class="fas fa-envelope"></i></div>
                            <div>
                                <strong>Email</strong>
                                <span>tsmhs@mombasa.ac.ke</span>
                            </div>
                        </div>
                        <div class="admin-contact-item">
                            <div class="admin-contact-icon"><i class="fas fa-clock"></i></div>
                            <div>
                                <strong>Hours</strong>
                                <span>Mon – Fri: 8AM – 5PM</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer Middle Bar -->
        <div class="admin-footer-middle">
            <div class="admin-footer-middle-inner">
                <div class="admin-footer-badge">
                    <i class="fas fa-shield-alt"></i>
                    <span>Admin Portal</span>
                </div>
                <div class="admin-footer-session">
                    <span>
                        Logged in as: 
                        <strong><?php echo htmlspecialchars(($_SESSION['first_name'] ?? 'Admin') . ' ' . ($_SESSION['last_name'] ?? '')); ?></strong>
                    </span>
                    <span class="admin-footer-dot">•</span>
                    <span>Role: <strong><?php echo ucfirst($_SESSION['role'] ?? 'admin'); ?></strong></span>
                    <span class="admin-footer-dot">•</span>
                    <span>Session: <strong id="sessionTime">00:00</strong></span>
                    <span class="admin-footer-dot">•</span>
                    <a href="../logout.php" class="admin-footer-logout">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
                <div class="admin-footer-version">
                    <i class="fas fa-code-branch"></i> LMS v2.0
                </div>
            </div>
        </div>

        <!-- Footer Bottom -->
        <div class="admin-footer-bottom">
            <div class="admin-footer-bottom-inner">
                <span>&copy; <?php echo date('Y'); ?> TSMHS Medical College. All rights reserved.</span>
                <div class="admin-footer-bottom-links">
                    <a href="../privacy.php">Privacy Policy</a>
                    <span class="admin-footer-divider">|</span>
                    <a href="../terms.php">Terms of Use</a>
                    <span class="admin-footer-divider">|</span>
                    <a href="../sitemap.php">Sitemap</a>
                    <span class="admin-footer-divider">|</span>
                    <a href="mailto:it@tsmhs.ac.ke">IT Support</a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Back to Top Button -->
    <button id="adminBackToTop" title="Back to top">
        <i class="fas fa-chevron-up"></i>
    </button>

    <!-- ═══════════════════════════════════════════════════
         FOOTER STYLES
         ═══════════════════════════════════════════════════ -->
    <style>
    /* ═══════════════════════════════════════════════
       ADMIN FOOTER — Offset by sidebar width
       ═══════════════════════════════════════════════ */

    .admin-footer {
        margin-left: 260px;  /* ★ KEY: Same as sidebar width ★ */
        background: #ffffff;
        border-top: 3px solid #0a1e3d;
        margin-top: 40px;
        position: relative;
        z-index: 1;
    }

    /* ── Footer Top ───────────────────────────────── */
    .admin-footer-top {
        padding: 36px 30px 28px;
        border-bottom: 1px solid #f1f3f5;
    }

    .admin-footer-grid {
        display: grid;
        grid-template-columns: 1.5fr 1fr 1fr 1.3fr;
        gap: 30px;
    }

    .admin-footer-col h6 {
        font-size: 0.78rem;
        font-weight: 700;
        color: #0a1e3d;
        text-transform: uppercase;
        letter-spacing: 1.2px;
        margin-bottom: 16px;
        padding-bottom: 8px;
        border-bottom: 2px solid #2e86c1;
        display: inline-block;
    }
    .admin-footer-col h6 i {
        color: #2e86c1;
    }

    .admin-footer-col ul {
        list-style: none;
        padding: 0;
        margin: 0;
    }
    .admin-footer-col ul li {
        margin-bottom: 7px;
    }
    .admin-footer-col ul li a {
        color: #4a5568;
        font-size: 0.82rem;
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s;
        padding: 4px 0;
    }
    .admin-footer-col ul li a i {
        width: 16px;
        font-size: 0.72rem;
        color: #a0aec0;
        text-align: center;
        transition: all 0.2s;
    }
    .admin-footer-col ul li a:hover {
        color: #2e86c1;
        padding-left: 8px;
    }
    .admin-footer-col ul li a:hover i {
        color: #2e86c1;
    }

    /* Brand */
    .admin-footer-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 14px;
    }
    .admin-footer-logo {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: linear-gradient(135deg, #0a1e3d, #1a4a7a);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        flex-shrink: 0;
    }
    .admin-footer-brand h5 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 800;
        color: #0a1e3d;
    }
    .admin-footer-brand span {
        font-size: 0.7rem;
        color: #a0aec0;
        display: block;
    }
    .admin-footer-desc {
        color: #718096;
        font-size: 0.8rem;
        line-height: 1.6;
        margin-bottom: 16px;
    }

    /* Social */
    .admin-footer-social {
        display: flex;
        gap: 8px;
    }
    .admin-footer-social a {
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
    .admin-footer-social a:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.12);
    }
    .admin-footer-social a:nth-child(1):hover { background: #1877f2; color: #fff; }
    .admin-footer-social a:nth-child(2):hover { background: #1da1f2; color: #fff; }
    .admin-footer-social a:nth-child(3):hover { background: #e4405f; color: #fff; }
    .admin-footer-social a:nth-child(4):hover { background: #0077b5; color: #fff; }
    .admin-footer-social a:nth-child(5):hover { background: #ff0000; color: #fff; }

    /* Contact Items */
    .admin-footer-contacts {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .admin-contact-item {
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }
    .admin-contact-icon {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        background: rgba(10,30,61,0.06);
        color: #0a1e3d;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.72rem;
        flex-shrink: 0;
        margin-top: 2px;
    }
    .admin-contact-item strong {
        display: block;
        font-size: 0.73rem;
        color: #2d3748;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    .admin-contact-item span {
        font-size: 0.78rem;
        color: #718096;
        line-height: 1.4;
    }

    /* ── Footer Middle ────────────────────────────── */
    .admin-footer-middle {
        background: #f8f9fa;
        padding: 12px 30px;
        border-bottom: 1px solid #f1f3f5;
        margin-left: 0;  /* Already inside admin-footer which has margin-left */
    }
    .admin-footer-middle-inner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
    }
    .admin-footer-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: linear-gradient(135deg, #0a1e3d, #1a4a7a);
        color: #fff;
        padding: 5px 16px;
        border-radius: 20px;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.5px;
    }
    .admin-footer-badge i {
        font-size: 0.7rem;
    }
    .admin-footer-session {
        font-size: 0.78rem;
        color: #718096;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 4px;
    }
    .admin-footer-dot {
        color: #e2e8f0;
        margin: 0 4px;
    }
    .admin-footer-logout {
        color: #e74c3c;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.78rem;
        transition: all 0.2s;
    }
    .admin-footer-logout:hover {
        color: #c0392b;
        text-decoration: underline;
    }
    .admin-footer-version {
        background: rgba(46,134,193,0.1);
        color: #2e86c1;
        padding: 4px 14px;
        border-radius: 14px;
        font-size: 0.7rem;
        font-weight: 700;
    }

    /* ── Footer Bottom ────────────────────────────── */
    .admin-footer-bottom {
        background: #0a1e3d;
        padding: 14px 30px;
    }
    .admin-footer-bottom-inner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .admin-footer-bottom span {
        color: rgba(255,255,255,0.45);
        font-size: 0.75rem;
    }
    .admin-footer-bottom-links {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .admin-footer-bottom-links a {
        color: rgba(255,255,255,0.55);
        font-size: 0.73rem;
        text-decoration: none;
        transition: color 0.2s;
    }
    .admin-footer-bottom-links a:hover {
        color: #7ec8e3;
    }
    .admin-footer-divider {
        color: rgba(255,255,255,0.15) !important;
        font-size: 0.7rem !important;
    }

    /* ── Back to Top ──────────────────────────────── */
    #adminBackToTop {
        display: none;
        position: fixed;
        bottom: 24px;
        right: 24px;
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: linear-gradient(135deg, #0a1e3d, #2e86c1);
        color: #fff;
        border: none;
        cursor: pointer;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        box-shadow: 0 4px 15px rgba(0,0,0,0.25);
        z-index: 9999;
        transition: all 0.3s;
    }
    #adminBackToTop:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 25px rgba(0,0,0,0.35);
    }

    /* ── Responsive Footer ────────────────────────── */
    @media (max-width: 1200px) {
        .admin-footer-grid {
            grid-template-columns: 1fr 1fr;
            gap: 24px;
        }
    }

    @media (max-width: 768px) {
        .admin-footer {
            margin-left: 0;  /* No sidebar on mobile */
        }
        .admin-footer-grid {
            grid-template-columns: 1fr;
            gap: 20px;
        }
        .admin-footer-top {
            padding: 24px 16px;
        }
        .admin-footer-col {
            text-align: center;
        }
        .admin-footer-col h6 {
            display: block;
            border-bottom: none;
        }
        .admin-footer-col h6::after {
            content: '';
            display: block;
            width: 30px;
            height: 2px;
            background: #2e86c1;
            margin: 6px auto 0;
        }
        .admin-footer-col ul li a {
            justify-content: center;
        }
        .admin-footer-brand {
            justify-content: center;
        }
        .admin-footer-desc {
            text-align: center;
        }
        .admin-footer-social {
            justify-content: center;
        }
        .admin-footer-contacts {
            align-items: center;
        }
        .admin-footer-middle {
            padding: 12px 16px;
        }
        .admin-footer-middle-inner {
            flex-direction: column;
            text-align: center;
        }
        .admin-footer-session {
            flex-direction: column;
            gap: 2px;
        }
        .admin-footer-dot {
            display: none;
        }
        .admin-footer-bottom {
            padding: 14px 16px;
        }
        .admin-footer-bottom-inner {
            flex-direction: column;
            text-align: center;
        }
        .admin-footer-bottom-links {
            flex-wrap: wrap;
            justify-content: center;
        }
    }

    /* ── Print ── */
    @media print {
        .admin-footer,
        #adminBackToTop,
        .sidebar {
            display: none !important;
        }
        .main-content {
            margin-left: 0 !important;
        }
    }
    </style>

    <!-- ═══════════════════════════════════════════════════
         SCRIPTS
         ═══════════════════════════════════════════════════ -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>
    // ── Back to Top ──────────────────────────────────
    const adminTopBtn = document.getElementById('adminBackToTop');
    if (adminTopBtn) {
        window.addEventListener('scroll', () => {
            adminTopBtn.style.display = window.scrollY > 300 ? 'flex' : 'none';
        });
        adminTopBtn.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    // ── Session Timer ────────────────────────────────
    let sessionSeconds = 0;
    const sessionEl = document.getElementById('sessionTime');
    if (sessionEl) {
        setInterval(() => {
            sessionSeconds++;
            const hrs  = Math.floor(sessionSeconds / 3600);
            const mins = Math.floor((sessionSeconds % 3600) / 60);
            const secs = sessionSeconds % 60;
            if (hrs > 0) {
                sessionEl.textContent = `${hrs}h ${String(mins).padStart(2,'0')}m`;
            } else {
                sessionEl.textContent = `${String(mins).padStart(2,'0')}:${String(secs).padStart(2,'0')}`;
            }
        }, 1000);
    }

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

    // ── Confirm dialogs ──────────────────────────────
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', function(e) {
            if (!confirm(this.dataset.confirm)) {
                e.preventDefault();
            }
        });
    });
    </script>
</body>
</html>