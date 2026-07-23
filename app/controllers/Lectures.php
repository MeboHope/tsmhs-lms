<?php
class Lectures extends Controller {
    public function uploadVideo() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $data = [
                'title' => $_POST['title'],
                'description' => $_POST['description'],
                'course_id' => $_POST['course_id'],
                'video' => $_FILES['video']['name'],
                'user_id' => $_SESSION['user_id']
            ];

            // Process file upload
            $targetDir = "uploads/videos/";
            $targetFile = $targetDir . basename($_FILES["video"]["name"]);
            move_uploaded_file($_FILES["video"]["tmp_name"], $targetFile);

            // Save to database
            $lecture = $this->model('Lecture');
            if ($lecture->create($data)) {
                redirect('courses/view/' . $data['course_id']);
            } else {
                die("Error uploading lecture");
            }
        }
    }

    public function streamVideo($id) {
        $lecture = $this->model('Lecture')->getById($id);
        if (!$lecture) {
            die("Lecture not found");
        }

        // Set headers for video streaming
        header('Content-Type: video/mp4');
        header('Content-Length: ' . filesize($lecture->video_path));
        readfile($lecture->video_path);
        exit;
    }
}
?>