<?php
// public/exams/profile.php

$pageTitle = "My Profile";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams', 'instructor']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $lastName = trim((string)($_POST['last_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $bio = trim((string)($_POST['bio'] ?? ''));

        if ($firstName === '' || $lastName === '') {
            $error = "First name and last name are required.";
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE users
                    SET first_name = ?, last_name = ?, phone = ?, bio = ?
                    WHERE id = ?
                ");
                $stmt->execute([$firstName, $lastName, $phone, $bio, (int)$user['id']]);

                $_SESSION['first_name'] = $firstName;
                $_SESSION['last_name'] = $lastName;

                $message = "Profile updated successfully.";
                $user = exam_current_user($db);
            } catch (Exception $e) {
                $error = "Failed to update profile: " . $e->getMessage();
            }
        }
    }

    if (isset($_POST['change_password'])) {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if ($newPassword !== $confirmPassword) {
            $error = "New password and confirm password do not match.";
        } elseif (strlen($newPassword) < 6) {
            $error = "Password must be at least 6 characters.";
        } else {
            try {
                $stmt = $db->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
                $stmt->execute([(int)$user['id']]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$row || !password_verify($currentPassword, $row['password'])) {
                    $error = "Current password is incorrect.";
                } else {
                    $hash = password_hash($newPassword, PASSWORD_DEFAULT);

                    $stmt = $db->prepare("
                        UPDATE users
                        SET password = ?, must_change_password = 0
                        WHERE id = ?
                    ");
                    $stmt->execute([$hash, (int)$user['id']]);

                    $message = "Password changed successfully.";
                }
            } catch (Exception $e) {
                $error = "Failed to change password: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php exam_render_head($pageTitle); ?>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="main-content">
    <?php include 'includes/topbar.php'; ?>

    <div class="dashboard-body">
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i><?php echo h($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo h($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-id-card me-2"></i>Account Summary
                    </div>
                    <div class="card-body text-center">
                        <div class="avatar mx-auto mb-3" style="width:90px;height:90px;font-size:34px;background:#e67e22;color:#fff;">
                            <?php echo strtoupper(substr((string)($user['first_name'] ?? 'U'), 0, 1)); ?>
                        </div>

                        <h4 class="mb-1">
                            <?php echo h(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))); ?>
                        </h4>

                        <p class="text-muted mb-2"><?php echo h($user['email'] ?? ''); ?></p>

                        <span class="badge bg-primary">
                            <?php echo h($user['role'] ?? ''); ?>
                        </span>

                        <?php if (!empty($user['department'])): ?>
                            <span class="badge bg-secondary">
                                <?php echo h($user['department']); ?>
                            </span>
                        <?php endif; ?>

                        <hr>

                        <div class="text-start">
                            <p class="mb-2">
                                <strong>Username:</strong>
                                <?php echo h($user['username'] ?? 'N/A'); ?>
                            </p>
                            <p class="mb-2">
                                <strong>Phone:</strong>
                                <?php echo h($user['phone'] ?? 'N/A'); ?>
                            </p>
                            <p class="mb-0">
                                <strong>Bio:</strong><br>
                                <span class="text-muted"><?php echo nl2br(h($user['bio'] ?? 'No bio provided.')); ?></span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="content-card mb-4">
                    <div class="card-header">
                        <i class="fas fa-user-edit me-2"></i>Edit Profile
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">First Name</label>
                                    <input type="text" name="first_name" class="form-control" value="<?php echo h($user['first_name'] ?? ''); ?>" required>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Last Name</label>
                                    <input type="text" name="last_name" class="form-control" value="<?php echo h($user['last_name'] ?? ''); ?>" required>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control" value="<?php echo h($user['email'] ?? ''); ?>" readonly>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Phone</label>
                                    <input type="text" name="phone" class="form-control" value="<?php echo h($user['phone'] ?? ''); ?>">
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Bio</label>
                                    <textarea name="bio" rows="3" class="form-control"><?php echo h($user['bio'] ?? ''); ?></textarea>
                                </div>
                            </div>

                            <div class="text-end mt-3">
                                <button type="submit" name="update_profile" value="1" class="btn btn-primary">
                                    <i class="fas fa-save me-1"></i>Save Profile
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="content-card">
                    <div class="card-header">
                        <i class="fas fa-lock me-2"></i>Change Password
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Current Password</label>
                                <input type="password" name="current_password" class="form-control" required>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">New Password</label>
                                    <input type="password" name="new_password" class="form-control" minlength="6" required>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Confirm New Password</label>
                                    <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                                </div>
                            </div>

                            <div class="text-end mt-3">
                                <button type="submit" name="change_password" value="1" class="btn btn-warning text-white">
                                    <i class="fas fa-key me-1"></i>Change Password
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>