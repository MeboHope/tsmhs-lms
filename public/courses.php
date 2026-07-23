<?php
/**
 * Courses Catalog Page
 * TSMHS LMS - Browse Available Courses
 */

require_once 'connection.php';

$page_title = "Course Catalog";

// Get filters
$category = isset($_GET['category']) ? $_GET['category'] : 'all';
$level = isset($_GET['level']) ? $_GET['level'] : 'all';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'popular';

// Build query
$where_clauses = ["c.status = 'active'"];
$params = [];
$types = "";

if ($category !== 'all') {
    $where_clauses[] = "c.category = ?";
    $params[] = $category;
    $types .= "s";
}

if ($level !== 'all') {
    $where_clauses[] = "c.difficulty_level = ?";
    $params[] = $level;
    $types .= "s";
}

if (!empty($search)) {
    $where_clauses[] = "(c.title LIKE ? OR c.description LIKE ? OR c.course_code LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

$where_sql = implode(" AND ", $where_clauses);

// Sort options
$order_sql = "ORDER BY ";
switch ($sort) {
    case 'newest':
        $order_sql .= "c.created_at DESC";
        break;
    case 'title':
        $order_sql .= "c.title ASC";
        break;
    case 'rating':
        $order_sql .= "avg_rating DESC";
        break;
    default:
        $order_sql .= "enrolled_count DESC";
}

// Fetch courses
$query = "SELECT c.*, 
          CONCAT(u.first_name, ' ', u.last_name) as instructor_name,
          u.avatar as instructor_avatar,
          COUNT(DISTINCT e.student_id) as enrolled_count,
          COALESCE(AVG(r.rating), 0) as avg_rating,
          COUNT(DISTINCT r.review_id) as review_count
          FROM courses c
          LEFT JOIN users u ON c.instructor_id = u.user_id
          LEFT JOIN enrollments e ON c.course_id = e.course_id
          LEFT JOIN course_reviews r ON c.course_id = r.course_id
          WHERE $where_sql
          GROUP BY c.course_id
          $order_sql
          LIMIT 50";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$courses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get categories for filter
$categories_query = "SELECT DISTINCT category FROM courses WHERE status = 'active' ORDER BY category";
$categories_result = $conn->query($categories_query);
$available_categories = $categories_result->fetch_all(MYSQLI_ASSOC);

// Get stats
$stats = $conn->query("SELECT 
    COUNT(*) as total_courses,
    (SELECT COUNT(*) FROM users WHERE role = 'instructor') as total_instructors,
    (SELECT COUNT(*) FROM enrollments) as total_enrollments
    FROM courses WHERE status = 'active'")->fetch_assoc();

include 'Headers.php';
?>

<style>
    .courses-page {
        padding: 40px 0 80px;
        background: #f8f9fa;
        min-height: calc(100vh - 200px);
    }

    .courses-hero {
        background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
        padding: 60px 40px;
        border-radius: 20px;
        color: white;
        text-align: center;
        margin-bottom: 40px;
    }

    .courses-hero h1 {
        font-size: 2.5rem;
        font-weight: 700;
        margin-bottom: 15px;
    }

    .courses-hero p {
        font-size: 1.1rem;
        opacity: 0.9;
        margin-bottom: 30px;
        max-width: 600px;
        margin-left: auto;
        margin-right: auto;
    }

    .hero-stats {
        display: flex;
        justify-content: center;
        gap: 50px;
        margin-top: 30px;
    }

    .hero-stat {
        text-align: center;
    }

    .hero-stat-number {
        font-size: 2.5rem;
        font-weight: 700;
    }

    .hero-stat-label {
        font-size: 0.9rem;
        opacity: 0.8;
    }

    .filters-section {
        background: white;
        padding: 25px;
        border-radius: 15px;
        margin-bottom: 30px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .filters-row {
        display: flex;
        gap: 20px;
        align-items: center;
        flex-wrap: wrap;
    }

    .filter-group {
        display: flex;
        flex-direction: column;
        gap: 5px;
    }

    .filter-group label {
        font-weight: 600;
        font-size: 0.85rem;
        color: #666;
    }

    .filter-group select {
        padding: 10px 15px;
        border: 2px solid #e9ecef;
        border-radius: 10px;
        min-width: 150px;
        background: white;
    }

    .filter-group select:focus {
        border-color: #007bff;
        outline: none;
    }

    .search-box {
        flex: 1;
        min-width: 250px;
    }

    .search-box input {
        width: 100%;
        padding: 12px 20px 12px 45px;
        border: 2px solid #e9ecef;
        border-radius: 50px;
        font-size: 1rem;
    }

    .search-box {
        position: relative;
    }

    .search-box i {
        position: absolute;
        left: 18px;
        top: 50%;
        transform: translateY(-50%);
        color: #6c757d;
    }

    .courses-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 25px;
    }

    .course-card {
        background: white;
        border-radius: 15px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        transition: all 0.3s ease;
    }

    .course-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }

    .course-image {
        height: 180px;
        background: linear-gradient(135deg, #667eea, #764ba2);
        position: relative;
        overflow: hidden;
    }

    .course-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .course-category-badge {
        position: absolute;
        top: 15px;
        left: 15px;
        background: rgba(0,0,0,0.6);
        color: white;
        padding: 5px 12px;
        border-radius: 50px;
        font-size: 0.8rem;
    }

    .course-level-badge {
        position: absolute;
        top: 15px;
        right: 15px;
        padding: 5px 12px;
        border-radius: 50px;
        font-size: 0.8rem;
        font-weight: 600;
    }

    .course-level-badge.beginner {
        background: #28a745;
        color: white;
    }

    .course-level-badge.intermediate {
        background: #ffc107;
        color: #333;
    }

    .course-level-badge.advanced {
        background: #dc3545;
        color: white;
    }

    .course-content {
        padding: 20px;
    }

    .course-title {
        font-size: 1.1rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 10px;
        line-height: 1.4;
    }

    .course-title a {
        color: inherit;
        text-decoration: none;
    }

    .course-title a:hover {
        color: #007bff;
    }

    .course-instructor {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 15px;
    }

    .instructor-avatar {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        object-fit: cover;
    }

    .instructor-name {
        color: #666;
        font-size: 0.9rem;
    }

    .course-stats {
        display: flex;
        justify-content: space-between;
        padding-top: 15px;
        border-top: 1px solid #f0f0f0;
    }

    .course-stat {
        display: flex;
        align-items: center;
        gap: 5px;
        color: #666;
        font-size: 0.85rem;
    }

    .course-rating {
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .rating-stars {
        color: #ffc107;
    }

    .course-footer {
        padding: 15px 20px;
        background: #f8f9fa;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .course-duration {
        color: #666;
        font-size: 0.9rem;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .course-btn {
        padding: 8px 20px;
        background: #007bff;
        color: white;
        border: none;
        border-radius: 50px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.3s ease;
    }

    .course-btn:hover {
        background: #0056b3;
        color: white;
    }

    .empty-state {
        text-align: center;
        padding: 60px 20px;
        background: white;
        border-radius: 15px;
        grid-column: 1 / -1;
    }

    .empty-state i {
        font-size: 4rem;
        color: #dee2e6;
        margin-bottom: 20px;
    }

    @media (max-width: 768px) {
        .courses-hero h1 {
            font-size: 1.8rem;
        }

        .hero-stats {
            flex-wrap: wrap;
            gap: 25px;
        }

        .filters-row {
            flex-direction: column;
        }

        .filter-group,
        .search-box {
            width: 100%;
        }
    }
</style>

<div class="courses-page">
    <div class="container">
        <!-- Hero Section -->
        <div class="courses-hero" data-aos="fade-down">
            <h1><i class="fas fa-book-open me-3"></i>Course Catalog</h1>
            <p>Explore our comprehensive collection of medical courses designed to advance your healthcare career</p>
            <div class="hero-stats">
                <div class="hero-stat">
                    <div class="hero-stat-number"><?php echo $stats['total_courses'] ?? 0; ?>+</div>
                    <div class="hero-stat-label">Courses</div>
                </div>
                <div class="hero-stat">
                    <div class="hero-stat-number"><?php echo $stats['total_instructors'] ?? 0; ?>+</div>
                    <div class="hero-stat-label">Instructors</div>
                </div>
                <div class="hero-stat">
                    <div class="hero-stat-number"><?php echo $stats['total_enrollments'] ?? 0; ?>+</div>
                    <div class="hero-stat-label">Enrollments</div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <form method="GET" class="filters-section" data-aos="fade-up">
            <div class="filters-row">
                <div class="filter-group">
                    <label>Category</label>
                    <select name="category" onchange="this.form.submit()">
                        <option value="all">All Categories</option>
                        <?php foreach ($available_categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat['category']); ?>" 
                                <?php echo $category === $cat['category'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat['category']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Level</label>
                    <select name="level" onchange="this.form.submit()">
                        <option value="all">All Levels</option>
                        <option value="Beginner" <?php echo $level === 'Beginner' ? 'selected' : ''; ?>>Beginner</option>
                        <option value="Intermediate" <?php echo $level === 'Intermediate' ? 'selected' : ''; ?>>Intermediate</option>
                        <option value="Advanced" <?php echo $level === 'Advanced' ? 'selected' : ''; ?>>Advanced</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Sort By</label>
                    <select name="sort" onchange="this.form.submit()">
                        <option value="popular" <?php echo $sort === 'popular' ? 'selected' : ''; ?>>Most Popular</option>
                        <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>Newest</option>
                        <option value="rating" <?php echo $sort === 'rating' ? 'selected' : ''; ?>>Highest Rated</option>
                        <option value="title" <?php echo $sort === 'title' ? 'selected' : ''; ?>>Title A-Z</option>
                    </select>
                </div>

                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search courses...">
                </div>
            </div>
        </form>

        <!-- Results Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="mb-0" style="font-size: 1.3rem; font-weight: 600;">
                <?php echo count($courses); ?> courses found
            </h2>
        </div>

        <!-- Courses Grid -->
        <div class="courses-grid" data-aos="fade-up">
            <?php if (empty($courses)): ?>
                <div class="empty-state">
                    <i class="fas fa-book-open"></i>
                    <h3>No Courses Found</h3>
                    <p>Try adjusting your filters or search terms</p>
                </div>
            <?php else: ?>
                <?php foreach ($courses as $course): ?>
                <div class="course-card">
                    <div class="course-image">
                        <?php if (!empty($course['thumbnail'])): ?>
                            <img src="<?php echo htmlspecialchars($course['thumbnail']); ?>" alt="Course">
                        <?php endif; ?>
                        <span class="course-category-badge"><?php echo htmlspecialchars($course['category']); ?></span>
                        <span class="course-level-badge <?php echo strtolower($course['difficulty_level']); ?>">
                            <?php echo htmlspecialchars($course['difficulty_level']); ?>
                        </span>
                    </div>
                    <div class="course-content">
                        <h3 class="course-title">
                            <a href="course-details.php?id=<?php echo $course['course_id']; ?>">
                                <?php echo htmlspecialchars($course['title']); ?>
                            </a>
                        </h3>
                        <div class="course-instructor">
                            <img src="<?php echo htmlspecialchars($course['instructor_avatar'] ?: '/assets/images/default-avatar.png'); ?>" 
                                 alt="Instructor" class="instructor-avatar">
                            <span class="instructor-name"><?php echo htmlspecialchars($course['instructor_name']); ?></span>
                        </div>
                        <div class="course-stats">
                            <div class="course-rating">
                                <span class="rating-stars">
                                    <?php 
                                    $rating = round($course['avg_rating'], 1);
                                    for ($i = 1; $i <= 5; $i++) {
                                        echo $i <= $rating ? '<i class="fas fa-star"></i>' : '<i class="far fa-star"></i>';
                                    }
                                    ?>
                                </span>
                                <span>(<?php echo $course['review_count']; ?>)</span>
                            </div>
                            <span class="course-stat">
                                <i class="fas fa-users"></i>
                                <?php echo $course['enrolled_count']; ?> students
                            </span>
                        </div>
                    </div>
                    <div class="course-footer">
                        <span class="course-duration">
                            <i class="fas fa-clock"></i>
                            <?php echo htmlspecialchars($course['duration']); ?>
                        </span>
                        <a href="course_details.php?id=<?php echo $course['course_id']; ?>" class="course-btn">
                            View Course
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>