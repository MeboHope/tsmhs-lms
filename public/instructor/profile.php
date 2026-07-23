<?php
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


$success = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name']);
    $lastName = trim($_POST['last_name']);
    $newPassword = $_POST['new_password'] ?? '';
    
    if (empty($firstName) || empty($lastName)) {
        $errors[] = "First name and last name are required.";
    }
    
    if (!empty($newPassword) && strlen($newPassword) < 8) {
        $errors[] = "New password must be at least 8 characters.";
    }
    
    if (empty($errors)) {
        if (!empty($newPassword)) {
            $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET first_name = ?, last_name = ?, password = ? WHERE id = ?");
            $stmt->execute([$firstName, $lastName, $hashed, $user['id']]);
            $_SESSION['first_name'] = $firstName;
            $_SESSION['last_name'] = $lastName;
        } else {
            $stmt = $db->prepare("UPDATE users SET first_name = ?, last_name = ? WHERE id = ?");
            $stmt->execute([$firstName, $lastName, $user['id']]);
            $_SESSION['first_name'] = $firstName;
            $_SESSION['last_name'] = $lastName;
        }
        $success = "Profile updated successfully!";
        $user = getCurrentUser(); // Refresh
    }
}

$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user['id']]);
$userData = $stmt->fetch(PDO::FETCH_ASSOC);

?>

<?php include 'includes/sidebar.php'; 
include 'includes/topbar.php';?>

<div class="main-content" style="margin-left: 0; padding: 40px;">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="content-card">
                <div class="card-header">
                    <h5><i class="fas fa-user me-2"></i>My Profile</h5>
                </div>
                <div class="card-body">
                    <?php if ($success): ?><div class="alert alert-success"><?php echo $success; ?></div><?php endif; ?>
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger"><?php foreach($errors as $e) echo "<p class='mb-0'>$e</p>"; ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">First Name</label>
                                <input type="text" name="first_name" class="form-control" value="<?php echo htmlspecialchars($userData['first_name']); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Last Name</label>
                                <input type="text" name="last_name" class="form-control" value="<?php echo htmlspecialchars($userData['last_name']); ?>" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email (cannot be changed)</label>
                            <input type="email" class="form-control" value="<?php echo htmlspecialchars($userData['email']); ?>" disabled>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Role</label>
                            <input type="text" class="form-control" value="<?php echo ucfirst($userData['role']); ?>" disabled>
                        </div>
                        <hr>
                        <h6 class="text-primary mb-3"><i class="fas fa-key me-2"></i>Change Password (leave blank to keep current)</h6>
                        <div class="mb-3">
                            <input type="password" name="new_password" class="form-control" placeholder="Enter new password (min 8 characters)">
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Save Changes</button>
                        <a href="dashboard.php" class="btn btn-secondary ms-2">Cancel</a>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'includes/footer.php'; ?>