
<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pageTitle)) {
    $pageTitle = 'Library Management System';
}

$loggedIn = isLoggedIn();
$userRole = $_SESSION['role'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($pageTitle) ?> | Library Management System
    </title>

    <link rel="stylesheet" href="assets/css/style.css">

    <script src="assets/js/script.js" defer></script>

</head>

<body>

<header class="main-header">

    <div class="header-container">

        <div class="logo">

            <?php if ($loggedIn): ?>

                <a href="dashboard.php">
                    Library Management System
                </a>

            <?php else: ?>

                <a href="login.php">
                    Library Management System
                </a>

            <?php endif; ?>

        </div>

        <nav class="main-nav">

            <?php if ($loggedIn): ?>

                <a href="dashboard.php">Dashboard</a>

                <a href="profile.php">My Profile</a>

                <a href="change_password.php">Change Password</a>

                <a href="logout.php"
                   class="logout-link"
                   onclick="return confirmLogout();">
                    Logout
                </a>

            <?php else: ?>

                <a href="login.php">Login</a>

                <a href="register.php">Register</a>

            <?php endif; ?>

        </nav>

    </div>

</header>

<main class="main-content">
