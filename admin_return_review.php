
<?php

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

requireLogin();

// Only Admin can access this page.
if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'Return Book Review';

$penaltyPerDay = 1.00;


/*
|--------------------------------------------------------------------------
| Generate Penalty ID
|--------------------------------------------------------------------------
*/

function generateReturnReviewPenaltyId($pdo)
{
    do {

        $id = 'P' . random_int(1000, 9999);

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM Penalty
            WHERE penalty_id = ?
        ");

        $stmt->execute([$id]);

    } while ($stmt->fetchColumn() > 0);

    return $id;
}


/*
|--------------------------------------------------------------------------
| Process Admin Return Review
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $returnId = trim($_POST['return_id'] ?? '');
    $returnStatus = trim($_POST['return_status'] ?? '');

    $allowedStatuses = [
        'On-time',
        'Overdue',
        'Damaged'
    ];

    if (
        $returnId === '' ||
        !in_array($returnStatus, $allowedStatuses, true)
    ) {

        setError('Invalid return review information.');
        redirect('admin_return_review.php');
    }

    try {

        $pdo->beginTransaction();


        /*
        |--------------------------------------------------------------------------
        | Get Return Record
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                r.return_id,
                r.loan_id,
                r.return_date,
                r.return_status,

                l.book_id,
                l.due_date,

                b.title,
                b.book_price,
                b.book_quantity

            FROM `Return` r

            INNER JOIN Loan l
                ON r.loan_id = l.loan_id

            INNER JOIN Book b
                ON l.book_id = b.book_id

            WHERE r.return_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$returnId]);

        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            throw new Exception('Return record not found.');
        }

        if ($record['return_status'] !== 'Pending') {
            throw new Exception(
                'This return has already been reviewed.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Calculate Overdue Days
        |--------------------------------------------------------------------------
        */

        $returnDate = new DateTime($record['return_date']);
        $dueDate = new DateTime($record['due_date']);

        $overdueDays = 0;

        if ($returnDate > $dueDate) {

            $overdueDays = (int) $dueDate->diff($returnDate)->days;

        }

        $overduePenalty = $overdueDays * $penaltyPerDay;


        /*
        |--------------------------------------------------------------------------
        | Validate Selected Return Status
        |--------------------------------------------------------------------------
        */

        if (
            $returnStatus === 'On-time' &&
            $overdueDays > 0
        ) {

            throw new Exception(
                'This book is overdue. It cannot be marked as On-time.'
            );

        }

        if (
            $returnStatus === 'Overdue' &&
            $overdueDays <= 0
        ) {

            throw new Exception(
                'This book is not overdue based on its return date.'
            );

        }


        /*
        |--------------------------------------------------------------------------
        | Calculate Final Penalty
        |--------------------------------------------------------------------------
        */

        $bookPrice = (float) ($record['book_price'] ?? 0);

        if ($returnStatus === 'On-time') {

            $penaltyAmount = 0;

        } elseif ($returnStatus === 'Overdue') {

            $penaltyAmount = $overduePenalty;

        } else {

            // Damaged: Book Price + Overdue Penalty.
            if ($record['book_price'] === null || $bookPrice <= 0) {

                throw new Exception(
                    'Book price is missing or invalid. Please update the book price before approving damaged compensation.'
                );

            }

            $penaltyAmount = $bookPrice + $overduePenalty;

        }


        /*
        |--------------------------------------------------------------------------
        | Check Existing Penalty
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT penalty_id
            FROM Penalty
            WHERE return_id = ?
            LIMIT 1
        ");

        $stmt->execute([$returnId]);

        if ($stmt->fetch()) {
            throw new Exception(
                'A penalty record already exists for this return.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Update Return Status
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            UPDATE `Return`
            SET return_status = ?
            WHERE return_id = ?
            AND return_status = 'Pending'
        ");

        $stmt->execute([
            $returnStatus,
            $returnId
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception(
                'Unable to update return status.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Create Penalty Record
        |--------------------------------------------------------------------------
        */

        if ($penaltyAmount > 0) {

            $penaltyId = generateReturnReviewPenaltyId($pdo);

            $stmt = $pdo->prepare("
                INSERT INTO Penalty
                (
                    penalty_id,
                    return_id,
                    overdue_days,
                    penalty_amount,
                    penalty_status,
                    payment_date
                )
                VALUES (?, ?, ?, ?, 'Unpaid', NULL)
            ");

            $stmt->execute([
                $penaltyId,
                $returnId,
                $overdueDays,
                $penaltyAmount
            ]);

        }


        /*
        |--------------------------------------------------------------------------
        | Update Book Status
        |--------------------------------------------------------------------------
        */

        if ($returnStatus === 'Damaged') {

            // Damaged book is placed Under Repair.
            $newBookStatus = 'Under Repair';

        } else {

            // Count other active loans.
            $stmt = $pdo->prepare("
                SELECT COUNT(*)

                FROM Loan l

                LEFT JOIN `Return` r
                    ON l.loan_id = r.loan_id

                WHERE l.book_id = ?

                AND (
                    r.return_id IS NULL
                    OR r.return_status = 'Pending'
                )
            ");

            $stmt->execute([
                $record['book_id']
            ]);

            $borrowedQuantity = (int) $stmt->fetchColumn();

            $totalQuantity = (int) $record['book_quantity'];

            if ($borrowedQuantity >= $totalQuantity) {

                $newBookStatus = 'Borrowed';

            } else {

                $newBookStatus = 'Available';

            }

        }

        $stmt = $pdo->prepare("
            UPDATE Book
            SET book_status = ?
            WHERE book_id = ?
        ");

        $stmt->execute([
            $newBookStatus,
            $record['book_id']
        ]);


        /*
        |--------------------------------------------------------------------------
        | Complete Transaction
        |--------------------------------------------------------------------------
        */

        $pdo->commit();


        /*
        |--------------------------------------------------------------------------
        | Success Message
        |--------------------------------------------------------------------------
        */

        if ($returnStatus === 'On-time') {

            setSuccess(
                'Return reviewed successfully. '
                . 'Status: On-time. No penalty required.'
            );

        } elseif ($returnStatus === 'Overdue') {

            setSuccess(
                'Return reviewed successfully. '
                . 'Overdue: ' . $overdueDays . ' days. '
                . 'Penalty: ' . formatCurrency($penaltyAmount)
            );

        } else {

            setSuccess(
                'Return reviewed successfully. '
                . 'Status: Damaged. '
                . 'Book Price: ' . formatCurrency($bookPrice) . '. '
                . 'Overdue Penalty: ' . formatCurrency($overduePenalty) . '. '
                . 'Total Compensation: ' . formatCurrency($penaltyAmount)
            );

        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Admin return review error: ' . $e->getMessage()
        );

        if ($e instanceof PDOException) {

            setError(
                'Database error. Unable to review this return.'
            );

        } else {

            setError($e->getMessage());

        }

    }

    redirect('admin_return_review.php');
}


/*
|--------------------------------------------------------------------------
| Retrieve Pending Return Records
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        r.return_id,
        r.return_date,
        r.return_status,

        l.loan_id,
        l.user_id,
        l.book_id,
        l.due_date,

        u.full_name,

        b.title,
        b.book_price

    FROM `Return` r

    INNER JOIN Loan l
        ON r.loan_id = l.loan_id

    INNER JOIN `User` u
        ON l.user_id = u.user_id

    INNER JOIN Book b
        ON l.book_id = b.book_id

    WHERE r.return_status = 'Pending'

    ORDER BY r.return_id ASC
");

$pendingReturns = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Calculate Summary
|--------------------------------------------------------------------------
*/

$totalPending = count($pendingReturns);


require_once 'includes/header.php';

?>

<div class="page-header">

    <h1>Return Book Review</h1>

    <p>
        Review returned books and update their final return status.
    </p>

</div>

<?php showMessage(); ?>


<div class="dashboard-grid">

    <div class="dashboard-card">

        <h3>Pending Returns</h3>

        <p class="dashboard-number">
            <?= e($totalPending) ?>
        </p>

    </div>

</div>


<section class="content-section">

    <h2>Pending Return Records</h2>

    <?php if (!empty($pendingReturns)): ?>

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>Return ID</th>
                        <th>Loan ID</th>
                        <th>User ID</th>
                        <th>Username</th>
                        <th>Book ID</th>
                        <th>Book Title</th>
                        <th>Book Price</th>
                        <th>Due Date</th>
                        <th>Return Date</th>
                        <th>Review Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($pendingReturns as $record): ?>

                        <?php

                        $returnDate = new DateTime($record['return_date']);
                        $dueDate = new DateTime($record['due_date']);

                        $previewOverdueDays = 0;

                        if ($returnDate > $dueDate) {

                            $previewOverdueDays = (int)
                                $dueDate->diff($returnDate)->days;

                        }

                        ?>

                        <tr>

                            <td>
                                <?= e($record['return_id']) ?>
                            </td>

                            <td>
                                <?= e($record['loan_id']) ?>
                            </td>

                            <td>
                                <?= e($record['user_id']) ?>
                            </td>

                            <td>
                                <?= e($record['full_name']) ?>
                            </td>

                            <td>
                                <?= e($record['book_id']) ?>
                            </td>

                            <td>
                                <?= e($record['title']) ?>
                            </td>

                            <td>
                                <?= e(
                                    formatCurrency(
                                        $record['book_price'] ?? 0
                                    )
                                ) ?>
                            </td>

                            <td>
                                <?= e(formatDate($record['due_date'])) ?>
                            </td>

                            <td>
                                <?= e(formatDate($record['return_date'])) ?>
                            </td>

                            <td>

                                <span class="status-badge">
                                    Pending
                                </span>

                                <?php if ($previewOverdueDays > 0): ?>

                                    <br>

                                    <small>
                                        <?= e($previewOverdueDays) ?>
                                        overdue days
                                    </small>

                                <?php endif; ?>

                            </td>

                            <td>

                                <form
                                    method="POST"
                                    action="admin_return_review.php"
                                    onsubmit="return confirm('Confirm this return review?');"
                                >

                                    <input
                                        type="hidden"
                                        name="return_id"
                                        value="<?= e($record['return_id']) ?>"
                                    >

                                    <div class="form-group">

                                        <select
                                            name="return_status"
                                            required
                                        >

                                            <option value="">
                                                Select Status
                                            </option>

                                            <option
                                                value="On-time"
                                                <?= $previewOverdueDays > 0 ? 'disabled' : '' ?>
                                            >
                                                On-time
                                            </option>

                                            <option
                                                value="Overdue"
                                                <?= $previewOverdueDays <= 0 ? 'disabled' : '' ?>
                                            >
                                                Overdue
                                            </option>

                                            <option value="Damaged">
                                                Damaged
                                            </option>

                                        </select>

                                    </div>

                                    <button
                                        type="submit"
                                        class="btn btn-primary"
                                    >
                                        Confirm Review
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p>
            There are no pending return records to review.
        </p>

    <?php endif; ?>

</section>


<section class="content-section">

    <h2>Compensation Rules</h2>

    <table>

        <thead>

            <tr>
                <th>Return Status</th>
                <th>Compensation</th>
            </tr>

        </thead>

        <tbody>

            <tr>
                <td>On-time</td>
                <td>No penalty</td>
            </tr>

            <tr>
                <td>Overdue</td>
                <td>RM1.00 × Overdue Days</td>
            </tr>

            <tr>
                <td>Damaged</td>
                <td>Book Price + Overdue Penalty (if applicable)</td>
            </tr>

        </tbody>

    </table>

</section>


<?php require_once 'includes/footer.php'; ?>
