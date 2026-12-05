<?php

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
| CSRF = Cross-Site Request Forgery.
| Without this, another website could make a logged-in user's browser
| submit one of our forms (e.g. delete a book) without them knowing.
|
| How it works:
| 1. Each session gets one secret random token.
| 2. Every POST form includes it as a hidden field: <?= csrfField() ?>
| 3. Every POST request is checked below. Other websites cannot read
|    the token, so their fake forms are rejected.
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('csrfToken')) {
    /**
     * Get (or create) this session's CSRF token.
     */
    function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrfField')) {
    /**
     * Hidden input to put inside every POST form.
     */
    function csrfField(): string
    {
        return '<input type="hidden" name="csrf_token" value="'
            . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8')
            . '">';
    }
}

if (!function_exists('isValidCsrf')) {
    function isValidCsrf(): bool
    {
        $sent = $_POST['csrf_token'] ?? '';

        return is_string($sent)
            && $sent !== ''
            && !empty($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $sent);
    }
}

/*
|--------------------------------------------------------------------------
| Check every POST request automatically
|--------------------------------------------------------------------------
| Runs once, when this file is first loaded (auth.php loads it on every
| page), before the page handles the form.
*/
if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && !defined('CSRF_CHECKED')
) {
    define('CSRF_CHECKED', true);

    if (!isValidCsrf()) {
        $_SESSION['error'] =
            'Your session has expired or the form is invalid. Please try again.';

        // Go back to the same page with a normal GET request.
        header('Location: ' . ($_SERVER['REQUEST_URI'] ?? 'index.php'));
        exit;
    }
}
