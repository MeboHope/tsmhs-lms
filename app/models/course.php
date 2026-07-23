<?php
class Course {
    public function createCourse($data) {
        $this->db->query("INSERT INTO courses (title, description, instructor_id, created_at) VALUES (:title, :description, :instructor_id, NOW())");
        $this->db->bind(':title', $data['title']);
        $this->db->bind(':description', $data['description']);
        $this->db->bind(':instructor_id', $data['instructor_id']);

        return $this->db->execute();
    }

    public function enrollStudent($course_id, $student_id) {
        $this->db->query("INSERT INTO enrollments (course_id, student_id, enrolled_at) VALUES (:course_id, :student_id, NOW())");
        $this->db->bind(':course_id', $course_id);
        $this->db->bind(':student_id', $student_id);

        return $this->db->execute();
    }
}
?>