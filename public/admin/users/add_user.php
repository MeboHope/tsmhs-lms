<?php
include 'connection.php';
if($_POST){
    $stmt = $conn->prepare("INSERT INTO users(username,email,password,first_name,last_name,role,department) VALUES(?,?,?,?,?,?,?)");
    $stmt->bind_param("sssssss", $_POST['username'], $_POST['email'], password_hash($_POST['password'], PASSWORD_BCRYPT), $_POST['first_name'], $_POST['last_name'], $_POST['role'], $_POST['department']);
    $stmt->execute();
    header("Location: users.php");
}
?>
<!DOCTYPE html>
<html>
<head><title>Add User</title></head>
<body>
<h2>Add User</h2>
<form method="POST" class="row g-3">
<div class="col-md-6">
<input name="username" class="form-control" placeholder="Username" required>
</div>
<div class="col-md-6">
<input name="email" type="email" class="form-control" placeholder="Email" required>
</div>
<div class="col-md-6">
<input name="password" type="password" class="form-control" placeholder="Password" required>
</div>
<div class="col-md-6">
<select name="role" class="form-select">
<option value="student">Student</option>
<option value="instructor">Instructor</option>
<option value="admin">Admin</option>
</select>
</div>
<div class="col-12">
<button type="submit" class="btn btn-success">Save</button>
</div>
</form>
<button type="submit">Add User</button>
</form>
</body>
</html>