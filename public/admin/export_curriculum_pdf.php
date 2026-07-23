<?php
// public/admin/export_curriculum_pdf.php

require_once '../../vendor/autoload.php';

use Mpdf\Mpdf;

// Database connection
require_once '../database.php';
$database = new Database();
$db = $database->getConnection();

$programme_id = filter_input(INPUT_GET, 'programme_id', FILTER_VALIDATE_INT);

if (!$programme_id) {
    die("Invalid programme ID");
}

// Fetch curriculum data
$stmt = $db->prepare("
    SELECT c.year_of_study, c.term, c.unit_type,
           p.title AS programme_title,
           u.code AS unit_code,
           u.title AS unit_title,
           d.name AS department_name
    FROM curriculum c
    JOIN programmes p ON c.programme_id = p.id
    JOIN units u ON c.unit_id = u.id
    JOIN departments d ON u.department_id = d.id
    WHERE c.programme_id = ?
    ORDER BY c.year_of_study, c.term, u.code
");
$stmt->execute([$programme_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($items)) {
    die("No curriculum data found for this programme");
}

// ✅ CREATE MPDF WITH FOOTER
$mpdf = new Mpdf([
    'mode' => 'utf-8',
    'format' => 'A4',
    'margin_top' => 20,
    'margin_bottom' => 30, // Extra space for footer
    'margin_left' => 15,
    'margin_right' => 15,
]);

// Set document properties
$mpdf->SetTitle('Curriculum Export - ' . $items[0]['programme_title']);
$mpdf->SetAuthor('TSMHS LMS');
$mpdf->SetCreator('TSMHS LMS System');

// ✅ ADD FOOTER
$mpdf->SetFooter([
    'L' => [
        'content' => 'Generated: ' . date('Y-m-d H:i:s'),
        'font-size' => 9,
        'font-style' => 'I',
        'color' => '#666666',
    ],
    'C' => [
        'content' => 'TSMHS Learning Management System',
        'font-size' => 9,
        'font-style' => 'I',
        'color' => '#666666',
    ],
    'R' => [
        'content' => 'Page {PAGENO} of {nbpg}',
        'font-size' => 9,
        'font-style' => 'I',
        'color' => '#666666',
    ],
    'line' => true, // Add a line above footer
]);
// Define a beautiful, professional HTML footer
$footerHTML = '
    <table width="100%" style="border-top: 1px solid #dddddd; font-size: 9pt; color: #555555; font-family: sans-serif; padding-top: 8px;">
        <tr>
            <td width="33%">Printed on: ' . date('d-M-Y H:i') . '</td>
            <td width="33%" align="center" style="font-weight: bold;">TSMHS LMS Official Curriculum</td>
            <td width="33%" align="right">Page {PAGENO} of {nbpg}</td>
        </tr>
    </table>
';

// Set the footer to display on all pages
$mpdf->SetHTMLFooter($footerHTML);
// Generate HTML content
$html = '<h1 style="text-align:center; color:#1a73e8; border-bottom:3px solid #1a73e8; padding-bottom:10px;">
            THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES
         </h1>';
$html .= '<h2 style="text-align:center; color:#333;">Curriculum Report</h2>';
$html .= '<p style="text-align:center; font-size:12px; color:#666;">
            Programme: <strong>' . htmlspecialchars($items[0]['programme_title']) . '</strong> | 
            Generated: ' . date('Y-m-d H:i:s') . '
          </p>';
$html .= '<hr style="margin:20px 0;">';

// Table
$html .= '<table border="1" cellpadding="8" style="width:100%; border-collapse:collapse; font-size:12px;">';
$html .= '<thead><tr style="background-color:#f8f9fa;">
            <th style="padding:10px; text-align:left;">Year</th>
            <th style="padding:10px; text-align:left;">Term</th>
            <th style="padding:10px; text-align:left;">Unit Code</th>
            <th style="padding:10px; text-align:left;">Unit Title</th>
            <th style="padding:10px; text-align:left;">Department</th>
            <th style="padding:10px; text-align:left;">Type</th>
          </tr></thead><tbody>';

foreach ($items as $item) {
    $html .= '<tr>';
    $html .= '<td style="padding:8px;">Year ' . $item['year_of_study'] . '</td>';
    $html .= '<td style="padding:8px;">Term ' . $item['term'] . '</td>';
    $html .= '<td style="padding:8px;"><strong>' . htmlspecialchars($item['unit_code']) . '</strong></td>';
    $html .= '<td style="padding:8px;">' . htmlspecialchars($item['unit_title']) . '</td>';
    $html .= '<td style="padding:8px;">' . htmlspecialchars($item['department_name']) . '</td>';
    
    // Badge styling
    $badge_color = $item['unit_type'] == 'core' ? '#0d6efd' : 
                   ($item['unit_type'] == 'basic' ? '#6c757d' : '#0dcaf0');
    $html .= '<td style="padding:8px;">
                <span style="background-color:' . $badge_color . '; color:white; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:bold;">
                    ' . ucfirst($item['unit_type']) . '
                </span>
              </td>';
    $html .= '</tr>';
}

$html .= '</tbody></table>';

// Write content and output
$mpdf->WriteHTML($html);
$mpdf->Output('curriculum_' . $programme_id . '_' . date('Ymd') . '.pdf', 'D');