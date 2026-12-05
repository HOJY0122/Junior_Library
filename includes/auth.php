<?php

// Start session safely
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check CSRF token on every form submission (see includes/csrf.php)
require_once __DIR__ . '/csrf.php';

/**
 * Check whether user is logged in.
 */
if (!function_exists('isLoggedIn')) {
    function isLoggedIn(): bool
    {
        return isset($_SESSION['user_id']);
    }
}

/**
 * Redirect to another page.
 */
if (!function_exists('redirect')) {
    function redirect(string $page): void
    {
        header("Location: " . $page);
        exit;
    }
}

/**
 * Require user to login before accessing a page.
 */
if (!function_exists('requireLogin')) {
    function requireLogin(): void
    {
        if (!isLoggedIn()) {
            redirect('login.php');
        }
    }
}

/**
 * Require a specific user role.
 * Supports one role or multiple roles.
 */
if (!function_exists('requireRole')) {
    function requireRole($roles): void
    {
        requireLogin();

        if (!is_array($roles)) {
            $roles = [$roles];
        }

        $userRole = $_SESSION['role'] ?? '';

        if (!in_array($userRole, $roles, true)) {
            http_response_code(403);
            exit('Access Denied: You do not have permission to access this page.');
        }
    }
}

/**
 * Get current user ID.
 */
if (!function_exists('currentUserId')) {
    function currentUserId()
    {
        return $_SESSION['user_id'] ?? null;
    }
}

/**
 * Get current user information.
 */
if (!function_exists('currentUser')) {
    function currentUser(): array
    {
        return [
            'user_id' => $_SESSION['user_id'] ?? null,
            'full_name' => $_SESSION['full_name'] ?? '',
            'email' => $_SESSION['email'] ?? '',
            'role' => $_SESSION['role'] ?? ''
        ];
    }
}

/**
 * Escape output to prevent HTML injection.
 */
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

/**
 * Redirect logged-in users away from login/register pages.
 */
if (!function_exists('redirectIfLoggedIn')) {
    function redirectIfLoggedIn(): void
    {
        if (isLoggedIn()) {
            redirect('dashboard.php');
        }
    }
}