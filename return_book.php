
<?php

require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$pageTitle = 'Return Book';


/*
|--------------------------------------------------------------------------
| Generate Return ID
|--------------------------------------------------------------------------
*/

function generateReturnId($pdo)
{
    do {

        $id = 'R' . random_int(1000, 9999);

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `Return`
            WHERE return_id = ?
        ");

        $stmt->execute([$id]);

    } while ($stmt->fetchColumn() > 0);

    return $id;
}


/*
|--------------------------------------------------------------------------
| Process Book Return Request
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $loanId = trim($_POST['loan_id'] ?? '');
    $userId = $_SESSION['user_id'];

    if ($loanId === '') {

        setError('Invalid loan record.');
        redirect('return_book.php');
    }

    try {

        $pdo->beginTransaction();

        /*
        |--------------------------------------------------------------------------
        | Find Current User's Loan
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                l.*,
                b.book_id,
                b.title,
                b.book_status,
                b.book_quantity

            FROM Loan l

            INNER JOIN Book b
                ON l.book_id = b.book_id

            WHERE l.loan_id = ?
            AND l.user_id = ?

            FOR UPDATE
        ");

        $stmt->execute([
            $loanId,
            $userId
        ]);

        $loan = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$loan) {
            throw new Exception('Loan record not found.');
        }


        /*
        |--------------------------------------------------------------------------
        | Check Existing Return Request
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT return_id
            FROM `Return`
            WHERE loan_id = ?
        ");

        $stmt->execute([$loanId]);

        if ($stmt->fetch()) {
            throw new Exception(
                'This book already has a return request.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Generate Return ID
        |--------------------------------------------------------------------------
        */

        $returnId = generateReturnId($pdo);


        /*
        |--------------------------------------------------------------------------
        | Submit Return Request
        |--------------------------------------------------------------------------
        |
        | Student / Staff can only submit a return request.
        | Admin must inspect and confirm the returned book.
        |
        | Do not calculate penalty here.
        | Do not create Penalty record here.
        | Do not update Book status here.
        |
        */

        $stmt = $pdo->prepare("
            INSERT INTO `Return`
            (
                return_id,
                loan_id,
                return_date,
                return_status
            )
            VALUES (?, ?, ?, 'Pending')
        ");

        $stmt->execute([
            $returnId,
            $loanId,
            date('Y-m-d')
        ]);


        /*
        |--------------------------------------------------------------------------
        | Complete Transaction
        |--------------------------------------------------------------------------
        */

        $pdo->commit();

        setSuccess(
            'Return request submitted successfully. '
            . 'Your return status is Pending. '
            . 'Please wait for Admin to inspect and confirm your return.'
        );

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Book return database error: ' . $e->getMessage()
        );

        setError(
            'Unable to submit return request. Please try again.'
        );

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setError($e->getMessage());
    }

    redirect('return_book.php');
}


