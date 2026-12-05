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

// Profile photo for the header avatar (if the user uploaded one).
$headerPhoto = null;
if ($loggedIn && isset($pdo)) {
    try {
        $photoStmt = $pdo->prepare("SELECT profile_picture FROM `User` WHERE user_id = ?");
        $photoStmt->execute([$_SESSION['user_id']]);
        $photoPath = $photoStmt->fetchColumn();
        if ($photoPath && is_file(__DIR__ . '/../' . $photoPath)) {
            $headerPhoto = $photoPath;
        }
    } catch (Throwable $e) {
        $headerPhoto = null;
    }
}

/**
 * Print class="active" when the current page is one of $pages.
 * e.g. receipt.php also highlights "Payment History".
 */
$navActive = function (string ...$pages) use ($currentPage): string {
    return in_array($currentPage, $pages, true)
        ? ' class="active" aria-current="page"'
        : '';
};

/*
|--------------------------------------------------------------------------
| Sidebar menu
|--------------------------------------------------------------------------
| [link, label, icon, extra pages that should also highlight this link]
| Same pages as the Dashboard cards. The Admin group is only shown to Admins
| (each admin page also checks the role itself).
*/
$menuGroups = [
    'Main' => [
        ['dashboard.php', 'Dashboard', 'dashboard', []],
    ],
    'Library' => [
        ['books.php', 'Browse Books', 'books', []],
        ['loan_book.php', 'Loan Book', 'loan', []],
        ['return_book.php', 'Return Book', 'return', []],
        ['favourite_list.php', 'My Favourites', 'heart', []],
        ['payment_history.php', 'Payment History', 'receipt', ['receipt.php']],
    ],
    'Facilities' => [
        ['facility_booking.php', 'Facility Booking', 'calendar', []],
        ['facility_report.php', 'Report an Issue', 'alert', []],
    ],
];

if ($userRole === 'Admin') {
    $menuGroups['Administration'] = [
        ['user_management.php', 'Users', 'users', []],
        ['admin_management.php', 'Admins & Roles', 'shield', []],
        ['book_management.php', 'Manage Books', 'book', ['edit_book.php']],
        ['admin_return_review.php', 'Return Review', 'clipboard', []],
        ['facility_management.php', 'Manage Facilities', 'building', []],
        ['admin_facility_booking.php', 'Facility Bookings', 'calendar', []],
        ['admin_facility_issues.php', 'Facility Issues', 'tool', []],
    ];
}

$menuGroups['Account'] = [
    ['profile.php', 'My Profile', 'user', []],
    ['change_password.php', 'Change Password', 'key', []],
];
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

    <link rel="stylesheet" href="assets/css/style.css?v=9">

    <script src="assets/js/script.js?v=3" defer></script>

</head>

<body class="<?= $loggedIn ? 'has-sidebar' : 'no-sidebar' ?>">

<a class="skip-link" href="#main-content">Skip to content</a>

<header class="main-header">

    <div class="header-container">

        <?php if ($loggedIn): ?>
            <button type="button"
                    class="nav-toggle"
                    aria-label="Open menu"
                    aria-expanded="false"
                    aria-controls="sidebar">
                <?= icon('menu') ?>
            </button>
        <?php endif; ?>

        <a class="logo" href="<?= $loggedIn ? 'dashboard.php' : 'login.php' ?>">
            <img src="assets/img/logo.svg" alt="" width="38" height="38">
            <span class="logo-text">
                <strong>Library</strong>
                <small>Management System</small>
            </span>
        </a>

        <nav class="main-nav" id="main-nav" aria-label="Account">

            <?php if ($loggedIn): ?>

                <a href="profile.php" class="user-chip" title="My Profile">
                    <span class="avatar" data-header-avatar data-initials="<?= e($initials !== '' ? $initials : '?') ?>"><?php if ($headerPhoto): ?><img src="<?= e($headerPhoto) ?>" alt=""><?php else: ?><?= e($initials !== '' ? $initials : '?') ?><?php endif; ?></span>
                    <span class="user-chip-text">
                        <strong><?= e($userName) ?></strong>
                        <small><?= e($userRole) ?></small>
                    </span>
                </a>

                <a href="logout.php"
                   class="logout-link"
                   data-confirm="Are you sure you want to logout?"
                   data-confirm-title="Logout"
                   data-confirm-ok="Logout">
                    <?= icon('logout') ?> <span class="logout-text">Logout</span>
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

<div class="app-layout">

<?php if ($loggedIn): ?>

    <aside class="sidebar" id="sidebar" aria-label="Main menu">

        <?php foreach ($menuGroups as $groupName => $links): ?>

            <div class="sidebar-group">

                <span class="sidebar-title"><?= e($groupName) ?></span>

                <?php foreach ($links as [$href, $label, $iconName, $alsoActive]): ?>
                    <a href="<?= e($href) ?>"<?= $navActive($href, ...$alsoActive) ?>>
                        <?= icon($iconName) ?>
                        <span><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>

            </div>

        <?php endforeach; ?>

    </aside>

    <div class="sidebar-backdrop" hidden></div>

<?php endif; ?>

<main class="main-content" id="main-content">
