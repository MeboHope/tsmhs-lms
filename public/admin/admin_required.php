// admin_required.php (middleware / include at the top of admin pages)
<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('HTTP/1.1 403 Forbidden');
  echo "Access denied. Admin only.";
  exit;
}
?>