<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

redirectIfLoggedIn();

$pageTitle = 'Register';
$errors = [];
$allowedRole = '';
$role = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $userId = trim($_POST['user_id'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $contactNumber = trim($_POST['contact_number'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? '';

    // Validate User ID.
    if (!ctype_digit($userId)) {
        $errors[] = 'User ID must contain numbers only.';
    } elseif (strlen($userId) !== 3 && strlen($userId) !== 7) {
        $errors[] = 'Invalid ID! Please enter a valid ID.';
    } else {
        $numericUserId = (int) $userId;

        if (strlen($userId) === 3) {
            if ($numericUserId < 1 || $numericUserId > 999) {
                $errors[] = '3-digit Staff ID must be between 001 and 999.';
            } else {
                $allowedRole = 'Staff';
            }
        } else {
            if ($numericUserId < 1) {
                $errors[] = 'Invalid Student ID.';
            } else {
                $allowedRole = 'Student';
            }
        }
    }

    // Validate user role.
    if ($allowedRole !== '') {
        if ($role === '') {
            $errors[] = 'Please select your role (' . $allowedRole . ').';
        } elseif ($role !== $allowedRole) {
            $errors[] = 'Selected role does not match your User ID. Please select ' . $allowedRole . '.';
        }
    } else {
        if (!in_array($role, ['Student', 'Staff'], true)) {
            $errors[] = 'Please enter a valid User ID and select the matching role.';
        }
    }

    // Validate full name.
    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    } elseif (strlen($fullName) > 100) {
        $errors[] = 'Full name cannot exceed 100 characters.';
    }

    // Validate contact number.
    if ($contactNumber === '') {
        $errors[] = 'Contact number is required.';
    } elseif (!ctype_digit($contactNumber)) {
        $errors[] = 'Contact number must contain numbers only.';
    } elseif (strlen($contactNumber) < 10 || strlen($contactNumber) > 15) {
        $errors[] = 'Contact number must be between 10 and 15 digits.';
    }

    // Validate email.
    if (!isValidEmail($email)) {
        $errors[] = 'Please enter a valid email address.';
    } elseif (strlen($email) > 100) {
        $errors[] = 'Email cannot exceed 100 characters.';
    }

    // Validate password.
    if (strlen($password) < 8) {
        $errors[] = 'Password must contain at least 8 characters.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {

        try {

            // Check duplicate User ID, Email or Contact Number.
            $stmt = $pdo->prepare("
                SELECT user_id
                FROM `user`
                WHERE user_id = ?
                   OR email = ?
                   OR contact_number = ?
                LIMIT 1
            ");

            $stmt->execute([
                $userId,
                $email,
                $contactNumber
            ]);

            if ($stmt->fetch(PDO::FETCH_ASSOC)) {

                $errors[] = 'This User ID, email or contact number is already registered.';

            } else {

                // Generate a secure verification token.
                $token = bin2hex(random_bytes(32));

                // Store only the token hash in the database.
                $tokenHash = hash('sha256', $token);

                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Create an unverified account.
                $stmt = $pdo->prepare("
                    INSERT INTO `user` (
                        user_id,
                        email,
                        full_name,
                        contact_number,
                        password,
                        role,
                        account_status,
                        verified_status,
                        verification_link,
                        verification_expires
                    )
                    VALUES (
                        ?, ?, ?, ?, ?, ?,
                        'Active',
                        0,
                        ?,
                        DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                    )
                ");

                $stmt->execute([
                    $userId,
                    $email,
                    $fullName,
                    $contactNumber,
                    $passwordHash,
                    $role,
                    $tokenHash
                ]);

                // Build verification URL.
                $scheme = (
                    !empty($_SERVER['HTTPS']) &&
                    $_SERVER['HTTPS'] !== 'off'
                ) ? 'https' : 'http';

                $host = $_SERVER['HTTP_HOST'];

                $directory = rtrim(
                    str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])),
                    '/'
                );

                $verificationUrl =
                    $scheme . '://' . $host .
                    $directory .
                    '/register_verify.php?token=' .
                    urlencode($token);

                // Load PHPMailer.
                require_once __DIR__ . '/vendor/autoload.php';

                $mailConfig = require __DIR__ . '/config/mail.php';

                $mail = new PHPMailer\PHPMailer\PHPMailer(true);

                $mail->isSMTP();
                $mail->Host = $mailConfig['host'];
                $mail->SMTPAuth = true;
                $mail->Username = $mailConfig['full_name'];
                $mail->Password = $mailConfig['password'];
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = $mailConfig['port'];

                $mail->CharSet = 'UTF-8';

                $mail->setFrom(
                    $mailConfig['from_email'],
                    $mailConfig['from_name']
                );

                $mail->addAddress($email, $fullName);

                $mail->isHTML(true);

                $mail->Subject = 'Verify Your Library Management System Account';

                $mail->Body = '
                    <div style="font-family: Arial, sans-serif; max-width: 600px; margin: auto;">
                        <h2>Welcome to Library Management System</h2>

                        <p>Hello ' . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ',</p>

                        <p>
                            Thank you for registering.
                            Please click the button below to verify your email address.
                        </p>

                        <p style="margin: 30px 0;">
                            <a href="' . htmlspecialchars($verificationUrl, ENT_QUOTES, 'UTF-8') . '"
                               style="background: #2563eb; color: white; padding: 12px 22px; text-decoration: none; border-radius: 5px;">
                                Verify Email
                            </a>
                        </p>

                        <p>This verification link expires in 30 minutes.</p>

                        <p>If you did not create this account, please ignore this email.</p>

                        <p>Library Management System</p>
                    </div>
                ';

                $mail->AltBody =
                    "Hello $fullName,\n\n" .
                    "Please verify your email using this link:\n" .
                    $verificationUrl . "\n\n" .
                    "This link expires in 30 minutes.";

                try {

                    $mail->send();

                    setSuccess(
                        'Registration successful. Please check your email and click the verification link.'
                    );

                    redirect('login.php');

                } catch (Throwable $mailError) {

                    // Remove the unverified account if email sending fails.
                    $stmt = $pdo->prepare("
                        DELETE FROM `user`
                        WHERE user_id = ?
                          AND verified_status = 0
                    ");

                    $stmt->execute([$userId]);

                    $errors[] =
                        'Unable to send verification email. Please check your SMTP settings and try again.';
                }
            }

        } catch (PDOException $e) {

            $errors[] =
                'Registration could not be processed. Please try again.';

        } catch (Throwable $e) {

            $errors[] =
                'Email service is not configured correctly. Please check PHPMailer and SMTP settings.';
        }
    }
}

require_once 'includes/header.php';

?>

<div class="auth-container">

    <div class="auth-card">

        <h1>Create Account</h1>

        <p>Register for the Library Management System.</p>

        <?php if (!empty($errors)): ?>

            <div class="alert alert-error">

                <?php foreach ($errors as $error): ?>

                    <p><?= e($error) ?></p>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <?php showMessage(); ?>

        <form method="POST" action="register.php">

            <?= csrfField() ?>

            <div class="form-group">

                <label for="user_id">User ID</label>

                <input
                    type="text"
                    id="user_id"
                    name="user_id"
                    maxlength="7"
                    value="<?= e($_POST['user_id'] ?? '') ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="full_name">Full Name</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    maxlength="100"
                    value="<?= e($_POST['full_name'] ?? '') ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="contact_number">Contact Number</label>

                <input
                    type="tel"
                    id="contact_number"
                    name="contact_number"
                    maxlength="15"
                    value="<?= e($_POST['contact_number'] ?? '') ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="email">Email</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="100"
                    value="<?= e($_POST['email'] ?? '') ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="password">Password</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    required
                >

            </div>

            <div class="form-group">

                <label for="confirm_password">Confirm Password</label>

                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="8"
                    required
                >

            </div>

            <div class="form-group">

                <label for="role">Register As</label>

                <select id="role" name="role" required>

                    <option value="">Select Role</option>

                    <?php if ($allowedRole !== ''): ?>

                        <option value="<?= e($allowedRole) ?>"
                            <?= ($role === $allowedRole) ? 'selected' : '' ?>>
                            <?= e($allowedRole) ?>
                        </option>

                    <?php else: ?>

                        <option value="Student"
                            <?= ($role === 'Student') ? 'selected' : '' ?>>
                            Student
                        </option>

                        <option value="Staff"
                            <?= ($role === 'Staff') ? 'selected' : '' ?>>
                            Staff
                        </option>

                    <?php endif; ?>

                </select>

            </div>

            <button type="submit" class="btn btn-primary">
                Register and Send Verification Link
            </button>

        </form>

        <p>
            Already have an account?
            <a href="login.php">Login here</a>
        </p>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>