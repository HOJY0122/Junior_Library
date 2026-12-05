<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$pageTitle = 'Change Password';

$userId = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    try {

        if (
            $currentPassword === '' ||
            $newPassword === '' ||
            $confirmPassword === ''
        ) {
            throw new Exception('Please fill in all password fields.');
        }

        if (strlen($newPassword) < 8) {
            throw new Exception('New password must contain at least 8 characters.');
        }

        if ($newPassword !== $confirmPassword) {
            throw new Exception('New password and confirmation do not match.');
        }

        if ($currentPassword === $newPassword) {
            throw new Exception('New password must be different from your current password.');
        }

        // Retrieve current password
        $stmt = $pdo->prepare("
            SELECT password
            FROM `User`
            WHERE user_id = ?
        ");

        $stmt->execute([$userId]);
        $account = $stmt->fetch();

        if (!$account) {
            throw new Exception('User account not found.');
        }

        // Verify current password
        if (!password_verify($currentPassword, $account['password'])) {
            throw new Exception('Your current password is incorrect.');
        }

        // Hash new password
        $hashedPassword = password_hash(
            $newPassword,
            PASSWORD_DEFAULT
        );

        // Update password
        $stmt = $pdo->prepare("
            UPDATE `User`
            SET password = ?
            WHERE user_id = ?
        ");

        $stmt->execute([
            $hashedPassword,
            $userId
        ]);

        setSuccess('Your password has been changed successfully.');

        redirect('dashboard.php');

    } catch (PDOException $e) {

        setError('Unable to change password. Please try again.');

    } catch (Exception $e) {

        setError($e->getMessage());
    }
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Change Password</h1>
    <p>Update your account password securely.</p>
</div>

<?php showMessage(); ?>

<section class="content-section">

    <form method="POST" action="change_password.php">

        <?= csrfField() ?>

        <div class="form-group">
            <label for="current_password">
                Current Password
            </label>

            <input
                type="password"
                id="current_password"
                name="current_password"
                required
                autocomplete="current-password"
            >
        </div>

        <div class="form-group">
            <label for="new_password">
                New Password
            </label>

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
            <label for="confirm_password">
                Confirm New Password
            </label>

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
            Change Password
        </button>

        <a href="dashboard.php" class="btn btn-secondary">
            Back to Dashboard
        </a>

    </form>

</section>

<?php require_once 'includes/footer.php'; ?>
