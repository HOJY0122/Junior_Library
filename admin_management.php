<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireRole('Admin');

$pageTitle = 'Admin Management';

$adminId = currentUserId();
$errorMessage = '';
$successMessage = '';

// Show messages saved by setError() / setSuccess() (e.g. expired form).
if (!empty($_SESSION['error'])) {
    $errorMessage = $_SESSION['error'];
    unset($_SESSION['error']);
}
if (!empty($_SESSION['success'])) {
    $successMessage = $_SESSION['success'];
    unset($_SESSION['success']);
}

/*
|--------------------------------------------------------------------------
| Record Administrator Activity
|--------------------------------------------------------------------------
| Save audit records in logs/audit.log.
| No Audit_Log database table is required.
*/

function recordAdminAudit(
    PDO $pdo,
    int $adminId,
    int $affectedUserId,
    string $actionType,
    string $details
): void {

    $logDirectory = __DIR__ . '/logs';
    $logFile = $logDirectory . '/audit.log';

    if (!is_dir($logDirectory)) {
        error_log('Audit log directory does not exist.');
        return;
    }

    // Prevent multi-line log injection.
    $safeDetails = str_replace(
        ["\r", "\n"],
        ' ',
        $details
    );

    $logEntry = sprintf(
        "[%s] Admin ID: %d | Affected User ID: %d | Action: %s | Details: %s%s",
        date('Y-m-d H:i:s'),
        $adminId,
        $affectedUserId,
        $actionType,
        $safeDetails,
        PHP_EOL
    );

    $result = file_put_contents(
        $logFile,
        $logEntry,
        FILE_APPEND | LOCK_EX
    );

    if ($result === false) {
        error_log('Unable to write administrator audit log.');
    }
}


/*
|--------------------------------------------------------------------------
| Check Last Active Administrator
|--------------------------------------------------------------------------
*/

function isLastActiveAdmin(PDO $pdo, int $userId): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM User
        WHERE role = 'Admin'
        AND account_status = 'Active'
        AND user_id <> ?
    ");

    $stmt->execute([$userId]);

    return (int)$stmt->fetchColumn() === 0;
}


