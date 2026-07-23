


<!--total counts-->
SELECT COUNT(*) FROM users WHERE role='student';
SELECT COUNT(*) FROM courses;
SELECT SUM(amount) FROM payments WHERE status='completed';

<!--performance overview-->
SELECT AVG(percentage) as avg_score FROM quiz_submissions;

<!--monthly activity-->
SELECT 
    DATE_FORMAT(created_at, '%Y-%m') as month,
    COUNT(*) as submissions
FROM quiz_submissions
GROUP BY month

<div class="row text-center">

<div class="col-md-3">
    <div class="card shadow p-3">
        <h6>Students</h6>
        <h2><?php echo $students; ?></h2>
    </div>
</div>

<div class="col-md-3">
    <div class="card shadow p-3">
        <h6>Revenue</h6>
        <h2>KES <?php echo $revenue; ?></h2>
    </div>
</div>

</div>

<canvas id="adminChart"></canvas>

<script>
new Chart(document.getElementById('adminChart'), {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($months); ?>,
        datasets: [{
            label: 'Quiz Submissions',
            data: <?php echo json_encode($counts); ?>
        }]
    }
});
</script>


