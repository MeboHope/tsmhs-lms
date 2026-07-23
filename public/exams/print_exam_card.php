<?php
// public/exams/print_exam_card.php

$pageTitle = "Print Exam Card";
require_once 'exam_common.php';

exam_require_roles(['admin', 'Exams', 'student']);

$db = exam_db();
$user = exam_current_user($db);
$notifications = [];

$cardId = isset($_GET['card_id']) ? (int)$_GET['card_id'] : 0;

try {
    $stmt = $db->prepare("
        SELECT *
        FROM exam_cards
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$cardId]);
    $baseCard = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$baseCard) {
        throw new Exception("Exam card not found.");
    }

    if (($user['role'] ?? '') === 'student' && (int)$baseCard['student_id'] !== (int)$user['id']) {
        throw new Exception("You are not allowed to view this exam card.");
    }

    if ((int)$baseCard['is_allowed_to_write'] !== 1 || (float)$baseCard['balance'] > 0) {
        throw new Exception("Exam card is locked. Please clear fees or contact Exams Office.");
    }

    $stmt = $db->prepare("
        SELECT
            ec.*,
            c.title AS course_title,
            COALESCE(c.code, CONCAT('COURSE-', c.id)) AS course_code
        FROM exam_cards ec
        JOIN courses c ON ec.course_id = c.id
        WHERE ec.student_id = ?
          AND ec.exam_period = ?
        ORDER BY c.title ASC
    ");
    $stmt->execute([(int)$baseCard['student_id'], $baseCard['exam_period']]);
    $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $baseCard = null;
    $cards = [];
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php exam_render_head($pageTitle); ?>
</head>
<body>

<div class="dashboard-body" style="max-width: 900px; margin: 0 auto;">
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger mt-4">
            <?php echo h($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($baseCard): ?>
        <div class="content-card mt-4">
            <div class="card-header d-flex justify-content-between align-items-center no-print">
                <span><i class="fas fa-id-card me-2"></i>Exam Card</span>
                <button onclick="window.print()" class="btn btn-primary btn-sm">
                    <i class="fas fa-print me-1"></i>Print
                </button>
            </div>

            <div class="card-body">
                <div class="text-center mb-4">
                    <h3 class="mb-1">THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES</h3>
                    <h5 class="text-muted">OFFICIAL EXAM CARD</h5>
                    <p class="mb-0"><strong>Exam Period:</strong> <?php echo h($baseCard['exam_period']); ?></p>
                </div>

                <hr>

                <div class="row mb-4">
                    <div class="col-md-6">
                        <p><strong>Student Name:</strong> <?php echo h($baseCard['full_name']); ?></p>
                        <p><strong>Admission No:</strong> <?php echo h($baseCard['admission_no']); ?></p>
                        <p><strong>Programme:</strong> <?php echo h($baseCard['programme_title']); ?></p>
                    </div>

                    <div class="col-md-6">
                        <p><strong>Year of Study:</strong> <?php echo h($baseCard['year_of_study']); ?></p>
                        <p><strong>Fee Status:</strong> CLEARED</p>
                        <p><strong>Generated:</strong> <?php echo date('M d, Y', strtotime($baseCard['card_generated_at'])); ?></p>
                    </div>
                </div>

                <h6 class="fw-bold mb-3">Registered Units</h6>

                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Unit Code</th>
                            <th>Unit Title</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cards as $i => $c): ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><?php echo h($c['course_code']); ?></td>
                                <td><?php echo h($c['course_title']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="alert alert-info mt-4">
                    This card must be presented before sitting for examinations.
                </div>

                <div class="row mt-5">
                    <div class="col-md-6">
                        <p>Student Signature: ________________________</p>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <p>Exams Office Stamp: ________________________</p>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
window.addEventListener('load', function () {
    // Uncomment if you want auto print:
    // window.print();
});
</script>

</body>
</html>