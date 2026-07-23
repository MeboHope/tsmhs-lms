<?php

$conn = new mysqli("localhost", "root", "", "tsmhs_lms");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>