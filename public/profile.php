<?php

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require 'connection.php';

$user_id = isset($_GET['id']) ? intval($_GET['id']) : $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
?>
<!DOCTYPE html>
<html>
<head>
<title>User Profile</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-4">
<div class="container">
<h2 class="mb-4">User Profile</h2>
<div class="card">
<div class="card-header"><?= htmlspecialchars($user['username']) ?> (<?= htmlspecialchars($user['role']) ?>)</div>
<div class="card-body">
<p><strong>Email:</strong> <?= htmlspecialchars($user['email']) ?></p>
<p><strong>First Name:</strong> <?= htmlspecialchars($user['first_name']) ?></p>
<p><strong>Last Name:</strong> <?= htmlspecialchars($user['last_name']) ?></p>
<p><strong>Department:</strong> <?= htmlspecialchars($user['department']) ?></p>
<a href="edit_user.php?id=<?= $user['id'] ?>" class="btn btn-warning">Edit Profile</a>
<a href="users.php" class="btn btn-secondary">Back to Users</a>
</div>
</div>
</div>
</body>
</html>