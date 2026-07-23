<?php
/**
 * Search Page
 * TSMHS LMS - Advanced Search Functionality
 */

require_once '../database.php';

session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: signin.php");
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: unauthorized.php");
        exit();
    }
}

function getCurrentUser() {
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? null,
        'email' => $_SESSION['email'] ?? null,
        'first_name' => $_SESSION['first_name'] ?? null,
        'last_name' => $_SESSION['last_name'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'department' => $_SESSION['department'] ?? null
    ];
}

requireRole('instructor');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();


$page_title = "Search Results";

include 'includes/sidebar.php';
include 'includes/topbar.php';

// Get search query
$search_query = isset($_GET['q']) ? trim($_GET['q']) : '';
$search_type = isset($_GET['type']) ? $_GET['type'] : 'all';
$results = [];
$total_results = 0;

if (!empty($search_query)) {
    try {
        $search_param = "%{$search_query}%";
        
        // Search in different categories based on user role and search type
        if ($search_type === 'all' || $search_type === 'courses') {
            // Search courses
            $course_query = "SELECT c.*, 
                            CONCAT(u.first_name, ' ', u.last_name) as instructor_name,
                            COUNT(DISTINCT e.student_id) as enrolled_count
                            FROM courses c
                            LEFT JOIN users u ON c.instructor_id = u.user_id
                            LEFT JOIN enrollments e ON c.course_id = e.course_id
                            WHERE c.title LIKE ? 
                            OR c.description LIKE ?
                            OR c.course_code LIKE ?
                            GROUP BY c.course_id
                            ORDER BY c.title ASC";
            
            $stmt = $conn->prepare($course_query);
            $stmt->bind_param("sss", $search_param, $search_param, $search_param);
            $stmt->execute();
            $results['courses'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        
        if ($search_type === 'all' || $search_type === 'lectures') {
            // Search lectures
            $lecture_query = "SELECT l.*, c.title as course_title, c.course_code
                             FROM lectures l
                             JOIN courses c ON l.course_id = c.course_id
                             WHERE l.title LIKE ?
                             OR l.content LIKE ?
                             ORDER BY l.title ASC
                             LIMIT 50";
            
            $stmt = $conn->prepare($lecture_query);
            $stmt->bind_param("ss", $search_param, $search_param);
            $stmt->execute();
            $results['lectures'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        
        if ($search_type === 'all' || $search_type === 'case_studies') {
            // Search case studies
            $case_query = "SELECT cs.*, c.title as course_title
                          FROM case_studies cs
                          LEFT JOIN courses c ON cs.course_id = c.course_id
                          WHERE cs.title LIKE ?
                          OR cs.description LIKE ?
                          OR cs.patient_history LIKE ?
                          ORDER BY cs.title ASC
                          LIMIT 50";
            
            $stmt = $conn->prepare($case_query);
            $stmt->bind_param("sss", $search_param, $search_param, $search_param);
            $stmt->execute();
            $results['case_studies'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        
        if (($search_type === 'all' || $search_type === 'users') && $user_role === 'admin') {
            // Search users (admin only)
            $user_query = "SELECT user_id, username, email, first_name, last_name, role, avatar
                          FROM users
                          WHERE (first_name LIKE ?
                          OR last_name LIKE ?
                          OR email LIKE ?
                          OR username LIKE ?)
                          AND status = 'active'
                          ORDER BY first_name ASC
                          LIMIT 50";
            
            $stmt = $conn->prepare($user_query);
            $stmt->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
            $stmt->execute();
            $results['users'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        
        // Calculate total results
        foreach ($results as $category => $items) {
            $total_results += count($items);
        }
        
    } catch (Exception $e) {
        $error_message = "Search error: " . $e->getMessage();
    }
}
?>

<style>
    .search-page {
        padding: 60px 0;
        background: #f8f9fa;
        min-height: calc(100vh - 200px);
    }

    .search-header {
        background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
        padding: 40px 0;
        color: white;
        margin-bottom: 40px;
        border-radius: 15px;
    }

    .search-header h1 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 10px;
    }

    .search-stats {
        font-size: 1.1rem;
        opacity: 0.9;
    }

    .search-filters {
        background: white;
        padding: 25px;
        border-radius: 15px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        margin-bottom: 30px;
    }

    .filter-buttons {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .filter-btn {
        padding: 10px 20px;
        border: 2px solid #dee2e6;
        background: white;
        border-radius: 50px;
        font-weight: 500;
        color: #6c757d;
        cursor: pointer;
        transition: all 0.3s ease;
        text-decoration: none;
        display: inline-block;
    }

    .filter-btn:hover,
    .filter-btn.active {
        background: #007bff;
        border-color: #007bff;
        color: white;
    }

    .results-section {
        margin-bottom: 40px;
    }

    .section-title {
        font-size: 1.5rem;
        font-weight: 700;
        color: #333;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .section-title .badge {
        background: #007bff;
        color: white;
        padding: 5px 12px;
        border-radius: 50px;
        font-size: 0.9rem;
    }

    .result-card {
        background: white;
        border-radius: 12px;
        padding: 25px;
        margin-bottom: 20px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
        border-left: 4px solid transparent;
    }

    .result-card:hover {
        box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        transform: translateY(-2px);
        border-left-color: #007bff;
    }

    .result-header {
        display: flex;
        justify-content: space-between;
        align-items: start;
        margin-bottom: 15px;
    }

    .result-title {
        font-size: 1.3rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 8px;
    }

    .result-title a {
        color: #333;
        text-decoration: none;
        transition: color 0.3s ease;
    }

    .result-title a:hover {
        color: #007bff;
    }

    .result-meta {
        display: flex;
        gap: 20px;
        flex-wrap: wrap;
        color: #6c757d;
        font-size: 0.9rem;
    }

    .meta-item {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .result-description {
        color: #666;
        line-height: 1.6;
        margin-bottom: 15px;
    }

    .result-tags {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .tag {
        background: #f8f9fa;
        color: #6c757d;
        padding: 5px 12px;
        border-radius: 50px;
        font-size: 0.85rem;
        border: 1px solid #dee2e6;
    }

    .no-results {
        text-align: center;
        padding: 60px 20px;
        background: white;
        border-radius: 15px;
    }

    .no-results i {
        font-size: 4rem;
        color: #dee2e6;
        margin-bottom: 20px;
    }

    .no-results h3 {
        color: #333;
        margin-bottom: 10px;
    }

    .no-results p {
        color: #6c757d;
    }

    .user-avatar {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        object-fit: cover;
        border: 3px solid #007bff;
    }

    .user-card {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .user-info h4 {
        margin: 0;
        font-size: 1.1rem;
        color: #333;
    }

    .user-info p {
        margin: 0;
        color: #6c757d;
        font-size: 0.9rem;
    }

    @media (max-width: 768px) {
        .search-header h1 {
            font-size: 1.5rem;
        }

        .filter-buttons {
            flex-direction: column;
        }

        .filter-btn {
            width: 100%;
            text-align: center;
        }

        .result-header {
            flex-direction: column;
        }

        .result-meta {
            flex-direction: column;
            gap: 10px;
        }
    }
</style>

<div class="search-page">
    <div class="container">
        <!-- Search Header -->
        <div class="search-header" data-aos="fade-down">
            <div class="container">
                <h1><i class="fas fa-search me-2"></i>Search Results</h1>
                <div class="search-stats">
                    <?php if (!empty($search_query)): ?>
                        Found <strong><?php echo $total_results; ?></strong> result(s) for "<strong><?php echo htmlspecialchars($search_query); ?></strong>"
                    <?php else: ?>
                        Enter a search query to find courses, lectures, and more
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (!empty($search_query)): ?>
            <!-- Search Filters -->
            <div class="search-filters" data-aos="fade-up">
                <h5 class="mb-3"><i class="fas fa-filter me-2"></i>Filter Results</h5>
                <div class="filter-buttons">
                    <a href="?q=<?php echo urlencode($search_query); ?>&type=all" 
                       class="filter-btn <?php echo $search_type === 'all' ? 'active' : ''; ?>">
                        <i class="fas fa-globe me-1"></i> All Results
                    </a>
                    <a href="?q=<?php echo urlencode($search_query); ?>&type=courses" 
                       class="filter-btn <?php echo $search_type === 'courses' ? 'active' : ''; ?>">
                        <i class="fas fa-book me-1"></i> Courses
                    </a>
                    <a href="?q=<?php echo urlencode($search_query); ?>&type=lectures" 
                       class="filter-btn <?php echo $search_type === 'lectures' ? 'active' : ''; ?>">
                        <i class="fas fa-chalkboard me-1"></i> Lectures
                    </a>
                    <a href="?q=<?php echo urlencode($search_query); ?>&type=case_studies" 
                       class="filter-btn <?php echo $search_type === 'case_studies' ? 'active' : ''; ?>">
                        <i class="fas fa-file-medical me-1"></i> Case Studies
                    </a>
                    <?php if ($user_role === 'admin'): ?>
                    <a href="?q=<?php echo urlencode($search_query); ?>&type=users" 
                       class="filter-btn <?php echo $search_type === 'users' ? 'active' : ''; ?>">
                        <i class="fas fa-users me-1"></i> Users
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($total_results > 0): ?>
                
                <!-- Courses Results -->
                <?php if (!empty($results['courses'])): ?>
                <div class="results-section" data-aos="fade-up">
                    <h2 class="section-title">
                        <i class="fas fa-book"></i>
                        Courses
                        <span class="badge"><?php echo count($results['courses']); ?></span>
                    </h2>
                    
                    <?php foreach ($results['courses'] as $course): ?>
                    <div class="result-card">
                        <div class="result-header">
                            <div>
                                <h3 class="result-title">
                                    <a href="course-details.php?id=<?php echo $course['course_id']; ?>">
                                        <?php echo htmlspecialchars($course['title']); ?>
                                    </a>
                                </h3>
                                <div class="result-meta">
                                    <span class="meta-item">
                                        <i class="fas fa-code"></i>
                                        <?php echo htmlspecialchars($course['course_code']); ?>
                                    </span>
                                    <span class="meta-item">
                                        <i class="fas fa-user"></i>
                                        <?php echo htmlspecialchars($course['instructor_name']); ?>
                                    </span>
                                    <span class="meta-item">
                                        <i class="fas fa-users"></i>
                                        <?php echo $course['enrolled_count']; ?> students
                                    </span>
                                    <span class="meta-item">
                                        <i class="fas fa-clock"></i>
                                        <?php echo htmlspecialchars($course['duration']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p class="result-description">
                            <?php echo htmlspecialchars(substr($course['description'], 0, 200)) . '...'; ?>
                        </p>
                        <div class="result-tags">
                            <span class="tag"><i class="fas fa-signal me-1"></i><?php echo htmlspecialchars($course['difficulty_level']); ?></span>
                            <span class="tag"><i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($course['category']); ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Lectures Results -->
                <?php if (!empty($results['lectures'])): ?>
                <div class="results-section" data-aos="fade-up">
                    <h2 class="section-title">
                        <i class="fas fa-chalkboard"></i>
                        Lectures
                        <span class="badge"><?php echo count($results['lectures']); ?></span>
                    </h2>
                    
                    <?php foreach ($results['lectures'] as $lecture): ?>
                    <div class="result-card">
                        <div class="result-header">
                            <div>
                                <h3 class="result-title">
                                    <a href="lecture.php?id=<?php echo $lecture['lecture_id']; ?>">
                                        <?php echo htmlspecialchars($lecture['title']); ?>
                                    </a>
                                </h3>
                                <div class="result-meta">
                                    <span class="meta-item">
                                        <i class="fas fa-book"></i>
                                        <?php echo htmlspecialchars($lecture['course_title']); ?>
                                    </span>
                                    <span class="meta-item">
                                        <i class="fas fa-code"></i>
                                        <?php echo htmlspecialchars($lecture['course_code']); ?>
                                    </span>
                                    <span class="meta-item">
                                        <i class="fas fa-clock"></i>
                                        <?php echo htmlspecialchars($lecture['duration']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p class="result-description">
                            <?php echo htmlspecialchars(strip_tags(substr($lecture['content'], 0, 200))) . '...'; ?>
                        </p>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Case Studies Results -->
                <?php if (!empty($results['case_studies'])): ?>
                <div class="results-section" data-aos="fade-up">
                    <h2 class="section-title">
                        <i class="fas fa-file-medical"></i>
                        Case Studies
                        <span class="badge"><?php echo count($results['case_studies']); ?></span>
                    </h2>
                    
                    <?php foreach ($results['case_studies'] as $case): ?>
                    <div class="result-card">
                        <div class="result-header">
                            <div>
                                <h3 class="result-title">
                                    <a href="case-study.php?id=<?php echo $case['case_id']; ?>">
                                        <?php echo htmlspecialchars($case['title']); ?>
                                    </a>
                                </h3>
                                <div class="result-meta">
                                    <?php if ($case['course_title']): ?>
                                    <span class="meta-item">
                                        <i class="fas fa-book"></i>
                                        <?php echo htmlspecialchars($case['course_title']); ?>
                                    </span>
                                    <?php endif; ?>
                                    <span class="meta-item">
                                        <i class="fas fa-signal"></i>
                                        <?php echo htmlspecialchars($case['difficulty_level']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p class="result-description">
                            <?php echo htmlspecialchars(substr($case['description'], 0, 200)) . '...'; ?>
                        </p>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Users Results (Admin Only) -->
                <?php if (!empty($results['users']) && $user_role === 'admin'): ?>
                <div class="results-section" data-aos="fade-up">
                    <h2 class="section-title">
                        <i class="fas fa-users"></i>
                        Users
                        <span class="badge"><?php echo count($results['users']); ?></span>
                    </h2>
                    
                    <?php foreach ($results['users'] as $user): ?>
                    <div class="result-card">
                        <div class="user-card">
                            <img src="<?php echo htmlspecialchars($user['avatar'] ?: '/assets/images/default-avatar.png'); ?>" 
                                 alt="Avatar" 
                                 class="user-avatar">
                            <div class="user-info">
                                <h4>
                                    <a href="admin/user-details.php?id=<?php echo $user['user_id']; ?>">
                                        <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                                    </a>
                                </h4>
                                <p>
                                    <i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($user['email']); ?>
                                    <span class="ms-3"><i class="fas fa-user-tag me-2"></i><?php echo htmlspecialchars(ucfirst($user['role'])); ?></span>
                                </p>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

            <?php else: ?>
                <!-- No Results -->
                <div class="no-results" data-aos="fade-up">
                    <i class="fas fa-search"></i>
                    <h3>No results found</h3>
                    <p>We couldn't find anything matching "<?php echo htmlspecialchars($search_query); ?>"</p>
                    <p class="text-muted">Try using different keywords or check your spelling</p>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <!-- Empty Search -->
            <div class="no-results" data-aos="fade-up">
                <i class="fas fa-search"></i>
                <h3>Start Your Search</h3>
                <p>Enter keywords in the search box above to find courses, lectures, case studies, and more</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>