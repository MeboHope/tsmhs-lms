<?php
include '../public/admin/connection.php'; // Database connection
$result = $conn->query("SELECT * FROM users ORDER BY id DESC");
?><!DOCTYPE html>
<html>
<head>
<title>Users</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-4">
<div class="container">
<h2 class="mb-4">All Users</h2>
<a href="add_user.php" class="btn btn-primary mb-3">Add New User</a>
<table class="table table-striped table-bordered">
<thead class="table-dark">
<tr>
<th>ID</th><th>Username</th><th>Email</th><th>Role</th><th>Actions</th>
</tr>
</thead>
<tbody>
<?php while($row = $result->fetch_assoc()): ?>
<tr>
<td><?= $row['id'] ?></td>
<td><?= $row['username'] ?></td>
<td><?= $row['email'] ?></td>
<td><?= $row['role'] ?></td>
<td>
<a href="profile.php?id=<?= $row['id'] ?>" class="btn btn-info btn-sm">View</a>
<a href="edit_user.php?id=<?= $row['id'] ?>" class="btn btn-warning btn-sm">Edit</a>
<a href="delete_user.php?id=<?= $row['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this user?')">Delete</a>
</td>
</tr>
<?php endwhile; ?>
</tbody>
</table>
</div>
</body>
</html>

<?php include "footer.php"; ?>