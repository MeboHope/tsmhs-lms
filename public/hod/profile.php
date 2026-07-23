<?php
// ══════════════════════════════════════════════════════════════
//  hod/profile.php – TSMHS LMS
//  HoD Profile (view/update profile + change password + upload photo)
// ══════════════════════════════════════════════════════════════

$pageTitle = "My Profile - TSMHS LMS";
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

if (!function_exists('timeAgo')) {
    function timeAgo($datetime): string {
        if (empty($datetime)) return '';
        $time = time() - strtotime($datetime);
        if ($time < 60) return 'just now';
        if ($time < 3600) return floor($time/60).'m ago';
        if ($time < 86400) return floor($time/3600).'h ago';
        return floor($time/86400).'d ago';
    }
}
function clean($v): string { return trim((string)$v); }

requireRole('HoD');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$db = (new Database())->getConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);

/* ── Mark notifications read (topbar) ───────────────────────── */
if (
    ($_SERVER['REQUEST_METHOD'] === 'POST') &&
    ($_POST['action'] ?? '') === 'mark_read'
) {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        die("Invalid CSRF token");
    }
    $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$userId]);
    header("Location: profile.php");
    exit();
}

/* ── Fetch notifications (for topbar) ───────────────────────── */
$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
$unreadCount = count(array_filter($notifications, fn($n) => empty($n['is_read'])));

/* ── Fetch current user from DB (fresh) ─────────────────────── */
$stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_unset();
    session_destroy();
    header("Location: ../signin.php");
    exit();
}

// Keep session in sync (optional but useful)
$_SESSION['username'] = $user['username'];
$_SESSION['email'] = $user['email'];
$_SESSION['first_name'] = $user['first_name'];
$_SESSION['last_name'] = $user['last_name'];
$_SESSION['department'] = $user['department'] ?? null;
$_SESSION['department_id'] = $user['department_id'] ?? null;

/* ── Handle updates ─────────────────────────────────────────── */
$success = '';
$error = '';

function usernameOrEmailExists(PDO $db, string $field, string $value, int $excludeUserId): bool {
    $sql = "SELECT COUNT(*) FROM users WHERE $field = ? AND id <> ?";
    $stmt = $db->prepare($sql);
    $stmt->execute([$value, $excludeUserId]);
    return (int)$stmt->fetchColumn() > 0;
}

