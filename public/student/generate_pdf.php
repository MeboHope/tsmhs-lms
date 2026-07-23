<?php

session_start();
ob_start();
var_dump($_GET); exit;

require('../includes/fpdf.php');
require_once '../database.php';

// --- DEBUG: Log inputs ---
error_log("Quiz ID: " . ($_GET['quiz_id'] ?? 'NULL'));
error_log("Student ID: " . ($_SESSION['user_id'] ?? 'NULL'));

// --- Validate inputs ---
if (!isset($_GET['quiz_id']) || !is_numeric($_GET['quiz_id'])) {
    die("Error: Invalid Quiz ID.");
}
if (!isset($_SESSION['user_id']) || !is_numeric($_SESSION['user_id'])) {
    die("Error: User not logged in.");
}

$quiz_id = (int)$_GET['quiz_id'];
$student_id = (int)($_SESSION['student_id'] ?? $_SESSION['user_id'] ?? 0);

// --- Check if record exists & fetch data ---
try {
    $db = (new Database())->getConnection();
    
$stmt = $db->prepare("
    SELECT 
        qs.score, 
        qs.percentage, 
        q.title, 
        u.first_name, 
        u.last_name
    FROM quiz_submissions qs
    LEFT JOIN quizzes q ON qs.quiz_id = q.id
    LEFT JOIN users u ON qs.student_id = u.id
    WHERE qs.quiz_id = :quiz_id AND qs.student_id = :student_id
");
$stmt->execute(['quiz_id' => $quiz_id, 'student_id' => $student_id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    die("ERROR: No submission record found. (Quiz: $quiz_id, Student: $student_id)");
}

// Safe fallbacks if JOINs returned NULL
$data['title']       = $data['title'] ?? 'Unknown Quiz';
$data['first_name']  = $data['first_name'] ?? 'Student';
$data['last_name']   = $data['last_name'] ?? '';
    }
 catch (Exception $e) {
    die("Database Error: " . $e->getMessage());
}

// --- PREPARE DATA FOR FPDF ---
// FPDF only supports ISO-8859-1. Convert UTF-8 safely (PHP 8.2+ compatible)
$student_name = mb_convert_encoding($data['first_name'] . ' ' . $data['last_name'], 'ISO-8859-1', 'UTF-8');
$quiz_title   = mb_convert_encoding($data['title'], 'ISO-8859-1', 'UTF-8');
$percentage   = number_format($data['percentage'], 2) . '%';
$score        = $data['score'];

// Sanitize filename (spaces/special chars break downloads in many browsers)
$safe_name = preg_replace('/[^A-Za-z0-9_\-]/', '_', $data['first_name']);
$filename  = 'Result_Slip_' . $safe_name . '_' . date('Ymd') . '.pdf';

// --- CLEAR ALL PREVIOUS OUTPUT ---
while (ob_get_level()) ob_end_clean();

// --- GENERATE PDF ---
try {
    $pdf = new FPDF();
    $pdf->AddPage();

    // HEADER
    $pdf->SetFont('Arial', 'B', 18);
    $pdf->SetFillColor(41, 128, 185);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(0, 15, 'QUIZ RESULT SLIP', 0, 1, 'C', true);
    $pdf->Ln(8);

    // STUDENT INFO
    $pdf->SetFont('Arial', 'B', 13);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->Cell(0, 10, 'Student Information', 0, 1, 'L');

    $y = $pdf->GetY();
    $pdf->SetDrawColor(41, 128, 185);
    $pdf->SetLineWidth(0.5);
    $pdf->Line(10, $y, 200, $y);
    $pdf->Ln(3);

    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(60, 10, 'Student Name:', 0, 0);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, $student_name, 0, 1);

    // QUIZ INFO
    $pdf->SetFont('Arial', '', 12);
    $pdf->Cell(60, 10, 'Quiz Title:', 0, 0);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, $quiz_title, 0, 1);

    // SCORE BOX
    $pdf->Ln(5);
    $pdf->SetFont('Arial', 'B', 13);
    $pdf->Cell(0, 10, 'Result Summary', 0, 1, 'L');
    
    $y = $pdf->GetY();
    $pdf->Line(10, $y, 200, $y);
    $pdf->Ln(3);

    $pdf->SetFont('Arial', '', 12);
    $pdf->SetFillColor(235, 245, 255);
    $pdf->Cell(95, 12, 'Score', 1, 0, 'C', true);
    $pdf->Cell(95, 12, 'Percentage', 1, 1, 'C', true);

    $pdf->SetFont('Arial', 'B', 14);
    $pdf->SetFillColor(255, 255, 255);
    $pdf->Cell(95, 14, $score, 1, 0, 'C');
    $pdf->Cell(95, 14, $percentage, 1, 1, 'C');

    // PASS/FAIL INDICATOR
    $pdf->Ln(5);
    $pass_mark = 50;
    if ($data['percentage'] >= $pass_mark) {
        $pdf->SetFillColor(39, 174, 96);
        $status = 'PASSED';
    } else {
        $pdf->SetFillColor(231, 76, 60);
        $status = 'FAILED';
    }
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(0, 14, $status, 0, 1, 'C', true);

    // FOOTER
    $pdf->SetTextColor(128, 128, 128);
    $pdf->Ln(10);
    $pdf->SetFont('Arial', 'I', 10);
    $pdf->Cell(0, 8, 'Generated on: ' . date('F j, Y \a\t h:i A'), 0, 1, 'C');
    $pdf->Cell(0, 8, 'This is a system-generated document.', 0, 1, 'C');

    // OUTPUT PDF
    // Final buffer clean to prevent corruption from warnings/whitespace
    while (ob_get_level()) ob_end_clean();
    $pdf->Output('D', $filename);
    exit;

} catch (Exception $e) {
    while (ob_get_level()) ob_end_clean();
    die("PDF generation failed: " . $e->getMessage());
}