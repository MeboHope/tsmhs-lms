<?php
session_start();
$conn = new mysqli("localhost", "root", "", "lms1");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}


$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $first = $_POST['first_name'];
    $last = $_POST['last_name'];
    $role = $_POST['role'];
    $dept = $_POST['department'];

    // Check if user exists
    $check = $conn->prepare("SELECT id FROM users WHERE email=? OR username=?");
    $check->bind_param("ss", $email, $username);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $message = "User already exists!";
    } else {
        $stmt = $conn->prepare("INSERT INTO users 
        (username,email,password,first_name,last_name,role,department) 
        VALUES (?,?,?,?,?,?,?)");

        $stmt->bind_param("sssssss", $username,$email,$password,$first,$last,$role,$dept);

         // 4. Redirect to index page
                if ($stmt->execute()) {
            $message = "Signup successful!";
        } else {
            $message = "Error occurred!";
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Signup</title>
<style>
body { font-family: Arial; background:#f4f6f9; }
.form { width:300px; margin:50px auto; background:white; padding:20px; border-radius:8px; }
input, select { width:100%; padding:8px; margin:5px 0; }
button { background:#0d6efd; color:white; padding:10px; border:none; width:100%; }
</style>
</head>

<body>

<div class="form">
<h2>Signup</h2>

<p style="color:red;"><?php echo $message; ?></p>

<form method="POST">
<input type="text" name="username" placeholder="Username" required>
<input type="email" name="email" placeholder="Email" required>
<input type="password" name="password" placeholder="Password" required>
<input type="text" name="first_name" placeholder="First Name">
<input type="text" name="last_name" placeholder="Last Name">

<select name="role" required>
<option value="student">Student</option>
<option value="instructor">Instructor</option>
<option value="admin">Admin</option>
<option value="admin">Librarian</option>
<option value="admin">HoD</option>
<option value="admin">Exam Officer</option>
<option value="admin">Accountant</option>
</select>

<input type="text" name="department" placeholder="Department">

<button type="submit">Register</button>

        </form>

        <div class="login-footer">
            Already registered? <a href="login.php">Sign in here</a>
        </div>
</div>

</body>
</html>

<?php $conn->close(); ?>