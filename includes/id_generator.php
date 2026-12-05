<?php

/*
|--------------------------------------------------------------------------
| Shared ID Generator
|--------------------------------------------------------------------------
| Creates the next ID in order: L0001, L0002, ... L9999, L10000 ...
|
| Old code picked a RANDOM number (e.g. L1000-L9999) and retried if it was
| taken. That gets slower as the table fills, and loops forever once all
| 9,000 numbers are used. Counting up from the highest ID has neither problem.
*/

if (!function_exists('generateNextId')) {
    /**
     * @param PDO    $pdo
     * @param string $table  Table name, e.g. 'Loan'
     * @param string $column ID column, e.g. 'loan_id'
     * @param string $prefix Letter(s) in front, e.g. 'L'
     * @param int    $digits Minimum number of digits (zero-padded)
     */
    function generateNextId(
        PDO $pdo,
        string $table,
        string $column,
        string $prefix,
        int $digits = 4
    ): string {
        // Table/column names cannot be bound as ? parameters,
        // so only allow plain names to keep the query safe.
        foreach ([$table, $column, $prefix] as $name) {
            if (!preg_match('/^[A-Za-z_]+$/', $name)) {
                throw new InvalidArgumentException('Invalid ID generator setting.');
            }
        }

        $prefixLength = strlen($prefix);

        // Find the highest number used so far, e.g. 'L0042' -> 42.
        // REGEXP makes sure only IDs like L0042 are counted (not 'LX12').
        $stmt = $pdo->prepare("
            SELECT MAX(CAST(SUBSTRING($column, ?) AS UNSIGNED))
            FROM `$table`
            WHERE $column REGEXP ?
        ");
        $stmt->execute([
            $prefixLength + 1,
            '^' . $prefix . '[0-9]+$',
        ]);

        $nextNumber = ((int) $stmt->fetchColumn()) + 1;

        return $prefix . str_pad((string) $nextNumber, $digits, '0', STR_PAD_LEFT);
    }
}

/*
|--------------------------------------------------------------------------
| One function per ID type, so pages don't repeat table/column names.
|--------------------------------------------------------------------------
*/

function generateLoanId(PDO $pdo): string
{
    return generateNextId($pdo, 'Loan', 'loan_id', 'L');
}

function generateReturnId(PDO $pdo): string
{
    return generateNextId($pdo, 'Return', 'return_id', 'R');
}

function generatePenaltyId(PDO $pdo): string
{
    return generateNextId($pdo, 'Penalty', 'penalty_id', 'P');
}

function generateFavouriteId(PDO $pdo): string
{
    return generateNextId($pdo, 'Favourite_List', 'favourite_id', 'F');
}

function generateReplyId(PDO $pdo): string
{
    return generateNextId($pdo, 'Reply_Facility_Issue', 'reply_id', 'RF', 5);
}
