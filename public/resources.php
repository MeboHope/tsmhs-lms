<?php
// resources.php (Public Page)
$pageTitle = "Resources";
$currentPage = "resources";
session_start();

require_once 'database.php';
$database = new Database();
$db = $database->getConnection();

include 'Headers.php';
?>

<style>
/* Hero Section */
.resources-hero {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 6rem 0 4rem 0;
    color: #fff;
    position: relative;
    overflow: hidden;
}

.resources-hero::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: url('data:image/svg+xml,<svg width="100" height="100" xmlns="http://www.w3.org/2000/svg"><defs><pattern id="grid" width="40" height="40" patternUnits="userSpaceOnUse"><path d="M 40 0 L 0 0 0 40" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="1"/></pattern></defs><rect width="100" height="100" fill="url(%23grid)"/></svg>');
    opacity: 0.3;
}

.resources-hero .container {
    position: relative;
    z-index: 1;
}

.resources-hero h1 {
    font-size: 3.5rem;
    font-weight: 800;
    margin-bottom: 1.5rem;
    font-family: 'Playfair Display', serif;
}

.resources-hero p {
    font-size: 1.3rem;
    opacity: 0.95;
    max-width: 700px;
    margin: 0 auto;
}

/* Search Bar */
.resource-search {
    background: #fff;
    border-radius: 50px;
    padding: 0.5rem;
    box-shadow: 0 10px 40px rgba(0,0,0,0.15);
    margin-top: 3rem;
    max-width: 700px;
    margin-left: auto;
    margin-right: auto;
}

.resource-search input {
    border: none;
    padding: 1rem 1.5rem;
    font-size: 1.1rem;
    width: 100%;
    outline: none;
    border-radius: 50px;
}

.resource-search button {
    position: absolute;
    right: 0.5rem;
    top: 50%;
    transform: translateY(-50%);
    background: #667eea;
    color: #fff;
    border: none;
    padding: 1rem 2.5rem;
    border-radius: 50px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s;
}

.resource-search button:hover {
    background: #5568d3;
    transform: translateY(-50%) scale(1.05);
}

/* Category Tabs */
.category-tabs {
    display: flex;
    gap: 1rem;
    justify-content: center;
    flex-wrap: wrap;
    margin: 3rem 0;
    padding: 0;
}

.category-tab {
    padding: 1rem 2rem;
    border: 2px solid #e9ecef;
    background: #fff;
    border-radius: 50px;
    font-weight: 600;
    color: #7f8c8d;
    cursor: pointer;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.category-tab:hover {
    border-color: #667eea;
    color: #667eea;
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(102, 126, 234, 0.2);
}

.category-tab.active {
    background: #667eea;
    border-color: #667eea;
    color: #fff;
    box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
}

/* Resource Grid */
.resource-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 2rem;
    margin-bottom: 3rem;
}

.resource-card {
    background: #fff;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    border: 1px solid transparent;
}

.resource-card:hover {
    transform: translateY(-10px);
    box-shadow: 0 15px 40px rgba(0,0,0,0.15);
    border-color: #667eea;
}

.resource-icon-wrapper {
    padding: 2.5rem 2rem 1.5rem;
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    position: relative;
    overflow: hidden;
}

.resource-icon-wrapper::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(102, 126, 234, 0.1) 0%, transparent 70%);
}

.resource-icon {
    width: 80px;
    height: 80px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    border-radius: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2.5rem;
    color: #fff;
    margin: 0 auto;
    box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
    position: relative;
    z-index: 1;
}

.resource-content {
    padding: 2rem;
}

.resource-category {
    display: inline-block;
    padding: 0.4rem 1rem;
    background: rgba(102, 126, 234, 0.1);
    color: #667eea;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 700;
    text-transform: uppercase;
    margin-bottom: 1rem;
}

.resource-title {
    font-size: 1.5rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 1rem;
    font-family: 'Playfair Display', serif;
}

.resource-description {
    color: #7f8c8d;
    line-height: 1.6;
    margin-bottom: 1.5rem;
}

.resource-meta {
    display: flex;
    gap: 1.5rem;
    padding-top: 1.5rem;
    border-top: 1px solid #e9ecef;
    font-size: 0.9rem;
    color: #95a5a6;
}

.resource-meta span {
    display: flex;
    align-items: center;
    gap: 0.4rem;
}

.resource-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.875rem 2rem;
    background: #667eea;
    color: #fff;
    border-radius: 50px;
    text-decoration: none;
    font-weight: 700;
    transition: all 0.3s;
    margin-top: 1rem;
}

