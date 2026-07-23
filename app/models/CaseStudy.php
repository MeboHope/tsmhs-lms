<?php

class CaseStudy {
    public function createCaseStudy($data) {
        $this->db->query("INSERT INTO case_studies (course_id, title, description, patient_history, diagnosis, treatment, created_at) VALUES (:course_id, :title, :description, :patient_history, :diagnosis, :treatment, NOW())");
        $this->db->bind(':course_id', $data['course_id']);
        $this->db->bind(':title', $data['title']);
        $this->db->bind(':description', $data['description']);
        $this->db->bind(':patient_history', $data['patient_history']);
        $this->db->bind(':diagnosis', $data['diagnosis']);
        $this->db->bind(':treatment', $data['treatment']);

        return $this->db->execute();
    }

    public function getCaseStudies($course_id) {
        $this->db->query("SELECT * FROM case_studies WHERE course_id = :course_id");
        $this->db->bind(':course_id', $course_id);
        return $this->db->resultSet();
    }

    public function submitDiagnosis($case_id, $student_id, $diagnosis) {
        $this->db->query("INSERT INTO case_submissions (case_id, student_id, student_diagnosis, submitted_at) VALUES (:case_id, :student_id, :student_diagnosis, NOW())");
        $this->db->bind(':case_id', $case_id);
        $this->db->bind(':student_id', $student_id);
        $this->db->bind(':student_diagnosis', $diagnosis);
        $this->db->execute();

        return $this->compareDiagnoses($case_id, $diagnosis);
    }
}
?>