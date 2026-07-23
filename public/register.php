<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration Disabled - TSMHS LMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Poppins', sans-serif; }
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #1e3a5f 0%, #2c5aa0 50%, #1e3a5f 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .disabled-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            max-width: 600px;
            padding: 50px;
            text-align: center;
        }
        .disabled-icon {
            font-size: 80px;
            color: #e74c3c;
            margin-bottom: 20px;
        }
        .btn-primary {
            background: linear-gradient(90deg, #2c5aa0, #1e3a5f);
            border: none;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(44, 90, 160, 0.4);
        }
    </style>
</head>
<body>
    <div class="disabled-card">
        <div class="disabled-icon">
            <i class="fas fa-ban"></i>
        </div>
        <h1>🔒 Registration Disabled</h1>
        <p class="lead mt-3">New accounts are managed exclusively by the Administration.</p>
        <hr class="my-4">
        <p>For account access, please contact your department administrator:</p>
        <p>
            <strong>Email:</strong> <a href="mailto:admin@tsmhs-lms.edu">admin@tsmhs-lms.edu</a><br>
            <strong>Phone:</strong> +254 XX XXX XXXX
        </p>
        <div class="mt-4">
            <a href="signin.php" class="btn btn-primary">
                <i class="fas fa-sign-in-alt me-2"></i>Go to Login
            </a>
        </div>
    </div>
</body>
</html>