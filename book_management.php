<?php

require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$user = currentUser();

if ($user['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'Book Management';


/*
|--------------------------------------------------------------------------
| Delete Book
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['delete_book'])
) {

    $bookId = trim($_POST['book_id'] ?? '');

    try {

        // Check active loans, including Pending return requests.
        $checkLoan = $pdo->prepare("
            SELECT l.loan_id
            FROM Loan l

            LEFT JOIN `Return` r
                ON l.loan_id = r.loan_id

            WHERE l.book_id = ?

            AND (
                r.return_id IS NULL
                OR r.return_status = 'Pending'
            )

            LIMIT 1
        ");

        $checkLoan->execute([$bookId]);

        if ($checkLoan->fetch()) {

            setError(
                'Cannot delete a book that is currently borrowed or awaiting return review.'
            );

        } else {

            $deleteStmt = $pdo->prepare("
                DELETE FROM Book
                WHERE book_id = ?
            ");

            $deleteStmt->execute([$bookId]);

            if ($deleteStmt->rowCount() > 0) {

                setSuccess('Book deleted successfully.');

            } else {

                setError('Book not found.');

            }
        }

    } catch (PDOException $e) {

        error_log('Delete book error: ' . $e->getMessage());

        setError(
            'Unable to delete this book because it has related records.'
        );

    }

    redirect('book_management.php');
}


/*
|--------------------------------------------------------------------------
| Add Book / Add More Copies
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['add_book'])
) {

    $bookId = trim($_POST['book_id'] ?? '');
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

    $price = null;

    if ($priceInput !== '') {

        if (
            !is_numeric($priceInput) ||
            (float)$priceInput < 0
        ) {

            setError('Please enter a valid book price.');
            redirect('book_management.php');

        }

        $price = number_format(
            (float)$priceInput,
            2,
            '.',
            ''
        );
    }


    // Validate book details.
    if (
        $bookId === '' ||
        strlen($bookId) > 5 ||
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
        $quantity < 1
    ) {

        setError(
            'Please enter valid book details and a quantity of at least 1.'
        );

    } else {

        try {

            $pdo->beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Check Existing Book ID
            |--------------------------------------------------------------------------
            */

            $checkBook = $pdo->prepare("
                SELECT *
                FROM Book
                WHERE book_id = ?
                FOR UPDATE
            ");

            $checkBook->execute([$bookId]);

            $existingBook = $checkBook->fetch(PDO::FETCH_ASSOC);


            if ($existingBook) {

                /*
                |--------------------------------------------------------------------------
                | Existing Book: Check Details
                |--------------------------------------------------------------------------
                */

                $existingPrice = $existingBook['book_price'];

                $samePrice = (
                    ($existingPrice === null && $price === null) ||
                    (
                        $existingPrice !== null &&
                        $price !== null &&
                        number_format(
                            (float)$existingPrice,
                            2,
                            '.',
                            ''
                        ) === $price
                    )
                );

                if (
                    strcasecmp(
                        trim($existingBook['book_category']),
                        $category
                    ) !== 0 ||

                    strcasecmp(
                        trim($existingBook['title']),
                        $title
                    ) !== 0 ||

                    strcasecmp(
                        trim($existingBook['author']),
                        $author
                    ) !== 0 ||

                    trim($existingBook['book_isbn'] ?? '') !== $isbn ||

                    !$samePrice
                ) {

                    throw new Exception(
                        'This Book ID already belongs to a different book or has different details. Please check the Book ID, category, title, author, ISBN and price.'
                    );

                }


                /*
                |--------------------------------------------------------------------------
                | Count Active Loans
                |--------------------------------------------------------------------------
                */

                // Pending return requests are still counted as borrowed.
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

                $activeStmt->execute([$bookId]);

                $borrowedQuantity = (int) $activeStmt->fetchColumn();


                /*
                |--------------------------------------------------------------------------
                | Add More Copies
                |--------------------------------------------------------------------------
                */

                $newQuantity =
                    (int) $existingBook['book_quantity'] + $quantity;


                /*
                |--------------------------------------------------------------------------
                | Update Book Status
                |--------------------------------------------------------------------------
                */

                // Keep special statuses unchanged.
                if (
                    in_array(
                        $existingBook['book_status'],
                        ['Available', 'Borrowed'],
                        true
                    )
                ) {

                    $newStatus = (
                        $borrowedQuantity >= $newQuantity
                    ) ? 'Borrowed' : 'Available';

                } else {

                    $newStatus = $existingBook['book_status'];

                }


                /*
                |--------------------------------------------------------------------------
                | Update Existing Book
                |--------------------------------------------------------------------------
                */

                $updateStmt = $pdo->prepare("
                    UPDATE Book
                    SET
                        book_quantity = ?,
                        book_status = ?
                    WHERE book_id = ?
                ");

                $updateStmt->execute([
                    $newQuantity,
                    $newStatus,
                    $bookId
                ]);

                $pdo->commit();

                setSuccess(
                    "Existing book updated successfully. "
                    . "Added {$quantity} copies. "
                    . "New total quantity: {$newQuantity}."
                );

            } else {

                /*
                |--------------------------------------------------------------------------
                | Insert New Book
                |--------------------------------------------------------------------------
                */

                $insertStmt = $pdo->prepare("
                    INSERT INTO Book
                    (
                        book_id,
                        book_category,
                        title,
                        author,
                        book_price,
                        book_isbn,
                        book_status,
                        book_description,
                        book_quantity
                    )

                    VALUES (?, ?, ?, ?, ?, ?, 'Available', ?, ?)
                ");

                $insertStmt->execute([
                    $bookId,
                    $category,
                    $title,
                    $author,
                    $price,
                    $isbn !== '' ? $isbn : null,
                    $description,
                    $quantity
                ]);

                $pdo->commit();

                setSuccess(
                    "New book added successfully. Total quantity: {$quantity}."
                );

            }

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Add book database error: ' . $e->getMessage()
            );

            setError(
                'Unable to add or update book. Please try again.'
            );

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            setError($e->getMessage());

        }
    }

    redirect('book_management.php');
}


/*
|--------------------------------------------------------------------------
| Search Books
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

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
";


if ($search !== '') {

    $sql .= "
        WHERE b.book_id LIKE :search
        OR b.book_category LIKE :search
        OR b.title LIKE :search
        OR b.author LIKE :search
        OR b.book_isbn LIKE :search
    ";

}

$sql .= " ORDER BY b.book_id ASC";

$stmt = $pdo->prepare($sql);

if ($search !== '') {

    $stmt->execute([
        ':search' => '%' . $search . '%'
    ]);

} else {

    $stmt->execute();

}

$books = $stmt->fetchAll(PDO::FETCH_ASSOC);


require_once 'includes/header.php';

?>

<div class="page-container">

    <h1 class="page-title">
        Book Management
    </h1>

    <p class="page-description">
        Add, search and manage library books and their quantities.
    </p>

    <?php showMessage(); ?>


    <!-- Add Book Form -->

    <div class="dashboard-card">

        <h3>Add New Book / Add More Copies</h3>

        <p>
            If the Book ID already exists, enter the same book details
            and the number of additional copies you want to add.
        </p>

        <br>

        <form method="POST" action="book_management.php">

            <?= csrfField() ?>

            <div class="form-group">

                <label for="book_id">Book ID</label>

                <input
                    type="text"
                    id="book_id"
                    name="book_id"
                    maxlength="5"
                    required
                >

            </div>


            <div class="form-group">

                <label for="book_category">Book Category</label>

                <input
                    type="text"
                    id="book_category"
                    name="book_category"
                    maxlength="255"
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
                >

            </div>


            <div class="form-group">

                <label for="book_price">Book Price (RM)</label>

                <input
                    type="number"
                    id="book_price"
                    name="book_price"
                    min="0"
                    step="0.01"
                >

            </div>


            <div class="form-group">

                <label for="book_description">Book Description</label>

                <textarea
                    id="book_description"
                    name="book_description"
                    rows="3"
                    maxlength="255"
                ></textarea>

            </div>


            <div class="form-group">

                <label for="book_quantity">
                    Quantity to Add
                </label>

                <input
                    type="number"
                    id="book_quantity"
                    name="book_quantity"
                    min="1"
                    value="1"
                    required
                >

                <small>
                    For an existing Book ID, this number will be added
                    to its current total quantity.
                </small>

            </div>


            <button
                type="submit"
                name="add_book"
                class="btn btn-success"
            >
                Add Book / Add Quantity
            </button>

        </form>

    </div>


    <!-- Search -->

    <h2 style="margin-top:30px;color:#243b55;">
        Book Records
    </h2>

    <br>

    <form method="GET" action="book_management.php" class="search-form">

        <input
            type="text"
            name="search"
            placeholder="Search Book ID, Category, Title, Author or ISBN"
            value="<?= e($search) ?>"
        >

        <button type="submit" class="btn btn-primary">
            Search
        </button>

        <a href="book_management.php" class="btn btn-warning">
            Reset
        </a>

    </form>


    <!-- Book Table -->

    <div class="table-container">

        <table>

            <thead>

                <tr>
                    <th>Book ID</th>
                    <th>Category</th>
                    <th>Book Title</th>
                    <th>Author</th>
                    <th>ISBN</th>
                    <th>Price (RM)</th>
                    <th>Total Quantity</th>
                    <th>Borrowed</th>
                    <th>Available</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>

            </thead>

            <tbody>

                <?php if (count($books) > 0): ?>

                    <?php foreach ($books as $book): ?>

                        <?php

                        $totalQuantity = (int) $book['book_quantity'];

                        $borrowedQuantity = (int) $book['borrowed_quantity'];

                        $availableQuantity = max(
                            0,
                            $totalQuantity - $borrowedQuantity
                        );

                        ?>

                        <tr>

                            <td>
                                <?= e($book['book_id']) ?>
                            </td>

                            <td>
                                <?= e($book['book_category']) ?>
                            </td>

                            <td>
                                <?= e($book['title']) ?>
                            </td>

                            <td>
                                <?= e($book['author']) ?>
                            </td>

                            <td>
                                <?= e($book['book_isbn'] ?? '') ?>
                            </td>

                            <td>
                                <?= $book['book_price'] !== null
                                    ? number_format(
                                        (float)$book['book_price'],
                                        2
                                    )
                                    : '-' ?>
                            </td>

                            <td>
                                <?= e($totalQuantity) ?>
                            </td>

                            <td>
                                <?= e($borrowedQuantity) ?>
                            </td>

                            <td>
                                <?= e($availableQuantity) ?>
                            </td>

                            <td>
                                <?= e($book['book_status']) ?>
                            </td>

                            <td>

                                <a
                                    href="edit_book.php?id=<?= urlencode($book['book_id']) ?>"
                                    class="btn btn-primary"
                                >
                                    Edit
                                </a>


                                <form
                                    method="POST"
                                    action="book_management.php"
                                    style="display:inline;"
                                    data-confirm="Are you sure you want to delete this book? This cannot be undone." data-confirm-title="Delete Book" data-confirm-ok="Delete" data-confirm-danger
                                >

                                    <?= csrfField() ?>

                                    <input
                                        type="hidden"
                                        name="book_id"
                                        value="<?= e($book['book_id']) ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="delete_book"
                                        class="btn btn-danger"
                                    >
                                        Delete
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="11" style="text-align:center;">
                            No books found.
                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>
