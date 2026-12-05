<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/icons.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pageTitle)) {
    $pageTitle = 'Library Management System';
}

$loggedIn = isLoggedIn();
$userRole = $_SESSION['role'] ?? '';
$userName = $_SESSION['full_name'] ?? '';

// Current page file name, used to highlight the active menu link.
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

// First letters of the user's name for the avatar, e.g. "Library Admin" -> "LA".
$initials = '';
foreach (preg_split('/\s+/', trim($userName)) as $part) {
    if ($part !== '' && strlen($initials) < 2) {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}

/**
 * Print class="active" for the current page's menu link.
 */
$navActive = function (string $page) use ($currentPage): string {
    return $currentPage === $page ? ' class="active" aria-current="page"' : '';
};
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | Library Management System</title>

    <!-- Favicon and app icons -->
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="assets/img/favicon-32.png" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
    <link rel="manifest" href="manifest.webmanifest">
    <meta name="theme-color" content="#1b2d45">

    <link rel="stylesheet" href="assets/css/style.css?v=3">

    <script src="assets/js/script.js?v=2" defer></script>

</head>

<body>

<a class="skip-link" href="#main-content">Skip to content</a>

<header class="main-header">

    <div class="header-container">

        <a class="logo" href="<?= $loggedIn ? 'dashboard.php' : 'login.php' ?>">
            <img src="assets/img/logo.svg" alt="" width="38" height="38">
            <span class="logo-text">
                <strong>Library</strong>
                <small>Management System</small>
            </span>
        </a>

        <button type="button"
                class="nav-toggle"
                aria-label="Open menu"
                aria-expanded="false"
                aria-controls="main-nav">
            <?= icon('menu') ?>
        </button>

        <nav class="main-nav" id="main-nav">

            <?php if ($loggedIn): ?>

                <a href="dashboard.php"<?= $navActive('dashboard.php') ?>>
                    <?= icon('dashboard') ?> Dashboard
                </a>

                <a href="profile.php"<?= $navActive('profile.php') ?>>
                    <?= icon('user') ?> My Profile
                </a>

                <a href="change_password.php"<?= $navActive('change_password.php') ?>>
                    <?= icon('key') ?> Change Password
                </a>

                <span class="user-chip" title="<?= e($userName) ?>">
                    <span class="avatar"><?= e($initials !== '' ? $initials : '?') ?></span>
                    <span class="user-chip-text">
                        <strong><?= e($userName) ?></strong>
                        <small><?= e($userRole) ?></small>
                    </span>
                </span>

                <a href="logout.php"
                   class="logout-link"
                   onclick="return confirmLogout();">
                    <?= icon('logout') ?> Logout
                </a>

            <?php else: ?>

                <a href="login.php"<?= $navActive('login.php') ?>>
                    <?= icon('login') ?> Login
                </a>

                <a href="register.php"<?= $navActive('register.php') ?>>
                    <?= icon('user-plus') ?> Register
                </a>

            <?php endif; ?>

        </nav>

    </div>

</header>

<main class="main-content" id="main-content">
