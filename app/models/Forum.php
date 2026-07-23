<?php
class Forum {
    public function createThread($course_id, $user_id, $title, $content) {
        $this->db->query("INSERT INTO forum_threads (course_id, user_id, title, content, created_at) VALUES (:course_id, :user_id, :title, :content, NOW())");
        $this->db->bind(':course_id', $course_id);
        $this->db->bind(':user_id', $user_id);
        $this->db->bind(':title', $title);
        $this->db->bind(':content', $content);

        return $this->db->execute();
    }

    public function addReply($thread_id, $user_id, $content) {
        $this->db->query("INSERT INTO forum_replies (thread_id, user_id, content, created_at) VALUES (:thread_id, :user_id, :content, NOW())");
        $this->db->bind(':thread_id', $thread_id);
        $this->db->bind(':user_id', $user_id);
        $this->db->bind(':content', $content);

        return $this->db->execute();
    }

    public function getThreads($course_id) {
        $this->db->query("SELECT ft.*, u.username FROM forum_threads ft JOIN users u ON ft.user_id = u.id WHERE ft.course_id = :course_id ORDER BY ft.created_at DESC");
        $this->db->bind(':course_id', $course_id);
        return $this->db->resultSet();
    }
}
?>