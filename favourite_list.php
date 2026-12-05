<?php

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

requireLogin();

$pageTitle = 'Favourite List';

$user = currentUser();

if (!$user || empty($user['user_id'])) {
    redirect('login.php');
}

$userId = $user['user_id'];

/*
|--------------------------------------------------------------------------
| Remove favourite book
|--------------------------------------------------------------------------
*/
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['remove_favourite'])
) {
    $favouriteId = trim($_POST['favourite_id'] ?? '');

    if ($favouriteId === '') {
        setError('Invalid favourite book.');
        redirect('favourite_list.php');
    }

    try {
        $deleteStmt = $pdo->prepare("
            DELETE FROM Favourite_List
            WHERE favourite_id = :favourite_id
            AND user_id = :user_id
        ");

        $deleteStmt->execute([
            ':favourite_id' => $favouriteId,
            ':user_id' => $userId
        ]);

        if ($deleteStmt->rowCount() > 0) {
            setSuccess('Book removed from your favourite list.');
        } else {
            setError('Unable to remove this favourite book.');
        }

    } catch (PDOException $exception) {
        setError('A database error occurred. Please try again.');
    }

    redirect('favourite_list.php');
}

/*
|--------------------------------------------------------------------------
| Retrieve favourite books
|--------------------------------------------------------------------------
*/
$sql = "
    SELECT
        f.favourite_id,
        b.book_id,
        b.title,
        b.author,
        b.book_status
    FROM Favourite_List f
    INNER JOIN Book b
        ON f.book_id = b.book_id
    WHERE f.user_id = :user_id
    ORDER BY f.favourite_id ASC
";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    ':user_id' => $userId
]);

$favourites = $stmt->fetchAll();

require_once 'includes/header.php';

?>

<div class="main-content">

    <h1 class="page-title">Favourite List</h1>

    <p class="page-description">
        View and manage your favourite books.
    </p>

    <?php showMessage(); ?>

    <div class="table-container">

        <table>

            <thead>
                <tr>
                    <th>Book ID</th>
                    <th>Book Title</th>
                    <th>Author</th>
                    <th>Book Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!empty($favourites)): ?>

                    <?php foreach ($favourites as $book): ?>

                        <tr>

                            <td>
                                <?= e($book['book_id']) ?>
                            </td>

                            <td>
                                <?= e($book['title']) ?>
                            </td>

                            <td>
                                <?= e($book['author']) ?>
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

                                <form
                                    method="POST"
                                    action="favourite_list.php"
                                    data-confirm="Are you sure you want to remove this book from your favourite list?" data-confirm-title="Remove Favourite" data-confirm-ok="Remove" data-confirm-danger
                                >

                                    <?= csrfField() ?>

                                    <input
                                        type="hidden"
                                        name="favourite_id"
                                        value="<?= e($book['favourite_id']) ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="remove_favourite"
                                        class="btn btn-danger"
                                    >
                                        Remove
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" style="text-align: center;">

                            Your favourite list is empty.

                            <br><br>

                            <a href="books.php" class="btn btn-primary">
                                Browse Books
                            </a>

                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php require_once 'includes/footer.php'; ?>