function saveProfilePicture(PDO $db, int $userId, array $file, string &$error): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($file['error'] ?? 0) !== UPLOAD_ERR_OK) { $error = "Upload failed."; return null; }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];

    $tmp = $file['tmp_name'] ?? '';
    $mime = $tmp ? (mime_content_type($tmp) ?: '') : '';
    if (!isset($allowed[$mime])) {
        $error = "Invalid image type. Allowed: JPG, PNG, GIF, WEBP.";
        return null;
    }

    // 2MB limit
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        $error = "Image too large. Max 2MB.";
        return null;
    }

    // Store in public/uploads/profile_pictures
    $uploadDir = realpath(__DIR__ . '/../') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profile_pictures';
    if (!$uploadDir) {
        // If /public/uploads doesn't exist yet, create it
        $uploadDir = __DIR__ . '/../uploads/profile_pictures';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            $error = "Failed to create upload folder.";
            return null;
        }
    }

    $ext = $allowed[$mime];
    $filename = 'user_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destFs = rtrim($uploadDir, "/\\") . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmp, $destFs)) {
        $error = "Failed to save uploaded file.";
        return null;
    }

    // Path saved in DB (relative to /public)
    $dbPath = 'uploads/profile_pictures/' . $filename;

    $stmt = $db->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
    $stmt->execute([$dbPath, $userId]);

    return $dbPath;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_action'])) {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = "Invalid CSRF token. Refresh and try again.";
    } else {
        $do = $_POST['do_action'];

        // Update profile info + photo
        if ($do === 'update_profile') {
            $firstName = clean($_POST['first_name'] ?? '');
            $lastName  = clean($_POST['last_name'] ?? '');
            $username  = clean($_POST['username'] ?? '');
            $email     = clean($_POST['email'] ?? '');
            $phone     = clean($_POST['phone'] ?? '');
            $bio       = clean($_POST['bio'] ?? '');

            if ($firstName === '' || $lastName === '' || $username === '' || $email === '') {
                $error = "First name, last name, username and email are required.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = "Invalid email address.";
            } elseif (usernameOrEmailExists($db, 'username', $username, $userId)) {
                $error = "Username already taken.";
            } elseif (usernameOrEmailExists($db, 'email', $email, $userId)) {
                $error = "Email already taken.";
            } else {
                try {
                    $db->beginTransaction();

                    $stmt = $db->prepare("
                        UPDATE users
                        SET first_name = ?, last_name = ?, username = ?, email = ?, phone = ?, bio = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $firstName,
                        $lastName,
                        $username,
                        $email,
                        ($phone !== '' ? $phone : null),
                        ($bio !== '' ? $bio : null),
                        $userId
                    ]);

                    // upload picture (optional)
                    if (!empty($_FILES['profile_picture'])) {
                        $picPath = saveProfilePicture($db, $userId, $_FILES['profile_picture'], $error);
                        if ($error !== '') {
                            $db->rollBack();
                            // re-fetch user below
                        } else {
                            $_SESSION['profile_picture'] = $picPath;
                        }
                    }

                    if ($db->inTransaction()) $db->commit();

                    $success = ($error === '') ? "Profile updated successfully." : $error;
                } catch (PDOException $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    $error = "Update failed: " . $e->getMessage();
                }
            }

            // re-fetch user
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        // Change password
        if ($do === 'change_password') {
            $current = (string)($_POST['current_password'] ?? '');
            $new1    = (string)($_POST['new_password'] ?? '');
            $new2    = (string)($_POST['confirm_password'] ?? '');

            if ($current === '' || $new1 === '' || $new2 === '') {
                $error = "All password fields are required.";
            } elseif ($new1 !== $new2) {
                $error = "New password and confirmation do not match.";
            } elseif (strlen($new1) < 6) {
                $error = "New password must be at least 6 characters.";
            } elseif (!password_verify($current, $user['password'])) {
                $error = "Current password is incorrect.";
            } else {
                $hash = password_hash($new1, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hash, $userId]);
                $success = "Password changed successfully.";
            }
        }
    }
}

/* ── Layout includes ─────────────────────────────────────────── */
include 'includes/sidebar.php';
include 'includes/topbar.php';

$displayName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
if ($displayName === '') $displayName = $user['username'] ?? 'User';

$profilePic = $user['profile_picture'] ?? '';
$profilePicUrl = $profilePic ? '../' . ltrim($profilePic, '/') : '';
?>

