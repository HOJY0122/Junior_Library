<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'Admin Facility Booking';

// =====================================
// CANCEL BOOKING
// =====================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        if ($action === 'cancel') {

            $bookingId = filter_var(
                $_POST['booking_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$bookingId || $bookingId < 1) {
                throw new Exception('Invalid booking ID.');
            }

            // Only cancel bookings that have not started.
            $stmt = $pdo->prepare("
                UPDATE Booking
                SET booking_status = 'Cancelled'
                WHERE booking_id = ?
                AND booking_status IN ('Pending', 'Booked')
                AND TIMESTAMP(booking_date, start_time) > NOW()
            ");

            $stmt->execute([$bookingId]);

            if ($stmt->rowCount() > 0) {
                setSuccess('Booking cancelled successfully.');
            } else {
                throw new Exception(
                    'Unable to cancel. The booking may already be cancelled or has already started.'
                );
            }

        } else {
            throw new Exception('Invalid action.');
        }

    } catch (PDOException $e) {
        setError('Database error. Unable to process the booking.');
    } catch (Exception $e) {
        setError($e->getMessage());
    }

    redirect('admin_facility_booking.php');
}

// =====================================
// SEARCH FILTERS
// =====================================
$searchDate = trim($_GET['booking_date'] ?? '');
$searchFacility = trim($_GET['facility_id'] ?? '');
$searchStatus = trim($_GET['booking_status'] ?? '');

$conditions = [];
$params = [];

// Search by booking date
if ($searchDate !== '') {

    $dateObject = DateTime::createFromFormat('Y-m-d', $searchDate);

    if (!$dateObject || $dateObject->format('Y-m-d') !== $searchDate) {
        $searchDate = '';
    } else {
        $conditions[] = "b.booking_date = ?";
        $params[] = $searchDate;
    }
}

// Search by facility
if ($searchFacility !== '') {
    $conditions[] = "b.facility_id = ?";
    $params[] = $searchFacility;
}

// Search by booking status
if ($searchStatus === 'Completed') {

    $conditions[] = "
        b.booking_status = 'Booked'
        AND TIMESTAMP(b.booking_date, b.end_time) <= NOW()
    ";

} elseif (in_array(
    $searchStatus,
    ['Pending', 'Booked', 'Cancelled'],
    true
)) {

    $conditions[] = "b.booking_status = ?";
    $params[] = $searchStatus;
}

// =====================================
// GET FACILITIES FOR FILTER
// =====================================
$stmt = $pdo->query("
    SELECT facility_id, facility_name
    FROM Facility
    ORDER BY facility_id ASC
");

$facilities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================
// GET ALL BOOKINGS
// =====================================
$sql = "
    SELECT
        b.booking_id,
        b.user_id,
        b.facility_id,
        b.booking_date,
        b.start_time,
        b.end_time,
        b.booking_status,
        u.full_name,
        f.facility_name

    FROM Booking b

    LEFT JOIN User u
        ON b.user_id = u.user_id

    LEFT JOIN Facility f
        ON b.facility_id = f.facility_id
";

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

$sql .= "
    ORDER BY b.booking_id ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Admin Facility Booking Management</h1>
    <p>View, search and manage all users' facility bookings.</p>
</div>

<?php showMessage(); ?>

<!-- =====================================
     SEARCH SECTION
===================================== -->

<section class="content-section">

    <h2>Search Bookings</h2>

    <form method="GET" action="admin_facility_booking.php">

        <div class="form-group">
            <label for="booking_date">Booking Date</label>

            <input
                type="date"
                id="booking_date"
                name="booking_date"
                value="<?= e($searchDate) ?>"
            >
        </div>

        <div class="form-group">
            <label for="facility_id">Facility</label>

            <select name="facility_id" id="facility_id">

                <option value="">All Facilities</option>

                <?php foreach ($facilities as $facility): ?>

                    <option
                        value="<?= e($facility['facility_id']) ?>"
                        <?= $searchFacility === $facility['facility_id'] ? 'selected' : '' ?>
                    >
                        <?= e($facility['facility_name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </div>

        <div class="form-group">
            <label for="booking_status">Booking Status</label>

            <select name="booking_status" id="booking_status">

                <option value="">All Statuses</option>

                <?php
                $statuses = [
                    'Pending',
                    'Booked',
                    'Cancelled',
                    'Completed'
                ];
                ?>

                <?php foreach ($statuses as $status): ?>

                    <option
                        value="<?= e($status) ?>"
                        <?= $searchStatus === $status ? 'selected' : '' ?>
                    >
                        <?= e($status) ?>
                    </option>

                <?php endforeach; ?>

            </select>
        </div>

        <button type="submit" class="btn btn-primary">
            Search
        </button>

        <a
            href="admin_facility_booking.php"
            class="btn btn-secondary"
        >
            Clear Search
        </a>

    </form>

</section>

<!-- =====================================
     BOOKING LIST
===================================== -->

<section class="content-section">

    <h2>All Facility Bookings</h2>

    <?php if (count($bookings) > 0): ?>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>User ID</th>
                        <th>Username</th>
                        <th>Facility</th>
                        <th>Date</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($bookings as $booking): ?>

                        <?php

                        $displayStatus = $booking['booking_status'];

                        $bookingEnd = strtotime(
                            $booking['booking_date'] . ' ' .
                            $booking['end_time']
                        );

                        $bookingStart = strtotime(
                            $booking['booking_date'] . ' ' .
                            $booking['start_time']
                        );

                        if (
                            $booking['booking_status'] === 'Booked' &&
                            $bookingEnd <= time()
                        ) {
                            $displayStatus = 'Completed';
                        }

                        $canCancel = (
                            in_array(
                                $booking['booking_status'],
                                ['Pending', 'Booked'],
                                true
                            ) &&
                            $bookingStart > time()
                        );

                        ?>

                        <tr>

                            <td>
                                <?= e($booking['booking_id']) ?>
                            </td>

                            <td>
                                <?= e($booking['user_id']) ?>
                            </td>

                            <td>
                                <?= e($booking['full_name'] ?? 'Unknown User') ?>
                            </td>

                            <td>
                                <?= e($booking['facility_name'] ?? 'Unknown Facility') ?>
                            </td>

                            <td>
                                <?= e($booking['booking_date']) ?>
                            </td>

                            <td>
                                <?= e($booking['start_time']) ?>
                            </td>

                            <td>
                                <?= e($booking['end_time']) ?>
                            </td>

                            <td>
                                <?= e($displayStatus) ?>
                            </td>

                            <td>

                                <?php if ($canCancel): ?>

                                    <form
                                        method="POST"
                                        action="admin_facility_booking.php"
                                        data-confirm="Are you sure you want to cancel this booking?" data-confirm-title="Cancel Booking" data-confirm-ok="Yes, Cancel" data-confirm-danger
                                    >

                                        <?= csrfField() ?>

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="cancel"
                                        >

                                        <input
                                            type="hidden"
                                            name="booking_id"
                                            value="<?= e($booking['booking_id']) ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-danger"
                                        >
                                            Cancel Booking
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span>-</span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p>No booking records found.</p>

    <?php endif; ?>

</section>

<?php require_once 'includes/footer.php'; ?>