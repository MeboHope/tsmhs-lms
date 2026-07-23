<?php
/**
 * Help Center Page
 * TSMHS LMS - Support & Documentation
 */

require_once 'includes/session.php';
require_once 'database.php';

$page_title = "Help Center";
include 'includes/header.php';

// FAQ Categories
$faq_categories = [
    'getting-started' => [
        'title' => 'Getting Started',
        'icon' => 'fa-rocket',
        'faqs' => [
            [
                'question' => 'How do I create an account?',
                'answer' => 'Click the "Sign Up" button on the homepage. Fill in your details including name, email, and password. Select your role (student or instructor) and complete the registration process. You will receive a confirmation email to verify your account.'
            ],
            [
                'question' => 'How do I log in to my account?',
                'answer' => 'Click the "Login" button and enter your email address and password. If you have forgotten your password, click "Forgot Password" to reset it.'
            ],
            [
                'question' => 'How do I enroll in a course?',
                'answer' => 'Browse the course catalog, select a course you are interested in, and click "Enroll Now". If the course requires approval, your enrollment will be pending until approved by the instructor.'
            ]
        ]
    ],
    'courses' => [
        'title' => 'Courses & Learning',
        'icon' => 'fa-book',
        'faqs' => [
            [
                'question' => 'How do I access my enrolled courses?',
                'answer' => 'Go to your Dashboard and click on "My Courses" to see all your enrolled courses. Click on any course to access its content, lectures, and assignments.'
            ],
            [
                'question' => 'Can I download course materials?',
                'answer' => 'Yes, most course materials can be downloaded for offline viewing. Look for the download icon next to lectures, PDFs, and other resources.'
            ],
            [
                'question' => 'How do I submit assignments?',
                'answer' => 'Navigate to the assignment within your course, click "Submit Assignment", upload your file or enter your response, and click "Submit". You will receive a confirmation once submitted.'
            ]
        ]
    ],
    'grades' => [
        'title' => 'Grades & Assessment',
        'icon' => 'fa-chart-line',
        'faqs' => [
            [
                'question' => 'Where can I view my grades?',
                'answer' => 'Go to your Dashboard and click on "My Grades" to view all your grades. You can also see grades for individual courses within each course page.'
            ],
            [
                'question' => 'How are grades calculated?',
                'answer' => 'Grades are calculated based on your performance in assignments, quizzes, and exams. Each course may have different weightings for these components.'
            ],
            [
                'question' => 'Can I request a grade review?',
                'answer' => 'Yes, contact your instructor through the messaging system to request a grade review. Include specific details about which grade you would like reviewed.'
            ]
        ]
    ],
    'technical' => [
        'title' => 'Technical Issues',
        'icon' => 'fa-tools',
        'faqs' => [
            [
                'question' => 'What browsers are supported?',
                'answer' => 'We support the latest versions of Chrome, Firefox, Safari, and Edge. For the best experience, keep your browser updated to the latest version.'
            ],
            [
                'question' => 'Why is the video not playing?',
                'answer' => 'Check your internet connection, disable ad blockers, and ensure JavaScript is enabled. Try refreshing the page or using a different browser.'
            ],
            [
                'question' => 'How do I clear my cache?',
                'answer' => 'Press Ctrl+Shift+Delete (Windows) or Cmd+Shift+Delete (Mac) to open browser settings. Select cached images and files, then click Clear.'
            ]
        ]
    ]
];
?>

