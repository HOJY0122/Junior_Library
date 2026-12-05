
<?php

require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$user = currentUser();

$pageTitle = 'Loan Book';

// Get selected category.
$selectedCategory = trim($_GET['category'] ?? '');


/*
|--------------------------------------------------------------------------
| Borrow a Book
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['borrow_book'])
) {

    $book_id = trim($_POST['book_id'] ?? '');

    if ($book_id === '') {
        setError('Please select a book.');
        redirect('loan_book.php');
    }

    try {

        $pdo->beginTransaction();

        // Lock book record to prevent simultaneous borrowing.
        $bookStmt = $pdo->prepare("
            SELECT *
            FROM Book
            WHERE book_id = ?
            FOR UPDATE
        ");

        $bookStmt->execute([$book_id]);
        $book = $bookStmt->fetch(PDO::FETCH_ASSOC);

        if (!$book) {
            throw new Exception('Book not found.');
        }

        // Check total book quantity.
        $totalQuantity = (int) $book['book_quantity'];

        if ($totalQuantity <= 0) {
            throw new Exception('This book has no available stock.');
        }

        // Only Available and Borrowed books can be borrowed.
        if (!in_array($book['book_status'], ['Available', 'Borrowed'], true)) {
            throw new Exception('This book is currently unavailable.');
        }

        /*
        |--------------------------------------------------------------------------
        | Count Active Loans
        |--------------------------------------------------------------------------
        |
        | A book with a Pending return request is STILL considered borrowed.
        | Only Admin-approved returns are excluded from active loans.
        |
        */

        $activeStmt = $pdo->prepare("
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

        $activeStmt->execute([$book_id]);

        $borrowedQuantity = (int) $activeStmt->fetchColumn();

        // Calculate remaining stock.
        $availableQuantity = $totalQuantity - $borrowedQuantity;

        if ($availableQuantity <= 0) {
            throw new Exception(
                'All copies of this book have been borrowed.'
            );
        }

        // Set loan duration based on role.
        $loanDays = ($user['role'] === 'Student') ? 5 : 7;

        $loanDate = date('Y-m-d');

        $dueDate = date(
            'Y-m-d',
            strtotime("+$loanDays days")
        );

        // Generate unique Loan ID.
        do {

            $loan_id = 'L' . random_int(1000, 9999);

            $idStmt = $pdo->prepare("
                SELECT loan_id
                FROM Loan
                WHERE loan_id = ?
            ");

            $idStmt->execute([$loan_id]);

        } while ($idStmt->fetch());

        // Create loan record.
        $insertStmt = $pdo->prepare("
            INSERT INTO Loan
            (
                loan_id,
                book_id,
                user_id,
                loan_date,
                due_date
            )
            VALUES (?, ?, ?, ?, ?)
        ");

        $insertStmt->execute([
            $loan_id,
            $book_id,
            $user['user_id'],
            $loanDate,
            $dueDate
        ]);

        // Update borrowed quantity after inserting loan.
        $borrowedQuantity++;

        // Update Book status based on remaining stock.
        $newStatus = (
            $borrowedQuantity >= $totalQuantity
        ) ? 'Borrowed' : 'Available';

        $updateBook = $pdo->prepare("
            UPDATE Book
            SET book_status = ?
            WHERE book_id = ?
        ");

        $updateBook->execute([
            $newStatus,
            $book_id
        ]);

        $pdo->commit();

        setSuccess(
            "Book borrowed successfully. Due date: $dueDate. "
            . "Remaining copies: "
            . ($totalQuantity - $borrowedQuantity)
        );

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Book borrowing error: ' . $e->getMessage());

        setError('Unable to borrow this book. Please try again.');

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setError($e->getMessage());
    }

    redirect('loan_book.php');
}


/*
|--------------------------------------------------------------------------
| Retrieve Available Categories
|--------------------------------------------------------------------------
*/

$categoryStmt = $pdo->query("
    SELECT DISTINCT book_category
    FROM Book
    WHERE book_category IS NOT NULL
    AND book_category <> ''
    ORDER BY book_category ASC
");

$categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);


/*
|--------------------------------------------------------------------------
| Retrieve Books With Available Copies
|--------------------------------------------------------------------------
|
| Pending return requests are still counted as borrowed.
|
*/

$sql = "
    SELECT
        b.*,

        (
            SELECT COUNT(*)

            FROM Loan l

            LEFT JOIN `Return` r
                ON l.loan_id = r.loan_id

            WHERE l.book_id = b.book_id

            AND (
                r.return_id IS NULL
                OR r.return_status = 'Pending'
            )

        ) AS borrowed_quantity

    FROM Book b

    WHERE b.book_status IN ('Available', 'Borrowed')

    AND b.book_quantity > (

        SELECT COUNT(*)

        FROM Loan l

        LEFT JOIN `Return` r
            ON l.loan_id = r.loan_id

        WHERE l.book_id = b.book_id

        AND (
            r.return_id IS NULL
            OR r.return_status = 'Pending'
        )

    )
";

$params = [];

// Apply category filter.
if ($selectedCategory !== '') {

    $sql .= " AND b.book_category = ?";

    $params[] = $selectedCategory;
}

$sql .= " ORDER BY b.title ASC";

$bookStmt = $pdo->prepare($sql);

$bookStmt->execute($params);

$availableBooks = $bookStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Retrieve Current User's Loan History
|--------------------------------------------------------------------------
*/

$loanStmt = $pdo->prepare("
    SELECT
        l.loan_id,
        l.book_id,
        b.title,
        b.author,
        l.loan_date,
        l.due_date,
        r.return_date,
        r.return_status

    FROM Loan l

    INNER JOIN Book b
        ON l.book_id = b.book_id

    LEFT JOIN `Return` r
        ON l.loan_id = r.loan_id

    WHERE l.user_id = ?

    ORDER BY l.loan_id ASC
");

$loanStmt->execute([
    $user['user_id']
]);

$loans = $loanStmt->fetchAll(PDO::FETCH_ASSOC);


require_once 'includes/header.php';

?>

<div class="page-container">

    <h1 class="page-title">
        Loan Book
    </h1>

    <p class="page-description">
        Borrow available books and view your loan history.
    </p>

    <?php showMessage(); ?>


    <!-- Borrow Book -->

    <div class="dashboard-card">

        <h3>Borrow a Book</h3>

        <br>

        <!-- Category Filter -->

        <form method="GET" action="loan_book.php">

            <div class="form-group">

                <label for="category">
                    Filter by Book Category
                </label>

                <select
                    name="category"
                    id="category"
                    onchange="this.form.submit()"
                >

                    <option value="">
                        All Categories
                    </option>

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?= e($category) ?>"
                            <?= $selectedCategory === $category ? 'selected' : '' ?>
                        >
                            <?= e($category) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </form>


        <?php if (count($availableBooks) > 0): ?>

            <form method="POST" action="loan_book.php">

                <div class="form-group">

                    <label>Select Available Book</label>

                    <select name="book_id" required>

                        <option value="">
                            Select a book
                        </option>

                        <?php foreach ($availableBooks as $book): ?>

                            <?php

                            $availableQuantity =
                                (int) $book['book_quantity']
                                - (int) $book['borrowed_quantity'];

                            ?>

                            <option value="<?= e($book['book_id']) ?>">

                                <?= e($book['book_id']) ?>
                                -
                                <?= e($book['title']) ?>
                                (<?= $availableQuantity ?> available)

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button
                    type="submit"
                    name="borrow_book"
                    class="btn btn-success"
                >
                    Borrow Book
                </button>

            </form>

        <?php else: ?>

            <p>
                No available books in this category.
            </p>

        <?php endif; ?>

        <br>

        <p>
            Your loan duration:

            <strong>
                <?= $user['role'] === 'Student' ? '5 days' : '7 days' ?>
            </strong>
        </p>

    </div>


    <!-- Loan History -->

    <h2 style="margin-top:35px;color:#243b55;">
        My Loan History
    </h2>

    <div class="table-container">

        <table>

            <thead>

                <tr>
                    <th>Loan ID</th>
                    <th>Book ID</th>
                    <th>Book Title</th>
                    <th>Author</th>
                    <th>Loan Date</th>
                    <th>Due Date</th>
                    <th>Return / Request Date</th>
                    <th>Status</th>
                </tr>

            </thead>

            <tbody>

                <?php if (count($loans) > 0): ?>

                    <?php foreach ($loans as $loan): ?>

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
                                <?= e($loan['author']) ?>
                            </td>

                            <td>
                                <?= e(formatDate($loan['loan_date'])) ?>
                            </td>

                            <td>
                                <?= e(formatDate($loan['due_date'])) ?>
                            </td>

                            <td>
                                <?= e(formatDate($loan['return_date'])) ?>
                            </td>

                            <td>

                                <?php if ($loan['return_status'] === 'Pending'): ?>

                                    <span class="status-badge">
                                        Pending Review
                                    </span>

                                <?php elseif ($loan['return_status'] !== null): ?>

                                    <span class="status status-available">
                                        Returned
                                    </span>

                                <?php else: ?>

                                    <span class="status status-borrowed">
                                        On Borrowing
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="8" style="text-align:center;">
                            No loan records found.
                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>
