<?php
/**
 * Settings Page
 * TSMHS LMS - User Settings & Preferences
 */

require_once 'includes/session.php';
require_once 'database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: signin.php');
    exit;
}

$page_title = "Settings";
$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// Fetch current user settings
$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Fetch user preferences (create table if needed)
$preferences = [
    'email_notifications' => 1,
    'sms_notifications' => 0,
    'course_updates' => 1,
    'grade_alerts' => 1,
    'message_alerts' => 1,
    'dark_mode' => 0,
    'language' => 'en',
    'timezone' => 'Africa/Nairobi'
];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Update Profile
    if (isset($_POST['update_profile'])) {
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        $bio = trim($_POST['bio']);
        
        // Check if email is already taken by another user
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        $stmt->bind_param("si", $email, $user_id);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $error_message = "Email is already taken by another user.";
        } else {
            $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, email = ?, phone = ?, bio = ? WHERE user_id = ?");
            $stmt->bind_param("sssssi", $first_name, $last_name, $email, $phone, $bio, $user_id);
            if ($stmt->execute()) {
                $_SESSION['first_name'] = $first_name;
                $_SESSION['last_name'] = $last_name;
                $_SESSION['email'] = $email;
                $success_message = "Profile updated successfully!";
                
                // Refresh user data
                $stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
            } else {
                $error_message = "Failed to update profile.";
            }
        }
        $stmt->close();
    }
    
    // Change Password
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        if (password_verify($current_password, $user['password'])) {
            if ($new_password === $confirm_password) {
                if (strlen($new_password) >= 8) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                    $stmt->bind_param("si", $hashed_password, $user_id);
                    if ($stmt->execute()) {
                        $success_message = "Password changed successfully!";
                    } else {
                        $error_message = "Failed to change password.";
                    }
                    $stmt->close();
                } else {
                    $error_message = "Password must be at least 8 characters.";
                }
            } else {
                $error_message = "New passwords do not match.";
            }
        } else {
            $error_message = "Current password is incorrect.";
        }
    }
    
    // Update Avatar
    if (isset($_POST['update_avatar']) && isset($_FILES['avatar'])) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $max_size = 5 * 1024 * 1024; // 5MB
        
        if (in_array($_FILES['avatar']['type'], $allowed_types) && $_FILES['avatar']['size'] <= $max_size) {
            $extension = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
            $filename = 'avatar_' . $user_id . '_' . time() . '.' . $extension;
            $upload_path = 'uploads/avatars/' . $filename;
            
            if (!is_dir('uploads/avatars')) {
                mkdir('uploads/avatars', 0755, true);
            }
            
            if (move_uploaded_file($_FILES['avatar']['tmp_name'], $upload_path)) {
                $stmt = $conn->prepare("UPDATE users SET avatar = ? WHERE user_id = ?");
                $stmt->bind_param("si", $upload_path, $user_id);
                $stmt->execute();
                $stmt->close();
                
                $_SESSION['avatar'] = $upload_path;
                $success_message = "Avatar updated successfully!";
                $user['avatar'] = $upload_path;
            } else {
                $error_message = "Failed to upload avatar.";
            }
        } else {
            $error_message = "Invalid file type or size. Please upload a JPG, PNG, or GIF under 5MB.";
        }
    }
}

include 'includes/header.php';
?>

