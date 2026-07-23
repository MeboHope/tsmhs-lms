<?php
require_once '../database.php';
session_start();

$db = (new Database())->getConnection();

$quiz_id = $_GET['quiz_id'] ?? null;

if (!$quiz_id) {
    die("Invalid quiz.");
}

// Fetch quiz
$stmt = $db->prepare("SELECT * FROM quizzes WHERE id=?");
$stmt->execute([$quiz_id]);
$quiz = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    die("Quiz not found.");
}

// Fetch questions
$stmt = $db->prepare("SELECT * FROM questions WHERE quiz_id=? ORDER BY id ASC");
$stmt->execute([$quiz_id]);
$questions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($questions);

if ($total === 0) {
    die("No questions found for this quiz.");
}

// Safe index
$current = isset($_GET['q']) ? (int)$_GET['q'] : 0;

if ($current < 0 || $current >= $total) {
    $current = 0;
}

$q = $questions[$current];

// Session setup
if (!isset($_SESSION['quiz_started'])) {
    $_SESSION['quiz_started'] = time();
}

if (!isset($_SESSION['answers'])) {
    $_SESSION['answers'] = [];
}
?>



<!DOCTYPE html>
<html>
<head>
<title><?php echo $quiz['title']; ?></title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
body {
    background: #f0ebf8;
    font-family: 'Segoe UI', sans-serif;
}

.quiz-card {
    max-width: 700px;
    margin: 40px auto;
    background: #fff;
    border-radius: 12px;
    padding: 25px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.progress {
    height: 8px;
    margin-bottom: 20px;
}

.question-title {
    font-size: 18px;
    font-weight: 500;
}

.option {
    padding: 10px;
    border-radius: 8px;
    margin-bottom: 8px;
    border: 1px solid #ddd;
    cursor: pointer;
}

.option:hover {
    background: #f8f9fa;
}

.timer {
    float: right;
    font-weight: bold;
    color: #d93025;
}
</style>
</head>

<body>

    <div style="position:fixed; bottom:10px; right:10px; width:200px;">
    <video id="webcam" autoplay muted style="width:100%; border-radius:10px;"></video>
</div>
<script>
async function startWebcam() {
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ video: true });
        document.getElementById('webcam').srcObject = stream;
    } catch (err) {
        alert("Webcam access is required for this quiz.");
    }
}

startWebcam();
</script>
<script>
let warning = 0;

setInterval(() => {
    // Simulated check (real AI requires face-api.js)
    let video = document.getElementById('webcam');

    if (!video.srcObject) {
        warning++;
        alert("Webcam disconnected!");

        if (warning >= 3) {
            alert("Quiz submitted due to violation.");
            document.forms[0].submit();
        }
    }
}, 5000);
</script>

<div class="quiz-card">

    <h5><?php echo $quiz['title']; ?>
        <span class="timer" id="timer"></span>
    </h5>

    <!-- Progress -->
    <div class="progress">
        <div class="progress-bar bg-primary" 
             style="width: <?php echo (($current+1)/$total)*100; ?>%">
        </div>
    </div>

    <form method="POST" action="submit_quiz.php">
        <input type="hidden" name="quiz_id" value="<?php echo $quiz_id; ?>">

        <div class="question-title">
            <?php echo ($current+1) . ". " . $q['question_text']; ?>
        </div>

        <div class="mt-3">

        <?php if($q['question_type'] === 'multiple_choice'): 
            $stmt = $db->prepare("SELECT * FROM question_options WHERE question_id=? ORDER BY RAND()");
            $stmt->execute([$q['id']]);
            $options = $stmt->fetchAll(PDO::FETCH_ASSOC);
        ?>

            <?php foreach($options as $opt): ?>
                <label class="option w-100">
                    <input type="radio" name="answers[<?php echo $q['id']; ?>]" value="<?php echo $opt['id']; ?>"> 
                    <?php echo $opt['option_text']; ?>
                </label>
            <?php endforeach; ?>

        <?php endif; ?>

        </div>

        <!-- Navigation -->
        <div class="mt-4 d-flex justify-content-between">
            <?php if ($current > 0): ?>
                <a href="?quiz_id=<?php echo $quiz_id; ?>&q=<?php echo $current-1; ?>" class="btn btn-light">Back</a>
            <?php else: ?>
                <div></div>
            <?php endif; ?>

            <?php if ($current < $total-1): ?>
                <a href="?quiz_id=<?php echo $quiz_id; ?>&q=<?php echo $current+1; ?>" class="btn btn-primary">Next</a>
            <?php else: ?>
                <button class="btn btn-success">Submit</button>
            <?php endif; ?>
        </div>

    </form>
</div>


</body>
</html>