<style>
    .help-page {
        padding: 40px 0 80px;
        background: #f8f9fa;
        min-height: calc(100vh - 200px);
    }

    .help-hero {
        background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
        padding: 60px 40px;
        border-radius: 20px;
        color: white;
        text-align: center;
        margin-bottom: 50px;
    }

    .help-hero h1 {
        font-size: 2.5rem;
        font-weight: 700;
        margin-bottom: 15px;
    }

    .help-hero p {
        font-size: 1.1rem;
        opacity: 0.9;
        margin-bottom: 30px;
    }

    .help-search {
        max-width: 600px;
        margin: 0 auto;
        position: relative;
    }

    .help-search input {
        width: 100%;
        padding: 18px 25px 18px 55px;
        border: none;
        border-radius: 50px;
        font-size: 1rem;
        box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    }

    .help-search i {
        position: absolute;
        left: 22px;
        top: 50%;
        transform: translateY(-50%);
        color: #6c757d;
        font-size: 1.2rem;
    }

    .quick-links {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 25px;
        margin-bottom: 50px;
    }

    .quick-link-card {
        background: white;
        padding: 30px;
        border-radius: 15px;
        text-align: center;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
        text-decoration: none;
        color: inherit;
    }

    .quick-link-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }

    .quick-link-icon {
        width: 70px;
        height: 70px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.8rem;
        margin: 0 auto 20px;
    }

    .quick-link-icon.blue {
        background: #e3f2fd;
        color: #1976d2;
    }

    .quick-link-icon.green {
        background: #e8f5e9;
        color: #388e3c;
    }

    .quick-link-icon.purple {
        background: #f3e5f5;
        color: #7b1fa2;
    }

    .quick-link-icon.orange {
        background: #fff3e0;
        color: #f57c00;
    }

    .quick-link-card h4 {
        font-weight: 600;
        margin-bottom: 10px;
        color: #333;
    }

    .quick-link-card p {
        color: #6c757d;
        font-size: 0.9rem;
        margin: 0;
    }

    .faq-section {
        margin-bottom: 40px;
    }

    .section-title {
        font-size: 1.8rem;
        font-weight: 700;
        color: #333;
        margin-bottom: 30px;
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .section-title i {
        color: #007bff;
    }

    .faq-category {
        background: white;
        border-radius: 15px;
        padding: 30px;
        margin-bottom: 25px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .faq-category h3 {
        font-size: 1.3rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 2px solid #e9ecef;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .faq-category h3 i {
        color: #007bff;
    }

    .faq-item {
        border-bottom: 1px solid #f0f0f0;
        padding: 15px 0;
    }

    .faq-item:last-child {
        border-bottom: none;
    }

    .faq-question {
        display: flex;
        justify-content: space-between;
        align-items: center;
        cursor: pointer;
        font-weight: 600;
        color: #333;
        transition: color 0.3s ease;
    }

    .faq-question:hover {
        color: #007bff;
    }

    .faq-question i {
        transition: transform 0.3s ease;
    }

    .faq-item.active .faq-question i {
        transform: rotate(180deg);
    }

    .faq-answer {
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.3s ease;
        color: #666;
        line-height: 1.7;
    }

    .faq-item.active .faq-answer {
        max-height: 200px;
        padding-top: 15px;
    }

    .contact-support {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        padding: 50px;
        border-radius: 20px;
        color: white;
        text-align: center;
    }

    .contact-support h2 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 15px;
    }

    .contact-support p {
        opacity: 0.9;
        margin-bottom: 30px;
        max-width: 600px;
        margin-left: auto;
        margin-right: auto;
    }

    .contact-options {
        display: flex;
        justify-content: center;
        gap: 20px;
        flex-wrap: wrap;
    }

    .contact-btn {
        padding: 15px 30px;
        border-radius: 50px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .contact-btn.primary {
        background: white;
        color: #667eea;
    }

    .contact-btn.primary:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
    }

    .contact-btn.secondary {
        background: rgba(255,255,255,0.2);
        color: white;
        border: 2px solid rgba(255,255,255,0.5);
    }

    .contact-btn.secondary:hover {
        background: rgba(255,255,255,0.3);
    }

    @media (max-width: 768px) {
        .help-hero h1 {
            font-size: 1.8rem;
        }

        .quick-links {
            grid-template-columns: 1fr;
        }

        .contact-options {
            flex-direction: column;
        }

        .contact-btn {
            justify-content: center;
        }
    }
</style>

<div class="help-page">
    <div class="container">
        <!-- Hero Section -->
        <div class="help-hero" data-aos="fade-down">
            <h1><i class="fas fa-life-ring me-3"></i>Help Center</h1>
            <p>Find answers to common questions and get the support you need</p>
            <div class="help-search">
                <i class="fas fa-search"></i>
                <input type="text" placeholder="Search for help..." id="helpSearch">
            </div>
        </div>

        <!-- Quick Links -->
        <div class="quick-links" data-aos="fade-up">
            <a href="#getting-started" class="quick-link-card">
                <div class="quick-link-icon blue">
                    <i class="fas fa-rocket"></i>
                </div>
                <h4>Getting Started</h4>
                <p>Learn the basics of using the LMS</p>
            </a>
            <a href="contact.php" class="quick-link-card">
                <div class="quick-link-icon green">
                    <i class="fas fa-headset"></i>
                </div>
                <h4>Contact Support</h4>
                <p>Get help from our support team</p>
            </a>
            <a href="#" class="quick-link-card">
                <div class="quick-link-icon purple">
                    <i class="fas fa-video"></i>
                </div>
                <h4>Video Tutorials</h4>
                <p>Watch step-by-step guides</p>
            </a>
            <a href="forum.php" class="quick-link-card">
                <div class="quick-link-icon orange">
                    <i class="fas fa-users"></i>
                </div>
                <h4>Community Forum</h4>
                <p>Connect with other users</p>
            </a>
        </div>

        <!-- FAQ Section -->
        <div class="faq-section" data-aos="fade-up">
            <h2 class="section-title">
                <i class="fas fa-question-circle"></i>
                Frequently Asked Questions
            </h2>

            <?php foreach ($faq_categories as $id => $category): ?>
            <div class="faq-category" id="<?php echo $id; ?>">
                <h3><i class="fas <?php echo $category['icon']; ?>"></i> <?php echo $category['title']; ?></h3>
                
                <?php foreach ($category['faqs'] as $faq): ?>
                <div class="faq-item">
                    <div class="faq-question">
                        <span><?php echo $faq['question']; ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">
                        <?php echo $faq['answer']; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Contact Support -->
        <div class="contact-support" data-aos="fade-up">
            <h2>Still Need Help?</h2>
            <p>Our support team is here to assist you with any questions or issues you may have.</p>
            <div class="contact-options">
                <a href="contact.php" class="contact-btn primary">
                    <i class="fas fa-envelope"></i>
                    <span>Contact Us</span>
                </a>
                <a href="mailto:support@tsmhs-lms.edu" class="contact-btn secondary">
                    <i class="fas fa-paper-plane"></i>
                    <span>support@tsmhs-lms.edu</span>
                </a>
                <a href="tel:+254717310141" class="contact-btn secondary">
                    <i class="fas fa-phone"></i>
                    <span>+(254) 717-310141</span>
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    // FAQ Accordion
    document.querySelectorAll('.faq-question').forEach(question => {
        question.addEventListener('click', function() {
            const faqItem = this.parentElement;
            const wasActive = faqItem.classList.contains('active');
            
            // Close all other FAQs in the same category
            const category = faqItem.closest('.faq-category');
            category.querySelectorAll('.faq-item').forEach(item => {
                item.classList.remove('active');
            });
            
            // Toggle current FAQ
            if (!wasActive) {
                faqItem.classList.add('active');
            }
        });
    });

    // Search functionality
    document.getElementById('helpSearch').addEventListener('input', function() {
        const searchTerm = this.value.toLowerCase();
        
        document.querySelectorAll('.faq-item').forEach(item => {
            const question = item.querySelector('.faq-question span').textContent.toLowerCase();
            const answer = item.querySelector('.faq-answer').textContent.toLowerCase();
            
            if (question.includes(searchTerm) || answer.includes(searchTerm)) {
                item.style.display = 'block';
                if (searchTerm.length > 2) {
                    item.classList.add('active');
                }
            } else {
                item.style.display = searchTerm.length > 0 ? 'none' : 'block';
            }
        });
    });
</script>

<?php include 'footer.php'; ?>