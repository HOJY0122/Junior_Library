
<?php

require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Send OTP email using Gmail SMTP.
 *
 * @param string $recipientEmail Recipient email.
 * @param string $recipientName Recipient name.
 * @param string $otp Verification code.
 * @param string $purpose verification or password_reset.
 *
 * @return bool
 */
function sendOtpEmail(
    string $recipientEmail,
    string $recipientName,
    string $otp,
    string $purpose = 'verification'
): bool {

    try {

        // Load Gmail SMTP configuration
        $mailConfig = require __DIR__ . '/../config/mail.php';

        // Validate configuration
        $requiredSettings = [
            'host',
            'smtp_auth',
            'full_name',
            'password',
            'port',
            'from_email',
            'from_name'
        ];

        foreach ($requiredSettings as $setting) {

            if (!isset($mailConfig[$setting]) ||
                $mailConfig[$setting] === '') {

                error_log('Missing mail configuration: ' . $setting);

                return false;
            }
        }

        // Check placeholder credentials
        if (
            $mailConfig['full_name'] === 'YOUR_GMAIL@gmail.com' ||
            $mailConfig['password'] === 'YOUR_GMAIL_APP_PASSWORD'
        ) {

            error_log('Gmail SMTP credentials have not been configured.');

            return false;
        }

        // Validate recipient
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {

            error_log('Invalid recipient email address.');

            return false;
        }

        // Create PHPMailer
        $mail = new PHPMailer(true);

        // SMTP settings
        $mail->isSMTP();

        $mail->Host = $mailConfig['host'];
        $mail->SMTPAuth = (bool)$mailConfig['smtp_auth'];

        $mail->Username = $mailConfig['full_name'];
        $mail->Password = $mailConfig['password'];

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int)$mailConfig['port'];

        $mail->CharSet = 'UTF-8';

        // Sender
        $mail->setFrom(
            $mailConfig['from_email'],
            $mailConfig['from_name']
        );

        // Recipient
        $mail->addAddress(
            $recipientEmail,
            $recipientName
        );

        // Email purpose
        if ($purpose === 'password_reset') {

            $heading = 'Password Reset Verification';

            $subject = 'Library Management System - Password Reset OTP';

            $message = 'We received a request to reset your password.';

        } else {

            $heading = 'Email Verification';

            $subject = 'Library Management System - Email Verification';

            $message = 'Thank you for registering with our Library Management System. Please verify your email address.';
        }

        // Prepare HTML email
        $safeName = htmlspecialchars(
            $recipientName,
            ENT_QUOTES,
            'UTF-8'
        );

        $safeHeading = htmlspecialchars(
            $heading,
            ENT_QUOTES,
            'UTF-8'
        );

        $safeMessage = htmlspecialchars(
            $message,
            ENT_QUOTES,
            'UTF-8'
        );

        $safeOtp = htmlspecialchars(
            $otp,
            ENT_QUOTES,
            'UTF-8'
        );

        $mail->isHTML(true);

        $mail->Subject = $subject;

        $mail->Body = '
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>' . $safeHeading . '</title>
        </head>

        <body style="
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            padding: 20px;
        ">

            <div style="
                max-width: 550px;
                margin: auto;
                background: #ffffff;
                padding: 30px;
                border-radius: 10px;
            ">

                <h2 style="color: #243b55;">
                    Library Management System
                </h2>

                <h3>' . $safeHeading . '</h3>

                <p>Hello ' . $safeName . ',</p>

                <p>' . $safeMessage . '</p>

                <div style="
                    background: #f0f4f8;
                    padding: 20px;
                    text-align: center;
                    border-radius: 8px;
                    margin: 25px 0;
                ">

                    <p>Your One-Time Password (OTP)</p>

                    <h1 style="
                        color: #243b55;
                        letter-spacing: 8px;
                    ">
                        ' . $safeOtp . '
                    </h1>

                </div>

                <p>This OTP is valid for 10 minutes.</p>

                <p>Do not share this OTP with anyone.</p>

                <hr>

                <p style="font-size: 12px; color: #777;">
                    This is an automated email. Please do not reply.
                </p>

            </div>

        </body>
        </html>
        ';

        // Plain text alternative
        $mail->AltBody =
            "Library Management System\n\n" .
            $heading . "\n\n" .
            "Hello {$recipientName},\n\n" .
            "{$message}\n\n" .
            "Your OTP is: {$otp}\n\n" .
            "This OTP is valid for 10 minutes.\n" .
            "Do not share this OTP with anyone.";

        // Send email
        $mail->send();

        return true;

    } catch (Exception $e) {

        error_log(
            'PHPMailer error: ' . $e->getMessage()
        );

        return false;

    } catch (Throwable $e) {

        error_log(
            'Email system error: ' . $e->getMessage()
        );

        return false;
    }
}

?>