.resource-btn:hover {
    background: #5568d3;
    transform: translateX(5px);
    color: #fff;
    box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
}

/* Featured Section */
.featured-section {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    padding: 4rem 0;
    margin: 4rem 0;
    border-radius: 20px;
}

.featured-card {
    background: #fff;
    border-radius: 16px;
    padding: 2.5rem;
    box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    transition: all 0.3s;
}

.featured-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 30px rgba(0,0,0,0.12);
}

/* Stats Section */
.stats-section {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 4rem 0;
    margin: 4rem 0;
    border-radius: 20px;
    color: #fff;
}

.stat-item {
    text-align: center;
    padding: 2rem;
}

.stat-number {
    font-size: 3.5rem;
    font-weight: 800;
    margin-bottom: 0.5rem;
    font-family: 'Playfair Display', serif;
}

.stat-label {
    font-size: 1.1rem;
    opacity: 0.9;
    font-weight: 600;
}

/* CTA Section */
.cta-section {
    background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
    padding: 5rem 0;
    text-align: center;
    color: #fff;
    border-radius: 20px;
    margin: 4rem 0;
}

.cta-section h2 {
    font-size: 3rem;
    font-weight: 800;
    margin-bottom: 1.5rem;
    font-family: 'Playfair Display', serif;
}

.cta-section p {
    font-size: 1.3rem;
    margin-bottom: 2.5rem;
    opacity: 0.9;
}

/* Responsive */
@media (max-width: 768px) {
    .resources-hero h1 {
        font-size: 2.5rem;
    }
    
    .resources-hero p {
        font-size: 1.1rem;
    }
    
    .resource-grid {
        grid-template-columns: 1fr;
    }
    
    .category-tabs {
        gap: 0.5rem;
    }
    
    .category-tab {
        padding: 0.75rem 1.5rem;
        font-size: 0.9rem;
    }
}
</style>

<!-- Hero Section -->
<section class="resources-hero">
    <div class="container text-center">
        <h1><i class="fas fa-book-open me-3"></i>Academic Resources</h1>
        <p>Access comprehensive study materials, research databases, and learning tools designed for medical excellence</p>
        
        <div class="resource-search position-relative">
            <input type="text" placeholder="Search resources, journals, textbooks..." id="resourceSearchInput">
            <button><i class="fas fa-search me-2"></i>Search</button>
        </div>
    </div>
</section>

<!-- Category Tabs -->
<section class="container" style="margin-top: -2rem;">
    <div class="category-tabs">
        <div class="category-tab active" data-category="all">
            <i class="fas fa-th"></i>All Resources
        </div>
        <div class="category-tab" data-category="library">
            <a href="library.php"><i class="fas fa-books"></i>Digital Library</a>
        </div>
        <div class="category-tab" data-category="journals">
            <a href="journals.php"><i class="fas fa-newspaper"></i>Journals</a>
        </div>
        <div class="category-tab" data-category="videos">
            <a href="video_lectures.php"><i class="fas fa-video"></i>Video Lectures</a>
        </div>
        <div class="category-tab" data-category="tools">
            <a href="study_tools.php"><i class="fas fa-tools"></i>Study Tools</a>
        </div>
        <div class="category-tab" data-category="research">
            <a href="research.php"><i class="fas fa-flask"></i>Research</a>
        </div>
    </div>
</section>

