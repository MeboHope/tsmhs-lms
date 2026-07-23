<?php
/**
 * Contact Us Page
 * TSMHS LMS
 */

require_once 'connection.php';

$page_title = "Contact Us";
$success_message = '';
$error_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    
    // Validation
    if (empty($name) || empty($email) || empty($subject) || empty($message)) {
        $error_message = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Please enter a valid email address.";
    } else {
        // Save to database
        $stmt = $conn->prepare("INSERT INTO contact_messages (name, email, phone, subject, message, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("sssss", $name, $email, $phone, $subject, $message);
        
        if ($stmt->execute()) {
            $success_message = "Thank you for your message! We'll get back to you soon.";
            // Clear form
            $name = $email = $phone = $subject = $message = '';
        } else {
            $error_message = "Sorry, there was an error sending your message. Please try again.";
        }
        $stmt->close();
    }
}

include 'Headers.php';
?>

<style>
    .contact-page {
        background: #f8f9fa;
    }

    .contact-hero {
        background: linear-gradient(135deg, rgba(0,123,255,0.9), rgba(0,86,179,0.9)),
                    url('/assets/images/contact-bg.jpg') center/cover;
        padding: 80px 0;
        color: white;
        text-align: center;
    }

    .contact-hero h1 {
        font-size: 2.5rem;
        font-weight: 700;
        margin-bottom: 15px;
    }

    .contact-hero p {
        font-size: 1.1rem;
        opacity: 0.9;
        max-width: 600px;
        margin: 0 auto;
    }

    .contact-section {
        padding: 80px 0;
    }

    .contact-container {
        display: grid;
        grid-template-columns: 1fr 1.5fr;
        gap: 50px;
    }

    .contact-info {
        background: white;
        padding: 40px;
        border-radius: 20px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    }

    .contact-info h3 {
        font-size: 1.5rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 30px;
    }

    .info-item {
        display: flex;
        gap: 20px;
        margin-bottom: 30px;
    }

    .info-icon {
        width: 55px;
        height: 55px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.3rem;
        flex-shrink: 0;
    }

    .info-icon.blue {
        background: #e3f2fd;
        color: #1976d2;
    }

    .info-icon.green {
        background: #e8f5e9;
        color: #388e3c;
    }

    .info-icon.purple {
        background: #f3e5f5;
        color: #7b1fa2;
    }

    .info-icon.orange {
        background: #fff3e0;
        color: #f57c00;
    }

    .info-content h4 {
        font-size: 1.1rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 5px;
    }

    .info-content p {
        color: #666;
        margin: 0;
        line-height: 1.6;
    }

    .info-content a {
        color: #007bff;
        text-decoration: none;
    }

    .info-content a:hover {
        text-decoration: underline;
    }

    .social-links {
        display: flex;
        gap: 15px;
        margin-top: 30px;
        padding-top: 30px;
        border-top: 1px solid #e9ecef;
    }

    .social-link {
        width: 45px;
        height: 45px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        transition: all 0.3s ease;
        text-decoration: none;
    }

    .social-link.facebook {
        background: #e3f2fd;
        color: #1877f2;
    }

    .social-link.twitter {
        background: #e0f7fa;
        color: #1da1f2;
    }

    .social-link.linkedin {
        background: #e3f2fd;
        color: #0077b5;
    }

    .social-link.instagram {
        background: #fce4ec;
        color: #e4405f;
    }

    .social-link:hover {
        transform: translateY(-3px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.15);
    }

    .contact-form-wrapper {
        background: white;
        padding: 40px;
        border-radius: 20px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    }

    .contact-form-wrapper h3 {
        font-size: 1.5rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 30px;
    }

    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }

    .form-group {
        margin-bottom: 20px;
    }

    .form-group label {
        display: block;
        font-weight: 600;
        color: #333;
        margin-bottom: 8px;
    }

    .form-group label .required {
        color: #dc3545;
    }

    .form-control {
        width: 100%;
        padding: 14px 18px;
        border: 2px solid #e9ecef;
        border-radius: 10px;
        font-size: 1rem;
        transition: all 0.3s ease;
    }

    .form-control:focus {
        border-color: #007bff;
        outline: none;
        box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
    }

    textarea.form-control {
        resize: vertical;
        min-height: 150px;
    }

    .submit-btn {
        background: linear-gradient(135deg, #007bff, #0056b3);
        color: white;
        border: none;
        padding: 15px 40px;
        border-radius: 50px;
        font-size: 1rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }

    .submit-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 20px rgba(0, 123, 255, 0.4);
    }

    .submit-btn:disabled {
        opacity: 0.7;
        cursor: not-allowed;
    }

    .map-section {
        padding: 0 0 80px;
    }

    .map-container {
        border-radius: 20px;
        overflow: hidden;
        box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    }

    .map-container iframe {
        width: 100%;
        height: 400px;
        border: none;
    }

    .faq-section {
        background: white;
        padding: 80px 0;
    }

    .faq-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 25px;
        max-width: 900px;
        margin: 0 auto;
    }

    .faq-item {
        background: #f8f9fa;
        padding: 25px;
        border-radius: 15px;
        transition: all 0.3s ease;
    }

    .faq-item:hover {
        background: #e3f2fd;
    }

    .faq-item h4 {
        font-size: 1.1rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .faq-item h4 i {
        color: #007bff;
    }

    .faq-item p {
        color: #666;
        line-height: 1.6;
        margin: 0;
    }

    .alert {
        padding: 15px 20px;
        border-radius: 10px;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .alert-success {
        background: #d4edda;
        color: #155724;
        border: 1px solid #c3e6cb;
    }

    .alert-danger {
        background: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }

    @media (max-width: 991px) {
        .contact-container {
            grid-template-columns: 1fr;
        }

        .form-row {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 768px) {
        .contact-hero h1 {
            font-size: 1.8rem;
        }

        .contact-section {
            padding: 60px 0;
        }

        .contact-info,
        .contact-form-wrapper {
            padding: 30px;
        }
    }
</style>

<div class="contact-page">
    <!-- Hero Section -->
    <section class="contact-hero">
        <div class="container">
            <h1 data-aos="fade-up"><i class="fas fa-envelope me-3"></i>Contact Us</h1>
            <p data-aos="fade-up" data-aos-delay="100">
                Have questions? We'd love to hear from you. Send us a message and we'll respond as soon as possible.
            </p>
        </div>
    </section>

    <!-- Contact Section -->
    <section class="contact-section">
        <div class="container">
            <div class="contact-container">
                <!-- Contact Info -->
                <div class="contact-info" data-aos="fade-right">
                    <h3>Get in Touch</h3>
                    
                    <div class="info-item">
                        <div class="info-icon blue">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div class="info-content">
                            <h4>Our Location</h4>
                            <p>Thika Town, Along Kenyatta Highway<br>P.O. Box 1234-01000, Thika, Kenya</p>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-icon green">
                            <i class="fas fa-phone-alt"></i>
                        </div>
                        <div class="info-content">
                            <h4>Phone Numbers</h4>
                            <p>
                                <a href="tel:+254717310141">+254 717 310 141</a><br>
                                <a href="tel:+254700000000">+254 700 000 000</a>
                            </p>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-icon purple">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <div class="info-content">
                            <h4>Email Address</h4>
                            <p>
                                <a href="mailto:info@tsmhs-lms.edu">info@tsmhs-lms.edu</a><br>
                                <a href="mailto:support@tsmhs-lms.edu">support@tsmhs-lms.edu</a>
                            </p>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-icon orange">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="info-content">
                            <h4>Office Hours</h4>
                            <p>
                                Monday - Friday: 8:00 AM - 5:00 PM<br>
                                Saturday: 9:00 AM - 1:00 PM<br>
                                Sunday: Closed
                            </p>
                        </div>
                    </div>

                    <div class="social-links">
                        <a href="#" class="social-link facebook" title="Facebook">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                        <a href="#" class="social-link twitter" title="Twitter">
                            <i class="fab fa-twitter"></i>
                        </a>
                        <a href="#" class="social-link linkedin" title="LinkedIn">
                            <i class="fab fa-linkedin-in"></i>
                        </a>
                        <a href="#" class="social-link instagram" title="Instagram">
                            <i class="fab fa-instagram"></i>
                        </a>
                    </div>
                </div>

                <!-- Contact Form -->
                <div class="contact-form-wrapper" data-aos="fade-left">
                    <h3>Send Us a Message</h3>

                    <?php if ($success_message): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo $success_message; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($error_message): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $error_message; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" id="contactForm">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="name">Full Name <span class="required">*</span></label>
                                <input type="text" id="name" name="name" class="form-control" 
                                       value="<?php echo htmlspecialchars($name ?? ''); ?>" 
                                       placeholder="Enter your name" required>
                            </div>
                            <div class="form-group">
                                <label for="email">Email Address <span class="required">*</span></label>
                                <input type="email" id="email" name="email" class="form-control" 
                                       value="<?php echo htmlspecialchars($email ?? ''); ?>" 
                                       placeholder="Enter your email" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="phone">Phone Number</label>
                                <input type="tel" id="phone" name="phone" class="form-control" 
                                       value="<?php echo htmlspecialchars($phone ?? ''); ?>" 
                                       placeholder="Enter your phone number">
                            </div>
                            <div class="form-group">
                                <label for="subject">Subject <span class="required">*</span></label>
                                <select id="subject" name="subject" class="form-control" required>
                                    <option value="">Select a subject</option>
                                    <option value="General Inquiry" <?php echo ($subject ?? '') === 'General Inquiry' ? 'selected' : ''; ?>>General Inquiry</option>
                                    <option value="Admissions" <?php echo ($subject ?? '') === 'Admissions' ? 'selected' : ''; ?>>Admissions</option>
                                    <option value="Course Information" <?php echo ($subject ?? '') === 'Course Information' ? 'selected' : ''; ?>>Course Information</option>
                                    <option value="Technical Support" <?php echo ($subject ?? '') === 'Technical Support' ? 'selected' : ''; ?>>Technical Support</option>
                                    <option value="Feedback" <?php echo ($subject ?? '') === 'Feedback' ? 'selected' : ''; ?>>Feedback</option>
                                    <option value="Other" <?php echo ($subject ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="message">Message <span class="required">*</span></label>
                            <textarea id="message" name="message" class="form-control" rows="6" 
                                      placeholder="Write your message here..." required><?php echo htmlspecialchars($message ?? ''); ?></textarea>
                        </div>

                        <button type="submit" class="submit-btn">
                            <i class="fas fa-paper-plane"></i>
                            Send Message
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Map Section -->
    <section class="map-section">
        <div class="container">
            <div class="map-container" data-aos="fade-up">
                <iframe 
                    src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3989.0374095193836!2d37.07!3d-1.033!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x0%3A0x0!2zMcKwMDInMDAuMCJTIDM3wrAwNCcxMi4wIkU!5e0!3m2!1sen!2ske!4v1234567890"
                    allowfullscreen="" 
                    loading="lazy" 
                    referrerpolicy="no-referrer-when-downgrade">
                </iframe>
            </div>
        </div>
    </section>

    <!-- FAQ Section -->
    <section class="faq-section">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Frequently Asked Questions</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="100">
                Quick answers to common questions
            </p>
            <div class="faq-grid" data-aos="fade-up" data-aos-delay="200">
                <div class="faq-item">
                    <h4><i class="fas fa-question-circle"></i> How do I apply?</h4>
                    <p>You can apply online through our website or visit our admissions office for in-person assistance.</p>
                </div>
                <div class="faq-item">
                    <h4><i class="fas fa-question-circle"></i> What are the entry requirements?</h4>
                    <p>Requirements vary by program. Generally, you need KCSE C plain or equivalent for most courses.</p>
                </div>
                <div class="faq-item">
                    <h4><i class="fas fa-question-circle"></i> Do you offer financial aid?</h4>
                    <p>Yes, we have various scholarships and HELB loan options available for qualifying students.</p>
                </div>
                <div class="faq-item">
                    <h4><i class="fas fa-question-circle"></i> How long are the programs?</h4>
                    <p>Program duration ranges from 1 year for certificates to 3.5 years for diploma courses.</p>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
    // Form validation
    document.getElementById('contactForm').addEventListener('submit', function(e) {
        const btn = this.querySelector('.submit-btn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
    });
</script>

<?php include 'footer.php'; ?>