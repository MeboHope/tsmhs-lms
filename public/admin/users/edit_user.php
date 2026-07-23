<?php
include 'connection.php';
$id = $_GET['id'];
$user = $conn->query("SELECT * FROM users WHERE id=$id")->fetch_assoc();
if($_POST){
    $stmt = $conn->prepare("UPDATE users SET username=?, email=?, first_name=?, last_name=?, role=?, department=? WHERE id=?");
    $stmt->bind_param("ssssssi", $_POST['username'], $_POST['email'], $_POST['first_name'], $_POST['last_name'], $_POST['role'], $_POST['department'], $id);
    $stmt->execute();
    header("Location: users.php");
}
?>
<!DOCTYPE html>
<html>
<head><title>Edit User</title></head>
<body>
<h2>Edit User</h2>
<form method="POST">
<input name="username" value="<?= $user['username'] ?>" required><br>
<input name="email" type="email" value="<?= $user['email'] ?>" required><br>
<input name="first_name" value="<?= $user['first_name'] ?>"><br>
<input name="last_name" value="<?= $user['last_name'] ?>"><br>
<select name="role">
<option value="student" <?= $user['role']=='student'?'selected':'' ?>>Student</option>
<option value="instructor" <?= $user['role']=='instructor'?'selected':'' ?>>Instructor</option>
<option value="admin" <?= $user['role']=='admin'?'selected':'' ?>>Admin</option>
</select><br>
<input name="department" value="<?= $user['department'] ?>"><br>
<button type="submit">Update User</button>
</form>
</body>
</html>