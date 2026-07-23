<?php
/**
 * About Us Page
 * TSMHS LMS - Thika School of Medical and Health Sciences
 */

require_once 'connection.php';

$page_title = "About Us";
include 'Headers.php';
?>

<style>
    .about-page {
        background: #ff6505;
    }

    /* Hero Section */
    .about-hero {
        background: linear-gradient(135deg, rgba(0,123,255,0.9), rgba(0,86,179,0.9)),
                    url('/assets/images/medical-bg.jpg') center/cover;
        padding: 100px 0;
        color: white;
        text-align: center;
    }

    .about-hero h1 {
        font-size: 3rem;
        font-weight: 700;
        margin-bottom: 20px;
    }

    .about-hero p {
        font-size: 1.2rem;
        opacity: 0.9;
        max-width: 700px;
        margin: 0 auto;
    }

    .breadcrumb-nav {
        display: flex;
        justify-content: center;
        gap: 10px;
        margin-bottom: 30px;
        font-size: 0.95rem;
    }

    .breadcrumb-nav a {
        color: rgba(255,255,255,0.8);
        text-decoration: none;
    }

    .breadcrumb-nav a:hover {
        color: white;
    }

    .breadcrumb-nav span {
        color: rgba(255,255,255,0.6);
    }

    /* Section Styles */
    .section {
        padding: 80px 0;
    }

    .section-title {
        font-size: 2.2rem;
        font-weight: 700;
        color: #333;
        margin-bottom: 20px;
        text-align: center;
    }

    .section-subtitle {
        color: #666;
        text-align: center;
        max-width: 600px;
        margin: 0 auto 50px;
        line-height: 1.7;
    }

    /* About Content */
    .about-content {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 60px;
        align-items: center;
    }

    .about-image {
        position: relative;
    }

    .about-image img {
        width: 100%;
        border-radius: 20px;
        box-shadow: 0 20px 50px rgba(0,0,0,0.15);
    }

    .about-image-badge {
        position: absolute;
        bottom: -30px;
        right: -30px;
        background: linear-gradient(135deg, #007bff, #0056b3);
        color: white;
        padding: 25px 35px;
        border-radius: 15px;
        text-align: center;
        box-shadow: 0 10px 30px rgba(0,123,255,0.4);
    }

    .about-image-badge .number {
        font-size: 2.5rem;
        font-weight: 700;
        line-height: 1;
    }

    .about-image-badge .text {
        font-size: 0.9rem;
        opacity: 0.9;
    }

    .about-text h2 {
        font-size: 2rem;
        font-weight: 700;
        color: #333;
        margin-bottom: 20px;
    }

    .about-text p {
        color: #666;
        line-height: 1.8;
        margin-bottom: 20px;
    }

    .about-features {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-top: 30px;
    }

    .about-feature {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .about-feature-icon {
        width: 50px;
        height: 50px;
        border-radius: 10px;
        background: #e3f2fd;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #007bff;
        font-size: 1.2rem;
        flex-shrink: 0;
    }

    .about-feature-text h4 {
        font-size: 1rem;
        font-weight: 600;
        color: #333;
        margin: 0;
    }

    .about-feature-text p {
        font-size: 0.85rem;
        color: #666;
        margin: 0;
    }

    /* Mission Cards */
    .mission-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 30px;
    }

    .mission-card {
        background: white;
        padding: 40px 30px;
        border-radius: 20px;
        text-align: center;
        box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        transition: all 0.3s ease;
        border-top: 4px solid transparent;
    }

    .mission-card:hover {
        transform: translateY(-10px);
        box-shadow: 0 15px 40px rgba(0,0,0,0.12);
    }

    .mission-card.mission:hover {
        border-top-color: #007bff;
    }

    .mission-card.vision:hover {
        border-top-color: #28a745;
    }

    .mission-card.values:hover {
        border-top-color: #7b1fa2;
    }

    .mission-icon {
        width: 80px;
        height: 80px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 25px;
        font-size: 2rem;
    }

    .mission-icon.blue {
        background: #e3f2fd;
        color: #1976d2;
    }

    .mission-icon.green {
        background: #e8f5e9;
        color: #388e3c;
    }

    .mission-icon.purple {
        background: #f3e5f5;
        color: #7b1fa2;
    }

    .mission-card h3 {
        font-size: 1.5rem;
        font-weight: 600;
        margin-bottom: 15px;
        color: #333;
    }

    .mission-card p {
        color: #666;
        line-height: 1.7;
    }

    /* Stats Section */
    .stats-section {
        background: linear-gradient(135deg, #007bff, #0056b3);
        padding: 80px 0;
        color: white;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 30px;
        text-align: center;
    }

    .stat-item {
        padding: 30px;
        position: relative;
    }

    .stat-item:not(:last-child)::after {
        content: '';
        position: absolute;
        right: 0;
        top: 50%;
        transform: translateY(-50%);
        height: 60px;
        width: 1px;
        background: rgba(255,255,255,0.3);
    }

    .stat-icon {
        font-size: 2.5rem;
        margin-bottom: 15px;
        opacity: 0.9;
    }

    .stat-number {
        font-size: 3rem;
        font-weight: 700;
        margin-bottom: 10px;
        line-height: 1;
    }

    .stat-label {
        font-size: 1rem;
        opacity: 0.9;
    }

    /* Core Values Section */
    .values-section {
        background: #f8f9fa;
    }

    .values-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 25px;
    }

    .value-card {
        background: white;
        padding: 30px;
        border-radius: 15px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
        display: flex;
        gap: 20px;
    }

    .value-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }

    .value-icon {
        width: 60px;
        height: 60px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        flex-shrink: 0;
    }

    .value-icon.icon-1 {
        background: #e3f2fd;
        color: #1976d2;
    }

    .value-icon.icon-2 {
        background: #e8f5e9;
        color: #388e3c;
    }

    .value-icon.icon-3 {
        background: #fff3e0;
        color: #f57c00;
    }

    .value-icon.icon-4 {
        background: #fce4ec;
        color: #c2185b;
    }

    .value-icon.icon-5 {
        background: #f3e5f5;
        color: #7b1fa2;
    }

    .value-icon.icon-6 {
        background: #e0f7fa;
        color: #0097a7;
    }

    .value-content h4 {
        font-size: 1.2rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 10px;
    }

    .value-content p {
        color: #666;
        line-height: 1.6;
        margin: 0;
        font-size: 0.95rem;
    }

    /* Team Section */
    .team-section {
        background: white;
    }

    .team-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 30px;
    }

    .team-card {
        text-align: center;
        padding: 30px;
        border-radius: 20px;
        transition: all 0.3s ease;
        background: #f8f9fa;
    }

    .team-card:hover {
        background: white;
        box-shadow: 0 15px 40px rgba(0,0,0,0.1);
        transform: translateY(-5px);
    }

    .team-avatar {
        width: 150px;
        height: 150px;
        border-radius: 50%;
        object-fit: cover;
        margin-bottom: 20px;
        border: 5px solid #007bff;
        transition: all 0.3s ease;
    }

    .team-card:hover .team-avatar {
        border-color: #0056b3;
        transform: scale(1.05);
    }

    .team-card h4 {
        font-size: 1.3rem;
        font-weight: 600;
        margin-bottom: 5px;
        color: #333;
    }

    .team-card .role {
        color: #007bff;
        font-weight: 500;
        margin-bottom: 15px;
        font-size: 0.95rem;
    }

    .team-card p {
        color: #666;
        font-size: 0.95rem;
        line-height: 1.6;
    }

    .team-socials {
        display: flex;
        justify-content: center;
        gap: 12px;
        margin-top: 20px;
    }

    .team-socials a {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        background: white;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #666;
        transition: all 0.3s ease;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }

    .team-socials a:hover {
        background: #007bff;
        color: white;
        transform: translateY(-3px);
    }

    /* History Timeline */
    .history-section {
        background: white;
    }

    .timeline {
        position: relative;
        max-width: 800px;
        margin: 0 auto;
        padding: 20px 0;
    }

    .timeline::before {
        content: '';
        position: absolute;
        left: 50%;
        transform: translateX(-50%);
        width: 3px;
        height: 100%;
        background: linear-gradient(to bottom, #007bff, #0056b3);
        border-radius: 3px;
    }

    .timeline-item {
        display: flex;
        justify-content: flex-end;
        padding-right: 50%;
        position: relative;
        margin-bottom: 40px;
    }

    .timeline-item:nth-child(even) {
        justify-content: flex-start;
        padding-right: 0;
        padding-left: 50%;
    }

    .timeline-content {
        background: #f8f9fa;
        padding: 25px 30px;
        border-radius: 15px;
        max-width: 400px;
        position: relative;
        margin-right: 40px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    }

    .timeline-item:nth-child(even) .timeline-content {
        margin-right: 0;
        margin-left: 40px;
    }

    .timeline-dot {
        position: absolute;
        width: 20px;
        height: 20px;
        background: #007bff;
        border-radius: 50%;
        top: 30px;
        right: -60px;
        border: 4px solid white;
        box-shadow: 0 0 0 3px #007bff;
    }

    .timeline-item:nth-child(even) .timeline-dot {
        right: auto;
        left: -60px;
    }

    .timeline-year {
        font-size: 1.3rem;
        font-weight: 700;
        color: #007bff;
        margin-bottom: 10px;
    }

    .timeline-content h4 {
        font-size: 1.1rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 10px;
    }

    .timeline-content p {
        color: #666;
        line-height: 1.6;
        margin: 0;
        font-size: 0.95rem;
    }

    /* Accreditation Section */
    .accreditation-section {
        background: #f8f9fa;
    }

    .accreditation-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 30px;
        align-items: center;
    }

    .accreditation-item {
        background: white;
        padding: 30px;
        border-radius: 15px;
        text-align: center;
        box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
    }

    .accreditation-item:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }

    .accreditation-item img {
        max-width: 120px;
        max-height: 80px;
        margin-bottom: 15px;
        opacity: 0.8;
        transition: opacity 0.3s ease;
    }

    .accreditation-item:hover img {
        opacity: 1;
    }

    .accreditation-item h5 {
        font-size: 0.95rem;
        font-weight: 600;
        color: #333;
        margin: 0;
    }

    /* CTA Section */
    .cta-section {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        padding: 80px 0;
        text-align: center;
        color: white;
    }

    .cta-section h2 {
        font-size: 2.5rem;
        font-weight: 700;
        margin-bottom: 20px;
    }

    .cta-section p {
        font-size: 1.1rem;
        opacity: 0.9;
        max-width: 600px;
        margin: 0 auto 30px;
    }

    .cta-buttons {
        display: flex;
        justify-content: center;
        gap: 20px;
        flex-wrap: wrap;
    }

    .cta-btn {
        padding: 15px 35px;
        border-radius: 50px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }

    .cta-btn.primary {
        background: white;
        color: #667eea;
    }

    .cta-btn.primary:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    }

    .cta-btn.secondary {
        background: rgba(255,255,255,0.2);
        color: white;
        border: 2px solid rgba(255,255,255,0.5);
    }

    .cta-btn.secondary:hover {
        background: rgba(255,255,255,0.3);
    }

    /* Responsive Styles */
    @media (max-width: 991px) {
        .about-content {
            grid-template-columns: 1fr;
            gap: 40px;
        }

        .about-image-badge {
            bottom: -20px;
            right: 20px;
        }

        .stats-grid {
            grid-template-columns: repeat(2, 1fr);
        }

        .stat-item:nth-child(2)::after {
            display: none;
        }

        .timeline::before {
            left: 20px;
        }

        .timeline-item,
        .timeline-item:nth-child(even) {
            padding-left: 60px;
            padding-right: 0;
            justify-content: flex-start;
        }

        .timeline-content,
        .timeline-item:nth-child(even) .timeline-content {
            margin-left: 0;
            margin-right: 0;
            max-width: 100%;
        }

        .timeline-dot,
        .timeline-item:nth-child(even) .timeline-dot {
            left: 10px;
            right: auto;
        }
    }

    @media (max-width: 768px) {
        .about-hero h1 {
            font-size: 2rem;
        }

        .section {
            padding: 60px 0;
        }

        .section-title {
            font-size: 1.8rem;
        }

        .stats-grid {
            grid-template-columns: 1fr;
        }

        .stat-item::after {
            display: none;
        }

        .about-features {
            grid-template-columns: 1fr;
        }

        .cta-section h2 {
            font-size: 1.8rem;
        }

        .cta-buttons {
            flex-direction: column;
            align-items: center;
        }
    }
