<?php
// includes/header.php
require_once 'session.php';
require_once '../config/database.php';
$user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle ?? 'TSMHS LMS'; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2c5aa0;
            --secondary-color: #1e3a5f;
            --accent-color: #4caf50;
            --warning-color: #ff9800;
            --danger-color: #f44336;
            --light-bg: #f5f7fa;
            --card-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        * {
            font-family: 'Poppins', sans-serif;
        }
        
        body {
            background-color: var(--light-bg);
        }
        
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 260px;
            background: linear-gradient(180deg, var(--secondary-color) 0%, var(--primary-color) 100%);
            padding: 20px 0;
            z-index: 1000;
            overflow-y: auto;
        }
        
        .sidebar .logo {
            padding: 20px 25px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 20px;
        }
        
        .sidebar .logo h4 {
            color: #fff;
            margin: 0;
            font-weight: 600;
        }
        
        .sidebar .logo span {
            color: rgba(255,255,255,0.7);
            font-size: 12px;
        }
        
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 25px;
            margin: 2px 15px;
            border-radius: 8px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }
        
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background-color: rgba(255,255,255,0.15);
            color: #fff;
        }
        
        .sidebar .nav-link i {
            width: 25px;
            margin-right: 10px;
        }
        
        .main-content {
            margin-left: 260px;
            padding: 20px 30px;
            min-height: 100vh;
        }
        
        .top-navbar {
            background: #fff;
            padding: 15px 25px;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .welcome-text h5 {
            margin: 0;
            color: var(--secondary-color);
            font-weight: 600;
        }
        
        .welcome-text span {
            color: #666;
            font-size: 13px;
        }
        
        .stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 25px;
            box-shadow: var(--card-shadow);
            border: none;
            transition: transform 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-card .icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: #fff;
        }
        
        .stat-card .icon.blue { background: linear-gradient(45deg, #2196f3, #21cbf3); }
        .stat-card .icon.green { background: linear-gradient(45deg, #4caf50, #8bc34a); }
        .stat-card .icon.orange { background: linear-gradient(45deg, #ff9800, #ffc107); }
        .stat-card .icon.purple { background: linear-gradient(45deg, #9c27b0, #e91e63); }
        .stat-card .icon.red { background: linear-gradient(45deg, #f44336, #ff5722); }
        .stat-card .icon.teal { background: linear-gradient(45deg, #009688, #26a69a); }
        
        .stat-card h3 {
            font-size: 28px;
            font-weight: 700;
            margin: 15px 0 5px;
            color: var(--secondary-color);
        }
        
        .stat-card p {
            margin: 0;
            color: #666;
            font-size: 14px;
        }
        
        .content-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            border: none;
        }
        
        .content-card .card-header {
            background: transparent;
            border-bottom: 1px solid #eee;
            padding: 20px 25px;
        }
        
        .content-card .card-header h5 {
            margin: 0;
            font-weight: 600;
            color: var(--secondary-color);
        }
        
        .content-card .card-body {
            padding: 25px;
        }
        
        .notification-item {
            padding: 15px;
            border-radius: 8px;
            background: var(--light-bg);
            margin-bottom: 10px;
            border-left: 4px solid var(--primary-color);
        }
        
        .notification-item.unread {
            background: #e3f2fd;
            border-left-color: #2196f3;
        }
        
        .course-card {
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: var(--card-shadow);
            transition: transform 0.3s ease;
        }
        
        .course-card:hover {
            transform: translateY(-5px);
        }
        
        .course-card .course-image {
            height: 150px;
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 40px;
        }
        
        .course-card .course-body {
            padding: 20px;
        }
        
        .progress-bar-custom {
            height: 8px;
            border-radius: 4px;
            background: #e0e0e0;
        }
        
        .progress-bar-fill {
            height: 100%;
            border-radius: 4px;
            background: linear-gradient(90deg, var(--accent-color), #8bc34a);
        }
        
        .badge-role {
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: 500;
            font-size: 12px;
        }
        
        .badge-admin { background: #ffebee; color: #c62828; }
        .badge-instructor { background: #e3f2fd; color: #1565c0; }
        .badge-student { background: #e8f5e9; color: #2e7d32; }
        
        .quick-action-btn {
            padding: 15px 25px;
            border-radius: 10px;
            border: none;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .quick-action-btn:hover {
            transform: translateY(-2px);
        }
        
        .table-custom th {
            background: var(--light-bg);
            font-weight: 600;
            color: var(--secondary-color);
            border: none;
        }
        
        .table-custom td {
            vertical-align: middle;
            border-color: #eee;
        }
        
        .avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 600;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>