/*
|--------------------------------------------------------------------------
| Handle Administrator Actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    $targetUserId = filter_var(
        $_POST['user_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$targetUserId || $targetUserId <= 0) {

        $errorMessage = 'Invalid user ID.';

    } elseif ($targetUserId === (int)$adminId) {

        $errorMessage = 'You cannot modify or delete your own administrator account.';

    } else {

        try {

            // Retrieve target user.
            $userStmt = $pdo->prepare("
                SELECT
                    user_id,
                    full_name,
                    email,
                    role,
                    account_status
                FROM User
                WHERE user_id = ?
                LIMIT 1
            ");

            $userStmt->execute([$targetUserId]);

            $targetUser = $userStmt->fetch(PDO::FETCH_ASSOC);

            if (!$targetUser) {

                $errorMessage = 'User not found.';

            } else {

                $pdo->beginTransaction();

                // Lock target user record.
                $lockStmt = $pdo->prepare("
                    SELECT
                        user_id,
                        full_name,
                        role,
                        account_status
                    FROM User
                    WHERE user_id = ?
                    FOR UPDATE
                ");

                $lockStmt->execute([$targetUserId]);

                $lockedUser = $lockStmt->fetch(PDO::FETCH_ASSOC);

                if (!$lockedUser) {

                    throw new RuntimeException(
                        'User no longer exists.'
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | 1. Update Account Status
                |--------------------------------------------------------------------------
                */

                if ($action === 'update_status') {

                    $newStatus = $_POST['account_status'] ?? '';

                    if (!in_array(
                        $newStatus,
                        ['Active', 'BlackListed'],
                        true
                    )) {

                        throw new RuntimeException(
                            'Invalid account status.'
                        );
                    }

                    if (
                        $lockedUser['role'] === 'Admin' &&
                        $lockedUser['account_status'] === 'Active' &&
                        $newStatus === 'BlackListed' &&
                        isLastActiveAdmin($pdo, $targetUserId)
                    ) {

                        throw new RuntimeException(
                            'You cannot blacklist the last active administrator.'
                        );
                    }

                    if ($lockedUser['account_status'] === $newStatus) {

                        throw new RuntimeException(
                            'The account already has this status.'
                        );
                    }

                    $updateStmt = $pdo->prepare("
                        UPDATE User
                        SET account_status = ?
                        WHERE user_id = ?
                    ");

                    $updateStmt->execute([
                        $newStatus,
                        $targetUserId
                    ]);

                    recordAdminAudit(
                        $pdo,
                        (int)$adminId,
                        $targetUserId,
                        'UPDATE_STATUS',
                        "Account status changed from {$lockedUser['account_status']} to {$newStatus}."
                    );

                    $successMessage =
                        'User account status updated successfully.';

                }


                /*
                |--------------------------------------------------------------------------
                | 2. Update User Role
                |--------------------------------------------------------------------------
                */

                elseif ($action === 'update_role') {

                    $newRole = $_POST['role'] ?? '';

                    if (!in_array(
                        $newRole,
                        ['Student', 'Staff', 'Admin'],
                        true
                    )) {

                        throw new RuntimeException(
                            'Invalid user role.'
                        );
                    }

                    if ($lockedUser['role'] === $newRole) {

                        throw new RuntimeException(
                            'The user already has this role.'
                        );
                    }

                    if (
                        $lockedUser['role'] === 'Admin' &&
                        $lockedUser['account_status'] === 'Active' &&
                        $newRole !== 'Admin' &&
                        isLastActiveAdmin($pdo, $targetUserId)
                    ) {

                        throw new RuntimeException(
                            'You cannot change the role of the last active administrator.'
                        );
                    }

                    $updateStmt = $pdo->prepare("
                        UPDATE User
                        SET role = ?
                        WHERE user_id = ?
                    ");

                    $updateStmt->execute([
                        $newRole,
                        $targetUserId
                    ]);

                    recordAdminAudit(
                        $pdo,
                        (int)$adminId,
                        $targetUserId,
                        'UPDATE_ROLE',
                        "User role changed from {$lockedUser['role']} to {$newRole}."
                    );

                    $successMessage =
                        'User role updated successfully.';

                }


                /*
                |--------------------------------------------------------------------------
                | 3. Delete Student or Staff Account
                |--------------------------------------------------------------------------
                */

                elseif ($action === 'delete_user') {

                    if (!in_array(
                        $lockedUser['role'],
                        ['Student', 'Staff'],
                        true
                    )) {

                        throw new RuntimeException(
                            'Only Student and Staff accounts can be deleted here.'
                        );
                    }

                    // Record deletion before deleting the account.
                    recordAdminAudit(
                        $pdo,
                        (int)$adminId,
                        $targetUserId,
                        'DELETE_USER',
                        "Deleted {$lockedUser['role']} account. Username: {$lockedUser['full_name']}."
                    );

                    $deleteStmt = $pdo->prepare("
                        DELETE FROM User
                        WHERE user_id = ?
                    ");

                    $deleteStmt->execute([$targetUserId]);

                    $successMessage =
                        'User account deleted successfully.';

                } else {

                    throw new RuntimeException(
                        'Invalid administrator action.'
                    );
                }

                $pdo->commit();
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e instanceof RuntimeException) {

                $errorMessage = $e->getMessage();

            } else {

                $errorMessage =
                    'Unable to complete this operation. The user may have related records in the system.';
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| Search Users
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $searchTerm = '%' . $search . '%';

    $stmt = $pdo->prepare("
        SELECT
            user_id,
            full_name,
            email,
            role,
            account_status,
            verified_status
        FROM User
        WHERE CAST(user_id AS CHAR) LIKE ?
           OR full_name LIKE ?
           OR email LIKE ?
        ORDER BY user_id ASC
    ");

    $stmt->execute([
        $searchTerm,
        $searchTerm,
        $searchTerm
    ]);

} else {

    $stmt = $pdo->query("
        SELECT
            user_id,
            full_name,
            email,
            role,
            account_status,
            verified_status
        FROM User
        ORDER BY user_id ASC
    ");
}

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);


include __DIR__ . '/includes/header.php';

?>

<div class="page-container">

    <div class="page-heading">

        <h2>Admin Management</h2>

        <p>
            Manage user accounts, roles and account status.
        </p>

    </div>


    <?php if ($successMessage !== ''): ?>

        <div class="alert alert-success">
            <?php echo e($successMessage); ?>
        </div>

    <?php endif; ?>


    <?php if ($errorMessage !== ''): ?>

        <div class="alert alert-error">
            <?php echo e($errorMessage); ?>
        </div>

    <?php endif; ?>


    <div class="search-section">

        <form method="GET" action="admin_management.php">

            <input
                type="text"
                name="search"
                placeholder="Search User ID, username or email"
                value="<?php echo e($search); ?>"
            >

            <button type="submit" class="btn btn-primary">
                Search
            </button>

            <a
                href="admin_management.php"
                class="btn btn-secondary"
            >
                Reset
            </a>

        </form>

    </div>


    <div class="table-container">

        <table>

            <thead>

                <tr>
                    <th>User ID</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Account Status</th>
                    <th>Email Verification</th>
                    <th>Update Status</th>
                    <th>Update Role</th>
                    <th>Delete</th>
                </tr>

            </thead>


            <tbody>

                <?php if (empty($users)): ?>

                    <tr>
                        <td colspan="9">
                            No users found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($users as $user): ?>

                        <tr>

                            <td>
                                <?php echo e($user['user_id']); ?>
                            </td>

                            <td>
                                <?php echo e($user['full_name']); ?>
                            </td>

                            <td>
                                <?php echo e($user['email']); ?>
                            </td>

                            <td>
                                <?php echo e($user['role']); ?>
                            </td>

                            <td>
                                <?php echo e($user['account_status']); ?>
                            </td>

                            <td>

                                <?php
                                echo (int)$user['verified_status'] === 1
                                    ? 'Verified'
                                    : 'Not Verified';
                                ?>

                            </td>


                            <!-- Update Account Status -->
                            <td>

                                <?php if (
                                    (int)$user['user_id'] !== (int)$adminId
                                ): ?>

                                    <form
                                        method="POST"
                                        action="admin_management.php"
                                    >

                                        <?= csrfField() ?>

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="update_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?php echo e($user['user_id']); ?>"
                                        >

                                        <select
                                            name="account_status"
                                            required
                                        >

                                            <option
                                                value="Active"
                                                <?php echo $user['account_status'] === 'Active' ? 'selected' : ''; ?>
                                            >
                                                Active
                                            </option>

                                            <option
                                                value="BlackListed"
                                                <?php echo $user['account_status'] === 'BlackListed' ? 'selected' : ''; ?>
                                            >
                                                BlackListed
                                            </option>

                                        </select>

                                        <button
                                            type="submit"
                                            class="btn btn-primary btn-small"
                                        >
                                            Save
                                        </button>

                                    </form>

                                <?php else: ?>

                                    Current Account

                                <?php endif; ?>

                            </td>


                            <!-- Update User Role -->
                            <td>

                                <?php if (
                                    (int)$user['user_id'] !== (int)$adminId
                                ): ?>

                                    <form
                                        method="POST"
                                        action="admin_management.php"
                                    >

                                        <?= csrfField() ?>

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="update_role"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?php echo e($user['user_id']); ?>"
                                        >

                                        <select
                                            name="role"
                                            required
                                        >

                                            <option
                                                value="Student"
                                                <?php echo $user['role'] === 'Student' ? 'selected' : ''; ?>
                                            >
                                                Student
                                            </option>

                                            <option
                                                value="Staff"
                                                <?php echo $user['role'] === 'Staff' ? 'selected' : ''; ?>
                                            >
                                                Staff
                                            </option>

                                            <option
                                                value="Admin"
                                                <?php echo $user['role'] === 'Admin' ? 'selected' : ''; ?>
                                            >
                                                Admin
                                            </option>

                                        </select>

                                        <button
                                            type="submit"
                                            class="btn btn-primary btn-small"
                                        >
                                            Save
                                        </button>

                                    </form>

                                <?php else: ?>

                                    Current Account

                                <?php endif; ?>

                            </td>


                            <!-- Delete User -->
                            <td>

                                <?php if (
                                    (int)$user['user_id'] !== (int)$adminId &&
                                    in_array(
                                        $user['role'],
                                        ['Student', 'Staff'],
                                        true
                                    )
                                ): ?>

                                    <form
                                        method="POST"
                                        action="admin_management.php"
                                        data-confirm="Are you sure you want to delete this user?" data-confirm-title="Delete User" data-confirm-ok="Delete" data-confirm-danger
                                    >

                                        <?= csrfField() ?>

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete_user"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?php echo e($user['user_id']); ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-danger btn-small"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                <?php else: ?>

                                    Not Allowed

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>


    <div class="section-actions">

        <a
            href="dashboard.php"
            class="btn btn-secondary"
        >
            Back to Dashboard
        </a>

    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