</style>

<div class="about-page">
    <!-- Hero Section -->
    <section class="about-hero">
        <div class="container">
            <nav class="breadcrumb-nav" data-aos="fade-down">
                <a href="index.php"><i class="fas fa-home"></i> Home</a>
                <span>/</span>
                <span>About Us</span>
            </nav>
            <h1 data-aos="fade-up">About TSMHS</h1>
            <p data-aos="fade-up" data-aos-delay="100">
                Empowering the next generation of healthcare professionals through innovative education, 
                cutting-edge technology, and compassionate learning experiences.
            </p>
        </div>
    </section>

    <!-- About Content Section -->
    <section class="section" style="background: white;">
        <div class="container">
            <div class="about-content">
                <div class="about-image" data-aos="fade-right">
                    <img src="/assets/images/about-campus.jpg" alt="TSMHS Campus" 
                         onerror="this.src='https://images.unsplash.com/photo-1519452635265-7b1fbfd1e4e0?w=600'">
                    <div class="about-image-badge">
                        <div class="number">15+</div>
                        <div class="text">Years of Excellence</div>
                    </div>
                </div>
                <div class="about-text" data-aos="fade-left">
                    <h2>Shaping Healthcare Leaders Since 2009</h2>
                    <p>
                        Thika School of Medical and Health Sciences (TSMHS) has been at the forefront of 
                        medical education in Kenya for over 15 years. Our commitment to excellence has 
                        produced thousands of skilled healthcare professionals who serve communities 
                        across East Africa and beyond.
                    </p>
                    <p>
                        Our Learning Management System represents our dedication to embracing technology 
                        in education. We provide students with access to world-class resources, virtual 
                        laboratories, and interactive learning experiences that prepare them for the 
                        challenges of modern healthcare.
                    </p>
                    <div class="about-features">
                        <div class="about-feature">
                            <div class="about-feature-icon">
                                <i class="fas fa-graduation-cap"></i>
                            </div>
                            <div class="about-feature-text">
                                <h4>Accredited Programs</h4>
                                <p>Nationally recognized curricula</p>
                            </div>
                        </div>
                        <div class="about-feature">
                            <div class="about-feature-icon">
                                <i class="fas fa-flask"></i>
                            </div>
                            <div class="about-feature-text">
                                <h4>Modern Facilities</h4>
                                <p>State-of-the-art laboratories</p>
                            </div>
                        </div>
                        <div class="about-feature">
                            <div class="about-feature-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="about-feature-text">
                                <h4>Expert Faculty</h4>
                                <p>Experienced healthcare educators</p>
                            </div>
                        </div>
                        <div class="about-feature">
                            <div class="about-feature-icon">
                                <i class="fas fa-hospital"></i>
                            </div>
                            <div class="about-feature-text">
                                <h4>Clinical Partnerships</h4>
                                <p>Hands-on training opportunities</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Mission, Vision, Values -->
    <section class="section" style="background: #f8f9fa;">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Our Foundation</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="100">
                Guided by our mission, vision, and values, we strive to create a transformative educational experience
            </p>
            <div class="mission-cards">
                <div class="mission-card mission" data-aos="fade-up" data-aos-delay="100">
                    <div class="mission-icon blue">
                        <i class="fas fa-bullseye"></i>
                    </div>
                    <h3>Our Mission</h3>
                    <p>
                        To provide quality, accessible, and innovative medical education that empowers 
                        students to become competent, compassionate, and ethical healthcare professionals 
                        who positively impact their communities.
                    </p>
                </div>
                <div class="mission-card vision" data-aos="fade-up" data-aos-delay="200">
                    <div class="mission-icon green">
                        <i class="fas fa-eye"></i>
                    </div>
                    <h3>Our Vision</h3>
                    <p>
                        To be the leading institution in medical and health sciences education in East Africa, 
                        recognized for excellence in teaching, research, and community health service.
                    </p>
                </div>
                <div class="mission-card values" data-aos="fade-up" data-aos-delay="300">
                    <div class="mission-icon purple">
                        <i class="fas fa-heart"></i>
                    </div>
                    <h3>Our Commitment</h3>
                    <p>
                        We are committed to nurturing healthcare professionals who combine technical expertise 
                        with empathy, cultural sensitivity, and a dedication to lifelong learning and service.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- Statistics Section -->
    <section class="stats-section">
        <div class="container">
            <div class="stats-grid">
                <div class="stat-item" data-aos="fade-up" data-aos-delay="100">
                    <div class="stat-icon"><i class="fas fa-user-graduate"></i></div>
                    <div class="stat-number">5,000+</div>
                    <div class="stat-label">Graduates</div>
                </div>
                <div class="stat-item" data-aos="fade-up" data-aos-delay="200">
                    <div class="stat-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                    <div class="stat-number">150+</div>
                    <div class="stat-label">Expert Faculty</div>
                </div>
                <div class="stat-item" data-aos="fade-up" data-aos-delay="300">
                    <div class="stat-icon"><i class="fas fa-book-open"></i></div>
                    <div class="stat-number">50+</div>
                    <div class="stat-label">Programs Offered</div>
                </div>
                <div class="stat-item" data-aos="fade-up" data-aos-delay="400">
                    <div class="stat-icon"><i class="fas fa-hospital"></i></div>
                    <div class="stat-number">30+</div>
                    <div class="stat-label">Partner Hospitals</div>
                </div>
            </div>
        </div>
    </section>

    <!-- Core Values Section -->
    <section class="section values-section">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Our Core Values</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="100">
                These values guide everything we do at TSMHS
            </p>
            <div class="values-grid">
                <div class="value-card" data-aos="fade-up" data-aos-delay="100">
                    <div class="value-icon icon-1">
                        <i class="fas fa-award"></i>
                    </div>
                    <div class="value-content">
                        <h4>Excellence</h4>
                        <p>We pursue the highest standards in education, research, and healthcare delivery.</p>
                    </div>
                </div>
                <div class="value-card" data-aos="fade-up" data-aos-delay="150">
                    <div class="value-icon icon-2">
                        <i class="fas fa-balance-scale"></i>
                    </div>
                    <div class="value-content">
                        <h4>Integrity</h4>
                        <p>We uphold honesty, transparency, and ethical behavior in all our interactions.</p>
                    </div>
                </div>
                <div class="value-card" data-aos="fade-up" data-aos-delay="200">
                    <div class="value-icon icon-3">
                        <i class="fas fa-hands-helping"></i>
                    </div>
                    <div class="value-content">
                        <h4>Compassion</h4>
                        <p>We care deeply for our students, patients, and the communities we serve.</p>
                    </div>
                </div>
                <div class="value-card" data-aos="fade-up" data-aos-delay="250">
                    <div class="value-icon icon-4">
                        <i class="fas fa-lightbulb"></i>
                    </div>
                    <div class="value-content">
                        <h4>Innovation</h4>
                        <p>We embrace new ideas and technologies to enhance learning and healthcare.</p>
                    </div>
                </div>
                <div class="value-card" data-aos="fade-up" data-aos-delay="300">
                    <div class="value-icon icon-5">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="value-content">
                        <h4>Collaboration</h4>
                        <p>We work together with partners to achieve our shared goals.</p>
                    </div>
                </div>
                <div class="value-card" data-aos="fade-up" data-aos-delay="350">
                    <div class="value-icon icon-6">
                        <i class="fas fa-globe-africa"></i>
                    </div>
                    <div class="value-content">
                        <h4>Community Focus</h4>
                        <p>We are dedicated to improving health outcomes in our communities.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- History Timeline -->
    <section class="section history-section">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Our Journey</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="100">
                A timeline of milestones that have shaped TSMHS into the institution it is today
            </p>
            <div class="timeline">
                <div class="timeline-item" data-aos="fade-right">
                    <div class="timeline-content">
                        <div class="timeline-dot"></div>
                        <div class="timeline-year">2009</div>
                        <h4>Foundation</h4>
                        <p>TSMHS was established with a vision to provide quality healthcare education in Thika.</p>
                    </div>
                </div>
                <div class="timeline-item" data-aos="fade-left">
                    <div class="timeline-content">
                        <div class="timeline-dot"></div>
                        <div class="timeline-year">2012</div>
                        <h4>First Graduates</h4>
                        <p>Our first cohort of nursing students graduated, marking a significant milestone.</p>
                    </div>
                </div>
                <div class="timeline-item" data-aos="fade-right">
                    <div class="timeline-content">
                        <div class="timeline-dot"></div>
                        <div class="timeline-year">2015</div>
                        <h4>Expansion</h4>
                        <p>New programs added including Clinical Medicine, Pharmacy, and Laboratory Sciences.</p>
                    </div>
                </div>
                <div class="timeline-item" data-aos="fade-left">
                    <div class="timeline-content">
                        <div class="timeline-dot"></div>
                        <div class="timeline-year">2018</div>
                        <h4>Modern Campus</h4>
                        <p>Opened our new state-of-the-art campus with advanced simulation laboratories.</p>
                    </div>
                </div>
                <div class="timeline-item" data-aos="fade-right">
                    <div class="timeline-content">
                        <div class="timeline-dot"></div>
                        <div class="timeline-year">2021</div>
                        <h4>Digital Transformation</h4>
                        <p>Launched our Learning Management System to provide online and blended learning.</p>
                    </div>
                </div>
                <div class="timeline-item" data-aos="fade-left">
                    <div class="timeline-content">
                        <div class="timeline-dot"></div>
                        <div class="timeline-year">2024</div>
                        <h4>Continuing Excellence</h4>
                        <p>Celebrating 15 years of transforming healthcare education with 5,000+ alumni.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Leadership Team -->
    <section class="section team-section">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Leadership Team</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="100">
                Meet the dedicated professionals leading TSMHS towards excellence
            </p>
            <div class="team-grid">
                <div class="team-card" data-aos="fade-up" data-aos-delay="100">
                    <img src="/assets/images/team/principal.jpg" alt="Principal" class="team-avatar"
                         onerror="this.src='https://ui-avatars.com/api/?name=Dr+James+Mwangi&size=150&background=007bff&color=fff'">
                    <h4>Dr. James Mwangi</h4>
                    <div class="role">Principal</div>
                    <p>PhD in Medical Education with over 20 years of experience in healthcare administration.</p>
                    <div class="team-socials">
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#"><i class="fas fa-envelope"></i></a>
                    </div>
                </div>
                <div class="team-card" data-aos="fade-up" data-aos-delay="150">
                    <img src="/assets/images/team/dean.jpg" alt="Dean" class="team-avatar"
                         onerror="this.src='https://ui-avatars.com/api/?name=Dr+Sarah+Wanjiku&size=150&background=28a745&color=fff'">
                    <h4>Dr. Sarah Wanjiku</h4>
                    <div class="role">Dean of Academics</div>
                    <p>Expert in curriculum development with a passion for innovative teaching methodologies.</p>
                    <div class="team-socials">
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#"><i class="fas fa-envelope"></i></a>
                    </div>
                </div>
                <div class="team-card" data-aos="fade-up" data-aos-delay="200">
                    <img src="/assets/images/team/registrar.jpg" alt="Registrar" class="team-avatar"
                         onerror="this.src='https://ui-avatars.com/api/?name=Mr+Peter+Ochieng&size=150&background=dc3545&color=fff'">
                    <h4>Mr. Peter Ochieng</h4>
                    <div class="role">Registrar</div>
                    <p>Oversees student affairs, admissions, and academic records with dedication and care.</p>
                    <div class="team-socials">
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#"><i class="fas fa-envelope"></i></a>
                    </div>
                </div>
                <div class="team-card" data-aos="fade-up" data-aos-delay="250">
                    <img src="/assets/images/team/it-director.jpg" alt="IT Director" class="team-avatar"
                         onerror="this.src='https://ui-avatars.com/api/?name=Ms+Grace+Njeri&size=150&background=6f42c1&color=fff'">
                    <h4>Ms. Grace Njeri</h4>
                    <div class="role">Director of E-Learning</div>
                    <p>Leads digital transformation initiatives and manages our LMS platform.</p>
                    <div class="team-socials">
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#"><i class="fas fa-envelope"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Accreditations -->
    <section class="section accreditation-section">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Accreditations & Partnerships</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="100">
                We are recognized by leading healthcare and education regulatory bodies
            </p>
            <div class="accreditation-grid" data-aos="fade-up" data-aos-delay="200">
                <div class="accreditation-item">
                    <img src="/assets/images/accreditation/knec.png" alt="KNEC"
                         onerror="this.innerHTML='<i class=\'fas fa-certificate\' style=\'font-size:3rem;color:#007bff;\'></i>'">
                    <h5>KNEC Certified</h5>
                </div>
                <div class="accreditation-item">
                    <img src="/assets/images/accreditation/nck.png" alt="NCK"
                         onerror="this.innerHTML='<i class=\'fas fa-user-nurse\' style=\'font-size:3rem;color:#28a745;\'></i>'">
                    <h5>Nursing Council of Kenya</h5>
                </div>
                <div class="accreditation-item">
                    <img src="/assets/images/accreditation/kmpdc.png" alt="KMPDC"
                         onerror="this.innerHTML='<i class=\'fas fa-stethoscope\' style=\'font-size:3rem;color:#dc3545;\'></i>'">
                    <h5>KMPDC Approved</h5>
                </div>
                <div class="accreditation-item">
                    <img src="/assets/images/accreditation/ppb.png" alt="PPB"
                         onerror="this.innerHTML='<i class=\'fas fa-pills\' style=\'font-size:3rem;color:#ffc107;\'></i>'">
                    <h5>Pharmacy Board</h5>
                </div>
                <div class="accreditation-item">
                    <img src="/assets/images/accreditation/tveta.png" alt="TVETA"
                         onerror="this.innerHTML='<i class=\'fas fa-award\' style=\'font-size:3rem;color:#6f42c1;\'></i>'">
                    <h5>TVETA Registered</h5>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="cta-section">
        <div class="container">
            <h2 data-aos="fade-up">Ready to Start Your Healthcare Journey?</h2>
            <p data-aos="fade-up" data-aos-delay="100">
                Join thousands of successful healthcare professionals who began their careers at TSMHS.
            </p>
            <div class="cta-buttons" data-aos="fade-up" data-aos-delay="200">
                <a href="courses.php" class="cta-btn primary">
                    <i class="fas fa-book-open"></i>
                    <span>Explore Courses</span>
                </a>
                <a href="contact.php" class="cta-btn secondary">
                    <i class="fas fa-envelope"></i>
                    <span>Contact Us</span>
                </a>
            </div>
        </div>
    </section>
</div>

<?php include 'includes/footer.php'; ?>