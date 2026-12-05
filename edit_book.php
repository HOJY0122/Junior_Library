<?php

require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$user = currentUser();

if ($user['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'Edit Book';


// Get Book ID.
$bookId = trim($_GET['id'] ?? '');

if ($bookId === '') {
    setError('Invalid Book ID.');
    redirect('book_management.php');
}


// Retrieve book details.
$stmt = $pdo->prepare("
    SELECT *
    FROM Book
    WHERE book_id = ?
");

$stmt->execute([$bookId]);

$book = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$book) {
    setError('Book not found.');
    redirect('book_management.php');
}


/*
|--------------------------------------------------------------------------
| Count Active Book Loans
|--------------------------------------------------------------------------
*/

// A loan is still active when:
// 1. No Return record exists.
// 2. Return record exists but its status is Pending.
//
// Only Admin-confirmed returns are excluded.

function getActiveBookLoans($pdo, $bookId)
{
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

    $stmt->execute([$bookId]);

    return (int) $stmt->fetchColumn();
}


/*
|--------------------------------------------------------------------------
| Update Book Details
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $category = trim($_POST['book_category'] ?? '');
    $title = trim($_POST['title'] ?? '');
    $author = trim($_POST['author'] ?? '');
    $isbn = trim($_POST['book_isbn'] ?? '');
    $priceInput = trim($_POST['book_price'] ?? '');
    $description = trim($_POST['book_description'] ?? '');

    $quantity = filter_var(
        $_POST['book_quantity'] ?? null,
        FILTER_VALIDATE_INT
    );

    $requestedStatus = $_POST['book_status'] ?? '';

    $allowedStatus = [
        'Available',
        'Borrowed',
        'Lost',
        'Under Repair'
    ];

    $price = null;


    /*
    |--------------------------------------------------------------------------
    | Validate Price
    |--------------------------------------------------------------------------
    */

    if ($priceInput !== '') {

        if (
            !is_numeric($priceInput) ||
            (float) $priceInput < 0
        ) {

            setError('Please enter a valid book price.');

        } else {

            $price = number_format(
                (float) $priceInput,
                2,
                '.',
                ''
            );

        }
    }


    /*
    |--------------------------------------------------------------------------
    | Validate Book Details
    |--------------------------------------------------------------------------
    */

    if (
        $category === '' ||
        strlen($category) > 255 ||

        $title === '' ||
        strlen($title) > 255 ||

        $author === '' ||
        strlen($author) > 255 ||

        strlen($isbn) > 17 ||

        strlen($description) > 255 ||

        $quantity === false ||
        $quantity === null ||
        $quantity < 1 ||

        !in_array(
            $requestedStatus,
            $allowedStatus,
            true
        ) ||

        ($priceInput !== '' && $price === null)
    ) {

        setError('Please enter valid book details and quantity.');

    } else {

        try {

            $pdo->beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Lock Book Record
            |--------------------------------------------------------------------------
            */

            $lockStmt = $pdo->prepare("
                SELECT *
                FROM Book
                WHERE book_id = ?
                FOR UPDATE
            ");

            $lockStmt->execute([$bookId]);

            $currentBook = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$currentBook) {

                throw new Exception('Book not found.');

            }


            /*
            |--------------------------------------------------------------------------
            | Count Active Loans
            |--------------------------------------------------------------------------
            */

            $activeQuantity = getActiveBookLoans(
                $pdo,
                $bookId
            );


            /*
            |--------------------------------------------------------------------------
            | Validate Quantity
            |--------------------------------------------------------------------------
            */

            // Total quantity cannot be lower than active loans.
            if ($quantity < $activeQuantity) {

                throw new Exception(
                    "Total quantity cannot be lower than the number of borrowed copies ({$activeQuantity})."
                );

            }


            /*
            |--------------------------------------------------------------------------
            | Validate Book Status
            |--------------------------------------------------------------------------
            */

            // Cannot mark the entire book record Lost or Under Repair
            // while there are active loans.

            if (
                $activeQuantity > 0 &&
                in_array(
                    $requestedStatus,
                    ['Lost', 'Under Repair'],
                    true
                )
            ) {

                throw new Exception(
                    'Cannot set this book to Lost or Under Repair while copies are currently borrowed.'
                );

            }


            /*
            |--------------------------------------------------------------------------
            | Automatically Calculate Normal Status
            |--------------------------------------------------------------------------
            */

            if (
                in_array(
                    $requestedStatus,
                    ['Available', 'Borrowed'],
                    true
                )
            ) {

                $newStatus = (
                    $activeQuantity >= $quantity
                ) ? 'Borrowed' : 'Available';

            } else {

                $newStatus = $requestedStatus;

            }


            /*
            |--------------------------------------------------------------------------
            | Update Book Details
            |--------------------------------------------------------------------------
            */

            $updateStmt = $pdo->prepare("
                UPDATE Book

                SET
                    book_category = ?,
                    title = ?,
                    author = ?,
                    book_isbn = ?,
                    book_price = ?,
                    book_description = ?,
                    book_quantity = ?,
                    book_status = ?

                WHERE book_id = ?
            ");

            $updateStmt->execute([

                $category,
                $title,
                $author,

                $isbn !== '' ? $isbn : null,

                $price,

                $description,

                $quantity,

                $newStatus,

                $bookId

            ]);


            $pdo->commit();

            setSuccess('Book updated successfully.');

            redirect('book_management.php');


        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Edit book database error: ' . $e->getMessage()
            );

            setError(
                'Unable to update book. Please try again.'
            );


        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            setError($e->getMessage());

        }
    }


    /*
    |--------------------------------------------------------------------------
    | Keep Submitted Values Visible
    |--------------------------------------------------------------------------
    */

    $book['book_category'] = $category;
    $book['title'] = $title;
    $book['author'] = $author;
    $book['book_isbn'] = $isbn;
    $book['book_price'] = $priceInput;
    $book['book_description'] = $description;

    if ($quantity !== false && $quantity !== null) {
        $book['book_quantity'] = $quantity;
    }

    $book['book_status'] = $requestedStatus;

}


/*
|--------------------------------------------------------------------------
| Refresh Borrowed and Available Quantity
|--------------------------------------------------------------------------
*/

$borrowedQuantity = getActiveBookLoans(
    $pdo,
    $bookId
);

$totalQuantity = (int) $book['book_quantity'];

$availableQuantity = max(
    0,
    $totalQuantity - $borrowedQuantity
);


require_once 'includes/header.php';

?>

<div class="page-container">

    <h1 class="page-title">
        Edit Book
    </h1>

    <p class="page-description">
        Update book information and inventory quantity.
    </p>

    <?php showMessage(); ?>

    <div class="dashboard-card">

        <form method="POST" action="">

            <?= csrfField() ?>

            <div class="form-group">

                <label>Book ID</label>

                <input
                    type="text"
                    value="<?= e($book['book_id']) ?>"
                    readonly
                >

            </div>


            <div class="form-group">

                <label for="book_category">Book Category</label>

                <input
                    type="text"
                    id="book_category"
                    name="book_category"
                    maxlength="255"
                    value="<?= e($book['book_category'] ?? '') ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label for="title">Book Title</label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    maxlength="255"
                    value="<?= e($book['title']) ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label for="author">Author</label>

                <input
                    type="text"
                    id="author"
                    name="author"
                    maxlength="255"
                    value="<?= e($book['author']) ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label for="book_isbn">ISBN Number</label>

                <input
                    type="text"
                    id="book_isbn"
                    name="book_isbn"
                    maxlength="17"
                    value="<?= e($book['book_isbn'] ?? '') ?>"
                >

            </div>


            <div class="form-group">

                <label for="book_price">Price (RM)</label>

                <input
                    type="number"
                    id="book_price"
                    name="book_price"
                    min="0"
                    step="0.01"
                    value="<?= e($book['book_price'] ?? '') ?>"
                >

            </div>


            <div class="form-group">

                <label for="book_description">
                    Book Description
                </label>

                <textarea
                    id="book_description"
                    name="book_description"
                    rows="4"
                    maxlength="255"
                ><?= e($book['book_description'] ?? '') ?></textarea>

            </div>


            <div class="form-group">

                <label for="book_quantity">
                    Total Quantity
                </label>

                <input
                    type="number"
                    id="book_quantity"
                    name="book_quantity"
                    min="<?= max(1, $borrowedQuantity) ?>"
                    value="<?= e($book['book_quantity']) ?>"
                    required
                >

                <small>
                    You currently have <?= $borrowedQuantity ?> borrowed copies.
                    Total quantity cannot be lower than this number.
                </small>

            </div>


            <div class="form-group">

                <label>Borrowed Quantity</label>

                <input
                    type="text"
                    value="<?= $borrowedQuantity ?>"
                    readonly
                >

            </div>


            <div class="form-group">

                <label>Available Quantity</label>

                <input
                    type="text"
                    value="<?= $availableQuantity ?>"
                    readonly
                >

            </div>


            <div class="form-group">

                <label for="book_status">
                    Book Status
                </label>

                <select
                    id="book_status"
                    name="book_status"
                    required
                >

                    <?php

                    $statuses = [
                        'Available',
                        'Borrowed',
                        'Lost',
                        'Under Repair'
                    ];

                    ?>

                    <?php foreach ($statuses as $status): ?>

                        <option
                            value="<?= e($status) ?>"
                            <?= $book['book_status'] === $status ? 'selected' : '' ?>
                        >
                            <?= e($status) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <small>
                    Available or Borrowed status is automatically
                    determined by the current stock and active loans.
                </small>

            </div>


            <button
                type="submit"
                class="btn btn-success"
            >
                Update Book
            </button>


            <a
                href="book_management.php"
                class="btn btn-warning"
            >
                Cancel
            </a>

        </form>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>
