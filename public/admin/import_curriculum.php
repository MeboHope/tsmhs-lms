<?php
// admin/import_curriculum.php
$pageTitle = "Import Curriculum - TSMHS LMS";
require_once '../database.php';

session_start();

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'HoD'])) {
    header("Location: ../auth/unauthorized.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

// --- Load Lookup Tables ---
$stmt = $db->query("SELECT id, code FROM programmes");
$programmes_map = [];
foreach ($stmt as $row) {
    $programmes_map[$row['code']] = $row['id'];
}

$stmt = $db->query("SELECT id, code FROM units");
$units_map = [];
foreach ($stmt as $row) {
    $units_map[$row['code']] = $row['id'];
}

// --- Handle CSV Upload ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "File upload failed.";
    } elseif (($handle = fopen($file['tmp_name'], 'r')) !== false) {
        $headers = fgetcsv($handle);
        $success_count = 0;
        $line_num = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line_num++;
            list($prog_code, $year, $term, $unit_code, $is_core) = array_pad($row, 5, '');

            // Validate & map
            if (empty($programmes_map[$prog_code])) {
                $error .= "Line $line_num: Programme '$prog_code' not found.<br>";
                continue;
            }
            if (empty($units_map[$unit_code])) {
                $error .= "Line $line_num: Unit code '$unit_code' not found.<br>";
                continue;
            }

            $programme_id = $programmes_map[$prog_code];
            $unit_id = $units_map[$unit_code];

            if (!in_array((int)$year, [1,2,3])) {
                $error .= "Line $line_num: Invalid year_of_study: $year<br>";
                continue;
            }
            if (!in_array((int)$term, [1,2])) {
                $error .= "Line $line_num: Invalid term: $term<br>";
                continue;
            }

            try {
                $stmt = $db->prepare("
                    INSERT INTO curriculum (programme_id, year_of_study, term, unit_id, is_core)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE is_core = VALUES(is_core)
                ");
                $stmt->execute([
                    $programme_id,
                    (int)$year,
                    (int)$term,
                    $unit_id,
                    filter_var($is_core, FILTER_VALIDATE_BOOLEAN) ? 1 : 0
                ]);
                $success_count++;
            } catch (Exception $e) {
                $error .= "Line $line_num: Failed to save.<br>";
            }
        }

        fclose($handle);

        if ($success_count > 0) {
            $message = "$success_count curriculum entries imported successfully.";
        }
        if (!$error) $error = null; // Clear if only success
    } else {
        $error = "Could not open uploaded file.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= $pageTitle ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
<div class="container-fluid mt-4 px-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-file-csv me-2"></i>Import Curriculum from CSV</h3>
        <a href="manage_curriculum.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Back</a>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= $message ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5><i class="fas fa-upload me-2"></i>Upload CSV File</h5>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <div class="mb-3">
                    <label for="csv_file" class="form-label">CSV File</label>
                    <input type="file" class="form-control" name="csv_file" accept=".csv" required>
                    <small class="text-muted">Columns: programme_code, year_of_study, term, unit_code, is_core</small>
                </div>
                <button type="submit" class="btn btn-primary">Import Now</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h5><i class="fas fa-info-circle me-2"></i>CSV Format Example</h5>
        </div>
        <div class="card-body">
            <pre>
programme_code,year_of_study,term,unit_code,is_core
DHRIT,1,1,DHR 3101,1
CHRIT,1,1,CHR 2304,1
DHRIT,2,1,DHR 3102,0
            </pre>
            <p class="mt-3">
                <strong>Note:</strong><br>
                • Use actual <code>programme.code</code> and <code>units.code</code><br>
                • <code>is_core</code>: 1 = Core, 0 or empty = Elective
            </p>
        </div>
    </div>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>