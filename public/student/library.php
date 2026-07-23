<?php
// student/library.php
$pageTitle = "Library";
session_start();

require_once '../database.php';
$database = new Database();
$db = $database->getConnection();

// Authentication check
if (!isset($_SESSION['user_id'])) {
    header('Location: ../signin.php');
    exit();
}
$user_id = $_SESSION['user_id'];

// Fetch user profile for sidebar
$sidebarProfile = [];
try {
    $stmt = $db->prepare("SELECT student_id_number, first_name, last_name, phone, 
                          CONCAT(first_name, ' ', last_name) as full_name 
                          FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $sidebarProfile = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $sidebarProfile = [
        'student_id_number' => 'N/A',
        'full_name' => $_SESSION['first_name'] ?? 'Student',
        'phone' => ''
    ];
}

// Library Statistics
$stats = [
    'total_books' => 15420,
    'borrowed_books' => 3,
    'due_soon' => 1,
    'available_books' => 12890
];

// Categories
$categories = [
    ['name' => 'Medicine', 'count' => 3245, 'icon' => 'fas fa-stethoscope', 'color' => '#e74c3c'],
    ['name' => 'Surgery', 'count' => 1892, 'icon' => 'fas fa-scalpel', 'color' => '#3498db'],
    ['name' => 'Anatomy', 'count' => 2156, 'icon' => 'fas fa-skeleton', 'color' => '#9b59b6'],
    ['name' => 'Pharmacology', 'count' => 1567, 'icon' => 'fas fa-pills', 'color' => '#2ecc71'],
    ['name' => 'Pathology', 'count' => 1234, 'icon' => 'fas fa-microscope', 'color' => '#f39c12'],
    ['name' => 'Nursing', 'count' => 1890, 'icon' => 'fas fa-user-nurse', 'color' => '#1abc9c'],
    ['name' => 'Public Health', 'count' => 987, 'icon' => 'fas fa-heartbeat', 'color' => '#e67e22'],
    ['name' => 'Research Papers', 'count' => 2449, 'icon' => 'fas fa-file-medical-alt', 'color' => '#34495e']
];

// Featured Books
$featuredBooks = [
    [
        'id' => 1,
        'title' => 'Gray\'s Anatomy',
        'author' => 'Henry Gray',
        'category' => 'Anatomy',
        'edition' => '42nd Edition',
        'year' => 2020,
        'pages' => 1576,
        'isbn' => '978-0702077050',
        'status' => 'available',
        'copies_available' => 12,
        'total_copies' => 15,
        'cover' => 'https://images-na.ssl-images-amazon.com/images/I/51wqLFUe7TL._SX389_BO1,204,203,200_.jpg'
    ],
    [
        'id' => 2,
        'title' => 'Harrison\'s Principles of Internal Medicine',
        'author' => 'Dennis Kasper',
        'category' => 'Medicine',
        'edition' => '21st Edition',
        'year' => 2022,
        'pages' => 4608,
        'isbn' => '978-1260463682',
        'status' => 'available',
        'copies_available' => 8,
        'total_copies' => 10,
        'cover' => 'https://images-na.ssl-images-amazon.com/images/I/51Y7qZ7qFtL._SX389_BO1,204,203,200_.jpg'
    ],
    [
        'id' => 3,
        'title' => 'Robbins and Cotran Pathologic Basis of Disease',
        'author' => 'Vinay Kumar',
        'category' => 'Pathology',
        'edition' => '10th Edition',
        'year' => 2021,
        'pages' => 1392,
        'isbn' => '978-0323531139',
        'status' => 'available',
        'copies_available' => 6,
        'total_copies' => 8,
        'cover' => 'https://images-na.ssl-images-amazon.com/images/I/51rZDXKxVDL._SX389_BO1,204,203,200_.jpg'
    ],
    [
        'id' => 4,
        'title' => 'Guyton and Hall Textbook of Medical Physiology',
        'author' => 'John E. Hall',
        'category' => 'Physiology',
        'edition' => '14th Edition',
        'year' => 2020,
        'pages' => 1152,
        'isbn' => '978-0323597128',
        'status' => 'borrowed',
        'copies_available' => 0,
        'total_copies' => 5,
        'cover' => 'https://images-na.ssl-images-amazon.com/images/I/51gKQv7QKUL._SX389_BO1,204,203,200_.jpg'
    ],
    [
        'id' => 5,
        'title' => 'Kumar and Clark\'s Clinical Medicine',
        'author' => 'Parveen Kumar',
        'category' => 'Medicine',
        'edition' => '10th Edition',
        'year' => 2021,
        'pages' => 1464,
        'isbn' => '978-0702078682',
        'status' => 'available',
        'copies_available' => 4,
        'total_copies' => 6,
        'cover' => 'https://images-na.ssl-images-amazon.com/images/I/41rZ0T7OLML._SX389_BO1,204,203,200_.jpg'
    ],
    [
        'id' => 6,
        'title' => 'Oxford Handbook of Clinical Medicine',
        'author' => 'Ian B. Wilkinson',
        'category' => 'Medicine',
        'edition' => '11th Edition',
        'year' => 2023,
        'pages' => 896,
        'isbn' => '978-0198866374',
        'status' => 'available',
        'copies_available' => 15,
        'total_copies' => 20,
        'cover' => 'https://images-na.ssl-images-amazon.com/images/I/41MqZ0pTvPL._SX331_BO1,204,203,200_.jpg'
    ]
];

// My Borrowed Books
$myBorrowedBooks = [
    [
        'id' => 101,
        'title' => 'Netter\'s Atlas of Human Anatomy',
        'author' => 'Frank H. Netter',
        'borrowed_date' => '2024-01-15',
        'due_date' => '2024-02-15',
        'status' => 'active'
    ],
    [
        'id' => 102,
        'title' => 'Davidson\'s Principles and Practice of Medicine',
        'author' => 'Brian R. Walker',
        'borrowed_date' => '2024-01-20',
        'due_date' => '2024-02-20',
        'status' => 'active'
    ],
    [
        'id' => 103,
        'title' => 'Basic and Clinical Pharmacology',
        'author' => 'Bertram Katzung',
        'borrowed_date' => '2024-01-10',
        'due_date' => '2024-02-05',
        'status' => 'overdue'
    ]
];

// E-Resources
$eResources = [
    [
        'name' => 'PubMed Central',
        'description' => 'Free full-text archive of biomedical literature',
        'icon' => 'fas fa-book-medical',
        'url' => 'https://www.ncbi.nlm.nih.gov/pmc/',
        'color' => '#3498db'
    ],
    [
        'name' => 'The Lancet',
        'description' => 'Leading medical journal and research articles',
        'icon' => 'fas fa-newspaper',
        'url' => 'https://www.thelancet.com/',
        'color' => '#e74c3c'
    ],
    [
        'name' => 'UpToDate',
        'description' => 'Evidence-based clinical decision support',
        'icon' => 'fas fa-laptop-medical',
        'url' => '#',
        'color' => '#2ecc71'
    ],
    [
        'name' => 'Medical Journals',
        'description' => 'Access to 500+ medical journals',
        'icon' => 'fas fa-journal-whills',
        'url' => '#',
        'color' => '#f39c12'
    ]
];

include 'includes/sidebar.php';
?>

<style>
/* Search Bar */
.library-search {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 3rem 2rem;
    border-radius: 12px;
    margin-bottom: 2rem;
    box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
}

.library-search h2 {
    color: #fff;
    font-size: 2rem;
    font-weight: 700;
    margin-bottom: 0.5rem;
}

.library-search p {
    color: rgba(255,255,255,0.9);
    margin-bottom: 1.5rem;
}

.search-box {
    display: flex;
    gap: 1rem;
    max-width: 800px;
}

.search-input-group {
    flex: 1;
    position: relative;
}

.search-input-group input {
    width: 100%;
    padding: 1rem 1rem 1rem 3rem;
    border: none;
    border-radius: 10px;
    font-size: 1rem;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.search-input-group i {
    position: absolute;
    left: 1rem;
    top: 50%;
    transform: translateY(-50%);
    color: #7f8c8d;
}

.search-box select {
    padding: 1rem;
    border: none;
    border-radius: 10px;
    font-size: 1rem;
    min-width: 180px;
    cursor: pointer;
}

.search-box .btn {
    padding: 1rem 2rem;
    border-radius: 10px;
    font-weight: 600;
    white-space: nowrap;
}

/* Category Grid */
.category-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.category-card {
    background: #fff;
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    cursor: pointer;
    border-left: 4px solid;
    position: relative;
    overflow: hidden;
}

.category-card::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 100px;
    height: 100px;
    background: currentColor;
    opacity: 0.05;
    border-radius: 50%;
    transform: translate(30%, -30%);
}

.category-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
}

