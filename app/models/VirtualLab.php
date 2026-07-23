<?php
class VirtualLab {
    public function getLabModules($course_id) {
        $this->db->query("SELECT * FROM virtual_labs WHERE course_id = :course_id");
        $this->db->bind(':course_id', $course_id);
        return $this->db->resultSet();
    }

    public function simulateProcedure($lab_id, $student_id) {
        // Record student's attempt
        $this->db->query("INSERT INTO lab_attempts (lab_id, student_id, attempt_time) VALUES (:lab_id, :student_id, NOW())");
        $this->db->bind(':lab_id', $lab_id);
        $this->db->bind(':student_id', $student_id);
        $this->db->execute();

        // Return simulation data
        return [
            'success' => true,
            'data' => $this->getLabSimulation($lab_id)
        ];
    }
}
?>