<?php
// public/admin/EmailService.php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../../vendor/autoload.php';

class EmailService {
    private $db;

    public function __construct($pdo) {
        $this->db = $pdo;
    }

    private function getSMTPSettings() {
        $stmt = $this->db->query("SELECT setting_key, setting_value FROM system_settings WHERE category = 'email'");
        $settings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $settings;
    }

    public function sendUserCredentials($toEmail, $username, $password, $firstName, $role) {
        $config = $this->getSMTPSettings();

        if (empty($config['smtp_host'])) {
            // If no SMTP configured, try simple mail() function as fallback
            error_log("SMTP not configured - using mail() fallback");
            $subject = "Welcome to TSMHS LMS";
            $message = "Hello $firstName,\n\nYour account has been created.\nUsername: $username\nPassword: $password\n\nPlease change your password after login.";
            return mail($toEmail, $subject, $message, "From: noreply@tsmhs-lms.edu\r\n");
        }

        $mail = new PHPMailer(true);
        try {
            // Server settings
            $mail->isSMTP();
            $mail->Host       = $config['smtp_host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $config['smtp_username'];
            $mail->Password   = $config['smtp_password'];
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = isset($config['smtp_port']) ? (int)$config['smtp_port'] : 587;
            
            // Recipients
            $fromEmail = !empty($config['from_email']) ? $config['from_email'] : 'noreply@tsmhs-lms.edu';
            $fromName  = !empty($config['from_name']) ? $config['from_name'] : 'TSMHS LMS';
            
            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($toEmail, $firstName);
            
            // Content
            $mail->isHTML(true);
            $mail->Subject = "Welcome to TSMHS LMS - Your Login Credentials";
            
            $admissionNo = $_SESSION['admission_no'] ?? 'N/A';
            if (isset($_POST['admission_no'])) $admissionNo = $_POST['admission_no'];
            if (isset($_POST['employment_number'])) $admissionNo = $_POST['employment_number'];
            
            $mail->Body = "
                <html>
                <body style='font-family: Arial, sans-serif;'>
                    <h2 style='color: #1a73e8;'>Welcome to TSMHS Learning Management System</h2>
                    <p>Dear <strong>$firstName</strong>,</p>
                    <p>An account has been created for you as a <strong>$role</strong>.</p>
                    
                    <div style='background-color: #f9f9f9; padding: 20px; border-radius: 5px; margin: 20px 0;'>
                        <table style='width: 100%;'>
                            <tr><td><strong>Username:</strong></td><td><code>$username</code></td></tr>
                            <tr><td><strong>Password:</strong></td><td><strong style='color: #dc3545;'>$password</strong></td></tr>
                            <tr><td><strong>ID Number:</strong></td><td>$admissionNo</td></tr>
                        </table>
                    </div>
                    
                    <p><strong>⚠️ Security Notice:</strong></p>
                    <ul>
                        <li>Please log in at your earliest convenience</li>
                        <li>Change your password immediately for security</li>
                        <li>Never share your credentials with others</li>
                    </ul>
                    
                    <p>Best regards,<br>
                    <strong>TSMHS Administration Team</strong></p>
                    
                    <hr style='border: 1px solid #eee;'>
                    <p style='font-size: 12px; color: #666;'>This is an automated message. Please do not reply.</p>
                </body>
                </html>
            ";
            
            $mail->AltBody = "Welcome $firstName, Username: $username, Password: $password";

            $mail->send();
            return true;
            
        } catch (Exception $e) {
            error_log("Message could not be sent. Mailer Error: {$mail->ErrorInfo}");
            return false;
        }
    }
}
?>