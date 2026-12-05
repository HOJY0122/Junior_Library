
<?php

require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$pageTitle = 'Books';

$user = currentUser();


// Add book to favourite list
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['add_favourite'])
) {

    $book_id = trim($_POST['book_id'] ?? '');

    // Check whether book exists
    $bookCheck = $pdo->prepare("
        SELECT book_id
        FROM Book
        WHERE book_id = :book_id
    ");

    $bookCheck->execute([
        ':book_id' => $book_id
    ]);

    if (!$bookCheck->fetch()) {

        setError('Book not found.');

    } else {

        // Check duplicate favourite
        $checkFavourite = $pdo->prepare("
            SELECT favourite_id
            FROM Favourite_List
            WHERE user_id = :user_id
            AND book_id = :book_id
        ");

        $checkFavourite->execute([
            ':user_id' => $user['user_id'],
            ':book_id' => $book_id
        ]);

        if ($checkFavourite->fetch()) {

            setError('This book is already in your favourite list.');

        } else {

            // Generate a unique 5-character favourite ID
            do {

                $favourite_id = 'F' . random_int(1000, 9999);

                $idCheck = $pdo->prepare("
                    SELECT favourite_id
                    FROM Favourite_List
                    WHERE favourite_id = :id
                ");

                $idCheck->execute([
                    ':id' => $favourite_id
                ]);

            } while ($idCheck->fetch());

            $insertFavourite = $pdo->prepare("
                INSERT INTO Favourite_List
                (
                    favourite_id,
                    user_id,
                    book_id
                )
                VALUES
                (
                    :favourite_id,
                    :user_id,
                    :book_id
                )
            ");

            $insertFavourite->execute([
                ':favourite_id' => $favourite_id,
                ':user_id' => $user['user_id'],
                ':book_id' => $book_id
            ]);

            setSuccess('Book added to your favourite list.');

        }
    }

    redirect('books.php');
}


// Search books
$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $sql = "
        SELECT *
        FROM Book
        WHERE book_id LIKE :search
        OR book_category LIKE :search
        OR title LIKE :search
        OR author LIKE :search
        OR book_isbn LIKE :search
        ORDER BY book_id ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':search' => '%' . $search . '%'
    ]);

} else {

    $stmt = $pdo->query("
        SELECT *
        FROM Book
        ORDER BY book_id ASC
    ");

}

$books = $stmt->fetchAll(PDO::FETCH_ASSOC);


require_once 'includes/header.php';

?>

<div class="page-container">

    <h1 class="page-title">
        Book Listing
    </h1>

    <p class="page-description">
        Browse and search books available in the library.
    </p>

    <?php showMessage(); ?>


    <!-- Search Form -->

    <form method="GET" action="books.php" class="search-form">

        <input
            type="text"
            name="search"
            placeholder="Search by Book ID, Category, Title, Author or ISBN"
            value="<?= e($search) ?>"
        >

        <button type="submit" class="btn btn-primary">
            Search
        </button>

        <a href="books.php" class="btn btn-warning">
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
                    <th>ISBN Number</th>
                    <th>Book Price</th>
                    <th>Description</th>
                    <th>Book Status</th>
                    <th>Action</th>
                </tr>

            </thead>

            <tbody>

                <?php if (count($books) > 0): ?>

                    <?php foreach ($books as $book): ?>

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
                                <?= e($book['book_isbn'] ?? 'N/A') ?>
                            </td>

                            <td>
                                <?= e(
                                    $book['book_price'] !== null
                                        ? formatCurrency($book['book_price'])
                                        : 'N/A'
                                ) ?>
                            </td>

                            <td>
                                <?= e($book['book_description'] ?? '') ?>
                            </td>

                            <td>

                                <?php if ($book['book_status'] === 'Available'): ?>

                                    <span class="status status-available">
                                        Available
                                    </span>

                                <?php elseif ($book['book_status'] === 'Borrowed'): ?>

                                    <span class="status status-borrowed">
                                        Borrowed
                                    </span>

                                <?php else: ?>

                                    <span class="status status-unavailable">
                                        <?= e($book['book_status']) ?>
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <form method="POST" action="books.php">

                                    <input
                                        type="hidden"
                                        name="book_id"
                                        value="<?= e($book['book_id']) ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="add_favourite"
                                        class="btn btn-primary"
                                    >
                                        Add Favourite
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="9" style="text-align:center;">
                            No books found.
                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>