.category-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    margin-bottom: 1rem;
    position: relative;
    z-index: 1;
}

.category-card h4 {
    font-size: 1.1rem;
    font-weight: 600;
    margin-bottom: 0.5rem;
    color: #2c3e50;
}

.category-card p {
    color: #7f8c8d;
    font-size: 0.95rem;
    margin: 0;
}

/* Book Grid */
.book-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 2rem;
}

.book-card {
    background: #fff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
}

.book-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 12px 24px rgba(0,0,0,0.15);
}

.book-cover {
    width: 100%;
    height: 320px;
    object-fit: cover;
    background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
}

.book-cover img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.book-status-badge {
    position: absolute;
    top: 1rem;
    right: 1rem;
    padding: 0.5rem 1rem;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
}

.book-status-badge.available {
    background: #2ecc71;
    color: #fff;
}

.book-status-badge.borrowed {
    background: #e74c3c;
    color: #fff;
}

.book-info {
    padding: 1.5rem;
}

.book-category {
    color: #3498db;
    font-size: 0.8rem;
    font-weight: 600;
    text-transform: uppercase;
    margin-bottom: 0.5rem;
}

.book-title {
    font-size: 1.1rem;
    font-weight: 700;
    color: #2c3e50;
    margin-bottom: 0.5rem;
    line-height: 1.4;
}

