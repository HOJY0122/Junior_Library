<?php
require_once __DIR__ . '/config/database.php';

$email = 'admin@library.local';
$username = 'LibraryAdmin';
$password = 'Admin@12345';
$role = 'Admin';

try {
    $pdo->beginTransaction();

    $check = $pdo->prepare("
        SELECT user_id
        FROM `User`
        WHERE email = ?
        LIMIT 1
    ");
    $check->execute([$email]);
    $existing = $check->fetch();

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    if ($existing) {
        // Update existing account
        $stmt = $pdo->prepare("
            UPDATE `User`
            SET full_name = ?,
                password = ?,
                role = 'Admin',
                account_status = 'Active',
                verified_status = 1
            WHERE user_id = ?
        ");

        $stmt->execute([
            $username,
            $hashedPassword,
            $existing['user_id']
        ]);

        $message = "Existing account updated successfully.";

    } else {
        // Generate a new 7-digit User ID
        $maxStmt = $pdo->query("
            SELECT MAX(user_id) AS max_id
            FROM `User`
        ");

        $maxId = (int)$maxStmt->fetch()['max_id'];
        $newId = max(1000000, $maxId + 1);

        if ($newId > 9999999) {
            throw new Exception("No available 7-digit User ID.");
        }

        $stmt = $pdo->prepare("
            INSERT INTO `User`
            (
                user_id,
                email,
                full_name,
                password,
                role,
                account_status,
                verified_status
            )
            VALUES (?, ?, ?, ?, 'Admin', 'Active', 1)
        ");

        $stmt->execute([
            $newId,
            $email,
            $username,
            $hashedPassword
        ]);

        $message = "New Admin account created successfully.";
    }

    $pdo->commit();

    echo "<h2>Admin Account Ready!</h2>";
    echo "<p>" . htmlspecialchars($message) . "</p>";
    echo "<p>Email: " . htmlspecialchars($email) . "</p>";
    echo "<p>Password: " . htmlspecialchars($password) . "</p>";
    echo "<p>Account Status: Active</p>";
    echo "<p>Verified: Yes</p>";
    echo "<p><a href='login.php'>Go to Login</a></p>";

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "Error: " . htmlspecialchars($e->getMessage());
}
?>