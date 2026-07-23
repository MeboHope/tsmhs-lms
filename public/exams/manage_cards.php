<?php
// public/exams/manage_cards.php

$pageTitle = "Exam Cards";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = exam_notifications($db, (int)$user['id']);

$message = $_SESSION['flash_success'] ?? '';
$error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$examPeriod = trim((string)($_GET['exam_period'] ?? date('M Y')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['generate_cards'])) {
        $period = trim((string)($_POST['exam_period'] ?? date('M Y')));

        try {
            $stmt = $db->query("
                SELECT
                    e.student_id,
                    e.course_id,
                    u.first_name,
                    u.last_name,
                    COALESCE(NULLIF(u.admission_no, ''), NULLIF(st.admission_no, ''), CONCAT('ADM-', u.id)) AS admission_no,
                    COALESCE(p.title, u.department, 'N/A') AS programme_title,
                    COALESCE(st.current_year, u.current_year, 1) AS year_of_study,
                    COALESCE(sb.billed_amount, 0) AS billed_amount,
                    COALESCE(sb.paid_amount, 0) AS paid_amount,
                    COALESCE(sb.balance, 0) AS balance
                FROM enrollments e
                JOIN users u ON e.student_id = u.id
                LEFT JOIN students st ON st.user_id = u.id
                LEFT JOIN programmes p ON st.programme_id = p.id
                LEFT JOIN student_balances sb ON sb.student_id = u.id
                WHERE e.status = 'active'
            ");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $insert = $db->prepare("
                INSERT INTO exam_cards (
                    student_id,
                    course_id,
                    exam_period,
                    admission_no,
                    full_name,
                    programme_title,
                    year_of_study,
                    fee_status,
                    total_fees_due,
                    total_fees_paid,
                    is_allowed_to_write
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    admission_no = VALUES(admission_no),
                    full_name = VALUES(full_name),
                    programme_title = VALUES(programme_title),
                    year_of_study = VALUES(year_of_study),
                    fee_status = VALUES(fee_status),
                    total_fees_due = VALUES(total_fees_due),
                    total_fees_paid = VALUES(total_fees_paid),
                    is_allowed_to_write = VALUES(is_allowed_to_write),
                    card_generated_at = CURRENT_TIMESTAMP
            ");

            $count = 0;

            foreach ($rows as $r) {
                $balance = (float)$r['balance'];
                $feeStatus = $balance <= 0 ? 'cleared' : 'pending';
                $allowed = $balance <= 0 ? 1 : 0;

                $fullName = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));

                $insert->execute([
                    (int)$r['student_id'],
                    (int)$r['course_id'],
                    $period,
                    $r['admission_no'],
                    $fullName,
                    $r['programme_title'],
                    (int)$r['year_of_study'],
                    $feeStatus,
                    (float)$r['billed_amount'],
                    (float)$r['paid_amount'],
                    $allowed
                ]);

                $count++;
            }

            $_SESSION['flash_success'] = "Generated/updated {$count} exam card record(s) for {$period}.";
            header("Location: manage_cards.php?exam_period=" . urlencode($period));
            exit();
        } catch (Exception $e) {
            $_SESSION['flash_error'] = "Failed to generate exam cards: " . $e->getMessage();
            header("Location: manage_cards.php");
            exit();
        }
    }

    if (isset($_POST['toggle_card'])) {
        $cardId = (int)($_POST['card_id'] ?? 0);
        $allowed = (int)($_POST['allowed'] ?? 0);

        try {
            $stmt = $db->prepare("SELECT balance FROM exam_cards WHERE id = ? LIMIT 1");
            $stmt->execute([$cardId]);
            $card = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$card) {
                throw new Exception("Exam card not found.");
            }

            if ($allowed === 1 && (float)$card['balance'] > 0) {
                throw new Exception("Cannot unlock exam card because student still has fee balance.");
            }

            $stmt = $db->prepare("
                UPDATE exam_cards
                SET is_allowed_to_write = ?
                WHERE id = ?
            ");
            $stmt->execute([$allowed, $cardId]);

            $_SESSION['flash_success'] = "Exam card permission updated.";
        } catch (Exception $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        header("Location: manage_cards.php?exam_period=" . urlencode($examPeriod));
        exit();
    }
}

