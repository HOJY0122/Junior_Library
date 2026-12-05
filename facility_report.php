<?php

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

requireLogin();

$pageTitle = 'Facility Issue Report';

$userId = $_SESSION['user_id'] ?? null;

if (!$userId) {
    redirect('login.php');
}

/*
|--------------------------------------------------------------------------
| Submit facility issue report
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $facilityId = trim($_POST['facility_id'] ?? '');
    $description = trim($_POST['issue_description'] ?? '');

    try {

        if ($facilityId === '' || $description === '') {
            throw new Exception('Please complete all required fields.');
        }

        if (mb_strlen($description) > 100) {
            throw new Exception('Description cannot exceed 100 characters.');
        }

        // Check whether the selected facility exists.
        $checkStmt = $pdo->prepare("
            SELECT facility_id
            FROM Facility
            WHERE facility_id = ?
        ");

        $checkStmt->execute([$facilityId]);

        if (!$checkStmt->fetch()) {
            throw new Exception('Facility not found.');
        }

        // Insert a new issue report.
        // Legacy reply fields are kept compatible with the old schema.
        $insertStmt = $pdo->prepare("
            INSERT INTO facility_issue
            (
                user_id,
                facility_id,
                issue_description,
                report_date,
                issue_status,
                admin_reply_status,
                reply_date,
                admin_reply
            )
            VALUES
            (
                ?, ?, ?, CURDATE(), 'Pending',
                'Pending', NULL, NULL
            )
        ");

        $insertStmt->execute([
            $userId,
            $facilityId,
            $description
        ]);

        setSuccess('Facility issue report submitted successfully.');

    } catch (PDOException $exception) {

        setError('Unable to submit report. Please check the database and try again.');

    } catch (Exception $exception) {

        setError($exception->getMessage());
    }

    redirect('facility_report.php');
}

/*
|--------------------------------------------------------------------------
| Retrieve facilities
|--------------------------------------------------------------------------
*/

$facilityStmt = $pdo->query("
    SELECT
        facility_id,
        facility_name,
        location
    FROM Facility
    ORDER BY facility_id ASC
");

$facilities = $facilityStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Retrieve current user's issue reports and Admin replies
|--------------------------------------------------------------------------
*/

$reportStmt = $pdo->prepare("
    SELECT
        i.issue_id,
        i.issue_description,
        i.report_date,
        i.issue_status,
        r.reply_id,
        r.admin_reply_message,
        r.admin_reply_status,
        r.reply_date,
        f.facility_name
    FROM facility_issue i
    INNER JOIN Facility f
        ON i.facility_id = f.facility_id
    LEFT JOIN reply_facility_issue r
        ON i.issue_id = r.issue_id
    WHERE i.user_id = ?
    ORDER BY i.issue_id ASC
");

$reportStmt->execute([$userId]);

$reports = $reportStmt->fetchAll(PDO::FETCH_ASSOC);

require_once 'includes/header.php';

?>

<div class="main-content">

    <h1 class="page-title">Facility Issue Report</h1>

    <p class="page-description">
        Submit facility problems and view Admin replies.
    </p>

    <?php showMessage(); ?>

    <!-- Submit Issue Form -->

    <div class="dashboard-card">

        <h3>Submit New Issue</h3>

        <?php if (!empty($facilities)): ?>

            <form method="POST" action="facility_report.php">

                <?= csrfField() ?>

                <div class="form-group">

                    <label for="facility_id">
                        Select Facility
                    </label>

                    <select
                        id="facility_id"
                        name="facility_id"
                        required
                    >

                        <option value="">
                            Choose Facility
                        </option>

                        <?php foreach ($facilities as $facility): ?>

                            <option value="<?= e($facility['facility_id']) ?>">

                                <?= e($facility['facility_name']) ?>
                                - <?= e($facility['location']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label for="issue_description">
                        Issue Description
                    </label>

                    <textarea
                        id="issue_description"
                        name="issue_description"
                        maxlength="100"
                        rows="4"
                        placeholder="Describe the facility problem..."
                        required
                    ></textarea>

                    <small>Maximum 100 characters.</small>

                </div>

                <button type="submit" class="btn btn-primary">
                    Submit Report
                </button>

            </form>

        <?php else: ?>

            <p>No facilities available.</p>

        <?php endif; ?>

    </div>

    <br>

    <!-- User's Issue Reports -->

    <div class="dashboard-card">

        <h3>My Issue Reports</h3>

        <?php if (!empty($reports)): ?>

            <div class="table-container">

                <table>

                    <thead>

                        <tr>
                            <th>Issue ID</th>
                            <th>Facility</th>
                            <th>Description</th>
                            <th>Report Date</th>
                            <th>Issue Status</th>
                            <th>Reply Status</th>
                            <th>Admin Reply</th>
                            <th>Reply Date</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($reports as $report): ?>

                            <tr>

                                <td>
                                    <?= e($report['issue_id']) ?>
                                </td>

                                <td>
                                    <?= e($report['facility_name']) ?>
                                </td>

                                <td>
                                    <?= e($report['issue_description']) ?>
                                </td>

                                <td>
                                    <?= e(formatDate($report['report_date'])) ?>
                                </td>

                                <td>
                                    <?= e($report['issue_status']) ?>
                                </td>

                                <td>

                                    <?php if (
                                        !empty($report['reply_id']) &&
                                        (int) $report['admin_reply_status'] === 1
                                    ): ?>

                                        Replied

                                    <?php else: ?>

                                        Pending

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if (!empty($report['reply_id'])): ?>

                                        <?= nl2br(e($report['admin_reply_message'])) ?>

                                    <?php else: ?>

                                        Waiting for Admin reply

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= !empty($report['reply_date'])
                                        ? e(formatDate($report['reply_date']))
                                        : '-' ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <p>
                You have not submitted any facility issue reports.
            </p>

        <?php endif; ?>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>