<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'Facility Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // =========================
        // ADD FACILITY
        // =========================
        if ($action === 'add') {

            $facilityId = strtoupper(trim($_POST['facility_id'] ?? ''));
            $facilityName = trim($_POST['facility_name'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $capacity = filter_var($_POST['capacity'] ?? '', FILTER_VALIDATE_INT);
            $facilityType = trim($_POST['facility_type'] ?? '');
            $description = trim($_POST['facility_description'] ?? '');

            if (
                $facilityId === '' ||
                $facilityName === '' ||
                $location === '' ||
                $capacity === false ||
                $capacity < 1 ||
                $facilityType === ''
            ) {
                throw new Exception('Please enter all facility details correctly.');
            }

            if (strlen($facilityId) > 7) {
                throw new Exception('Facility ID cannot exceed 7 characters.');
            }

            if (strlen($description) > 100) {
                throw new Exception('Facility description cannot exceed 100 characters.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO Facility
                (
                    facility_id,
                    facility_name,
                    location,
                    capacity,
                    facility_type,
                    facility_description,
                    facility_status
                )
                VALUES (?, ?, ?, ?, ?, ?, 'Available')
            ");

            $stmt->execute([
                $facilityId,
                $facilityName,
                $location,
                $capacity,
                $facilityType,
                $description
            ]);

            setSuccess('Facility added successfully.');
        }

        // =========================
        // UPDATE FACILITY
        // =========================
        elseif ($action === 'update') {

            $facilityId = trim($_POST['facility_id'] ?? '');
            $facilityName = trim($_POST['facility_name'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $capacity = filter_var($_POST['capacity'] ?? '', FILTER_VALIDATE_INT);
            $facilityType = trim($_POST['facility_type'] ?? '');
            $description = trim($_POST['facility_description'] ?? '');
            $facilityStatus = $_POST['facility_status'] ?? '';

            if (
                $facilityId === '' ||
                $facilityName === '' ||
                $location === '' ||
                $capacity === false ||
                $capacity < 1 ||
                $facilityType === ''
            ) {
                throw new Exception('Please enter all facility details correctly.');
            }

            if (strlen($description) > 100) {
                throw new Exception('Facility description cannot exceed 100 characters.');
            }

            // Booked is no longer used as a facility-wide status.
            $allowedStatuses = [
                'Available',
                'Closed',
                'Under Maintenance'
            ];

            if (!in_array($facilityStatus, $allowedStatuses, true)) {
                throw new Exception('Invalid facility status.');
            }

            // Check whether the facility exists.
            $stmt = $pdo->prepare("
                SELECT facility_id
                FROM Facility
                WHERE facility_id = ?
            ");
            $stmt->execute([$facilityId]);

            if (!$stmt->fetch()) {
                throw new Exception('Facility not found.');
            }

            // Do not close or maintain a facility
            // while it still has upcoming active bookings.
            // Available facilities can still have bookings.
            if ($facilityStatus !== 'Available') {

                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM Booking
                    WHERE facility_id = ?
                    AND booking_status IN ('Pending', 'Booked')
                    AND (
                        booking_date > CURDATE()
                        OR (
                            booking_date = CURDATE()
                            AND end_time > CURTIME()
                        )
                    )
                ");

                $stmt->execute([$facilityId]);

                if ((int)$stmt->fetchColumn() > 0) {
                    throw new Exception(
                        'Cannot close this facility because it has upcoming active bookings. Please handle those bookings first.'
                    );
                }
            }

            $stmt = $pdo->prepare("
                UPDATE Facility
                SET
                    facility_name = ?,
                    location = ?,
                    capacity = ?,
                    facility_type = ?,
                    facility_description = ?,
                    facility_status = ?
                WHERE facility_id = ?
            ");

            $stmt->execute([
                $facilityName,
                $location,
                $capacity,
                $facilityType,
                $description,
                $facilityStatus,
                $facilityId
            ]);

            setSuccess('Facility updated successfully.');
        }

        // =========================
        // DELETE FACILITY
        // =========================
        elseif ($action === 'delete') {

            $facilityId = trim($_POST['facility_id'] ?? '');

            if ($facilityId === '') {
                throw new Exception('Invalid facility ID.');
            }

            // Check upcoming active bookings.
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM Booking
                WHERE facility_id = ?
                AND booking_status IN ('Pending', 'Booked')
                AND (
                    booking_date > CURDATE()
                    OR (
                        booking_date = CURDATE()
                        AND end_time > CURTIME()
                    )
                )
            ");

            $stmt->execute([$facilityId]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new Exception(
                    'Cannot delete a facility with active or upcoming bookings.'
                );
            }

            $stmt = $pdo->prepare("
                DELETE FROM Facility
                WHERE facility_id = ?
            ");

            $stmt->execute([$facilityId]);

            if ($stmt->rowCount() === 0) {
                throw new Exception('Facility not found.');
            }

            setSuccess('Facility deleted successfully.');
        }

        else {
            throw new Exception('Invalid action.');
        }

    } catch (PDOException $e) {

        if ($e->getCode() === '23000') {
            setError(
                'Unable to save this facility. The Facility ID may already exist or related records may prevent this operation.'
            );
        } else {
            setError('Database error. Please check your facility table and details.');
        }

    } catch (Exception $e) {
        setError($e->getMessage());
    }

    redirect('facility_management.php');
}

// =========================
// GET ALL FACILITIES
// =========================
$stmt = $pdo->query("
    SELECT *
    FROM Facility
    ORDER BY facility_id ASC
");

$facilities = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Facility Management</h1>
    <p>Add, view, update and manage library facilities.</p>
</div>

<?php showMessage(); ?>

<section class="content-section">

    <h2>Add New Facility</h2>

    <form method="POST" action="facility_management.php">

        <?= csrfField() ?>

        <input type="hidden" name="action" value="add">

        <div class="form-group">
            <label for="facility_id">Facility ID</label>
            <input
                type="text"
                id="facility_id"
                name="facility_id"
                maxlength="7"
                required
            >
        </div>

        <div class="form-group">
            <label for="facility_name">Facility Name</label>
            <input
                type="text"
                id="facility_name"
                name="facility_name"
                maxlength="30"
                required
            >
        </div>

        <div class="form-group">
            <label for="location">Location</label>
            <input
                type="text"
                id="location"
                name="location"
                maxlength="50"
                required
            >
        </div>

        <div class="form-group">
            <label for="capacity">Capacity</label>
            <input
                type="number"
                id="capacity"
                name="capacity"
                min="1"
                required
            >
        </div>

        <div class="form-group">
            <label for="facility_type">Facility Type</label>
            <input
                type="text"
                id="facility_type"
                name="facility_type"
                maxlength="30"
                required
            >
        </div>

        <div class="form-group">
            <label for="facility_description">Facility Description</label>
            <input
                type="text"
                id="facility_description"
                name="facility_description"
                maxlength="100"
            >
        </div>

        <button type="submit" class="btn btn-primary">
            Add Facility
        </button>

    </form>

</section>

<section class="content-section">

    <h2>Facility List</h2>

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
                        <th>Description</th>
                        <th>Status</th>
                        <th>Update</th>
                        <th>Delete</th>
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

                            <td>
                                <?= e($facility['facility_description'] ?? '') ?>
                            </td>

                            <td>
                                <?= e($facility['facility_status']) ?>
                            </td>

                            <td>

                                <form
                                    method="POST"
                                    action="facility_management.php"
                                >

                                    <?= csrfField() ?>

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="update"
                                    >

                                    <input
                                        type="hidden"
                                        name="facility_id"
                                        value="<?= e($facility['facility_id']) ?>"
                                    >

                                    <input
                                        type="text"
                                        name="facility_name"
                                        maxlength="30"
                                        value="<?= e($facility['facility_name']) ?>"
                                        placeholder="Facility Name"
                                        required
                                    >

                                    <input
                                        type="text"
                                        name="location"
                                        maxlength="50"
                                        value="<?= e($facility['location']) ?>"
                                        placeholder="Location"
                                        required
                                    >

                                    <input
                                        type="number"
                                        name="capacity"
                                        min="1"
                                        value="<?= e($facility['capacity']) ?>"
                                        placeholder="Capacity"
                                        required
                                    >

                                    <input
                                        type="text"
                                        name="facility_type"
                                        maxlength="30"
                                        value="<?= e($facility['facility_type']) ?>"
                                        placeholder="Facility Type"
                                        required
                                    >

                                    <input
                                        type="text"
                                        name="facility_description"
                                        maxlength="100"
                                        value="<?= e($facility['facility_description'] ?? '') ?>"
                                        placeholder="Description"
                                    >

                                    <select name="facility_status" required>

                                        <?php
                                        $statuses = [
                                            'Available',
                                            'Closed',
                                            'Under Maintenance'
                                        ];
                                        ?>

                                        <?php foreach ($statuses as $status): ?>

                                            <option
                                                value="<?= e($status) ?>"
                                                <?= $facility['facility_status'] === $status ? 'selected' : '' ?>
                                            >
                                                <?= e($status) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <button
                                        type="submit"
                                        class="btn btn-primary"
                                    >
                                        Update
                                    </button>

                                </form>

                            </td>

                            <td>

                                <form
                                    method="POST"
                                    action="facility_management.php"
                                    data-confirm="Are you sure you want to delete this facility?" data-confirm-title="Delete Facility" data-confirm-ok="Delete" data-confirm-danger
                                >

                                    <?= csrfField() ?>

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete"
                                    >

                                    <input
                                        type="hidden"
                                        name="facility_id"
                                        value="<?= e($facility['facility_id']) ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="btn btn-danger"
                                    >
                                        Delete
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>
            </table>
        </div>

    <?php else: ?>

        <p>No facilities available.</p>

    <?php endif; ?>

</section>

<?php require_once 'includes/footer.php'; ?>