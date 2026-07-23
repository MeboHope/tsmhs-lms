<?php
// ══════════════════════════════════════════════════════════════
//  student/settings.php  –  Student Personal Profile & Settings Desk
//  - Change personal bio and phone numbers securely
//  - Safe file uploader for profile pictures (locked to 2MB JPEG/PNG)
//  - Security tab features safe hash password validation & updates
//  - Fully protected against CSRF token verification exploits
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Settings - TSMHS LMS";
require_once '../database.php';

session_start();

// --- AUTHENTICATION HELPERS ---
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../signin.php");
        exit();
    }
}

// FIXED: Corrected redirect path to prevent 404 inside nested student folder
function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], (array)$roles)) {
        header("Location: ../unauthorized.php");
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

if (!function_exists('cleanStr')) {
    function cleanStr($v): string { return trim((string)$v); }
}

// Enforce Access Control
requireRole('student');

$database = new Database();
$db = $database->getConnection();
$user = getCurrentUser();
$studentId = (int)$user['id'];

// CSRF Protection Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ══════════════════════════════════════════════════════════════
//  POST CONTROLLER: PROFILE UPDATES & PASSWORD CHANGES
// ══════════════════════════════════════════════════════════════
$msg = '';
$msgType = 'danger';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate CSRF
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new Exception("CSRF verification failed. Please try again.");
        }

        $action = cleanStr($_POST['action'] ?? '');

        // ──────────────────────────────────────────────────
        // Action 1: UPDATE PROFILE & PROFILE PIC
        // ──────────────────────────────────────────────────
        if ($action === 'update_profile') {
            $phone = cleanStr($_POST['phone'] ?? '');
            $bio = cleanStr($_POST['bio'] ?? '');

            if ($phone !== '' && strlen($phone) > 20) {
                throw new Exception("Phone number is too long.");
            }
            if (strlen($bio) > 1000) {
                throw new Exception("Bio is too long (Max 1000 characters).");
            }

            // Begin database writing
            $db->beginTransaction();

            $update = $db->prepare("UPDATE users SET phone = ?, bio = ? WHERE id = ? LIMIT 1");
            $update->execute([($phone === '' ? null : $phone), ($bio === '' ? null : $bio), $studentId]);

            // Handle Profile Photo Upload if provided
            if (!empty($_FILES['avatar_file']['name'])) {
                $file = $_FILES['avatar_file'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                
                // Allow only secure images
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                if (!in_array($ext, $allowed)) {
                    throw new Exception("Invalid image format. Allowed types: " . implode(', ', $allowed));
                }

                if ($file['size'] > 2097152) { // 2MB Limit
                    throw new Exception("Image is too large. Maximum size allowed is 2MB.");
                }

                $avatarDir = '../uploads/avatars/';
                if (!is_dir($avatarDir)) {
                    mkdir($avatarDir, 0755, true);
                }

                $newPhotoName = 'avatar_' . $studentId . '.' . $ext;
                $destination = $avatarDir . $newPhotoName;

                if (!move_uploaded_file($file['tmp_name'], $destination)) {
                    throw new Exception("Failed to save the profile picture.");
                }

                $savedPath = 'uploads/avatars/' . $newPhotoName;
                
                // Update profile_picture inside users table
                $upPic = $db->prepare("UPDATE users SET profile_picture = ? WHERE id = ? LIMIT 1");
                $upPic->execute([$savedPath, $studentId]);
            }

            $db->commit();

            $_SESSION['flash_msg'] = "Profile details updated successfully.";
            $_SESSION['flash_type'] = "success";
            header("Location: settings.php");
            exit();
        }

        // ──────────────────────────────────────────────────
        // Action 2: CHANGE SECURE PASSWORD
        // ──────────────────────────────────────────────────
        elseif ($action === 'change_password') {
            $currentPass = $_POST['current_password'] ?? '';
            $newPass = $_POST['new_password'] ?? '';
            $confirmPass = $_POST['confirm_password'] ?? '';

            if (empty($currentPass) || empty($newPass) || empty($confirmPass)) {
                throw new Exception("All password fields are required.");
            }

            if ($newPass !== $confirmPass) {
                throw new Exception("Your new password and confirmation password do not match.");
            }

            if (strlen($newPass) < 8) {
                throw new Exception("New password must be at least 8 characters long.");
            }

            // Fetch current password hash from database
            $stmt = $db->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([$studentId]);
            $hash = $stmt->fetchColumn();

            if (!$hash || !password_verify($currentPass, $hash)) {
                throw new Exception("The current password you entered is incorrect.");
            }

            // Encrypt and write the new password
            $newHash = password_hash($newPass, PASSWORD_BCRYPT);
            $update = $db->prepare("UPDATE users SET password = ?, must_change_password = 0 WHERE id = ? LIMIT 1");
            $update->execute([$newHash, $studentId]);

            $_SESSION['flash_msg'] = "Your password has been changed successfully!";
            $_SESSION['flash_type'] = "success";
            header("Location: settings.php");
            exit();
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $msg = $e->getMessage();
        $msgType = 'danger';
    }
}

