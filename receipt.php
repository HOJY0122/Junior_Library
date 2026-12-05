<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/icons.php';

requireLogin();

/*
|--------------------------------------------------------------------------
| Payment Receipt
|--------------------------------------------------------------------------
| receipt.php?id=P0001
|
| Shown automatically after a successful Stripe payment, and can be opened
| again any time from Payment History ("Receipt" button) to view or print.
|
| Who can see it: the user who owns the penalty, or an Admin.
| Only PAID penalties have a receipt.
*/

$pageTitle = 'Payment Receipt';

$userId    = $_SESSION['user_id'];
$isAdmin   = ($_SESSION['role'] ?? '') === 'Admin';
$penaltyId = trim($_GET['id'] ?? '');

if ($penaltyId === '') {
    setError('Receipt not found.');
    redirect('payment_history.php');
}

/*
|--------------------------------------------------------------------------
| Load the payment
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        p.penalty_id,
        p.overdue_days,
        p.penalty_amount,
        p.penalty_status,
        p.payment_date,
        p.stripe_session_id,
        p.stripe_payment_intent,
        r.return_id,
        r.return_date,
        r.return_status,
        l.loan_id,
        l.loan_date,
        l.due_date,
        l.user_id,
        b.book_id,
        b.title,
        b.author,
        u.full_name,
        u.email
    FROM Penalty p
    INNER JOIN `Return` r
        ON p.return_id = r.return_id
    INNER JOIN Loan l
        ON r.loan_id = l.loan_id
    INNER JOIN Book b
        ON l.book_id = b.book_id
    INNER JOIN `User` u
        ON l.user_id = u.user_id
    WHERE p.penalty_id = ?
    LIMIT 1
");
$stmt->execute([$penaltyId]);
$receipt = $stmt->fetch();

// Same message for "not found" and "not yours", so IDs cannot be guessed.
if (!$receipt || (!$isAdmin && (string) $receipt['user_id'] !== (string) $userId)) {
    setError('Receipt not found.');
    redirect('payment_history.php');
}

if ($receipt['penalty_status'] !== 'Paid') {
    setError('This penalty has not been paid yet, so there is no receipt.');
    redirect('payment_history.php');
}

/*
|--------------------------------------------------------------------------
| Prepare display values
|--------------------------------------------------------------------------
*/

$receiptNo = 'RCPT-' . $receipt['penalty_id'];

$paidByCard    = !empty($receipt['stripe_payment_intent']);
$paymentMethod = $paidByCard ? 'Card (Stripe)' : 'Counter / Manual';

$overdueDays   = (int) $receipt['overdue_days'];
$totalAmount   = (float) $receipt['penalty_amount'];
$penaltyPerDay = (float) appConfig('penalty_per_day', 1.00);

// Split the total into its parts so the receipt explains the charge.
$lineItems = [];

if ($receipt['return_status'] === 'Damaged') {
    $overdueCharge = $overdueDays * $penaltyPerDay;
    $damageCharge  = $totalAmount - $overdueCharge;

    $lineItems[] = [
        'Damaged book compensation',
        $receipt['title'] . ' (' . $receipt['book_id'] . ')',
        $damageCharge,
    ];

    if ($overdueCharge > 0) {
        $lineItems[] = [
            'Overdue penalty',
            $overdueDays . ' day(s) × ' . formatCurrency($penaltyPerDay),
            $overdueCharge,
        ];
    }
} else {
    $lineItems[] = [
        'Overdue penalty',
        $overdueDays . ' day(s) late: ' . $receipt['title'] . ' (' . $receipt['book_id'] . ')',
        $totalAmount,
    ];
}

require_once 'includes/header.php';
?>

<?php showMessage(); ?>

<div class="receipt-actions no-print">

    <a href="payment_history.php" class="btn btn-secondary">
        <?= icon('arrow-left') ?> Back to Payment History
    </a>

    <div class="btn-group">
        <button type="button" class="btn btn-primary" onclick="printReceipt();">
            <?= icon('printer') ?> Print / Save as PDF
        </button>
    </div>

</div>

<article class="receipt">

    <header class="receipt-head">

        <div class="receipt-brand">
            <img src="assets/img/logo.svg" alt="">
            <div>
                <strong>Library Management System</strong>
                <small>Official Payment Receipt</small>
            </div>
        </div>

        <div class="receipt-title">
            <h1>RECEIPT</h1>
            <span><?= e($receiptNo) ?></span>
        </div>

    </header>

    <div class="receipt-body">

        <div class="receipt-paid">
            <span class="check"><?= icon('check') ?></span>
            <div>
                <strong>Payment received</strong>
                <span>Paid on <?= e(formatDate($receipt['payment_date'])) ?> by <?= e($paymentMethod) ?></span>
            </div>
            <span class="amount"><?= e(formatCurrency($totalAmount)) ?></span>
        </div>

        <div class="receipt-grid">

            <div>
                <h4>Billed To</h4>
                <p><strong><?= e($receipt['full_name']) ?></strong></p>
                <p>User ID: <?= e($receipt['user_id']) ?></p>
                <p><?= e($receipt['email']) ?></p>
            </div>

            <div>
                <h4>Receipt Details</h4>
                <p>Receipt No: <strong><?= e($receiptNo) ?></strong></p>
                <p>Payment Date: <?= e(formatDate($receipt['payment_date'])) ?></p>
                <p>Method: <?= e($paymentMethod) ?></p>
            </div>

            <div>
                <h4>Loan</h4>
                <p>Loan ID: <?= e($receipt['loan_id']) ?></p>
                <p>Borrowed: <?= e(formatDate($receipt['loan_date'])) ?></p>
                <p>Due: <?= e(formatDate($receipt['due_date'])) ?></p>
            </div>

            <div>
                <h4>Return</h4>
                <p>Return ID: <?= e($receipt['return_id']) ?></p>
                <p>Returned: <?= e(formatDate($receipt['return_date'])) ?></p>
                <p>Status: <?= e($receipt['return_status']) ?></p>
            </div>

        </div>

        <table class="receipt-items">
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lineItems as [$label, $detail, $amount]): ?>
                    <tr>
                        <td>
                            <strong><?= e($label) ?></strong><br>
                            <small><?= e($detail) ?></small>
                        </td>
                        <td><?= e(formatCurrency($amount)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td>Total Paid</td>
                    <td><?= e(formatCurrency($totalAmount)) ?></td>
                </tr>
            </tfoot>
        </table>

    </div>

    <footer class="receipt-foot">
        <p>Penalty ID: <?= e($receipt['penalty_id']) ?></p>
        <?php if ($paidByCard): ?>
            <p>
                Stripe reference:
                <span class="receipt-ref"><?= e($receipt['stripe_payment_intent']) ?></span>
            </p>
        <?php endif; ?>
        <p>Thank you. This is a computer-generated receipt and does not require a signature.</p>
    </footer>

</article>

<?php require_once 'includes/footer.php'; ?>
