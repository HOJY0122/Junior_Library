<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Reset Password';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    setError('Invalid password reset link. Please request a new link.');
    redirect('forgot_password.php');
}

$tokenHash = hash('sha256', $token);

// Check whether the token is valid and has not expired.
try {
    $stmt = $pdo->prepare("
        SELECT user_id
        FROM `User`
        WHERE password_reset_token = ?
          AND password_reset_expires IS NOT NULL
          AND password_reset_expires > NOW()
          AND account_status = 'Active'
          AND verified_status = 1
        LIMIT 1
    ");

    $stmt->execute([$tokenHash]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$account) {
        setError(
            'This password reset link is invalid, expired, or has already been used.'
        );

        redirect('forgot_password.php');
    }

} catch (PDOException $e) {
    error_log('Reset password database error: ' . $e->getMessage());

    setError('Unable to verify the reset link. Please try again.');
    redirect('forgot_password.php');
}

// Process new password.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (strlen($newPassword) < 8) {

        setError('Password must contain at least 8 characters.');

    } elseif ($newPassword !== $confirmPassword) {

        setError('Password confirmation does not match.');

    } else {

        try {
            $hashedPassword = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                UPDATE `User`
                SET password = ?,
                    password_reset_token = NULL,
                    password_reset_expires = NULL
                WHERE user_id = ?
                  AND password_reset_token = ?
                  AND password_reset_expires > NOW()
                  AND account_status = 'Active'
                  AND verified_status = 1
            ");

            $stmt->execute([
                $hashedPassword,
                $account['user_id'],
                $tokenHash
            ]);

            if ($stmt->rowCount() === 1) {

                setSuccess(
                    'Your password has been reset successfully. Please log in with your new password.'
                );

                redirect('login.php');

            } else {

                setError(
                    'The reset link is no longer valid. Please request a new one.'
                );

                redirect('forgot_password.php');
            }

        } catch (PDOException $e) {
            error_log('Password update error: ' . $e->getMessage());

            setError('Unable to reset your password. Please try again.');
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <h1>Reset Password</h1>
    <p>Create a new password for your account.</p>
</div>

<?php showMessage(); ?>

<section class="content-section">

    <h2>Create New Password</h2>

    <form method="POST" action="reset_password.php">

        <?= csrfField() ?>

        <input
            type="hidden"
            name="token"
            value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>"
        >

        <div class="form-group">
            <label for="new_password">New Password</label>

            <input
                type="password"
                id="new_password"
                name="new_password"
                minlength="8"
                required
                autocomplete="new-password"
            >

            <small>Minimum 8 characters.</small>
        </div>

        <div class="form-group">
            <label for="confirm_password">Confirm New Password</label>

            <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                minlength="8"
                required
                autocomplete="new-password"
            >
        </div>

        <button type="submit" class="btn btn-primary">
            Reset Password
        </button>

    </form>

    <p>
        <a href="login.php">Back to Login</a>
    </p>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>