// Fetch dynamic Session Flash Messages
if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// 3. Retrieve student's current profiles variables to populate form
$stmt = $db->prepare("SELECT email, phone, bio, profile_picture FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$studentId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

// Include local Student Layout Components
include 'includes/sidebar.php';
include 'includes/topbar.php';
?>

<div class="content-area">

    <!-- PAGE HEADER -->
    <div class="mb-4">
        <h4 class="mb-1" style="font-weight: 700; color: #1a202c;"><i class="fas fa-cog me-2 text-primary"></i>My Personal Settings</h4>
        <p class="text-muted small mb-0">Manage your contact profile details, bio details, upload a profile avatar, and change your password</p>
    </div>

    <!-- Alert Banner System -->
    <?php if ($msg !== ''): ?>
        <div class="alert alert-<?php echo $msgType; ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- LEFT: EDIT PROFILE CARD -->
        <div class="col-lg-6">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5><i class="fas fa-id-card me-2"></i>My Profile Details</h5>
                </div>
                <div class="card-body">
                    <form id="profileForm" method="POST" action="settings.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <!-- Email (Read only) -->
                        <div class="mb-3">
                            <label class="form-label text-muted">Email Address (Locked)</label>
                            <input class="form-control" value="<?php echo htmlspecialchars($profile['email']); ?>" readonly style="background-color: #f1f5f9; font-weight:600;">
                            <div class="form-text">Contact registrar to modify registered email.</div>
                        </div>

                        <!-- Phone -->
                        <div class="mb-3">
                            <label class="form-label font-weight-bold">Phone Number</label>
                            <input class="form-control" name="phone" value="<?php echo htmlspecialchars($profile['phone'] ?? ''); ?>" maxlength="20" placeholder="e.g. +254 712 345678">
                        </div>

                        <!-- Bio -->
                        <div class="mb-3">
                            <label class="form-label font-weight-bold">Short Biography Details</label>
                            <textarea class="form-control" name="bio" rows="4" maxlength="1000" placeholder="Type a brief student biography outline..."><?php echo htmlspecialchars($profile['bio'] ?? ''); ?></textarea>
                        </div>

                        <!-- Profile Avatar File Input -->
                        <div class="mb-3">
                            <label class="form-label font-weight-bold">Upload Profile Picture (Max 2MB)</label>
                            <input type="file" class="form-control" name="avatar_file">
                            <div class="form-text text-muted">Allowed formats: jpg, jpeg, png, gif.</div>
                        </div>

                        <!-- Submit button -->
                        <div class="pt-3 border-top text-end">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Save Profile</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- RIGHT: CHANGE PASSWORD CARD -->
        <div class="col-lg-6">
            <div class="content-card h-100">
                <div class="card-header">
                    <h5><i class="fas fa-shield-alt me-2"></i>Security Settings (Change Password)</h5>
                </div>
                <div class="card-body">
                    <form id="passwordForm" method="POST" action="settings.php" onsubmit="return validatePasswordChange();">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="action" value="change_password">

                        <!-- Current Password -->
                        <div class="mb-3">
                            <label class="form-label font-weight-bold">Current Password *</label>
                            <input type="password" class="form-control" name="current_password" required placeholder="Type your current password">
                        </div>

                        <!-- New Password -->
                        <div class="mb-3">
                            <label class="form-label font-weight-bold">New Password *</label>
                            <input type="password" class="form-control" name="new_password" id="new_password" required placeholder="Type new password (Min 8 characters)">
                        </div>

                        <!-- Confirm Password -->
                        <div class="mb-3">
                            <label class="form-label font-weight-bold">Confirm New Password *</label>
                            <input type="password" class="form-control" name="confirm_password" id="confirm_password" required placeholder="Retype new password">
                        </div>

                        <!-- Submit button -->
                        <div class="pt-3 border-top text-end">
                            <button type="submit" class="btn btn-danger"><i class="fas fa-key me-1"></i> Update Password</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- ══════════════════════════════════════════════════════════════
  CLIENT-SIDE SANITY NET FOR PASSWORDS MATCHES
══════════════════════════════════════════════════════════════ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function validatePasswordChange() {
    const newPass = document.getElementById("new_password").value;
    const confirmPass = document.getElementById("confirm_password").value;

    if (newPass.length < 8) {
        alert("Your new password must be at least 8 characters long.");
        return false;
    }

    if (newPass !== confirmPass) {
        alert("The new password and confirmation password do not match.");
        return false;
    }

    return true;
}
</script>

<?php 
// Include shared layout footer
include 'includes/footer.php'; 
?>