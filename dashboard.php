<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/icons.php';

requireLogin();

$user = currentUser();

$userId = $user['user_id'];
$username = $user['full_name'];
$role = $user['role'];

$totalBooks = 0;
$availableBooks = 0;
$totalFavourites = 0;
$activeLoans = 0;
$totalFacilities = 0;
$activeBookings = 0;

try {

    $stmt = $pdo->query("SELECT COUNT(*) FROM Book");
    $totalBooks = (int)$stmt->fetchColumn();

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM Book
        WHERE book_status = 'Available'
    ");
    $availableBooks = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM Favourite_List
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $totalFavourites = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM Loan l
        LEFT JOIN `Return` r
            ON l.loan_id = r.loan_id
        WHERE l.user_id = ?
        AND r.return_id IS NULL
    ");
    $stmt->execute([$userId]);
    $activeLoans = (int)$stmt->fetchColumn();

    $stmt = $pdo->query("SELECT COUNT(*) FROM Facility");
    $totalFacilities = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM Booking
        WHERE user_id = ?
        AND booking_status IN ('Pending', 'Booked')
    ");
    $stmt->execute([$userId]);
    $activeBookings = (int)$stmt->fetchColumn();

} catch (PDOException $e) {

    $databaseError = "Unable to load dashboard information. Please check your database tables.";

}

$pageTitle = 'Dashboard';

include __DIR__ . '/includes/header.php';

?>

<h1 class="page-title">Dashboard</h1>

<p class="page-description">
    Welcome back, <?= e($username) ?>!
    You are logged in as <?= e($role) ?>.
</p>

<?php if (isset($databaseError)): ?>

    <div class="alert alert-error">
        <?= e($databaseError) ?>
    </div>

<?php endif; ?>

<div class="dashboard-grid">

    <div class="dashboard-card">
        <span class="card-icon"><?= icon('books') ?></span>
        <h3>Total Books</h3>
        <h2><?= $totalBooks ?></h2>
        <p>Books in the library</p>
        <a href="books.php" class="btn btn-primary">View Books</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon green"><?= icon('check') ?></span>
        <h3>Available Books</h3>
        <h2><?= $availableBooks ?></h2>
        <p>Books available for borrowing</p>
        <a href="books.php" class="btn btn-primary">Browse Books</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon red"><?= icon('heart') ?></span>
        <h3>My Favourite Books</h3>
        <h2><?= $totalFavourites ?></h2>
        <p>Your saved favourite books</p>
        <a href="favourite_list.php" class="btn btn-primary">View Favourites</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon orange"><?= icon('loan') ?></span>
        <h3>My Active Loans</h3>
        <h2><?= $activeLoans ?></h2>
        <p>Books you have not returned</p>
        <a href="loan_book.php" class="btn btn-primary">View Loans</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon purple"><?= icon('building') ?></span>
        <h3>Total Facilities</h3>
        <h2><?= $totalFacilities ?></h2>
        <p>Facilities in the library</p>
        <a href="facility_booking.php" class="btn btn-primary">Book Facility</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon"><?= icon('calendar') ?></span>
        <h3>My Active Bookings</h3>
        <h2><?= $activeBookings ?></h2>
        <p>Your pending and confirmed bookings</p>
        <a href="facility_booking.php" class="btn btn-primary">View Bookings</a>
    </div>

</div>

<h2 class="page-title" style="margin-top:35px;">
    Library Services
</h2>

<div class="dashboard-grid">

    <div class="dashboard-card">
        <span class="card-icon"><?= icon('books') ?></span>
        <h3>Book Management</h3>
        <p>Browse and search library books.</p>
        <a href="books.php" class="btn btn-primary">Open</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon orange"><?= icon('loan') ?></span>
        <h3>Loan Book</h3>
        <p>Borrow books from the library.</p>
        <a href="loan_book.php" class="btn btn-primary">Open</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon green"><?= icon('return') ?></span>
        <h3>Return Book</h3>
        <p>Return borrowed books.</p>
        <a href="return_book.php" class="btn btn-primary">Open</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon purple"><?= icon('receipt') ?></span>
        <h3>Payment History</h3>
        <p>View your penalty and payment records.</p>
        <a href="payment_history.php" class="btn btn-primary">Open</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon"><?= icon('calendar') ?></span>
        <h3>Facility Booking</h3>
        <p>Reserve available library facilities.</p>
        <a href="facility_booking.php" class="btn btn-primary">Open</a>
    </div>

    <div class="dashboard-card">
        <span class="card-icon red"><?= icon('alert') ?></span>
        <h3>Report Facility Issue</h3>
        <p>Submit facility problems to the administrator.</p>
        <a href="facility_report.php" class="btn btn-primary">Open</a>
    </div>

</div>

<?php if ($role === 'Admin'): ?>

    <h2 class="page-title" style="margin-top:35px;">
        Administration
    </h2>

    <div class="dashboard-grid">

        <div class="dashboard-card">
            <span class="card-icon"><?= icon('users') ?></span>
            <h3>User Management</h3>
            <p>View and manage student and staff accounts.</p>
            <a href="user_management.php" class="btn btn-primary">Open</a>
        </div>

        <div class="dashboard-card">
            <span class="card-icon purple"><?= icon('shield') ?></span>
            <h3>Admin Management</h3>
            <p>Manage user roles and account status.</p>
            <a href="admin_management.php" class="btn btn-primary">Open</a>
        </div>

        <div class="dashboard-card">
            <span class="card-icon orange"><?= icon('book') ?></span>
            <h3>Manage Books</h3>
            <p>Add, edit and delete library books.</p>
            <a href="book_management.php" class="btn btn-primary">Open</a>
        </div>

        <div class="dashboard-card">
            <span class="card-icon green"><?= icon('clipboard') ?></span>
            <h3>Return Review</h3>
            <p>Review and confirm users' book return requests.</p>
            <a href="admin_return_review.php" class="btn btn-primary">Open</a>
        </div>

        <div class="dashboard-card">
            <span class="card-icon"><?= icon('building') ?></span>
            <h3>Manage Facilities</h3>
            <p>Manage library facilities and their status.</p>
            <a href="facility_management.php" class="btn btn-primary">Open</a>
        </div>

        <div class="dashboard-card">
            <span class="card-icon orange"><?= icon('calendar') ?></span>
            <h3>Facility Booking Management</h3>
            <p>View, search and manage all users' facility bookings.</p>
            <a href="admin_facility_booking.php" class="btn btn-primary">Open</a>
        </div>

        <div class="dashboard-card">
            <span class="card-icon red"><?= icon('tool') ?></span>
            <h3>Facility Issue Reports</h3>
            <p>View and reply to reported facility problems.</p>
            <a href="admin_facility_issues.php" class="btn btn-primary">Open</a>
        </div>

    </div>

<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