/*
|--------------------------------------------------------------------------
| Get Current User's Active Loans
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        l.loan_id,
        l.book_id,
        l.loan_date,
        l.due_date,
        b.title,
        b.author,
        b.book_status

    FROM Loan l

    INNER JOIN Book b
        ON l.book_id = b.book_id

    LEFT JOIN `Return` r
        ON l.loan_id = r.loan_id

    WHERE l.user_id = ?
    AND r.return_id IS NULL

    ORDER BY l.loan_id ASC
");

$stmt->execute([
    $_SESSION['user_id']
]);

$activeLoans = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Get Return History and Penalty Details
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        r.return_id,
        r.return_date,
        r.return_status,
        l.loan_id,
        l.book_id,
        b.title,
        l.due_date,
        p.penalty_id,
        p.overdue_days,
        p.penalty_amount,
        p.penalty_status,
        p.payment_date

    FROM `Return` r

    INNER JOIN Loan l
        ON r.loan_id = l.loan_id

    INNER JOIN Book b
        ON l.book_id = b.book_id

    LEFT JOIN Penalty p
        ON r.return_id = p.return_id

    WHERE l.user_id = ?

    ORDER BY r.return_id ASC
");

$stmt->execute([
    $_SESSION['user_id']
]);

$returnHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);


require_once 'includes/header.php';

?>

<div class="page-header">

    <h1>Return Book Request</h1>

    <p>
        Submit your book return request.
        Admin will inspect and confirm the returned book.
    </p>

</div>

<?php showMessage(); ?>


<section class="content-section">

    <h2>Books Currently Borrowed</h2>

    <p>
        Select a borrowed book to submit a return request.
        Your request will remain Pending until Admin reviews it.
    </p>

    <?php if (count($activeLoans) > 0): ?>

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>Loan ID</th>
                        <th>Book ID</th>
                        <th>Book Title</th>
                        <th>Loan Date</th>
                        <th>Due Date</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($activeLoans as $loan): ?>

                        <tr>

                            <td>
                                <?= e($loan['loan_id']) ?>
                            </td>

                            <td>
                                <?= e($loan['book_id']) ?>
                            </td>

                            <td>
                                <?= e($loan['title']) ?>
                            </td>

                            <td>
                                <?= e(formatDate($loan['loan_date'])) ?>
                            </td>

                            <td>
                                <?= e(formatDate($loan['due_date'])) ?>
                            </td>

                            <td>

                                <form
                                    method="POST"
                                    action="return_book.php"
                                    onsubmit="return confirm('Submit this book return request for Admin review?');"
                                >

                                    <input
                                        type="hidden"
                                        name="loan_id"
                                        value="<?= e($loan['loan_id']) ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="btn btn-primary"
                                    >
                                        Submit Return Request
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
            You currently have no books available for return request.
        </p>

    <?php endif; ?>

</section>


<section class="content-section">

    <h2>Return History</h2>

    <?php if (count($returnHistory) > 0): ?>

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>Return ID</th>
                        <th>Book ID</th>
                        <th>Book Title</th>
                        <th>Return Date</th>
                        <th>Return Status</th>
                        <th>Overdue Days</th>
                        <th>Penalty Amount</th>
                        <th>Payment Status</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($returnHistory as $record): ?>

                        <tr>

                            <td>
                                <?= e($record['return_id']) ?>
                            </td>

                            <td>
                                <?= e($record['book_id']) ?>
                            </td>

                            <td>
                                <?= e($record['title']) ?>
                            </td>

                            <td>
                                <?= e(formatDate($record['return_date'])) ?>
                            </td>

                            <td>

                                <?php if (
                                    ($record['return_status'] ?? 'Pending') === 'Pending'
                                ): ?>

                                    <span class="status-badge">
                                        Pending
                                    </span>

                                <?php else: ?>

                                    <?= e($record['return_status']) ?>

                                <?php endif; ?>

                            </td>

                            <td>
                                <?= e($record['overdue_days'] ?? 0) ?>
                            </td>

                            <td>
                                <?= e(
                                    formatCurrency(
                                        $record['penalty_amount'] ?? 0
                                    )
                                ) ?>
                            </td>

                            <td>

                                <?php if (
                                    ($record['return_status'] ?? 'Pending') === 'Pending'
                                ): ?>

                                    <span class="status-badge">
                                        Pending Review
                                    </span>

                                <?php elseif ($record['penalty_id'] === null): ?>

                                    <span class="status-badge">
                                        No Penalty
                                    </span>

                                <?php elseif ($record['penalty_status'] === 'Paid'): ?>

                                    <span class="status-badge status-available">
                                        Paid
                                    </span>

                                <?php else: ?>

                                    <span class="status-badge status-unavailable">
                                        Unpaid
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p>No return history available.</p>

    <?php endif; ?>

</section>


<?php require_once 'includes/footer.php'; ?>