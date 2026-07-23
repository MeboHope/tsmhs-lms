<?php
// public/exams/exam_common.php

require_once __DIR__ . '/../admin/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function exam_db(): PDO {
    static $db = null;

    if ($db === null) {
        $database = new Database();
        $db = $database->getConnection();
    }

    return $db;
}

function exam_require_roles(array $roles): void {
    if (empty($_SESSION['user_id'])) {
        header("Location: ../signin.php");
        exit();
    }

    $role = $_SESSION['role'] ?? '';

    if (!in_array($role, $roles, true)) {
        header("Location: ../unauthorized.php");
        exit();
    }
}

function tableExists(PDO $db, string $table): bool {
    try {
        $stmt = $db->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        return (bool)$stmt->fetch(PDO::FETCH_NUM);
    } catch (Exception $e) {
        return false;
    }
}

function columnExists(PDO $db, string $table, string $column): bool {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return false;
    }
}

function exam_current_user(PDO $db): array {
    $fallback = [
        'id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? '',
        'email' => $_SESSION['email'] ?? '',
        'first_name' => $_SESSION['first_name'] ?? '',
        'last_name' => $_SESSION['last_name'] ?? '',
        'role' => $_SESSION['role'] ?? '',
        'department' => $_SESSION['department'] ?? ''
    ];

    try {
        $stmt = $db->prepare("
            SELECT id, username, email, first_name, last_name, role, department, phone, bio
            FROM users
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([(int)$fallback['id']]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        return $u ? array_merge($fallback, $u) : $fallback;
    } catch (Exception $e) {
        return $fallback;
    }
}

function exam_notifications(PDO $db, int $userId): array {
    if (!tableExists($db, 'notifications')) {
        return [];
    }

    try {
        $stmt = $db->prepare("
            SELECT *
            FROM notifications
            WHERE user_id = ?
            ORDER BY created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Curriculum normalization.
 * Old KNEC values are treated as KICD.
 */
function normalizeCurriculum($curriculum): string {
    $curriculum = strtoupper(trim((string)$curriculum));

    if ($curriculum === 'KNEC') {
        return 'KICD';
    }

    if (!in_array($curriculum, ['KICD', 'CBET'], true)) {
        return 'KICD';
    }

    return $curriculum;
}

/**
 * KICD grading:
 * Below 40 = E
 * 40-49 = D
 * 50-64 = C
 * 65-74 = B
 * 75-100 = A
 */
function calculateKicdGrade(float $score): string {
    if ($score >= 75) return 'A';
    if ($score >= 65) return 'B';
    if ($score >= 50) return 'C';
    if ($score >= 40) return 'D';
    return 'E';
}

function calculateKicdStatus(float $score): string {
    return $score >= 40 ? 'PASS' : 'FAIL';
}

/**
 * CBET grading:
 * Below 50 = Not yet competent
 * 50-64 = Competent
 * 65-79 = Proficient
 * 80-100 = Mastery
 */
function calculateCbetLevel(float $score): string {
    if ($score >= 80) return 'Mastery';
    if ($score >= 65) return 'Proficient';
    if ($score >= 50) return 'Competent';
    return 'Not yet competent';
}

function calculateCbetStatusKey(float $score): string {
    if ($score >= 80) return 'mastery';
    if ($score >= 65) return 'proficient';
    if ($score >= 50) return 'competent';
    return 'not_yet_competent';
}

function calculateCbetTheoryScore(float $cta1, float $cta2, float $cta3): float {
    // CTA I out of 50 + CTA II out of 50 + CTA III out of 100 = 200
    // Divide by 2 to convert to percentage out of 100.
    return round(($cta1 + $cta2 + $cta3) / 2, 2);
}

/**
 * For CBET:
 * - Basic/common units: final score = theory score
 * - Core units: final score = average of theory and practical
 *   but if either theory or practical is below 50, competency becomes Not yet competent.
 */
function calculateCbetFinal(
    float $theoryScore,
    ?float $practicalPercentage,
    string $unitType
): array {
    $unitType = strtolower(trim($unitType));

    if (!in_array($unitType, ['core', 'basic', 'common'], true)) {
        $unitType = 'basic';
    }

    if ($unitType === 'core') {
        if ($practicalPercentage === null) {
            return [
                'final_score' => $theoryScore,
                'level' => 'Not yet competent',
                'status_key' => 'not_yet_competent',
                'pass_fail' => 'FAIL',
                'practical_status' => 'not_yet_competent'
            ];
        }

        $finalScore = round(($theoryScore + $practicalPercentage) / 2, 2);

        if ($theoryScore < 50 || $practicalPercentage < 50) {
            return [
                'final_score' => $finalScore,
                'level' => 'Not yet competent',
                'status_key' => 'not_yet_competent',
                'pass_fail' => 'FAIL',
                'practical_status' => $practicalPercentage >= 50 ? 'competent' : 'not_yet_competent'
            ];
        }

        return [
            'final_score' => $finalScore,
            'level' => calculateCbetLevel($finalScore),
            'status_key' => calculateCbetStatusKey($finalScore),
            'pass_fail' => 'PASS',
            'practical_status' => 'competent'
        ];
    }

    return [
        'final_score' => $theoryScore,
        'level' => calculateCbetLevel($theoryScore),
        'status_key' => calculateCbetStatusKey($theoryScore),
        'pass_fail' => $theoryScore >= 50 ? 'PASS' : 'FAIL',
        'practical_status' => 'not_applicable'
    ];
}

function clampMark($value, float $max): float {
    $value = (float)($value ?? 0);

    if ($value < 0) {
        return 0;
    }

    if ($value > $max) {
        return $max;
    }

    return $value;
}

function badgeForCbetLevel(string $level): string {
    $level = strtolower($level);

    if ($level === 'mastery') return 'success';
    if ($level === 'proficient') return 'primary';
    if ($level === 'competent') return 'info';
    return 'danger';
}

function exam_render_head(string $pageTitle): void {
?>
    <meta charset="UTF-8">
    <title><?php echo h($pageTitle); ?> - TSMHS LMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --sidebar-width: 260px;
            --primary-color: #2c3e50;
            --secondary-color: #e67e22;
            --bg-color: #f8f9fa;
        }

        body {
            background: var(--bg-color);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            overflow-x: hidden;
        }

        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            background: var(--primary-color);
            color: #ecf0f1;
            position: fixed;
            top: 0;
            left: 0;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 4px 0 10px rgba(0,0,0,0.05);
        }

        .sidebar-header {
            padding: 24px;
            display: flex;
            align-items: center;
            gap: 16px;
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }

        .sidebar-logo {
            width: 42px;
            height: 42px;
            background: var(--secondary-color);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            color: #fff;
            box-shadow: 0 4px 10px rgba(230,126,34,0.3);
        }

        .sidebar-title h5 {
            margin: 0;
            font-weight: 700;
            font-size: 1.1rem;
            color: #fff;
        }

        .sidebar-title span {
            font-size: 0.8rem;
            color: var(--secondary-color);
            font-weight: 600;
        }

        .sidebar-menu {
            padding: 20px 15px;
        }

        .menu-heading {
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 700;
            color: #95a5a6;
            padding: 0 15px;
            margin-bottom: 10px;
            display: block;
            letter-spacing: 1px;
        }

        .nav-list {
            list-style: none;
            padding: 0;
            margin-bottom: 25px;
        }

        .nav-item {
            margin-bottom: 6px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 18px;
            color: #b1bcc4;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .nav-link i {
            width: 20px;
            font-size: 1.1rem;
        }

        .nav-link:hover,
        .nav-link.active {
            background: rgba(255,255,255,0.08);
            color: #fff;
        }

        .nav-link.active {
            background: var(--secondary-color);
            color: #fff;
            font-weight: 600;
            box-shadow: 0 4px 10px rgba(230,126,34,0.3);
        }

        .nav-divider {
            border-color: rgba(255,255,255,0.08);
            margin: 20px 0;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .top-navbar {
            height: 80px;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 35px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
            position: sticky;
            top: 0;
            z-index: 999;
        }

        .welcome-text h5 {
            margin: 0;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.25rem;
        }

        .welcome-text span {
            font-size: 0.85rem;
            color: #7f8c8d;
        }

        .dashboard-body {
            padding: 35px;
            flex-grow: 1;
        }

        .content-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.03);
            border: none;
            overflow: hidden;
            height: 100%;
        }

        .content-card .card-header {
            background: #fff;
            padding: 20px 24px;
            border-bottom: 1px solid #f0f2f5;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }

        .content-card .card-body {
            padding: 24px;
        }

        .table-custom {
            margin: 0;
        }

        .table-custom th {
            border-top: none;
            border-bottom-width: 1px;
            color: #7f8c8d;
            font-weight: 600;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 14px 16px;
            white-space: nowrap;
        }

        .table-custom td {
            vertical-align: middle;
            padding: 14px 16px;
            border-bottom-color: #f0f2f5;
            color: #2c3e50;
            white-space: nowrap;
        }

        .stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.03);
            transition: transform 0.3s ease;
            position: relative;
            overflow: hidden;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card h3 {
            font-size: 1.8rem;
            font-weight: 700;
            color: #2c3e50;
            margin: 15px 0 5px 0;
        }

        .stat-card p {
            margin: 0;
            color: #7f8c8d;
            font-size: 0.9rem;
            font-weight: 500;
        }

        .stat-card .icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            position: absolute;
            top: 24px;
            right: 24px;
        }

        .icon.blue { background: rgba(52,152,219,0.15); color: #3498db; }
        .icon.green { background: rgba(39,174,96,0.15); color: #27ae60; }
        .icon.purple { background: rgba(155,89,182,0.15); color: #9b59b6; }
        .icon.teal { background: rgba(26,188,156,0.15); color: #1abc9c; }
        .icon.orange { background: rgba(230,126,34,0.15); color: #e67e22; }
        .icon.red { background: rgba(231,76,60,0.15); color: #e74c3c; }

        .quick-action-btn {
            border-radius: 10px;
            padding: 12px 20px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            box-shadow: 0 4px 10px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
        }

        .quick-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(0,0,0,0.15);
        }

        .avatar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            font-weight: 700;
        }

        .mark-input {
            min-width: 85px;
        }

        .quick-info {
            background: #fff8e1;
            border-left: 4px solid #e67e22;
            padding: 14px 18px;
            border-radius: 10px;
        }

        @media print {
            .sidebar,
            .top-navbar,
            .no-print {
                display: none !important;
            }

            .main-content {
                margin-left: 0 !important;
            }

            .dashboard-body {
                padding: 0 !important;
            }

            .content-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }
        }

        @media (max-width: 992px) {
            .main-content {
                margin-left: 0;
            }

            .sidebar {
                display: none;
            }

            .top-navbar {
                padding: 0 20px;
            }

            .dashboard-body {
                padding: 20px;
            }
        }
    </style>
<?php
}