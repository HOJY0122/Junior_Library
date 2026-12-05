
<?php

// Load authentication functions
require_once __DIR__ . '/auth.php';

/**
 * Display success and error messages.
 */
if (!function_exists('showMessage')) {
    function showMessage(): void
    {
        if (isset($_SESSION['success'])) {
            echo '<div class="alert alert-success">';
            echo e($_SESSION['success']);
            echo '</div>';

            unset($_SESSION['success']);
        }

        if (isset($_SESSION['error'])) {
            echo '<div class="alert alert-danger">';
            echo e($_SESSION['error']);
            echo '</div>';

            unset($_SESSION['error']);
        }
    }
}

/**
 * Set success message.
 */
if (!function_exists('setSuccess')) {
    function setSuccess(string $message): void
    {
        $_SESSION['success'] = $message;
    }
}

/**
 * Set error message.
 */
if (!function_exists('setError')) {
    function setError(string $message): void
    {
        $_SESSION['error'] = $message;
    }
}

/**
 * Validate email address.
 */
if (!function_exists('isValidEmail')) {
    function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

/**
 * Format date.
 */
if (!function_exists('formatDate')) {
    function formatDate($date): string
    {
        if (empty($date)) {
            return '-';
        }

        $timestamp = strtotime($date);

        if ($timestamp === false) {
            return '-';
        }

        return date('d M Y', $timestamp);
    }
}

/**
 * Format Malaysian Ringgit.
 */
if (!function_exists('formatCurrency')) {
    function formatCurrency($amount): string
    {
        return 'RM ' . number_format((float)$amount, 2);
    }
}