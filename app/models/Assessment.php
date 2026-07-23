<?php
class Assessment {
    public function createQuiz($data) {
        $this->db->query("INSERT INTO quizzes (course_id, title, description, total_marks, duration) VALUES (:course_id, :title, :description, :total_marks, :duration)");
        $this->db->bind(':course_id', $data['course_id']);
        $this->db->bind(':title', $data['title']);
        $this->db->bind(':description', $data['description']);
        $this->db->bind(':total_marks', $data['total_marks']);
        $this->db->bind(':duration', $data['duration']);

        if ($this->db->execute()) {
            $quiz_id = $this->db->lastInsertId();

            // Add questions
            foreach ($data['questions'] as $question) {
                $this->addQuestion($quiz_id, $question);
            }

            return $quiz_id;
        }
        return false;
    }

    public function submitQuiz($quiz_id, $student_id, $answers) {
        $quiz = $this->getQuiz($quiz_id);
        $score = 0;

        foreach ($answers as $question_id => $answer) {
            $correct_answer = $this->getCorrectAnswer($question_id);
            if ($answer == $correct_answer) {
                $score++;
            }
        }

        $percentage = ($score / count($answers)) * 100;

        $this->db->query("INSERT INTO quiz_submissions (quiz_id, student_id, score, percentage, submitted_at) VALUES (:quiz_id, :student_id, :score, :percentage, NOW())");
        $this->db->bind(':quiz_id', $quiz_id);
        $this->db->bind(':student_id', $student_id);
        $this->db->bind(':score', $score);
        $this->db->bind(':percentage', $percentage);
        $this->db->execute();

        return ['score' => $score, 'total' => count($answers), 'percentage' => $percentage];
    }
}
?>