<style>
    .settings-page {
        padding: 40px 0;
        background: #f8f9fa;
        min-height: calc(100vh - 200px);
    }

    .settings-header {
        background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
        padding: 40px;
        border-radius: 20px;
        color: white;
        margin-bottom: 30px;
    }

    .settings-header h1 {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 10px;
    }

    .settings-container {
        display: grid;
        grid-template-columns: 250px 1fr;
        gap: 30px;
    }

    .settings-nav {
        background: white;
        border-radius: 15px;
        padding: 20px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        height: fit-content;
        position: sticky;
        top: 200px;
    }

    .settings-nav-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 15px;
        color: #666;
        text-decoration: none;
        border-radius: 10px;
        transition: all 0.3s ease;
        margin-bottom: 5px;
    }

    .settings-nav-item:hover,
    .settings-nav-item.active {
        background: #f0f7ff;
        color: #007bff;
    }

    .settings-nav-item i {
        width: 20px;
        font-size: 1rem;
    }

    .settings-content {
        display: flex;
        flex-direction: column;
        gap: 25px;
    }

    .settings-card {
        background: white;
        border-radius: 15px;
        padding: 30px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }

    .settings-card h3 {
        font-size: 1.3rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 25px;
        padding-bottom: 15px;
        border-bottom: 1px solid #e9ecef;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .settings-card h3 i {
        color: #007bff;
    }

    .avatar-section {
        display: flex;
        align-items: center;
        gap: 30px;
        margin-bottom: 30px;
    }

    .avatar-preview {
        width: 120px;
        height: 120px;
        border-radius: 50%;
        object-fit: cover;
        border: 4px solid #007bff;
    }

    .avatar-actions {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .form-group {
        margin-bottom: 20px;
    }

    .form-label {
        font-weight: 600;
        color: #333;
        margin-bottom: 8px;
        display: block;
    }

    .form-control {
        border-radius: 10px;
        padding: 12px 15px;
        border: 2px solid #e9ecef;
        transition: all 0.3s ease;
    }

    .form-control:focus {
        border-color: #007bff;
        box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
    }

    .form-hint {
        font-size: 0.85rem;
        color: #6c757d;
        margin-top: 5px;
    }

    .toggle-switch {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 15px 0;
        border-bottom: 1px solid #f0f0f0;
    }

    .toggle-switch:last-child {
        border-bottom: none;
    }

    .toggle-info h5 {
        margin: 0 0 5px 0;
        font-weight: 600;
        color: #333;
    }

    .toggle-info p {
        margin: 0;
        font-size: 0.9rem;
        color: #6c757d;
    }

    .switch {
        position: relative;
        width: 50px;
        height: 26px;
    }

    .switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        transition: 0.4s;
        border-radius: 26px;
    }

    .slider:before {
        position: absolute;
        content: "";
        height: 20px;
        width: 20px;
        left: 3px;
        bottom: 3px;
        background-color: white;
        transition: 0.4s;
        border-radius: 50%;
    }

    input:checked + .slider {
        background-color: #007bff;
    }

    input:checked + .slider:before {
        transform: translateX(24px);
    }

    .btn-save {
        background: linear-gradient(135deg, #007bff, #0056b3);
        color: white;
        border: none;
        padding: 12px 30px;
        border-radius: 50px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .btn-save:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0, 123, 255, 0.4);
    }

    .danger-zone {
        border: 2px solid #dc3545;
        background: #fff5f5;
    }

    .danger-zone h3 {
        color: #dc3545;
    }

    .danger-zone h3 i {
        color: #dc3545;
    }

    @media (max-width: 991px) {
        .settings-container {
            grid-template-columns: 1fr;
        }

        .settings-nav {
            position: static;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .settings-nav-item {
            flex: 1;
            min-width: 120px;
            justify-content: center;
        }

        .avatar-section {
            flex-direction: column;
            text-align: center;
        }
    }
</style>

<div class="settings-page">
    <div class="container">
        <!-- Header -->
        <div class="settings-header" data-aos="fade-down">
            <h1><i class="fas fa-cog me-2"></i>Settings</h1>
            <p>Manage your account settings and preferences</p>
        </div>

        <?php if ($success_message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="settings-container">
            <!-- Navigation -->
            <div class="settings-nav" data-aos="fade-right">
                <a href="#profile" class="settings-nav-item active">
                    <i class="fas fa-user"></i>
                    <span>Profile</span>
                </a>
                <a href="#password" class="settings-nav-item">
                    <i class="fas fa-lock"></i>
                    <span>Password</span>
                </a>
                <a href="#notifications" class="settings-nav-item">
                    <i class="fas fa-bell"></i>
                    <span>Notifications</span>
                </a>
                <a href="#preferences" class="settings-nav-item">
                    <i class="fas fa-sliders-h"></i>
                    <span>Preferences</span>
                </a>
                <a href="#danger" class="settings-nav-item" style="color: #dc3545;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span>Danger Zone</span>
                </a>
            </div>

            <!-- Content -->
            <div class="settings-content" data-aos="fade-up">
                
                <!-- Profile Settings -->
                <div class="settings-card" id="profile">
                    <h3><i class="fas fa-user"></i> Profile Information</h3>
                    
                    <!-- Avatar -->
                    <form method="POST" enctype="multipart/form-data">
                        <div class="avatar-section">
                            <img src="<?php echo htmlspecialchars($user['avatar'] ?: '/assets/images/default-avatar.png'); ?>" 
                                 alt="Avatar" class="avatar-preview" id="avatarPreview">
                            <div class="avatar-actions">
                                <input type="file" name="avatar" id="avatarInput" accept="image/*" style="display: none;">
                                <button type="button" class="btn btn-outline-primary" onclick="document.getElementById('avatarInput').click()">
                                    <i class="fas fa-camera me-2"></i>Change Photo
                                </button>
                                <button type="submit" name="update_avatar" class="btn btn-primary" id="uploadBtn" style="display: none;">
                                    <i class="fas fa-upload me-2"></i>Upload
                                </button>
                                <small class="text-muted">JPG, PNG or GIF. Max 5MB.</small>
                            </div>
                        </div>
                    </form>

                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">First Name</label>
                                    <input type="text" name="first_name" class="form-control" 
                                           value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Last Name</label>
                                    <input type="text" name="last_name" class="form-control" 
                                           value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Email Address</label>
                                    <input type="email" name="email" class="form-control" 
                                           value="<?php echo htmlspecialchars($user['email']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Phone Number</label>
                                    <input type="tel" name="phone" class="form-control" 
                                           value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Bio</label>
                            <textarea name="bio" class="form-control" rows="4" 
                                      placeholder="Tell us about yourself..."><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                        </div>

                        <button type="submit" name="update_profile" class="btn-save">
                            <i class="fas fa-save me-2"></i>Save Changes
                        </button>
                    </form>
                </div>

                <!-- Password Settings -->
                <div class="settings-card" id="password">
                    <h3><i class="fas fa-lock"></i> Change Password</h3>
                    <form method="POST">
                        <div class="form-group">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">New Password</label>
                                    <input type="password" name="new_password" class="form-control" required minlength="8">
                                    <div class="form-hint">Minimum 8 characters</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="form-label">Confirm New Password</label>
                                    <input type="password" name="confirm_password" class="form-control" required>
                                </div>
                            </div>
                        </div>

                        <button type="submit" name="change_password" class="btn-save">
                            <i class="fas fa-key me-2"></i>Change Password
                        </button>
                    </form>
                </div>

                <!-- Notification Settings -->
                <div class="settings-card" id="notifications">
                    <h3><i class="fas fa-bell"></i> Notification Preferences</h3>
                    
                    <div class="toggle-switch">
                        <div class="toggle-info">
                            <h5>Email Notifications</h5>
                            <p>Receive email updates about your account</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" checked>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="toggle-switch">
                        <div class="toggle-info">
                            <h5>Course Updates</h5>
                            <p>Get notified when courses are updated</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" checked>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="toggle-switch">
                        <div class="toggle-info">
                            <h5>Grade Alerts</h5>
                            <p>Receive notifications when grades are posted</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" checked>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="toggle-switch">
                        <div class="toggle-info">
                            <h5>Message Alerts</h5>
                            <p>Get notified when you receive new messages</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" checked>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="toggle-switch">
                        <div class="toggle-info">
                            <h5>Assignment Reminders</h5>
                            <p>Receive reminders about upcoming deadlines</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" checked>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>

                <!-- Preferences -->
                <div class="settings-card" id="preferences">
                    <h3><i class="fas fa-sliders-h"></i> Preferences</h3>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Language</label>
                                <select class="form-control">
                                    <option value="en">English</option>
                                    <option value="sw">Swahili</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Timezone</label>
                                <select class="form-control">
                                    <option value="Africa/Nairobi">East Africa Time (EAT)</option>
                                    <option value="UTC">UTC</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="toggle-switch">
                        <div class="toggle-info">
                            <h5>Dark Mode</h5>
                            <p>Switch to a darker color scheme</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox">
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>

                <!-- Danger Zone -->
                <div class="settings-card danger-zone" id="danger">
                    <h3><i class="fas fa-exclamation-triangle"></i> Danger Zone</h3>
                    <p class="text-muted mb-4">These actions are permanent and cannot be undone.</p>
                    
                    <div class="d-flex gap-3 flex-wrap">
                        <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deactivateModal">
                            <i class="fas fa-user-slash me-2"></i>Deactivate Account
                        </button>
                        <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteModal">
                            <i class="fas fa-trash me-2"></i>Delete Account
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Delete Account Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Delete Account</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete your account? This action cannot be undone.</p>
                <p class="text-muted">All your data, including courses, grades, and messages will be permanently deleted.</p>
                <div class="form-group">
                    <label class="form-label">Type "DELETE" to confirm:</label>
                    <input type="text" class="form-control" id="deleteConfirm">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn" disabled>Delete My Account</button>
            </div>
        </div>
    </div>
</div>

<script>
    // Avatar preview
    document.getElementById('avatarInput').addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('avatarPreview').src = e.target.result;
                document.getElementById('uploadBtn').style.display = 'inline-block';
            }
            reader.readAsDataURL(file);
        }
    });

    // Delete confirmation
    document.getElementById('deleteConfirm').addEventListener('input', function() {
        document.getElementById('confirmDeleteBtn').disabled = this.value !== 'DELETE';
    });

    // Smooth scroll for nav items
    document.querySelectorAll('.settings-nav-item').forEach(item => {
        item.addEventListener('click', function(e) {
            document.querySelectorAll('.settings-nav-item').forEach(i => i.classList.remove('active'));
            this.classList.add('active');
        });
    });
</script>

<?php include 'footer.php'; ?>