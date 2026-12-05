
<?php

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

requireLogin();

if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'Facility Issue Management';

/*
|--------------------------------------------------------------------------
| Process Admin actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // Update Issue Status
        if ($action === 'update_status') {

            $issueId = filter_var(
                $_POST['issue_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $issueStatus = $_POST['issue_status'] ?? '';

            $allowedStatuses = [
                'Pending',
                'In Progress',
                'Resolved'
            ];

            if (!$issueId || !in_array($issueStatus, $allowedStatuses, true)) {
                throw new Exception('Invalid issue status.');
            }

            $stmt = $pdo->prepare("
                UPDATE facility_issue
                SET issue_status = ?
                WHERE issue_id = ?
            ");

            $stmt->execute([
                $issueStatus,
                $issueId
            ]);

            if ($stmt->rowCount() === 0) {

                $checkStmt = $pdo->prepare("
                    SELECT issue_id, issue_status
                    FROM facility_issue
                    WHERE issue_id = ?
                ");

                $checkStmt->execute([$issueId]);
                $existingIssue = $checkStmt->fetch(PDO::FETCH_ASSOC);

                if (!$existingIssue) {
                    throw new Exception('Issue report not found.');
                }
            }

            setSuccess('Issue status updated successfully.');

        }

        // Submit Admin Reply
        elseif ($action === 'submit_reply') {

            $issueId = filter_var(
                $_POST['issue_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $adminReply = trim($_POST['admin_reply'] ?? '');

            if (!$issueId || $adminReply === '') {
                throw new Exception('Please enter a valid reply.');
            }

            if (mb_strlen($adminReply) > 2000) {
                throw new Exception('Reply cannot exceed 2000 characters.');
            }

            $pdo->beginTransaction();

            // Check issue exists.
            $stmt = $pdo->prepare("
                SELECT issue_id
                FROM facility_issue
                WHERE issue_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$issueId]);

            if (!$stmt->fetch()) {
                throw new Exception('Issue report not found.');
            }

            // Check whether a reply already exists.
            $stmt = $pdo->prepare("
                SELECT reply_id
                FROM reply_facility_issue
                WHERE issue_id = ?
                LIMIT 1
            ");

            $stmt->execute([$issueId]);

            if ($stmt->fetch()) {
                throw new Exception('This issue has already received an Admin reply.');
            }

            // Generate unique reply ID.
            do {

                $replyId = 'RF' . str_pad(
                    (string) random_int(0, 99999),
                    5,
                    '0',
                    STR_PAD_LEFT
                );

                $checkStmt = $pdo->prepare("
                    SELECT reply_id
                    FROM reply_facility_issue
                    WHERE reply_id = ?
                ");

                $checkStmt->execute([$replyId]);

            } while ($checkStmt->fetch());

            // Insert Admin reply.
            $stmt = $pdo->prepare("
                INSERT INTO reply_facility_issue
                (
                    reply_id,
                    issue_id,
                    admin_reply_message,
                    admin_reply_status,
                    reply_date
                )
                VALUES (?, ?, ?, 1, CURDATE())
            ");

            $stmt->execute([
                $replyId,
                $issueId,
                $adminReply
            ]);

            // Automatically update Issue Status.
            $stmt = $pdo->prepare("
                UPDATE facility_issue
                SET issue_status = 'In Progress'
                WHERE issue_id = ?
            ");

            $stmt->execute([$issueId]);

            $pdo->commit();

            setSuccess('Admin reply submitted successfully. Issue status is now In Progress.');

        } else {

            throw new Exception('Invalid action.');

        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e instanceof PDOException) {
            setError('Database error. Unable to complete the action.');
        } else {
            setError($e->getMessage());
        }
    }

    redirect('admin_facility_issues.php');
}

/*
|--------------------------------------------------------------------------
| Retrieve all issue reports
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        i.issue_id,
        i.user_id,
        u.full_name,
        u.email,
        i.facility_id,
        f.facility_name,
        i.issue_description,
        i.report_date,
        i.issue_status,
        r.reply_id,
        r.admin_reply_message,
        r.admin_reply_status,
        r.reply_date

    FROM facility_issue i

    INNER JOIN `User` u
        ON i.user_id = u.user_id

    INNER JOIN Facility f
        ON i.facility_id = f.facility_id

    LEFT JOIN reply_facility_issue r
        ON i.issue_id = r.issue_id

    ORDER BY i.issue_id ASC
");

$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalIssues = count($issues);

$pendingIssues = 0;
$inProgressIssues = 0;
$resolvedIssues = 0;

foreach ($issues as $issue) {

    if ($issue['issue_status'] === 'Pending') {
        $pendingIssues++;
    } elseif ($issue['issue_status'] === 'In Progress') {
        $inProgressIssues++;
    } elseif ($issue['issue_status'] === 'Resolved') {
        $resolvedIssues++;
    }
}

require_once 'includes/header.php';

?>

<div class="page-header">

    <h1>Facility Issue Management</h1>

    <p>Review facility problems and manage issue status.</p>

</div>

<?php showMessage(); ?>

<div class="dashboard-grid">

    <div class="dashboard-card">
        <h3>Total Reports</h3>
        <p class="dashboard-number">
            <?= e($totalIssues) ?>
        </p>
    </div>

    <div class="dashboard-card">
        <h3>Pending</h3>
        <p class="dashboard-number">
            <?= e($pendingIssues) ?>
        </p>
    </div>

    <div class="dashboard-card">
        <h3>In Progress</h3>
        <p class="dashboard-number">
            <?= e($inProgressIssues) ?>
        </p>
    </div>

    <div class="dashboard-card">
        <h3>Resolved</h3>
        <p class="dashboard-number">
            <?= e($resolvedIssues) ?>
        </p>
    </div>

</div>

<section class="content-section">

    <h2>All Facility Issue Reports</h2>

    <?php if (!empty($issues)): ?>

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>Issue ID</th>
                        <th>User</th>
                        <th>Facility</th>
                        <th>Description</th>
                        <th>Report Date</th>
                        <th>Issue Status</th>
                        <th>Admin Reply</th>
                        <th>Reply Date</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($issues as $issue): ?>

                        <tr>

                            <td>
                                <?= e($issue['issue_id']) ?>
                            </td>

                            <td>
                                <?= e($issue['full_name']) ?>
                                <br>
                                <small><?= e($issue['email']) ?></small>
                            </td>

                            <td>
                                <?= e($issue['facility_name']) ?>
                            </td>

                            <td>
                                <?= e($issue['issue_description']) ?>
                            </td>

                            <td>
                                <?= e(formatDate($issue['report_date'])) ?>
                            </td>

                            <!-- Issue Status Management -->

                            <td>

                                <form method="POST"
                                      action="admin_facility_issues.php">

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="update_status"
                                    >

                                    <input
                                        type="hidden"
                                        name="issue_id"
                                        value="<?= e($issue['issue_id']) ?>"
                                    >

                                    <select name="issue_status" required>

                                        <option value="Pending"
                                            <?= $issue['issue_status'] === 'Pending' ? 'selected' : '' ?>>
                                            Pending
                                        </option>

                                        <option value="In Progress"
                                            <?= $issue['issue_status'] === 'In Progress' ? 'selected' : '' ?>>
                                            In Progress
                                        </option>

                                        <option value="Resolved"
                                            <?= $issue['issue_status'] === 'Resolved' ? 'selected' : '' ?>>
                                            Resolved
                                        </option>

                                    </select>

                                    <button
                                        type="submit"
                                        class="btn btn-primary"
                                    >
                                        Update Status
                                    </button>

                                </form>

                            </td>

                            <!-- Admin Reply -->

                            <td>

                                <?php if (empty($issue['reply_id'])): ?>

                                    <form method="POST"
                                          action="admin_facility_issues.php">

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="submit_reply"
                                        >

                                        <input
                                            type="hidden"
                                            name="issue_id"
                                            value="<?= e($issue['issue_id']) ?>"
                                        >

                                        <div class="form-group">

                                            <textarea
                                                name="admin_reply"
                                                rows="3"
                                                maxlength="2000"
                                                placeholder="Enter your reply..."
                                                required
                                            ></textarea>

                                        </div>

                                        <button
                                            type="submit"
                                            class="btn btn-primary"
                                        >
                                            Submit Reply
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <?= nl2br(e($issue['admin_reply_message'])) ?>

                                    <br>
                                    <small>Replied</small>

                                <?php endif; ?>

                            </td>

                            <td>

                                <?= !empty($issue['reply_date'])
                                    ? e(formatDate($issue['reply_date']))
                                    : '-' ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p>No facility issue reports found.</p>

    <?php endif; ?>

</section>

<?php require_once 'includes/footer.php'; ?>