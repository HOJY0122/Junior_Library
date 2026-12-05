<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/stripe.php';

requireLogin();

/*
|--------------------------------------------------------------------------
| Stripe Payment Success
|--------------------------------------------------------------------------
| Stripe sends the user here after paying:
|   payment_success.php?session_id=cs_test_...
|
| Never trust this URL alone: anyone can type it. We ask Stripe's server
| whether the session was really paid, and only then mark the penalty Paid.
*/

$userId    = $_SESSION['user_id'];
$sessionId = trim($_GET['session_id'] ?? '');

if ($sessionId === '') {
    setError('Missing payment session.');
    redirect('payment_history.php');
}

try {
    stripeConfig();

    /*
    |----------------------------------------------------------------------
    | 1. Ask Stripe for the real payment result
    |----------------------------------------------------------------------
    */
    $session = \Stripe\Checkout\Session::retrieve($sessionId);

    if ($session->payment_status !== 'paid') {
        throw new Exception('Payment was not completed. You have not been charged.');
    }

    $penaltyId = $session->metadata->penalty_id ?? '';

    if ($penaltyId === '') {
        throw new Exception('Payment is not linked to any penalty.');
    }

    if ((string) ($session->metadata->user_id ?? '') !== (string) $userId) {
        throw new Exception('This payment belongs to another account.');
    }

    /*
    |----------------------------------------------------------------------
    | 2. Mark the penalty as Paid (inside a transaction)
    |----------------------------------------------------------------------
    */
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT
            penalty_id,
            penalty_amount,
            penalty_status
        FROM Penalty
        WHERE penalty_id = ?
        FOR UPDATE
    ");
    $stmt->execute([$penaltyId]);
    $penalty = $stmt->fetch();

    if (!$penalty) {
        throw new Exception('Penalty record not found.');
    }

    if ($penalty['penalty_status'] === 'Paid') {
        // Page refreshed, or already recorded. Nothing to do.
        $pdo->commit();
        setSuccess('Penalty ' . $penaltyId . ' is already marked as Paid.');
        redirect('receipt.php?id=' . urlencode($penaltyId));
    }

    // Amount paid on Stripe must match the penalty in our database.
    if ((int) $session->amount_total !== toStripeAmount($penalty['penalty_amount'])) {
        throw new Exception(
            'Paid amount does not match the penalty. Please contact the library.'
        );
    }

    $update = $pdo->prepare("
        UPDATE Penalty
        SET
            penalty_status = 'Paid',
            payment_date = CURDATE(),
            stripe_session_id = ?,
            stripe_payment_intent = ?
        WHERE penalty_id = ?
        AND penalty_status = 'Unpaid'
    ");
    $update->execute([
        $session->id,
        $session->payment_intent,
        $penaltyId,
    ]);

    $pdo->commit();

    setSuccess(
        'Payment successful! '
        . formatCurrency($session->amount_total / 100)
        . ' paid for penalty ' . $penaltyId . '.'
    );

    // Show the receipt straight away (it can be reprinted from Payment History).
    redirect('receipt.php?id=' . urlencode($penaltyId));

} catch (\Stripe\Exception\ApiErrorException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    setError('Could not check payment with Stripe: ' . $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    setError($e->getMessage());
}

redirect('payment_history.php');