.book-author {
    color: #7f8c8d;
    font-size: 0.95rem;
    margin-bottom: 1rem;
}

.book-meta {
    display: flex;
    gap: 1rem;
    margin-bottom: 1rem;
    font-size: 0.85rem;
    color: #95a5a6;
}

.book-meta span {
    display: flex;
    align-items: center;
    gap: 0.3rem;
}

.book-availability {
    background: #ecf0f1;
    padding: 0.75rem;
    border-radius: 8px;
    margin-bottom: 1rem;
    text-align: center;
}

.book-availability strong {
    color: #2ecc71;
    font-size: 1.1rem;
}

.book-actions {
    display: flex;
    gap: 0.5rem;
}

.book-actions .btn {
    flex: 1;
    padding: 0.75rem;
    border-radius: 8px;
    font-size: 0.9rem;
    font-weight: 600;
}

/* Borrowed Books Table */
.borrowed-table {
    width: 100%;
    background: #fff;
    border-radius: 12px;
    overflow: hidden;
}

.borrowed-table table {
    width: 100%;
}

.borrowed-table th {
    background: #f8f9fa;
    padding: 1rem 1.5rem;
    font-weight: 600;
    color: #2c3e50;
    text-align: left;
    border-bottom: 2px solid #e9ecef;
}

.borrowed-table td {
    padding: 1.25rem 1.5rem;
    border-bottom: 1px solid #e9ecef;
    vertical-align: middle;
}

.borrowed-table tr:last-child td {
    border-bottom: none;
}

.status-badge {
    padding: 0.4rem 0.8rem;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}

