<?php
require_once '../database.php';
session_start();

$database = new Database();
$db = $database->getConnection();

$quiz_id = $_POST['quiz_id'];
$answers = $_POST['answers'];

$total_score = 0;

echo "<h3>Your Score: $total_score</h3>";

echo "<div style='max-width:700px;margin:auto;background:#fff;padding:20px;border-radius:10px'>";
echo "<h2>Your Score: $total_score</h2>";
echo "<hr>";
foreach ($answers as $question_id => $answer) {

    // Get question
    $stmt = $db->prepare("SELECT * FROM questions WHERE id=?");
    $stmt->execute([$question_id]);
    $q = $stmt->fetch(PDO::FETCH_ASSOC);

     echo "<div style='margin-bottom:20px'>";
    echo "<p><strong>".$q['question_text']."</strong></p>";
    echo "<p style='color:#5f6368'>".$q['explanation']."</p>";
    echo "</div>";
    if ($q['question_type'] === 'multiple_choice') {

        $stmt = $db->prepare("SELECT * FROM question_options WHERE id=?");
        $stmt->execute([$answer]);
        $opt = $stmt->fetch(PDO::FETCH_ASSOC);

         echo "<div style='margin-bottom:20px'>";
    echo "<strong>Q:</strong> " . $q['question_text'] . "<br>";

    echo "<strong>Explanation:</strong> " . $q['explanation'];
    echo "</div>";

        if ($opt && $opt['is_correct']) {
            $total_score += $q['marks'];
        } else {
            $total_score -= $q['negative_marks'];
        }
    }

    // (Optional) Extend for true/false & short answers
}

echo "</div>";
// Save result
$stmt = $db->prepare("
    INSERT INTO quiz_attempts (quiz_id, student_id, score)
    VALUES (?, ?, ?)
");
$stmt->execute([$quiz_id, $_SESSION['user_id'], $total_score]);

echo "Your score: " . $total_score;