<div class="content-area">

  <?php if (!empty($success)): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
  <?php endif; ?>

  <?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
  <?php endif; ?>

  <div class="row g-4">
    <!-- Profile summary -->
    <div class="col-lg-4">
      <div class="content-card">
        <div class="card-header">
          <h5><i class="fas fa-user me-2"></i>Profile Summary</h5>
        </div>
        <div class="card-body text-center">

          <?php if ($profilePicUrl && file_exists(__DIR__ . '/../' . $profilePic)): ?>
            <img src="<?php echo htmlspecialchars($profilePicUrl); ?>"
                 alt="Profile picture"
                 style="width:110px;height:110px;border-radius:50%;object-fit:cover;border:3px solid #e2e8f0;">
          <?php else: ?>
            <div style="width:110px;height:110px;border-radius:50%;display:flex;align-items:center;justify-content:center;
                        margin:0 auto;background:linear-gradient(135deg,#1a73e8,#0d47a1);color:#fff;font-weight:700;font-size:34px;">
              <?php echo htmlspecialchars(strtoupper(substr($user['first_name'] ?: $user['username'], 0, 1))); ?>
            </div>
          <?php endif; ?>

          <h6 class="mt-3 mb-1"><?php echo htmlspecialchars($displayName); ?></h6>
          <div class="text-muted small"><?php echo htmlspecialchars($user['role'] ?? ''); ?></div>
          <div class="text-muted small"><?php echo htmlspecialchars($user['department'] ?? ''); ?></div>

          <hr>

          <div class="text-start small">
            <div><strong>Email:</strong> <?php echo htmlspecialchars($user['email'] ?? ''); ?></div>
            <div><strong>Phone:</strong> <?php echo htmlspecialchars($user['phone'] ?? '-'); ?></div>
            <div><strong>Last login:</strong> <?php echo !empty($user['last_login']) ? htmlspecialchars(timeAgo($user['last_login'])) : '-'; ?></div>
            <div><strong>Joined:</strong> <?php echo !empty($user['created_at']) ? htmlspecialchars(date('Y-m-d', strtotime($user['created_at']))) : '-'; ?></div>
          </div>

        </div>
      </div>
    </div>

    <!-- Edit profile + password -->
    <div class="col-lg-8">
      <div class="content-card">
        <div class="card-header">
          <h5><i class="fas fa-edit me-2"></i>Edit Profile</h5>
        </div>
        <div class="card-body">
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="do_action" value="update_profile">

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">First Name *</label>
                <input type="text" name="first_name" class="form-control"
                       value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" required>
              </div>
              <div class="col-md-6">
                <label class="form-label">Last Name *</label>
                <input type="text" name="last_name" class="form-control"
                       value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>" required>
              </div>
              <div class="col-md-6">
                <label class="form-label">Username *</label>
                <input type="text" name="username" class="form-control"
                       value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" required>
              </div>
              <div class="col-md-6">
                <label class="form-label">Email *</label>
                <input type="email" name="email" class="form-control"
                       value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" required>
              </div>
              <div class="col-md-6">
                <label class="form-label">Phone</label>
                <input type="text" name="phone" class="form-control"
                       value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label">Profile Picture (max 2MB)</label>
                <input type="file" name="profile_picture" class="form-control" accept="image/*">
              </div>
              <div class="col-12">
                <label class="form-label">Bio</label>
                <textarea name="bio" class="form-control" rows="3"><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
              </div>
            </div>

            <button class="btn btn-primary mt-3" type="submit">
              <i class="fas fa-save me-1"></i>Save Changes
            </button>
          </form>
        </div>
      </div>

      <div class="content-card">
        <div class="card-header">
          <h5><i class="fas fa-key me-2"></i>Change Password</h5>
        </div>
        <div class="card-body">
          <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="do_action" value="change_password">

            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label">Current Password *</label>
                <input type="password" name="current_password" class="form-control" required>
              </div>
              <div class="col-md-4">
                <label class="form-label">New Password *</label>
                <input type="password" name="new_password" class="form-control" required>
              </div>
              <div class="col-md-4">
                <label class="form-label">Confirm New Password *</label>
                <input type="password" name="confirm_password" class="form-control" required>
              </div>
            </div>

            <button class="btn btn-outline-danger mt-3" type="submit">
              <i class="fas fa-lock me-1"></i>Update Password
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>

</div><!-- /.content-area -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const sidebar  = document.getElementById('sidebar');
const overlay  = document.getElementById('sidebarOverlay');
const toggleBtn = document.getElementById('sidebarToggle');

toggleBtn?.addEventListener('click', () => {
  sidebar?.classList.toggle('open');
  overlay?.classList.toggle('show');
});
overlay?.addEventListener('click', () => {
  sidebar?.classList.remove('open');
  overlay?.classList.remove('show');
});
</script>

<?php include 'includes/footer.php'; ?>