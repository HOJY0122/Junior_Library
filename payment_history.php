<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$pageTitle = 'Payment History';
$userId = $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| Process Demo Payment
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_penalty'])) {

    $penaltyId = trim($_POST['penalty_id'] ?? '');

    if ($penaltyId === '') {
        setError('Invalid penalty record.');
        redirect('payment_history.php');
    }

    try {
        $pdo->beginTransaction();

        // Check that this penalty belongs to the logged-in user.
        $stmt = $pdo->prepare("
            SELECT
                p.penalty_id,
                p.penalty_status,
                p.penalty_amount
            FROM Penalty p
            INNER JOIN `Return` r
                ON p.return_id = r.return_id
            INNER JOIN Loan l
                ON r.loan_id = l.loan_id
            WHERE p.penalty_id = ?
            AND l.user_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$penaltyId, $userId]);
        $penalty = $stmt->fetch();

        if (!$penalty) {
            throw new Exception('Penalty record not found.');
        }

        if ($penalty['penalty_status'] === 'Paid') {
            throw new Exception('This penalty has already been paid.');
        }

        // Demo payment: update the payment record.
        $updateStmt = $pdo->prepare("
            UPDATE Penalty
            SET
                penalty_status = 'Paid',
                payment_date = CURDATE()
            WHERE penalty_id = ?
            AND penalty_status = 'Unpaid'
        ");

        $updateStmt->execute([$penaltyId]);

        if ($updateStmt->rowCount() !== 1) {
            throw new Exception('Payment could not be completed. Please try again.');
        }

        $pdo->commit();

        setSuccess(
            'Demo payment successful! Your penalty has been marked as Paid.'
        );

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setError($e->getMessage());
    }

    redirect('payment_history.php');
}

/*
|--------------------------------------------------------------------------
| Retrieve User Penalty Records
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        p.penalty_id,
        p.return_id,
        p.overdue_days,
        p.penalty_amount,
        p.penalty_status,
        p.payment_date,
        r.return_date,
        l.loan_id,
        l.book_id,
        b.title
    FROM Penalty p
    INNER JOIN `Return` r
        ON p.return_id = r.return_id
    INNER JOIN Loan l
        ON r.loan_id = l.loan_id
    INNER JOIN Book b
        ON l.book_id = b.book_id
    WHERE l.user_id = ?
    AND r.return_status IN ('Overdue', 'Damaged')
    ORDER BY p.penalty_id ASC
");

$stmt->execute([$userId]);
$penalties = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Calculate Payment Summary
|--------------------------------------------------------------------------
*/

$totalPenalty = 0;
$totalPaid = 0;
$totalUnpaid = 0;

foreach ($penalties as $penalty) {

    $amount = (float) $penalty['penalty_amount'];

    $totalPenalty += $amount;

    if ($penalty['penalty_status'] === 'Paid') {
        $totalPaid += $amount;
    } else {
        $totalUnpaid += $amount;
    }
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Payment History</h1>
    <p>View your overdue penalties and payment records.</p>
</div>

<?php showMessage(); ?>

<div class="dashboard-grid">

    <div class="dashboard-card">
        <h3>Total Penalty</h3>
        <p class="dashboard-number">
            <?= e(formatCurrency($totalPenalty)) ?>
        </p>
    </div>

    <div class="dashboard-card">
        <h3>Total Paid</h3>
        <p class="dashboard-number">
            <?= e(formatCurrency($totalPaid)) ?>
        </p>
    </div>

    <div class="dashboard-card">
        <h3>Outstanding Balance</h3>
        <p class="dashboard-number">
            <?= e(formatCurrency($totalUnpaid)) ?>
        </p>
    </div>

</div>

<section class="content-section">

    <h2>Penalty Records</h2>

    <?php if (count($penalties) > 0): ?>

        <div class="table-container">

            <table>
                <thead>
                    <tr>
                        <th>Penalty ID</th>
                        <th>Return ID</th>
                        <th>Book ID</th>
                        <th>Book Title</th>
                        <th>Overdue Days</th>
                        <th>Penalty Amount</th>
                        <th>Payment Status</th>
                        <th>Payment Date</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($penalties as $penalty): ?>

                        <tr>

                            <td>
                                <?= e($penalty['penalty_id']) ?>
                            </td>

                            <td>
                                <?= e($penalty['return_id']) ?>
                            </td>

                            <td>
                                <?= e($penalty['book_id']) ?>
                            </td>

                            <td>
                                <?= e($penalty['title']) ?>
                            </td>

                            <td>
                                <?= e($penalty['overdue_days']) ?>
                            </td>

                            <td>
                                <?= e(formatCurrency($penalty['penalty_amount'])) ?>
                            </td>

                            <td>

                                <?php if ($penalty['penalty_status'] === 'Paid'): ?>

                                    <span class="status-badge status-available">
                                        Paid
                                    </span>

                                <?php else: ?>

                                    <span class="status-badge status-unavailable">
                                        Unpaid
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>
                                <?= e(formatDate($penalty['payment_date'])) ?>
                            </td>

                            <td>

                                <?php if ($penalty['penalty_status'] === 'Unpaid'): ?>

                                    <form method="POST"
                                          action="payment_history.php"
                                          onsubmit="return confirm('Confirm demo payment of <?= e(formatCurrency($penalty['penalty_amount'])) ?>?');">

                                        <input type="hidden"
                                               name="penalty_id"
                                               value="<?= e($penalty['penalty_id']) ?>">

                                        <button type="submit"
                                                name="pay_penalty"
                                                class="btn btn-success">
                                            Pay Now
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span class="status-badge status-available">
                                        Completed
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>
            </table>

        </div>

    <?php else: ?>

        <p>You do not have any penalty records.</p>

    <?php endif; ?>

</section>

<?php require_once 'includes/footer.php'; ?>