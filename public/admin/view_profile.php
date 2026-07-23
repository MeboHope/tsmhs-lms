<?php
session_start();
require_once 'database.php';

// Security Check
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: signin.php");
    exit;
}

$database = new Database();
$db = $database->getConnection();

// ⚠️ GET USER ID FROM URL (NOT SESSION!)
$profile_user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($profile_user_id <= 0) {
    die("<h2>Error: Invalid User ID</h2><a href='users.php'>← Back to Users</a>");
}

try {
    // Fetch profile data using DIFFERENT variable name
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$profile_user_id]);
    $profile_user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$profile_user) {
        die("<h2>User Not Found</h2><a href='users.php'>← Back to Users</a>");
    }
    
    // Set safe defaults
    $profile_user = array_merge([
        'is_active' => 1,
        'department' => 'General',
        'phone' => 'N/A',
        'first_name' => 'Unknown',
        'last_name' => 'User',
        'username' => 'unknown',
        'email' => 'N/A',
        'created_at' => date('Y-m-d H:i:s'),
        'last_login' => null
    ], $profile_user);
    
    // Fetch Student Details
    $student_detail = null;
    if ($profile_user['role'] === 'student') {
        try {
            $stmt = $db->prepare("SELECT s.*, p.title as programme_name FROM students s LEFT JOIN programmes p ON s.programme_id = p.id WHERE s.user_id = ?");
            $stmt->execute([$profile_user_id]);
            $student_detail = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch(Exception $e) {}
    }
    
    // Fetch Activities
    $activities = [];
    try {
        $stmt = $db->prepare("SELECT action, description, created_at FROM activity_log WHERE user_id = ? ORDER BY created_at DESC LIMIT 8");
        $stmt->execute([$profile_user_id]);
        $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(Exception $e) {}
    
} catch(PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($profile_user['first_name']) ?> - Profile | TSMHS LMS</title>
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <style>
        /* RESET FIRST */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        :root { --primary: #6366f1; --sidebar-width: 260px; }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: #f3f4f6;
            min-height: 100vh;
        }
        
        /* SIDEBAR - FIXED POSITION */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, #1f2937, #111827);
            color: white;
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            z-index: 1000;
            overflow-y: auto;
        }
        
        /* MAIN CONTENT - OFFSET FOR SIDEBAR */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        @media (max-width: 991px) {
            .sidebar { transform: translateX(-100%); }
            .main-content { margin-left: 0; }
            .sidebar.active { transform: translateX(0); }
        }
        
        /* TOPBAR - PROPERLY POSITIONED */
        .topbar {
            height: 70px;
            background: white;
            border-bottom: 1px solid rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 2rem;
            position: sticky;
            top: 0;
            z-index: 900;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        /* PAGE CONTENT */
        .page-content {
            flex: 1;
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
            width: 100%;
        }
        
        /* GLASS CARD */
        .glass-card {
            background: white;
            border-radius: 1.5rem;
            box-shadow: 0 10px 40px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        
        /* PROFILE HEADER */
        .profile-header {
            background: linear-gradient(135deg, var(--primary), #8b5cf6);
            padding: 3rem 2rem;
            text-align: center;
        }
        
        /* DEBUG BOX */
        .debug-box {
            background: #fff3cd;
            border: 2px solid #ffc107;
            padding: 1.5rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            font-family: monospace;
            font-size: 0.9rem;
        }
        
        /* INFO SECTIONS */
        .info-section {
            background: #fafafa;
            border-radius: 1rem;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid rgba(99,102,241,0.2);
        }
        
        /* BACK BUTTON */
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: white;
            text-decoration: none;
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, var(--primary), #8b5cf6);
            border-radius: 50px;
            margin-bottom: 1.5rem;
        }
        
        /* CONTENT GRID */
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 2rem;
            padding: 2rem;
        }
        
        @media (max-width: 992px) {
            .content-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    
    <div class="wrapper">
        
        <!-- SIDEBAR -->
        <?php include __DIR__ . '/sidebar.php'; ?>
        
        <!-- MAIN CONTENT -->
        <div class="main-content">
            
            <!-- TOPBAR -->
            <?php include __DIR__ . '/topbar.php'; ?>
            
            <!-- PAGE CONTENT -->
            <div class="page-content mt-0">
                
                <!-- 🔴 DEBUG BOX -->
                <div class="debug-box">
                    <h4 style="margin-bottom:1rem;color:#856404;">🔍 DEBUG INFO:</h4>
                    <table style="width:100%;">
                        <tr><td>Session Admin ID:</td><td><?= $_SESSION['user_id'] ?? 'NOT SET' ?></td></tr>
                        <tr><td>Profile User ID:</td><td><?= $profile_user_id ?></td></tr>
                        <tr><td>Profile Name:</td><td><?= htmlspecialchars($profile_user['first_name'] ?? 'NULL') ?> <?= htmlspecialchars($profile_user['last_name'] ?? '') ?></td></tr>
                        <tr><td>Profile Role:</td><td><?= htmlspecialchars($profile_user['role'] ?? 'NULL') ?></td></tr>
                        <tr><td>Match?</td><td style="color:<?= ($_SESSION['user_id'] == $profile_user_id) ? 'red' : 'green' ?>;"><?= ($_SESSION['user_id'] == $profile_user_id) ? '⚠️ SAME!' : '✅ Different' ?></td></tr>
                    </table>
                </div>
                
                <!-- BACK BUTTON -->
                <a href="users.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Users
                </a>
                
                <!-- PROFILE CARD -->
                <div class="glass-card">
                    
                    <div class="profile-header">
                        <div style="width:120px;height:120px;background:white;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:3.5rem;font-weight:bold;color:var(--primary);margin:0 auto 1.5rem;border:5px solid rgba(255,255,255,0.5);">
                            <?= strtoupper(substr($profile_user['first_name'] ?? 'U', 0, 1)) ?>
                        </div>
                        
                        <h1 style="color:white;font-size:2rem;font-weight:700;margin-bottom:0.5rem;">
                            <?= htmlspecialchars($profile_user['first_name']) ?> <?= htmlspecialchars($profile_user['last_name']) ?>
                        </h1>
                        
                        <p style="color:rgba(255,255,255,0.8);font-size:1rem;margin-bottom:1.5rem;">
                            @<?= htmlspecialchars($profile_user['username']) ?>
                        </p>
                        
                        <div style="display:flex;justify-content:center;gap:1rem;margin-bottom:2rem;flex-wrap:wrap;">
                            <span style="padding:0.5rem 1.25rem;border-radius:50px;font-size:0.875rem;font-weight:600;background:rgba(255,255,255,0.2);color:white;display:inline-flex;align-items:center;gap:0.5rem;">
                                <i class="fas fa-user-tag"></i> <?= ucfirst($profile_user['role']) ?>
                            </span>
                            <span style="padding:0.5rem 1.25rem;border-radius:50px;font-size:0.875rem;font-weight:600;background:rgba(16,185,129,0.2);color:white;display:inline-flex;align-items:center;gap:0.5rem;">
                                <i class="fas fa-circle"></i> <?= ($profile_user['is_active'] ?? 1) == 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </div>
                    </div>
                    
                    <div style="display:flex;justify-content:center;gap:1rem;flex-wrap:wrap;padding:2rem;background:white;border-bottom:1px solid rgba(0,0,0,0.05);">
                        <a href="edit_user.php?id=<?= $profile_user['id'] ?>" class="btn btn-primary">Edit Profile</a>
                        <button onclick="window.print()" class="btn btn-secondary">Print</button>
                        <a href="mailto:<?= htmlspecialchars($profile_user['email']) ?>" class="btn btn-info">Email</a>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                        <a href="generate_report.php?id=<?= $profile_user['id'] ?>" class="btn btn-success">Report</a>
                        <?php endif; ?>
                    </div>
                    
                    <div class="content-grid">
                        
                        <!-- LEFT COLUMN -->
                        <div>
                            <div class="info-section">
                                <h5 class="section-title"><i class="fas fa-user-shield" style="color:var(--primary)"></i> Account Information</h5>
                                
                                <div style="display:flex;justify-content:space-between;padding:0.75rem 0;border-bottom:1px solid rgba(0,0,0,0.05);">
                                    <span style="color:#6b7280;font-size:0.875rem;">Full Name</span>
                                    <span style="color:#1f2937;font-weight:600;text-align:right;"><?= htmlspecialchars($profile_user['first_name']) ?> <?= htmlspecialchars($profile_user['last_name']) ?></span>
                                </div>
                                
                                <div style="display:flex;justify-content:space-between;padding:0.75rem 0;border-bottom:1px solid rgba(0,0,0,0.05);">
                                    <span style="color:#6b7280;font-size:0.875rem;">Email</span>
                                    <span style="color:#1f2937;font-weight:600;text-align:right;"><?= htmlspecialchars($profile_user['email']) ?></span>
                                </div>
                                
                                <div style="display:flex;justify-content:space-between;padding:0.75rem 0;border-bottom:1px solid rgba(0,0,0,0.05);">
                                    <span style="color:#6b7280;font-size:0.875rem;">Department</span>
                                    <span style="color:#1f2937;font-weight:600;text-align:right;"><?= htmlspecialchars($profile_user['department']) ?></span>
                                </div>
                                
                                <div style="display:flex;justify-content:space-between;padding:0.75rem 0;">
                                    <span style="color:#6b7280;font-size:0.875rem;">Member Since</span>
                                    <span style="color:#1f2937;font-weight:600;text-align:right;"><?= date('M d, Y', strtotime($profile_user['created_at'])) ?></span>
                                </div>
                            </div>
                            
                            <?php if ($profile_user['role'] === 'student' && $student_detail): ?>
                            <div class="info-section">
                                <h5 class="section-title"><i class="fas fa-graduation-cap" style="color:green"></i> Academic Details</h5>
                                
                                <div style="display:flex;justify-content:space-between;padding:0.75rem 0;border-bottom:1px solid rgba(0,0,0,0.05);">
                                    <span style="color:#6b7280;font-size:0.875rem;">Admission No</span>
                                    <span style="color:#1f2937;font-weight:600;font-family:monospace;"><?= htmlspecialchars($student_detail['admission_no']) ?></span>
                                </div>
                                
                                <div style="display:flex;justify-content:space-between;padding:0.75rem 0;">
                                    <span style="color:#6b7280;font-size:0.875rem;">Programme</span>
                                    <span style="color:#1f2937;font-weight:600;"><?= htmlspecialchars($student_detail['programme_name']) ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- RIGHT COLUMN -->
                        <div>
                            <div class="info-section">
                                <h5 class="section-title"><i class="fas fa-history" style="color:var(--primary)"></i> Recent Activity</h5>
                                
                                <?php if (empty($activities)): ?>
                                <p style="text-align:center;padding:2rem;color:#6b7280;">No recent activity</p>
                                <?php else: ?>
                                <div style="position:relative;padding-left:2rem;">
                                    <?php foreach(array_slice($activities, 0, 5) as $activity): ?>
                                    <div style="position:relative;padding-bottom:1.5rem;">
                                        <div style="position:absolute;left:-2rem;top:0;width:1rem;height:1rem;border-radius:50%;background:var(--primary);border:3px solid white;"></div>
                                        <h6 style="font-size:0.9rem;font-weight:600;color:#1f2937;margin-bottom:0.25rem;"><?= htmlspecialchars(str_replace('_', ' ', $activity['action'])) ?></h6>
                                        <p style="font-size:0.85rem;color:#6b7280;margin-bottom:0.5rem;"><?= htmlspecialchars($activity['description']) ?></p>
                                        <small style="color:#9ca3af;"><i class="far fa-clock"></i> <?= date('M d, H:i', strtotime($activity['created_at'])) ?></small>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($_SESSION['role'] === 'admin'): ?>
                            <div class="info-section">
                                <form method="POST" action="delete_user.php" onsubmit="return confirm('Delete this account?')" style="display:inline;">
                                    <input type="hidden" name="user_id" value="<?= $profile_user['id'] ?>">
                                    <button type="submit" class="btn btn-danger w-100"><i class="fas fa-trash-alt"></i> Delete Account</button>
                                </form>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                    </div>
                </div>
                
            </div>
            
        </div>
        
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>