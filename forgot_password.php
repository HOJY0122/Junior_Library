<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Forgot Password';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Remove old OTP reset-session data from the previous implementation.
unset(
    $_SESSION['reset_email'],
    $_SESSION['reset_otp_hash'],
    $_SESSION['reset_expires'],
    $_SESSION['reset_attempts'],
    $_SESSION['reset_step']
);

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'request'
) {
    $email = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        setError('Please enter a valid email address.');
        redirect('forgot_password.php');
    }

    try {
        $stmt = $pdo->prepare("
            SELECT user_id, full_name, email
            FROM `User`
            WHERE email = ?
              AND account_status = 'Active'
              AND verified_status = 1
            LIMIT 1
        ");

        $stmt->execute([$email]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($account) {
            // Generate a secure random token.
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            // Token expires after 30 minutes.
            $stmt = $pdo->prepare("
                UPDATE `User`
                SET password_reset_token = ?,
                    password_reset_expires = DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                WHERE user_id = ?
            ");

            $stmt->execute([
                $tokenHash,
                $account['user_id']
            ]);

            // Build the reset URL.
            $protocol = (
                !empty($_SERVER['HTTPS']) &&
                $_SERVER['HTTPS'] !== 'off'
            ) ? 'https://' : 'http://';

            $basePath = rtrim(
                str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])),
                '/'
            );

            $resetLink = $protocol .
                $_SERVER['HTTP_HOST'] .
                $basePath .
                '/reset_password.php?token=' .
                urlencode($token);

            try {
                require_once __DIR__ . '/vendor/autoload.php';

                $mailConfig = require __DIR__ . '/config/mail.php';

                $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);

                $mailer->isSMTP();
                $mailer->Host = $mailConfig['host'];
                $mailer->SMTPAuth = true;
                $mailer->Username = $mailConfig['full_name'];
                $mailer->Password = $mailConfig['password'];
                $mailer->Port = (int)$mailConfig['port'];

                if (($mailConfig['encryption'] ?? '') === 'tls') {
                    $mailer->SMTPSecure =
                        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                } elseif (($mailConfig['encryption'] ?? '') === 'ssl') {
                    $mailer->SMTPSecure =
                        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                }

                $mailer->setFrom(
                    $mailConfig['from_email'],
                    $mailConfig['from_name']
                );

                $mailer->addAddress(
                    $account['email'],
                    $account['full_name']
                );

                $mailer->isHTML(true);
                $mailer->Subject =
                    'Library Management System - Password Reset';

                $safeUsername = htmlspecialchars(
                    $account['full_name'],
                    ENT_QUOTES,
                    'UTF-8'
                );

                $safeLink = htmlspecialchars(
                    $resetLink,
                    ENT_QUOTES,
                    'UTF-8'
                );

                $mailer->Body = "
                    <h2>Password Reset Request</h2>
                    <p>Hello {$safeUsername},</p>
                    <p>We received a request to reset your password.</p>
                    <p>Click the link below to create a new password:</p>
                    <p>
                        <a href=\"{$safeLink}\">
                            Reset My Password
                        </a>
                    </p>
                    <p>This link will expire in 30 minutes.</p>
                    <p>If you did not request this, please ignore this email.</p>
                    <p>Library Management System</p>
                ";

                $mailer->AltBody =
                    "Hello {$account['full_name']},\n\n" .
                    "Reset your password using this link:\n" .
                    $resetLink .
                    "\n\nThis link expires in 30 minutes.";

                $mailer->send();

                setSuccess(
                    'A password reset link has been sent. Please check your email.'
                );

            } catch (Throwable $mailError) {
                // Remove the unused token if the email could not be sent.
                $stmt = $pdo->prepare("
                    UPDATE `User`
                    SET password_reset_token = NULL,
                        password_reset_expires = NULL
                    WHERE user_id = ?
                ");

                $stmt->execute([$account['user_id']]);

                error_log(
                    'Password reset email error: ' .
                    $mailError->getMessage()
                );

                setError(
                    'Unable to send the reset email. Please check the mail configuration and try again.'
                );
            }

        } else {
            // Do not reveal whether an email exists.
            setSuccess(
                'If the email belongs to an active, verified account, a password reset link will be sent.'
            );
        }

    } catch (PDOException $e) {
        error_log('Forgot password database error: ' . $e->getMessage());

        setError('Unable to process your request. Please try again.');
    }

    redirect('forgot_password.php');
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <h1>Forgot Password</h1>
    <p>Recover access to your Library Management System account.</p>
</div>

<?php showMessage(); ?>

<section class="content-section">

    <h2>Reset Your Password</h2>

    <p>
        Enter your registered email address. We will send you a
        password reset link.
    </p>

    <form method="POST" action="forgot_password.php">

        <?= csrfField() ?>

        <input type="hidden" name="action" value="request">

        <div class="form-group">
            <label for="email">Registered Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                required
                placeholder="Enter your registered email"
            >
        </div>

        <button type="submit" class="btn btn-primary">
            Send Reset Link
        </button>

    </form>

    <p>
        <a href="login.php">Back to Login</a>
    </p>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>