<!-- Resources Grid -->
<section class="container my-5">
    <div class="resource-grid" id="resourceGrid">
        <!-- Digital Library -->
        <div class="resource-card" data-category="library">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);">
                    <i class="fas fa-book-reader"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Digital Library</span>
                <h3 class="resource-title">Medical E-Books Collection</h3>
                <p class="resource-description">
                    Access over 15,000 medical textbooks, reference materials, and digital publications. 
                    Updated regularly with the latest editions.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-book"></i>15,420+ Books</span>
                    <span><i class="fas fa-download"></i>Free Access</span>
                </div>
                <a href="library.php" class="resource-btn">
                    Browse Library <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- PubMed -->
        <div class="resource-card" data-category="journals research">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);">
                    <i class="fas fa-search"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Research Database</span>
                <h3 class="resource-title">PubMed Central</h3>
                <p class="resource-description">
                    Free full-text archive of biomedical and life sciences journal literature. 
                    Search millions of research papers and articles.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-file-alt"></i>35M+ Articles</span>
                    <span><i class="fas fa-globe"></i>Online Access</span>
                </div>
                <a href="https://www.ncbi.nlm.nih.gov/pmc/" target="_blank" class="resource-btn">
                    Access PubMed <i class="fas fa-external-link-alt"></i>
                </a>
            </div>
        </div>

        <!-- Video Lectures -->
        <div class="resource-card" data-category="videos">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #e67e22 0%, #d35400 100%);">
                    <i class="fas fa-play-circle"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Video Learning</span>
                <h3 class="resource-title">Medical Video Lectures</h3>
                <p class="resource-description">
                    Comprehensive video lecture series covering all medical subjects. 
                    Learn from expert faculty and recorded live sessions.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-video"></i>2,500+ Videos</span>
                    <span><i class="fas fa-clock"></i>500+ Hours</span>
                </div>
                <a href="video-lectures.php" class="resource-btn">
                    Watch Now <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- Clinical Guidelines -->
        <div class="resource-card" data-category="library research">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #2ecc71 0%, #27ae60 100%);">
                    <i class="fas fa-file-medical"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Clinical Resources</span>
                <h3 class="resource-title">Clinical Practice Guidelines</h3>
                <p class="resource-description">
                    Evidence-based clinical guidelines, protocols, and best practice recommendations 
                    from leading medical organizations worldwide.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-clipboard-check"></i>1,200+ Guidelines</span>
                    <span><i class="fas fa-sync"></i>Updated Monthly</span>
                </div>
                <a href="clinical-guidelines.php" class="resource-btn">
                    View Guidelines <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- Anatomy 3D -->
        <div class="resource-card" data-category="tools">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);">
                    <i class="fas fa-cube"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Interactive Tool</span>
                <h3 class="resource-title">3D Anatomy Atlas</h3>
                <p class="resource-description">
                    Interactive 3D models of human anatomy. Explore detailed anatomical structures, 
                    systems, and clinical correlations.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-cube"></i>3D Models</span>
                    <span><i class="fas fa-mobile-alt"></i>Mobile App</span>
                </div>
                <a href="anatomy-atlas.php" class="resource-btn">
                    Explore Atlas <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- Medical Journals -->
        <div class="resource-card" data-category="journals">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #1abc9c 0%, #16a085 100%);">
                    <i class="fas fa-newspaper"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Journals Access</span>
                <h3 class="resource-title">Medical Journal Subscriptions</h3>
                <p class="resource-description">
                    Access to prestigious medical journals including The Lancet, BMJ, JAMA, 
                    and New England Journal of Medicine.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-newspaper"></i>500+ Journals</span>
                    <span><i class="fas fa-lock-open"></i>Full Access</span>
                </div>
                <a href="journals.php" class="resource-btn">
                    Browse Journals <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- Case Studies -->
        <div class="resource-card" data-category="library tools">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #f39c12 0%, #e67e22 100%);">
                    <i class="fas fa-user-md"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Clinical Learning</span>
                <h3 class="resource-title">Clinical Case Studies</h3>
                <p class="resource-description">
                    Real-world clinical cases, diagnostic challenges, and treatment discussions. 
                    Learn through practical case-based learning.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-briefcase-medical"></i>3,000+ Cases</span>
                    <span><i class="fas fa-graduation-cap"></i>Interactive</span>
                </div>
                <a href="case-studies.php" class="resource-btn">
                    View Cases <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- Drug Database -->
        <div class="resource-card" data-category="tools research">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #34495e 0%, #2c3e50 100%);">
                    <i class="fas fa-pills"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Pharmacology</span>
                <h3 class="resource-title">Drug Information Database</h3>
                <p class="resource-description">
                    Comprehensive drug database with information on medications, interactions, 
                    dosages, and clinical pharmacology.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-pills"></i>10,000+ Drugs</span>
                    <span><i class="fas fa-exclamation-triangle"></i>Interactions</span>
                </div>
                <a href="drug-database.php" class="resource-btn">
                    Search Drugs <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>

        <!-- Medical Calculators -->
        <div class="resource-card" data-category="tools">
            <div class="resource-icon-wrapper">
                <div class="resource-icon" style="background: linear-gradient(135deg, #16a085 0%, #1abc9c 100%);">
                    <i class="fas fa-calculator"></i>
                </div>
            </div>
            <div class="resource-content">
                <span class="resource-category">Clinical Tools</span>
                <h3 class="resource-title">Medical Calculators & Scores</h3>
                <p class="resource-description">
                    Essential medical calculators, risk scores, and clinical decision tools. 
                    Calculate BMI, drug dosages, and medical indices.
                </p>
                <div class="resource-meta">
                    <span><i class="fas fa-calculator"></i>150+ Tools</span>
                    <span><i class="fas fa-mobile-alt"></i>Mobile Friendly</span>
                </div>
                <a href="medical-calculators.php" class="resource-btn">
                    Use Calculators <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Stats Section -->
