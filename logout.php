
<?php

require_once 'includes/session.php';

// Remove all session variables
$_SESSION = [];

// Delete session cookie
if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy session
session_destroy();

// Start a fresh session to display message
session_start();

$_SESSION['success_message'] =
    'You have successfully logged out.';

// Return to Login page
header('Location: login.php');
exit;