.status-badge.active {
    background: #d4edda;
    color: #155724;
}

.status-badge.overdue {
    background: #f8d7da;
    color: #721c24;
}

/* E-Resources */
.resource-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 1.5rem;
}

.resource-card {
    background: #fff;
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    text-decoration: none;
    color: inherit;
    display: block;
}

.resource-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
    text-decoration: none;
}

.resource-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    color: #fff;
    margin-bottom: 1rem;
}

.resource-card h4 {
    font-size: 1.1rem;
    font-weight: 600;
    margin-bottom: 0.5rem;
    color: #2c3e50;
}

.resource-card p {
    color: #7f8c8d;
    font-size: 0.9rem;
    margin: 0;
    line-height: 1.5;
}

/* Tabs */
.library-tabs {
    display: flex;
    gap: 1rem;
    margin-bottom: 2rem;
    border-bottom: 2px solid #e9ecef;
    overflow-x: auto;
}

.library-tabs button {
    padding: 1rem 1.5rem;
    border: none;
    background: none;
    font-size: 1rem;
    font-weight: 600;
    color: #7f8c8d;
    cursor: pointer;
    border-bottom: 3px solid transparent;
    transition: all 0.3s;
    white-space: nowrap;
}

.library-tabs button:hover {
    color: #3498db;
}

