<?php
// hod/manage_curriculum.php
$pageTitle = "Manage My Department Curriculum - TSMHS LMS";
require_once '../database.php';

session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'HoD') {
    header("Location: ../auth/unauthorized.php");
    exit();
}

$dept_id = $_SESSION['department_id'] ?? null;
if (!$dept_id) {
    die("<div class='alert alert-danger'>Your account is not linked to any department.</div>");
}

$database = new Database();
$db = $database->getConnection();

$message = $error = '';

// --- Handle Add Only in Own Department ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add'])) {
    $programme_id = (int)$_POST['programme_id'];
    $year_of_study = (int)$_POST['year_of_study'];
    $term = (int)$_POST['term'];
    $unit_id = (int)$_POST['unit_id'];
    $is_core = !empty($_POST['is_core']) ? 1 : 0;

    // Verify programme belongs to this department
    $check = $db->prepare("SELECT id FROM programmes WHERE id = ? AND department_id = ?");
    $check->execute([$programme_id, $dept_id]);
    if ($check->rowCount() == 0) {
        $error = "You can only manage programmes in your department.";
    } else {
        try {
            $stmt = $db->prepare("INSERT INTO curriculum (...) VALUES (...) ON DUPLICATE...");
            $stmt->execute([$programme_id, $dept_id]);
            $message = "Unit added.";
        } catch (Exception $e) {
            $error = "Error saving.";
        }
    }
}

// --- Load Data Restricted to Dept ---
$programmes = $db->prepare("SELECT id, title FROM programmes WHERE department_id = ? ORDER BY title");
$programmes->execute([$dept_id]);
$programmes_list = $programmes->fetchAll(PDO::FETCH_ASSOC);

$units = $db->prepare("SELECT id, code, title FROM units WHERE department_id = ? ORDER BY title");
$units->execute([$dept_id]);
$units_list = $units->fetchAll(PDO::FETCH_ASSOC);

$curriculum_list = $db->prepare("
    SELECT c.*, p.title AS prog_title, u.code AS unit_code, u.title AS unit_title
    FROM curriculum c
    JOIN programmes p ON c.programme_id = p.id
    JOIN units u ON c.unit_id = u.id
    WHERE p.department_id = ?
    ORDER BY p.title, c.year_of_study, c.term
");
$curriculum_list->execute([$dept_id]);
$entries = $curriculum_list->fetchAll(PDO::FETCH_ASSOC);
?>
<!-- Same HTML as admin version but restricted -->
<!DOCTYPE html>
<html lang="en">... [same layout] ...
<h3>HOD: Manage <?= $_SESSION['department'] ?> Curriculum</h3>
<form> <!-- Only shows programmes and units from own dept --> </form>
<table> <!-- Only shows entries in department --> </table>
</html>