<?php
// public/accounts/receipt_template.php

function generateReceiptHTML($receipt) {
    $studentName   = htmlspecialchars(($receipt['last_name'] ?? '') . ' ' . ($receipt['first_name'] ?? ''));
    $studentNo     = htmlspecialchars($receipt['student_no'] ?? '');
    $refNo         = htmlspecialchars($receipt['reference_no'] ?? '');
    $payMethod     = htmlspecialchars($receipt['payment_method'] ?? '');
    $paymentDate   = htmlspecialchars($receipt['paid_at'] ?? '');
    $remarks       = htmlspecialchars($receipt['remarks'] ?? 'Cleared fees transaction.');
    $amountFormatted = number_format(($receipt['amount'] ?? 0), 2);
    $invoiceDate   = date('d-M-Y H:i');

    return '
    <div style="font-family: Arial, sans-serif; color: #333; padding: 10px; border: 1px solid #ccc; max-width: 600px; margin: auto;">
        
        <!-- Header -->
        <table width="100%" style="border-bottom: 2px solid #0284c7; padding-bottom: 10px;">
            <tr>
                <td>
                    <h2 style="margin: 0; color: #0284c7; font-size: 20px;">THIKA SCHOOL OF MEDICAL AND HEALTH SCIENCES</h2>
                    <p style="margin: 2px 0 0 0; font-size: 11px; color: #666;">P.O. Box 429 - 01000 Mombasa, Kenya | Email: finance@tsmhs_mombasa.ac.ke</p>
                </td>
                <td align="right" valign="top">
                    <h3 style="margin: 0; color: #555; font-size: 16px;">OFFICIAL RECEIPT</h3>
                    <p style="margin: 2px 0 0 0; font-size: 11px; color: #666;"><strong>Receipt No:</strong> #REC-' . $receipt['id'] . '</p>
                </td>
            </tr>
        </table>

        <!-- Transaction metadata details -->
        <table width="100%" style="margin-top: 15px; font-size: 13px; line-height: 1.6;">
            <tr>
                <td width="30%"><strong>Student Name:</strong></td>
                <td>' . $studentName . '</td>
            </tr>
            <tr>
                <td><strong>Admission No:</strong></td>
                <td>' . $studentNo . '</td>
            </tr>
            <tr>
                <td><strong>Payment Channel:</strong></td>
                <td>' . $payMethod . '</td>
            </tr>
            <tr>
                <td><strong>Ref / Slip No:</strong></td>
                <td><strong>' . $refNo . '</strong></td>
            </tr>
            <tr>
                <td><strong>Payment Date:</strong></td>
                <td>' . $paymentDate . '</td>
            </tr>
        </table>

        <hr style="border-top: 1px dashed #ccc; margin-top: 15px; margin-bottom: 15px;">

        <!-- Amount Box -->
        <table width="100%" style="background-color: #f8f9fa; border-radius: 5px; padding: 15px;">
            <tr>
                <td style="font-size: 14px; font-weight: bold; text-transform: uppercase;">Amount Paid (KES):</td>
                <td align="right" style="font-size: 20px; font-weight: bold; color: #0284c7;">' . $amountFormatted . '</td>
            </tr>
        </table>

        <!-- Remarks -->
        <div style="margin-top: 15px; font-size: 11px; color: #666; background: #fffbeb; padding: 10px; border-radius: 5px; border-left: 3px solid #f59e0b;">
            <strong>Remarks / Internal Notes:</strong> ' . $remarks . '
        </div>

        <!-- Receipt Stamp Footer -->
        <table width="100%" style="margin-top: 30px; border-top: 1px solid #ccc; padding-top: 10px; font-size: 11px; color: #666;">
            <tr>
                <td>Generated dynamically on: ' . $invoiceDate . '</td>
                <td align="right" style="font-weight: bold; color: #10b981;"><i class="fas fa-check-circle"></i> VERIFIED BY ACCOUNTS</td>
            </tr>
        </table>

    </div>
    ';
}