.library-tabs button.active {
    color: #3498db;
    border-bottom-color: #3498db;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

/* Responsive */
@media (max-width: 768px) {
    .library-search {
        padding: 2rem 1rem;
    }

    .library-search h2 {
        font-size: 1.5rem;
    }

    .search-box {
        flex-direction: column;
    }

    .category-grid,
    .book-grid,
    .resource-grid {
        grid-template-columns: 1fr;
    }

    .borrowed-table {
        overflow-x: auto;
    }
}
</style>

<div class="top-navbar">
    <div class="d-flex align-items-center gap-3">
        <button class="mobile-sidebar-toggle" onclick="document.getElementById('studentSidebar').classList.toggle('mobile-open')">
            <i class="fas fa-bars"></i>
        </button>
        <div class="welcome-text">
            <h5><i class="fas fa-book-reader me-2"></i>Digital Library</h5>
            <span>
                <a href="dashboard.php" class="text-decoration-none text-muted">Dashboard</a>
                <i class="fas fa-chevron-right mx-1" style="font-size:.6rem"></i>
                <span>Library</span>
            </span>
        </div>
    </div>
    <div class="d-flex align-items-center gap-3">
        <div class="dropdown">
            <button class="btn btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                <div class="avatar" style="width:32px;height:32px;font-size:13px">
                    <?php echo strtoupper(substr($_SESSION['first_name'] ?? 'U', 0, 1)); ?>
                </div>
                <span class="d-none d-md-inline"><?php echo htmlspecialchars($_SESSION['first_name'] ?? 'User'); ?></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a>
                <hr class="dropdown-divider">
                <a class="dropdown-item text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
            </div>
        </div>
    </div>
</div>

<div class="content-area">
    <!-- Library Search -->
    <div class="library-search">
        <h2><i class="fas fa-search me-2"></i>Search Our Library</h2>
        <p>Access over <?php echo number_format($stats['total_books']); ?> books, journals, and e-resources</p>
        <div class="search-box">
            <div class="search-input-group">
                <i class="fas fa-search"></i>
                <input type="text" placeholder="Search by title, author, ISBN..." id="librarySearch">
            </div>
            <select class="form-select">
                <option value="">All Categories</option>
                <?php foreach($categories as $cat): ?>
                    <option value="<?php echo strtolower($cat['name']); ?>"><?php echo $cat['name']; ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-light"><i class="fas fa-search me-2"></i>Search</button>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="row g-4 mb-4">
        <div class="col-lg-3 col-md-6">
            <div class="stat-card">
                <div class="icon blue">
                    <i class="fas fa-book"></i>
                </div>
                <h3><?php echo number_format($stats['total_books']); ?></h3>
                <p>Total Books</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left-color: #f39c12;">
                <div class="icon" style="background: rgba(243, 156, 18, 0.1); color: #f39c12;">
                    <i class="fas fa-book-open"></i>
                </div>
                <h3><?php echo $stats['borrowed_books']; ?></h3>
                <p>Currently Borrowed</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left-color: #e74c3c;">
                <div class="icon red">
                    <i class="fas fa-clock"></i>
                </div>
                <h3><?php echo $stats['due_soon']; ?></h3>
                <p>Due Soon</p>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <div class="stat-card" style="border-left-color: #2ecc71;">
                <div class="icon green">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h3><?php echo number_format($stats['available_books']); ?></h3>
                <p>Available Now</p>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="library-tabs">
        <button class="active" onclick="switchTab('browse')">
            <i class="fas fa-books me-2"></i>Browse Books
        </button>
        <button onclick="switchTab('borrowed')">
            <i class="fas fa-bookmark me-2"></i>My Borrowed Books
        </button>
        <button onclick="switchTab('categories')">
            <i class="fas fa-th-large me-2"></i>Categories
        </button>
        <button onclick="switchTab('eresources')">
            <i class="fas fa-globe me-2"></i>E-Resources
        </button>
    </div>

    <!-- Browse Books Tab -->
    <div id="browse" class="tab-content active">
        <div class="content-card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-star me-2"></i>Featured Books</h5>
                <span class="badge bg-primary"><?php echo count($featuredBooks); ?> books</span>
            </div>
            <div class="card-body">
                <div class="book-grid">
                    <?php foreach($featuredBooks as $book): ?>
                    <div class="book-card">
                        <div class="book-cover">
                            <img src="<?php echo $book['cover']; ?>" alt="<?php echo htmlspecialchars($book['title']); ?>" onerror="this.src='https://via.placeholder.com/280x320/667eea/ffffff?text=Medical+Book'">
                            <span class="book-status-badge <?php echo $book['status']; ?>">
                                <?php echo ucfirst($book['status']); ?>
                            </span>
                        </div>
                        <div class="book-info">
                            <div class="book-category"><?php echo $book['category']; ?></div>
                            <h3 class="book-title"><?php echo htmlspecialchars($book['title']); ?></h3>
                            <p class="book-author"><i class="fas fa-user me-1"></i><?php echo htmlspecialchars($book['author']); ?></p>
                            
                            <div class="book-meta">
                                <span><i class="fas fa-book-open"></i><?php echo $book['edition']; ?></span>
                                <span><i class="fas fa-calendar"></i><?php echo $book['year']; ?></span>
                                <span><i class="fas fa-file-alt"></i><?php echo $book['pages']; ?> pages</span>
                            </div>

                            <?php if($book['status'] === 'available'): ?>
                            <div class="book-availability">
                                <small class="text-muted d-block mb-1">Copies Available</small>
                                <strong><?php echo $book['copies_available']; ?></strong> / <?php echo $book['total_copies']; ?>
                            </div>

                            <div class="book-actions">
                                <button class="btn btn-primary" onclick="borrowBook(<?php echo $book['id']; ?>)">
                                    <i class="fas fa-book me-1"></i>Borrow
                                </button>
                                <button class="btn btn-outline-secondary" onclick="viewBookDetails(<?php echo $book['id']; ?>)">
                                    <i class="fas fa-info-circle me-1"></i>Details
                                </button>
                            </div>
                            <?php else: ?>
                            <div class="book-availability">
                                <small class="text-danger"><i class="fas fa-exclamation-circle me-1"></i>Currently Unavailable</small>
                            </div>
                            <div class="book-actions">
                                <button class="btn btn-outline-primary w-100" onclick="reserveBook(<?php echo $book['id']; ?>)">
                                    <i class="fas fa-bookmark me-1"></i>Reserve
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- My Borrowed Books Tab -->
    <div id="borrowed" class="tab-content">
        <div class="content-card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-bookmark me-2"></i>My Borrowed Books</h5>
                <span class="badge bg-warning text-dark"><?php echo count($myBorrowedBooks); ?> active</span>
            </div>
            <div class="card-body p-0">
                <div class="borrowed-table">
                    <?php if(empty($myBorrowedBooks)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-book-open" style="font-size: 3rem; color: #ddd;"></i>
                        <p class="text-muted mt-3">You haven't borrowed any books yet</p>
                        <button class="btn btn-primary mt-2" onclick="switchTab('browse')">
                            <i class="fas fa-search me-2"></i>Browse Library
                        </button>
                    </div>
                    <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Book Title</th>
                                <th>Author</th>
                                <th>Borrowed Date</th>
                                <th>Due Date</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($myBorrowedBooks as $i => $book): ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><strong><?php echo htmlspecialchars($book['title']); ?></strong></td>
                                <td><?php echo htmlspecialchars($book['author']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($book['borrowed_date'])); ?></td>
                                <td>
                                    <?php echo date('M d, Y', strtotime($book['due_date'])); ?>
                                    <?php
                                    $daysLeft = ceil((strtotime($book['due_date']) - time()) / 86400);
                                    if($daysLeft > 0 && $daysLeft <= 3): ?>
                                        <br><small class="text-warning"><i class="fas fa-clock me-1"></i><?php echo $daysLeft; ?> days left</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo $book['status']; ?>">
                                        <?php echo ucfirst($book['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-success" onclick="renewBook(<?php echo $book['id']; ?>)">
                                        <i class="fas fa-redo me-1"></i>Renew
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Categories Tab -->
    <div id="categories" class="tab-content">
        <div class="content-card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-th-large me-2"></i>Browse by Category</h5>
            </div>
            <div class="card-body">
                <div class="category-grid">
                    <?php foreach($categories as $category): ?>
                    <div class="category-card" style="border-left-color: <?php echo $category['color']; ?>; color: <?php echo $category['color']; ?>;">
                        <div class="category-icon" style="background: <?php echo $category['color']; ?>20;">
                            <i class="<?php echo $category['icon']; ?>" style="color: <?php echo $category['color']; ?>;"></i>
                        </div>
                        <h4><?php echo $category['name']; ?></h4>
                        <p><?php echo number_format($category['count']); ?> books available</p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- E-Resources Tab -->
    <div id="eresources" class="tab-content">
        <div class="content-card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-globe me-2"></i>Digital Resources</h5>
            </div>
            <div class="card-body">
                <div class="resource-grid">
                    <?php foreach($eResources as $resource): ?>
                    <a href="<?php echo $resource['url']; ?>" target="_blank" class="resource-card">
                        <div class="resource-icon" style="background: <?php echo $resource['color']; ?>;">
                            <i class="<?php echo $resource['icon']; ?>"></i>
                        </div>
                        <h4><?php echo $resource['name']; ?></h4>
                        <p><?php echo $resource['description']; ?></p>
                        <small class="text-primary mt-2 d-block">
                            <i class="fas fa-external-link-alt me-1"></i>Access Now
                        </small>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Quick Links -->
        <div class="content-card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-link me-2"></i>Quick Links</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <a href="#" class="d-flex align-items-center gap-3 p-3 bg-light rounded text-decoration-none">
                            <i class="fas fa-download fa-2x text-primary"></i>
                            <div>
                                <strong class="d-block text-dark">Download Reading List</strong>
                                <small class="text-muted">Semester-wise book recommendations</small>
                            </div>
                        </a>
                    </div>
                    <div class="col-md-6">
                        <a href="#" class="d-flex align-items-center gap-3 p-3 bg-light rounded text-decoration-none">
                            <i class="fas fa-book-reader fa-2x text-success"></i>
                            <div>
                                <strong class="d-block text-dark">Study Guides</strong>
                                <small class="text-muted">Curated study materials & guides</small>
                            </div>
                        </a>
                    </div>
                    <div class="col-md-6">
                        <a href="#" class="d-flex align-items-center gap-3 p-3 bg-light rounded text-decoration-none">
                            <i class="fas fa-video fa-2x text-danger"></i>
                            <div>
                                <strong class="d-block text-dark">Video Lectures</strong>
                                <small class="text-muted">Access recorded medical lectures</small>
                            </div>
                        </a>
                    </div>
                    <div class="col-md-6">
                        <a href="#" class="d-flex align-items-center gap-3 p-3 bg-light rounded text-decoration-none">
                            <i class="fas fa-headset fa-2x text-warning"></i>
                            <div>
                                <strong class="d-block text-dark">Library Support</strong>
                                <small class="text-muted">Contact librarian for assistance</small>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- Book Details Modal -->
<div class="modal fade" id="bookDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-book me-2"></i>Book Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="bookDetailsContent">
                <!-- Content loaded via JavaScript -->
            </div>
        </div>
    </div>
</div>

<script>
// Tab Switching
function switchTab(tabName) {
    // Hide all tabs
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Remove active from all buttons
    document.querySelectorAll('.library-tabs button').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show selected tab
    document.getElementById(tabName).classList.add('active');
    
    // Add active to clicked button
    event.target.closest('button').classList.add('active');
}

// Borrow Book
function borrowBook(bookId) {
    if(confirm('Are you sure you want to borrow this book?')) {
        // TODO: Send AJAX request to borrow book
        alert('Book borrowing request submitted successfully!\nPlease collect the book from the library within 24 hours.');
    }
}

// Reserve Book
function reserveBook(bookId) {
    if(confirm('Do you want to reserve this book? You will be notified when it becomes available.')) {
        // TODO: Send AJAX request to reserve book
        alert('Book reserved successfully! You will be notified via email when the book is available.');
    }
}

// Renew Book
function renewBook(bookId) {
    if(confirm('Do you want to renew this book for another 30 days?')) {
        // TODO: Send AJAX request to renew book
        alert('Book renewed successfully! New due date has been updated.');
        location.reload();
    }
}

// View Book Details
function viewBookDetails(bookId) {
    // TODO: Fetch book details via AJAX
    const modal = new bootstrap.Modal(document.getElementById('bookDetailsModal'));
    document.getElementById('bookDetailsContent').innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border text-primary" role="status"></div>
            <p class="mt-3 text-muted">Loading book details...</p>
        </div>
    `;
    modal.show();
    
    // Simulate loading
    setTimeout(() => {
        document.getElementById('bookDetailsContent').innerHTML = `
            <div class="row">
                <div class="col-md-4">
                    <img src="https://via.placeholder.com/300x400/667eea/ffffff?text=Book+Cover" class="img-fluid rounded">
                </div>
                <div class="col-md-8">
                    <h4>Book Title Here</h4>
                    <p class="text-muted">Author Name</p>
                    <hr>
                    <div class="mb-3">
                        <strong>ISBN:</strong> 978-1234567890<br>
                        <strong>Publisher:</strong> Medical Publisher<br>
                        <strong>Edition:</strong> 5th Edition<br>
                        <strong>Year:</strong> 2023<br>
                        <strong>Pages:</strong> 1200
                    </div>
                    <p><strong>Description:</strong> Lorem ipsum dolor sit amet, consectetur adipiscing elit. Detailed medical textbook covering comprehensive topics...</p>
                    <button class="btn btn-primary">
                        <i class="fas fa-book me-2"></i>Borrow Now
                    </button>
                </div>
            </div>
        `;
    }, 1000);
}

// Search functionality
document.getElementById('librarySearch')?.addEventListener('input', function(e) {
    const searchTerm = e.target.value.toLowerCase();
    // TODO: Implement search filtering
    console.log('Searching for:', searchTerm);
});
</script>

<?php include 'includes/footer.php'; ?>