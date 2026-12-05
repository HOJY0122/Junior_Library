<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

$pageTitle = 'Verify Email';

// Get token from verification URL.
$token = trim($_GET['token'] ?? '');

if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {

    setError('Invalid verification link. Please register again.');
    redirect('register.php');
}

try {

    // Hash the received token.
    $tokenHash = hash('sha256', $token);

    // Find the matching unverified account.
    $stmt = $pdo->prepare("
        SELECT user_id, email
        FROM `User`
        WHERE verification_link = ?
          AND verified_status = 0
          AND verification_expires IS NOT NULL
          AND verification_expires > NOW()
        LIMIT 1
    ");

    $stmt->execute([$tokenHash]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {

        setError(
            'This verification link is invalid, expired, or has already been used.'
        );

        redirect('register.php');
    }

    // Mark the account as verified.
    $stmt = $pdo->prepare("
        UPDATE `User`
        SET
            verified_status = 1,
            verification_link = NULL,
            verification_expires = NULL
        WHERE user_id = ?
          AND verification_link = ?
          AND verified_status = 0
    ");

    $stmt->execute([
        $user['user_id'],
        $tokenHash
    ]);

    if ($stmt->rowCount() !== 1) {

        setError(
            'Email verification could not be completed. Please try again.'
        );

        redirect('register.php');
    }

    setSuccess(
        'Your email has been verified successfully. You can now log in.'
    );

    redirect('login.php');

} catch (PDOException $e) {

    setError(
        'A database error occurred during email verification. Please try again.'
    );

    redirect('register.php');
}