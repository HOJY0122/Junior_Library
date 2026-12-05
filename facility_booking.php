<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$pageTitle = 'Facility Booking';

$userId = $_SESSION['user_id'];

// Process booking or cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // Create facility booking
        if ($action === 'book') {

            $facilityId = trim($_POST['facility_id'] ?? '');
            $bookingDate = $_POST['booking_date'] ?? '';
            $startTime = $_POST['start_time'] ?? '';
            $endTime = $_POST['end_time'] ?? '';

            if (
                $facilityId === '' ||
                $bookingDate === '' ||
                $startTime === '' ||
                $endTime === ''
            ) {
                throw new Exception('Please complete all booking details.');
            }

            $date = DateTime::createFromFormat('!Y-m-d', $bookingDate);

            if (!$date || $date->format('Y-m-d') !== $bookingDate) {
                throw new Exception('Invalid booking date.');
            }

            if ($bookingDate < date('Y-m-d')) {
                throw new Exception('You cannot book a date in the past.');
            }

            if (
                !preg_match('/^\d{2}:\d{2}$/', $startTime) ||
                !preg_match('/^\d{2}:\d{2}$/', $endTime)
            ) {
                throw new Exception('Invalid booking time.');
            }

            if ($startTime >= $endTime) {
                throw new Exception('End time must be later than start time.');
            }

            if (
                $bookingDate === date('Y-m-d') &&
                $startTime <= date('H:i')
            ) {
                throw new Exception('The booking start time must be in the future.');
            }

            $pdo->beginTransaction();

            // Check facility status and lock the facility row
            $stmt = $pdo->prepare("
                SELECT facility_id, facility_name, facility_status
                FROM Facility
                WHERE facility_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$facilityId]);
            $facility = $stmt->fetch();

            if (!$facility) {
                throw new Exception('Facility not found.');
            }

            if ($facility['facility_status'] !== 'Available') {
                throw new Exception('This facility is not available for booking.');
            }

            // Check overlapping bookings
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM Booking
                WHERE facility_id = ?
                AND booking_date = ?
                AND booking_status IN ('Pending', 'Booked')
                AND start_time < ?
                AND end_time > ?
            ");

            $stmt->execute([
                $facilityId,
                $bookingDate,
                $endTime,
                $startTime
            ]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new Exception(
                    'This facility is already booked during the selected time.'
                );
            }

            // Create booking
            $stmt = $pdo->prepare("
                INSERT INTO Booking
                (
                    user_id,
                    facility_id,
                    booking_date,
                    start_time,
                    end_time,
                    booking_status
                )
                VALUES (?, ?, ?, ?, ?, 'Booked')
            ");

            $stmt->execute([
                $userId,
                $facilityId,
                $bookingDate,
                $startTime,
                $endTime
            ]);

            $pdo->commit();

            setSuccess('Facility booked successfully.');
        }

        // Cancel booking
        elseif ($action === 'cancel') {

            $bookingId = filter_var(
                $_POST['booking_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$bookingId) {
                throw new Exception('Invalid booking ID.');
            }

            $stmt = $pdo->prepare("
                SELECT
                    booking_id,
                    booking_date,
                    start_time,
                    booking_status
                FROM Booking
                WHERE booking_id = ?
                AND user_id = ?
            ");

            $stmt->execute([$bookingId, $userId]);
            $booking = $stmt->fetch();

            if (!$booking) {
                throw new Exception('Booking record not found.');
            }

            if ($booking['booking_status'] === 'Cancelled') {
                throw new Exception('This booking has already been cancelled.');
            }

            $bookingStart = strtotime(
                $booking['booking_date'] . ' ' . $booking['start_time']
            );

            if ($bookingStart <= time()) {
                throw new Exception(
                    'You can only cancel a booking before its start time.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE Booking
                SET booking_status = 'Cancelled'
                WHERE booking_id = ?
                AND user_id = ?
            ");

            $stmt->execute([$bookingId, $userId]);

            setSuccess('Booking cancelled successfully.');
        }

        else {
            throw new Exception('Invalid action.');
        }

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setError('Database error. Unable to complete your booking.');

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setError($e->getMessage());
    }

    redirect('facility_booking.php');
}

// Get available facilities
$stmt = $pdo->query("
    SELECT
        facility_id,
        facility_name,
        location,
        capacity,
        facility_type,
        facility_status
    FROM Facility
    WHERE facility_status = 'Available'
    ORDER BY facility_id ASC
");

$facilities = $stmt->fetchAll();

// Get current user's booking history
$stmt = $pdo->prepare("
    SELECT
        b.booking_id,
        b.facility_id,
        b.booking_date,
        b.start_time,
        b.end_time,
        b.booking_status,
        f.facility_name,
        f.location
    FROM Booking b
    INNER JOIN Facility f
        ON b.facility_id = f.facility_id
    WHERE b.user_id = ?
    ORDER BY b.booking_id ASC
");

$stmt->execute([$userId]);
$bookings = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Facility Booking</h1>
    <p>Book library facilities according to your preferred date and time.</p>
</div>

<?php showMessage(); ?>

<section class="content-section">

    <h2>Available Facilities</h2>

    <?php if (count($facilities) > 0): ?>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Facility ID</th>
                        <th>Facility Name</th>
                        <th>Location</th>
                        <th>Capacity</th>
                        <th>Type</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($facilities as $facility): ?>

                        <tr>
                            <td><?= e($facility['facility_id']) ?></td>
                            <td><?= e($facility['facility_name']) ?></td>
                            <td><?= e($facility['location']) ?></td>
                            <td><?= e($facility['capacity']) ?></td>
                            <td><?= e($facility['facility_type']) ?></td>
                            <td><?= e($facility['facility_status']) ?></td>
                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p>No facilities are currently available.</p>

    <?php endif; ?>

</section>

<section class="content-section">

    <h2>Book a Facility</h2>

    <?php if (count($facilities) > 0): ?>

        <form method="POST" action="facility_booking.php">

            <?= csrfField() ?>

            <input type="hidden" name="action" value="book">

            <div class="form-group">

                <label for="facility_id">Select Facility</label>

                <select id="facility_id" name="facility_id" required>

                    <option value="">Choose a facility</option>

                    <?php foreach ($facilities as $facility): ?>

                        <option value="<?= e($facility['facility_id']) ?>">
                            <?= e($facility['facility_name']) ?>
                            - <?= e($facility['location']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="booking_date">Booking Date</label>

                <input
                    type="date"
                    id="booking_date"
                    name="booking_date"
                    min="<?= date('Y-m-d') ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="start_time">Start Time</label>

                <input
                    type="time"
                    id="start_time"
                    name="start_time"
                    required
                >

            </div>

            <div class="form-group">

                <label for="end_time">End Time</label>

                <input
                    type="time"
                    id="end_time"
                    name="end_time"
                    required
                >

            </div>

            <button type="submit" class="btn btn-primary">
                Confirm Booking
            </button>

        </form>

    <?php else: ?>

        <p>Please wait until the administrator adds an available facility.</p>

    <?php endif; ?>

</section>

<section class="content-section">

    <h2>My Booking History</h2>

    <?php if (count($bookings) > 0): ?>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Facility</th>
                        <th>Location</th>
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

                        // Calculate booking start and end time
                        $bookingStart = strtotime(
                            $booking['booking_date'] . ' ' . $booking['start_time']
                        );

                        $bookingEnd = strtotime(
                            $booking['booking_date'] . ' ' . $booking['end_time']
                        );

                        // Determine displayed booking status
                        if (
                            $booking['booking_status'] === 'Booked' &&
                            $bookingEnd <= time()
                        ) {
                            $displayStatus = 'Completed';
                        } else {
                            $displayStatus = $booking['booking_status'];
                        }

                        ?>

                        <tr>

                            <td><?= e($booking['booking_id']) ?></td>

                            <td><?= e($booking['facility_name']) ?></td>

                            <td><?= e($booking['location']) ?></td>

                            <td>
                                <?= e(formatDate($booking['booking_date'])) ?>
                            </td>

                            <td>
                                <?= e(substr($booking['start_time'], 0, 5)) ?>
                            </td>

                            <td>
                                <?= e(substr($booking['end_time'], 0, 5)) ?>
                            </td>

                            <td>
                                <?= e($displayStatus) ?>
                            </td>

                            <td>

                                <?php if (
                                    $booking['booking_status'] !== 'Cancelled' &&
                                    $bookingStart > time()
                                ): ?>

                                    <form
                                        method="POST"
                                        action="facility_booking.php"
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
                                            Cancel
                                        </button>

                                    </form>

                                <?php else: ?>

                                    -

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p>You have not made any facility bookings.</p>

    <?php endif; ?>

</section>

<?php require_once 'includes/footer.php'; ?>