try {
    $stmt = $db->prepare("
        SELECT
            ec.*,
            u.email,
            c.title AS course_title,
            COALESCE(c.code, CONCAT('COURSE-', c.id)) AS course_code
        FROM exam_cards ec
        JOIN users u ON ec.student_id = u.id
        JOIN courses c ON ec.course_id = c.id
        WHERE ec.exam_period = ?
        ORDER BY ec.full_name ASC, c.title ASC
    ");
    $stmt->execute([$examPeriod]);
    $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $cards = [];
    $error = $error ?: $e->getMessage();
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

        <div class="content-card mb-4">
            <div class="card-header">
                <i class="fas fa-cogs me-2"></i>Generate Exam Cards
            </div>
            <div class="card-body">
                <form method="POST" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">Exam Period</label>
                        <input type="text" name="exam_period" class="form-control" value="<?php echo h($examPeriod); ?>" placeholder="e.g. May 2026" required>
                    </div>

                    <div class="col-md-4">
                        <button type="submit" name="generate_cards" value="1" class="btn btn-primary">
                            <i class="fas fa-id-card me-1"></i>Generate / Update Cards
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="content-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    <i class="fas fa-id-badge me-2"></i>
                    Exam Cards - <?php echo h($examPeriod); ?>
                </span>
                <span class="badge bg-primary"><?php echo count($cards); ?> card(s)</span>
            </div>

            <div class="card-body">
                <form method="GET" class="row g-3 mb-4">
                    <div class="col-md-4">
                        <input type="text" name="exam_period" class="form-control" value="<?php echo h($examPeriod); ?>">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-outline-primary w-100">Load</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-custom align-middle">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Admission No</th>
                                <th>Unit</th>
                                <th>Programme</th>
                                <th>Balance</th>
                                <th>Fee Status</th>
                                <th>Permission</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($cards as $c): ?>
                                <?php $balance = (float)$c['balance']; ?>
                                <tr>
                                    <td>
                                        <strong><?php echo h($c['full_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo h($c['email']); ?></small>
                                    </td>

                                    <td><?php echo h($c['admission_no']); ?></td>

                                    <td>
                                        <strong><?php echo h($c['course_code']); ?></strong><br>
                                        <small class="text-muted"><?php echo h($c['course_title']); ?></small>
                                    </td>

                                    <td><?php echo h($c['programme_title']); ?></td>

                                    <td>
                                        <strong>KSh <?php echo number_format($balance, 2); ?></strong>
                                    </td>

                                    <td>
                                        <?php if ($balance <= 0): ?>
                                            <span class="badge bg-success">Cleared</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Pending</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <form method="POST" class="d-flex gap-2 align-items-center">
                                            <input type="hidden" name="card_id" value="<?php echo (int)$c['id']; ?>">
                                            <input type="hidden" name="toggle_card" value="1">

                                            <select name="allowed" class="form-select form-select-sm" onchange="this.form.submit()">
                                                <option value="1" <?php echo (int)$c['is_allowed_to_write'] === 1 ? 'selected' : ''; ?> <?php echo $balance > 0 ? 'disabled' : ''; ?>>
                                                    Unlocked
                                                </option>
                                                <option value="0" <?php echo (int)$c['is_allowed_to_write'] === 0 ? 'selected' : ''; ?>>
                                                    Locked
                                                </option>
                                            </select>

                                            <?php if ((int)$c['is_allowed_to_write'] === 1 && $balance <= 0): ?>
                                                <a href="print_exam_card.php?card_id=<?php echo (int)$c['id']; ?>" target="_blank" class="btn btn-sm btn-primary">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                            <?php endif; ?>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($cards)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        No exam cards found for this period. Generate cards first.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>