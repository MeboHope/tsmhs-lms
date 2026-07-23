<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unauthorized - TSMHS LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f5f7fa; display: flex; align-items: center; justify-content: center; height: 100vh; font-family: 'Poppins', sans-serif; }
        .error-container { text-align: center; }
        .error-code { font-size: 100px; font-weight: 700; color: #2c5aa0; line-height: 1; }
    </style>
</head>
<body>
    <div class="error-container">
        <div class="error-code">403</div>
        <h2 class="mb-3">Access Denied</h2>
        <p class="text-muted mb-4">You do not have permission to access this page.</p>
        <a href="dashboard.php" class="btn btn-primary"><i class="fas fa-home me-2"></i>Back to Dashboard</a>
    </div>
</body>
</html>