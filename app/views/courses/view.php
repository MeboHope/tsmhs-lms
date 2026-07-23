
<?php require APPROOT . '/views/inc/header.php'; ?>

<div class="container">
    <div class="row">
        <div class="col-md-8">
            <h1><?= $data['course']->title ?></h1>
            <p><?= $data['course']->description ?></p>

            <div class="lectures mb-4">
                <h3>Lectures</h3>
                <?php foreach ($data['lectures'] as $lecture) : ?>
                    <div class="card mb-2">
                        <div class="card-body">
                            <h5 class="card-title"><?= $lecture->title ?></h5>
                            <p class="card-text"><?= $lecture->description ?></p>
                            <a href="/lectures/stream/<?= $lecture->id ?>" class="btn btn-primary">
                                <i class="fas fa-play"></i> Watch Lecture
                            </a>
                            <span class="badge bg-secondary"><?= gmdate("H:i:s", $lecture->duration) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="virtual-labs mb-4">
                <h3>Virtual Labs</h3>
                <?php foreach ($data['labs'] as $lab) : ?>
                    <div class="card mb-2">
                        <div class="card-body">
                            <h5 class="card-title"><?= $lab->title ?></h5>
                            <p class="card-text"><?= $lab->description ?></p>
                            <button class="btn btn-info start-lab" data-lab-id="<?= $lab->id ?>">
                                <i class="fas fa-microscope"></i> Start Lab
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="case-studies mb-4">
                <h3>Case Studies</h3>
                <?php foreach ($data['case_studies'] as $case) : ?>
                    <div class="card mb-2">
                        <div class="card-body">
                            <h5 class="card-title"><?= $case->title ?></h5>
                            <p class="card-text"><?= $case->description ?></p>
                            <button class="btn btn-warning view-case" data-case-id="<?= $case->id ?>">
                                <i class="fas fa-stethoscope"></i> View Case
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    Course Information
                </div>
                <div class="card-body">
                    <p><strong>Instructor:</strong> <?= $data['instructor']->first_name . ' ' . $data['instructor']->last_name ?></p>
                    <p><strong>Department:</strong> <?= $data['course']->department ?></p>
                    <p><strong>Enrolled Students:</strong> <?= $data['enrollment_count'] ?></p>

                    <?php if (isLoggedIn() && $_SESSION['user_role'] == 'student') : ?>
                        <?php if (!$data['is_enrolled']) : ?>
                            <form action="/courses/enroll/<?= $data['course']->id ?>" method="post">
                                <button type="submit" class="btn btn-success w-100">Enroll in Course</button>
                            </form>
                        <?php else : ?>
                            <div class="alert alert-success">You are enrolled in this course</div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header">
                    Discussion Forum
                </div>
                <div class="card-body">
                    <?php if (isLoggedIn()) : ?>
                        <a href="/forum/create-thread/<?= $data['course']->id ?>" class="btn btn-primary btn-sm mb-2">
                            <i class="fas fa-plus"></i> New Thread
                        </a>
                    <?php endif; ?>

                    <?php foreach ($data['forum_threads'] as $thread) : ?>
                        <div class="mb-3">
                            <h6><?= $thread->title ?></h6>
                            <p class="text-muted small">Posted by <?= $thread->username ?> on <?= date('M d, Y', strtotime($thread->created_at)) ?></p>
                            <a href="/forum/thread/<?= $thread->id ?>" class="btn btn-sm btn-outline-secondary">View Thread</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Virtual Lab Modal -->
<div class="modal fade" id="labModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="labModalLabel">Virtual Lab Simulation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="labContent">
                <!-- Lab content will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="submitLab">Submit Results</button>
            </div>
        </div>
    </div>
</div>

<!-- Case Study Modal -->
<div class="modal fade" id="caseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="caseModalLabel">Case Study</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="caseContent">
                <!-- Case content will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="submitDiagnosis">Submit Diagnosis</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Virtual Lab functionality
    document.querySelectorAll('.start-lab').forEach(button => {
        button.addEventListener('click', function() {
            const labId = this.getAttribute('data-lab-id');
            fetch(`/virtual-labs/start/${labId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('labContent').innerHTML = `
                        <div class="simulation-container">
                            <h3>${data.title}</h3>
                            <p>${data.description}</p>
                            <div class="simulation-interface">
                                ${data.interface}
                            </div>
                        </div>
                    `;
                    new bootstrap.Modal(document.getElementById('labModal')).show();
                });
        });
    });

    // Case Study functionality
    document.querySelectorAll('.view-case').forEach(button => {
        button.addEventListener('click', function() {
            const caseId = this.getAttribute('data-case-id');
            fetch(`/case-studies/view/${caseId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('caseContent').innerHTML = `
                        <h3>${data.title}</h3>
                        <p><strong>Patient History:</strong> ${data.patient_history}</p>
                        <div class="mb-3">
                            <label for="diagnosis" class="form-label">Your Diagnosis</label>
                            <textarea class="form-control" id="diagnosis" rows="3"></textarea>
                        </div>
                    `;
                    new bootstrap.Modal(document.getElementById('caseModal')).show();

                    document.getElementById('submitDiagnosis').onclick = function() {
                        const diagnosis = document.getElementById('diagnosis').value;
                        fetch(`/case-studies/submit/${caseId}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({ diagnosis: diagnosis })
                        })
                        .then(response => response.json())
                        .then(result => {
                            alert(`Your score: ${result.score}/${result.total} (${result.percentage}%)`);
                            new bootstrap.Modal(document.getElementById('caseModal')).hide();
                        });
                    };
                });
        });
    });
});
</script>

<?php require APPROOT . '/views/inc/footer.php'; ?>