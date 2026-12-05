<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

redirectIfLoggedIn();

$errorMessage = '';
$successMessage = '';

// Show messages saved by setError() / setSuccess() (e.g. expired form).
if (!empty($_SESSION['error'])) {
    $errorMessage = $_SESSION['error'];
    unset($_SESSION['error']);
}
if (!empty($_SESSION['success'])) {
    $successMessage = $_SESSION['success'];
    unset($_SESSION['success']);
}

// Display success message.
if (!empty($_SESSION['success_message'])) {
    $successMessage = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

// Process login.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $loginId = trim($_POST['login_id'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($loginId === '' || $password === '') {

        $errorMessage = 'Please enter your User ID / Email and password.';

    } elseif (strlen($loginId) > 100) {

        $errorMessage = 'Invalid login information.';

    } else {

        /*
        |--------------------------------------------------------------------------
        | PHP SESSION LOGIN SECURITY
        |--------------------------------------------------------------------------
        | Maximum 3 failed login attempts.
        | Account will be locked for 15 minutes.
        | No Login_Attempt database table is required.
        */

        $loginIdentifier = strtolower($loginId);

        // Use a hashed identifier as the Session key.
        $attemptKey = 'login_attempt_' . hash('sha256', $loginIdentifier);

        // Get existing login attempt information.
        $attemptRecord = $_SESSION[$attemptKey] ?? [
            'failed_attempts' => 0,
            'locked_until' => 0
        ];

        $failedAttempts = (int)($attemptRecord['failed_attempts'] ?? 0);
        $lockedUntil = (int)($attemptRecord['locked_until'] ?? 0);

        // Check whether the account is still locked.
        if ($lockedUntil > time()) {

            $remainingSeconds = $lockedUntil - time();

            $remainingMinutes = max(
                1,
                (int)ceil($remainingSeconds / 60)
            );

            $errorMessage = "Your account is temporarily locked. Please try again in approximately {$remainingMinutes} minute(s).";

        } else {

            // Reset expired lock.
            if ($lockedUntil > 0 && $lockedUntil <= time()) {

                $failedAttempts = 0;
                $lockedUntil = 0;

                $_SESSION[$attemptKey] = [
                    'failed_attempts' => 0,
                    'locked_until' => 0
                ];
            }

            // Find account using User ID or Email.
            if (ctype_digit($loginId)) {

                $userStmt = $pdo->prepare("
                    SELECT
                        user_id,
                        full_name,
                        email,
                        password,
                        role,
                        account_status,
                        verified_status
                    FROM `User`
                    WHERE user_id = ?
                    LIMIT 1
                ");

            } else {

                $userStmt = $pdo->prepare("
                    SELECT
                        user_id,
                        full_name,
                        email,
                        password,
                        role,
                        account_status,
                        verified_status
                    FROM `User`
                    WHERE email = ?
                    LIMIT 1
                ");
            }

            $userStmt->execute([$loginId]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);

            // Check password.
            if (!$user || !password_verify($password, $user['password'])) {

                // Increase failed login attempts.
                $failedAttempts++;

                if ($failedAttempts >= 3) {

                    // Lock for 15 minutes.
                    $lockedUntil = time() + (15 * 60);

                    $_SESSION[$attemptKey] = [
                        'failed_attempts' => 3,
                        'locked_until' => $lockedUntil
                    ];

                    $errorMessage = 'You have entered the wrong password 3 times. Your login is locked for 15 minutes.';

                } else {

                    $_SESSION[$attemptKey] = [
                        'failed_attempts' => $failedAttempts,
                        'locked_until' => 0
                    ];

                    $remainingAttempts = 3 - $failedAttempts;

                    $errorMessage = "Incorrect User ID / Email or password. You have {$remainingAttempts} attempt(s) remaining.";
                }

            } else {

                // Correct password: clear failed attempts.
                unset($_SESSION[$attemptKey]);

                // Email verification check.
                if ((int)$user['verified_status'] !== 1) {

                    $errorMessage = 'Your account has not been verified. Please check your email and click the verification link before logging in.';

                // Account status check.
                } elseif ($user['account_status'] !== 'Active') {

                    $errorMessage = 'Your account is not active. Please contact the administrator.';

                } else {

                    // Login successful.
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];

                    $_SESSION['success_message'] =
                        'Welcome back, ' . $user['full_name'] . '!';

                    header('Location: dashboard.php');
                    exit;
                }
            }
        }
    }
}

$pageTitle = 'Login';

include __DIR__ . '/includes/header.php';

?>

<div class="auth-container">

    <div class="auth-card">

        <h2>Login</h2>

        <p class="auth-subtitle">
            Welcome to Library Management System
        </p>

        <?php if ($successMessage !== ''): ?>

            <div class="alert alert-success">
                <?php echo e($successMessage); ?>
            </div>

        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>

            <div class="alert alert-error">
                <?php echo e($errorMessage); ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php">

            <?= csrfField() ?>

            <div class="form-group">

                <label for="login_id">
                    User ID / Email
                </label>

                <input
                    type="text"
                    id="login_id"
                    name="login_id"
                    placeholder="Enter your User ID or Email"
                    value="<?php echo e($_POST['login_id'] ?? ''); ?>"
                    maxlength="100"
                    required
                    autocomplete="full_name"
                >

            </div>

            <div class="form-group">

                <label for="password">
                    Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                    autocomplete="current-password"
                >

            </div>

            <div class="form-links">

                <a href="forgot_password.php">
                    Forgot Password?
                </a>

            </div>

            <button type="submit" class="btn btn-primary btn-block">
                Login
            </button>

        </form>

        <div class="auth-footer">

            <p>
                Don't have an account?
                <a href="register.php">Register here</a>
            </p>

        </div>

    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
