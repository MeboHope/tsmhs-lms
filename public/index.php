<?php
session_start();
$conn = new mysqli("localhost", "root", "", "lms1");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch latest courses with instructor
$courses = $conn->query("
    SELECT c.*, u.first_name, u.last_name 
    FROM courses c 
    JOIN users u ON c.instructor_id = u.id 
    ORDER BY c.created_at DESC LIMIT 5
");

// Fetch latest lectures
$lectures = $conn->query("
    SELECT l.*, c.title AS course_title 
    FROM lectures l 
    JOIN courses c ON l.course_id = c.id 
    ORDER BY l.created_at DESC LIMIT 5
");

// Fetch forum threads
$threads = $conn->query("
    SELECT f.*, u.username 
    FROM forum_threads f 
    JOIN users u ON f.user_id = u.id 
    ORDER BY f.created_at DESC LIMIT 5
");
?>

<!DOCTYPE html>
<html>
<head>
<title>TSMHS LMS</title>
<style>
body { font-family: Arial; background:#f4f6f9; margin:0; }
header { background:#0d6efd; color:white; padding:15px; text-align:center; }
nav { background:#084298; padding:10px; text-align:center; }
nav a { color:white; margin:10px; text-decoration:none; }
.container { padding:20px; }
.card { background:white; padding:15px; margin:10px; border-radius:8px; }
</style>
</head>

<body>
<link rel="stylesheet" type="text/css" href="css/styles.css">
<header>
<h1><img scr="assets/images/tsmhs_logo.jpg" alt = "avatar">Thika School of Medical and Health Sciences Learning System</h1>
</header>

<nav>
<a href="index.php">Home</a>
<a href="courses.php">Courses</a>
<a href="forum.php">Forum</a>
<a href="about.php">About Us</a>
<a href="contact.php">Contact</a>
<a href="signin.php">Login</a>
<a href="register.php">Sign up</a>
</nav>

<div class="content-wrapper" style="flex: 1; padding: 20px;">
    <!-- Your main page content here -->
</div>

<div class="container">

<h2>📚 Latest Courses</h2>
<?php while($row = $courses->fetch_assoc()) { ?>
<div class="card">
<h3><?php echo $row['title']; ?></h3>
<p><?php echo $row['description']; ?></p>
<p><strong>Instructor:</strong> <?php echo $row['first_name']." ".$row['last_name']; ?></p>
</div>
<?php } ?>

<h2>🎥 Latest Lectures</h2>
<?php while($row = $lectures->fetch_assoc()) { ?>
<div class="card">
<h3><?php echo $row['title']; ?></h3>
<p>Course: <?php echo $row['course_title']; ?></p>
<a href="<?php echo $row['video_path']; ?>">▶ Watch Lecture</a>
</div>
<?php } ?>

<h2>💬 Forum Discussions</h2>
<?php while($row = $threads->fetch_assoc()) { ?>
<div class="card">
<h3><?php echo $row['title']; ?></h3>
<p><?php echo substr($row['content'],0,100); ?>...</p>
<p><strong>By:</strong> <?php echo $row['username']; ?></p>
</div>
<?php } ?>

</div>

</body>
</html>

<?php $conn->close(); ?>

<?php include 'footer.php'; ?>