<section class="stats-section">
    <div class="container">
        <div class="row">
            <div class="col-md-3 col-6">
                <div class="stat-item">
                    <div class="stat-number">15K+</div>
                    <div class="stat-label">E-Books</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stat-item">
                    <div class="stat-number">500+</div>
                    <div class="stat-label">Journals</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stat-item">
                    <div class="stat-number">2.5K+</div>
                    <div class="stat-label">Video Lectures</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="stat-item">
                    <div class="stat-number">24/7</div>
                    <div class="stat-label">Access</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Featured Resources -->
<section class="container my-5">
    <div class="text-center mb-5">
        <h2 style="font-size: 2.5rem; font-weight: 800; font-family: 'Playfair Display', serif;">
            Featured Resources
        </h2>
        <p class="text-muted" style="font-size: 1.2rem;">Handpicked resources for this month</p>
    </div>
    
    <div class="row g-4">
        <div class="col-md-4">
            <div class="featured-card">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div style="width: 60px; height: 60px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 1.8rem;">
                        <i class="fas fa-star"></i>
                    </div>
                    <div>
                        <h4 class="mb-0">New Edition</h4>
                        <small class="text-muted">Just Added</small>
                    </div>
                </div>
                <h5>Harrison's Principles 21st Ed</h5>
                <p class="text-muted mb-0">Latest edition now available in digital library</p>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="featured-card">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div style="width: 60px; height: 60px; background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 1.8rem;">
                        <i class="fas fa-fire"></i>
                    </div>
                    <div>
                        <h4 class="mb-0">Trending</h4>
                        <small class="text-muted">Most Popular</small>
                    </div>
                </div>
                <h5>COVID-19 Research Updates</h5>
                <p class="text-muted mb-0">Latest research and clinical guidelines</p>
            </div>
        </div>
        
        <div class="col-md-4">
            <div class="featured-card">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div style="width: 60px; height: 60px; background: linear-gradient(135deg, #2ecc71 0%, #27ae60 100%); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 1.8rem;">
                        <i class="fas fa-lightbulb"></i>
                    </div>
                    <div>
                        <h4 class="mb-0">Recommended</h4>
                        <small class="text-muted">For You</small>
                    </div>
                </div>
                <h5>Clinical Skills Video Series</h5>
                <p class="text-muted mb-0">Master essential clinical procedures</p>
            </div>
        </div>
    </div>
</section>

<!-- CTA Section -->
<section class="cta-section">
    <div class="container">
        <h2>Need Help Finding Resources?</h2>
        <p>Our librarians are here to assist you with research and resource access</p>
        <div class="d-flex gap-3 justify-content-center flex-wrap">
            <a href="contact.php" class="btn btn-light btn-lg" style="border-radius: 50px; padding: 1rem 2.5rem; font-weight: 700;">
                <i class="fas fa-headset me-2"></i>Contact Librarian
            </a>
            <a href="signin.php" class="btn btn-primary btn-lg" style="border-radius: 50px; padding: 1rem 2.5rem; font-weight: 700; background: #667eea; border: none;">
                <i class="fas fa-sign-in-alt me-2"></i>Login to Access
            </a>
        </div>
    </div>
</section>

<script>
// Category Filter
document.querySelectorAll('.category-tab').forEach(tab => {
    tab.addEventListener('click', function() {
        // Remove active class from all tabs
        document.querySelectorAll('.category-tab').forEach(t => t.classList.remove('active'));
        this.classList.add('active');
        
        const category = this.dataset.category;
        const cards = document.querySelectorAll('.resource-card');
        
        cards.forEach(card => {
            if(category === 'all') {
                card.style.display = 'block';
            } else {
                const cardCategories = card.dataset.category.split(' ');
                if(cardCategories.includes(category)) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            }
        });
    });
});

// Search Functionality
document.getElementById('resourceSearchInput').addEventListener('input', function(e) {
    const searchTerm = e.target.value.toLowerCase();
    const cards = document.querySelectorAll('.resource-card');
    
    cards.forEach(card => {
        const title = card.querySelector('.resource-title').textContent.toLowerCase();
        const description = card.querySelector('.resource-description').textContent.toLowerCase();
        
        if(title.includes(searchTerm) || description.includes(searchTerm)) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
});
</script>

<?php include 'footter.php'; ?>