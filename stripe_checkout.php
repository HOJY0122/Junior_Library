<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/stripe.php';

requireLogin();

/*
|--------------------------------------------------------------------------
| Stripe Checkout
|--------------------------------------------------------------------------
| Flow:
| 1. User clicks "Pay Now" on payment_history.php (POST penalty_id).
| 2. We load the penalty from the DATABASE (never trust an amount from the form).
| 3. We ask Stripe to create a hosted payment page.
| 4. We redirect the user to Stripe. After paying, Stripe sends them to
|    payment_success.php, which checks with Stripe before marking it Paid.
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('payment_history.php');
}

$userId    = $_SESSION['user_id'];
$penaltyId = trim($_POST['penalty_id'] ?? '');

if ($penaltyId === '') {
    setError('Invalid penalty record.');
    redirect('payment_history.php');
}

try {
    $stripe = stripeConfig();

    /*
    |----------------------------------------------------------------------
    | 1. Load the penalty and make sure it belongs to this user
    |----------------------------------------------------------------------
    */
    $stmt = $pdo->prepare("
        SELECT
            p.penalty_id,
            p.penalty_amount,
            p.penalty_status,
            p.stripe_session_id,
            b.title
        FROM Penalty p
        INNER JOIN `Return` r
            ON p.return_id = r.return_id
        INNER JOIN Loan l
            ON r.loan_id = l.loan_id
        INNER JOIN Book b
            ON l.book_id = b.book_id
        WHERE p.penalty_id = ?
        AND l.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$penaltyId, $userId]);
    $penalty = $stmt->fetch();

    if (!$penalty) {
        throw new Exception('Penalty record not found.');
    }

    if ($penalty['penalty_status'] === 'Paid') {
        throw new Exception('This penalty has already been paid.');
    }

    /*
    |----------------------------------------------------------------------
    | 2. Check the amount (Stripe minimum for MYR is RM 2.00)
    |----------------------------------------------------------------------
    */
    $amountInSen = toStripeAmount($penalty['penalty_amount']);
    $minInSen    = toStripeAmount($stripe['min_amount'] ?? 2.00);

    if ($amountInSen < $minInSen) {
        throw new Exception(
            'Online payment needs at least '
            . formatCurrency($stripe['min_amount'] ?? 2.00)
            . '. Please pay this penalty at the library counter.'
        );
    }

    /*
    |----------------------------------------------------------------------
    | 3. Close any earlier payment page for this penalty that is still open,
    |    so the user cannot pay the same penalty twice.
    |----------------------------------------------------------------------
    */
    if (!empty($penalty['stripe_session_id'])) {
        try {
            $oldSession = \Stripe\Checkout\Session::retrieve(
                $penalty['stripe_session_id']
            );

            if ($oldSession->status === 'open') {
                $oldSession->expire();
            } elseif ($oldSession->payment_status === 'paid') {
                // Already paid but not recorded yet (e.g. browser was closed).
                redirect(
                    'payment_success.php?session_id='
                    . urlencode($oldSession->id)
                );
            }
        } catch (\Stripe\Exception\ApiErrorException $e) {
            // Old session not found (e.g. created with another key). Ignore it.
        }
    }

    /*
    |----------------------------------------------------------------------
    | 4. Create the Stripe Checkout page
    |----------------------------------------------------------------------
    */
    $baseUrl = appBaseUrl();

    $sessionParams = [
        'mode' => 'payment',
        'line_items' => [[
            'quantity'   => 1,
            'price_data' => [
                'currency'     => $stripe['currency'] ?? 'myr',
                'unit_amount'  => $amountInSen,
                'product_data' => [
                    'name'        => 'Library Penalty ' . $penalty['penalty_id'],
                    'description' => 'Book: ' . $penalty['title'],
                ],
            ],
        ]],
        'metadata' => [
            'penalty_id' => $penalty['penalty_id'],
            'user_id'    => (string) $userId,
        ],
        'success_url' => $baseUrl
            . '/payment_success.php?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url'  => $baseUrl . '/payment_history.php?payment=cancelled',
    ];

    // Pre-fill the user's email on the Stripe page (if we know it).
    $email = currentUser()['email'];
    if ($email !== '') {
        $sessionParams['customer_email'] = $email;
    }

    $session = \Stripe\Checkout\Session::create($sessionParams);

    // Remember which Stripe page belongs to this penalty.
    $update = $pdo->prepare("
        UPDATE Penalty
        SET stripe_session_id = ?
        WHERE penalty_id = ?
        AND penalty_status = 'Unpaid'
    ");
    $update->execute([$session->id, $penalty['penalty_id']]);

    /*
    |----------------------------------------------------------------------
    | 5. Send the user to Stripe's payment page
    |----------------------------------------------------------------------
    */
    header('Location: ' . $session->url, true, 303);
    exit;

} catch (\Stripe\Exception\ApiErrorException $e) {
    setError('Stripe error: ' . $e->getMessage());
} catch (Throwable $e) {
    setError($e->getMessage());
}

redirect('payment_history.php');
