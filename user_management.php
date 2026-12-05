<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

// Only Admin can access this page.
if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'User Management';

$currentAdminId = (int) $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| Delete User
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {

    $targetUserId = filter_var(
        $_POST['user_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    if (!$targetUserId) {
        setError('Invalid user ID.');
        redirect('user_management.php');
    }

    if ($targetUserId === $currentAdminId) {
        setError('You cannot delete your own account.');
        redirect('user_management.php');
    }

    try {

        $pdo->beginTransaction();

        // Find target user.
        $stmt = $pdo->prepare("
            SELECT user_id, role, account_status
            FROM `User`
            WHERE user_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$targetUserId]);
        $targetUser = $stmt->fetch();

        if (!$targetUser) {
            throw new Exception('User not found.');
        }

        // Protect the last active administrator.
        if (
            $targetUser['role'] === 'Admin'
            && $targetUser['account_status'] === 'Active'
        ) {

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM `User`
                WHERE role = 'Admin'
                AND account_status = 'Active'
                AND user_id != ?
            ");

            $stmt->execute([$targetUserId]);

            if ((int) $stmt->fetchColumn() < 1) {
                throw new Exception(
                    'You cannot delete the last active administrator.'
                );
            }
        }

        // Check related records before deletion.
        $relatedTables = [
            'booking' => 'Booking',
            'facility_issue' => 'Facility Issue',
            'favourite_list' => 'Favourite List',
            'loan' => 'Loan'
        ];

        $relatedRecords = [];

        foreach ($relatedTables as $table => $label) {

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM `$table`
                WHERE user_id = ?
            ");

            $stmt->execute([$targetUserId]);

            $count = (int) $stmt->fetchColumn();

            if ($count > 0) {
                $relatedRecords[] = $label . ': ' . $count;
            }
        }

        if (!empty($relatedRecords)) {

            throw new Exception(
                'Cannot delete this user because related records exist: '
                . implode(', ', $relatedRecords)
                . '. Please keep this account to preserve system records.'
            );
        }

        // Delete user only when no related records exist.
        $stmt = $pdo->prepare("
            DELETE FROM `User`
            WHERE user_id = ?
        ");

        $stmt->execute([$targetUserId]);

        $pdo->commit();

        setSuccess('User deleted successfully.');

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setError($e->getMessage());
    }

    redirect('user_management.php');
}

/*
|--------------------------------------------------------------------------
| Update User Role and Account Status
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {

    $targetUserId = filter_var(
        $_POST['user_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $newRole = $_POST['role'] ?? '';
    $newStatus = $_POST['account_status'] ?? '';

    $allowedRoles = ['Student', 'Staff', 'Admin'];
    $allowedStatuses = ['Active', 'BlackListed'];

    if (
        !$targetUserId
        || !in_array($newRole, $allowedRoles, true)
        || !in_array($newStatus, $allowedStatuses, true)
    ) {
        setError('Invalid user information.');
        redirect('user_management.php');
    }

    // Prevent Admin from changing their own role or status.
    if ($targetUserId === $currentAdminId) {
        setError('You cannot change your own role or account status.');
        redirect('user_management.php');
    }

    try {

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT user_id, role, account_status
            FROM `User`
            WHERE user_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$targetUserId]);
        $targetUser = $stmt->fetch();

        if (!$targetUser) {
            throw new Exception('User not found.');
        }

        // Protect the last active administrator.
        $removingActiveAdmin =
            $targetUser['role'] === 'Admin'
            && $targetUser['account_status'] === 'Active'
            && ($newRole !== 'Admin' || $newStatus !== 'Active');

        if ($removingActiveAdmin) {

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM `User`
                WHERE role = 'Admin'
                AND account_status = 'Active'
                AND user_id != ?
            ");

            $stmt->execute([$targetUserId]);

            $otherActiveAdmins = (int) $stmt->fetchColumn();

            if ($otherActiveAdmins < 1) {
                throw new Exception(
                    'You cannot remove or deactivate the last active administrator.'
                );
            }
        }

        $stmt = $pdo->prepare("
            UPDATE `User`
            SET
                role = ?,
                account_status = ?
            WHERE user_id = ?
        ");

        $stmt->execute([
            $newRole,
            $newStatus,
            $targetUserId
        ]);

        $pdo->commit();

        setSuccess('User information updated successfully.');

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setError($e->getMessage());
    }

    redirect('user_management.php');
}

/*
|--------------------------------------------------------------------------
| Search and Filter Users
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');
$roleFilter = trim($_GET['role'] ?? '');

$sql = "
    SELECT
        user_id,
        full_name,
        email,
        role,
        account_status,
        verified_status
    FROM `User`
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            CAST(user_id AS CHAR) LIKE ?
            OR full_name LIKE ?
            OR email LIKE ?
        )
    ";

    $keyword = '%' . $search . '%';

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if (in_array($roleFilter, ['Student', 'Staff', 'Admin'], true)) {

    $sql .= " AND role = ?";
    $params[] = $roleFilter;
}

$sql .= " ORDER BY user_id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$users = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| User Statistics
|--------------------------------------------------------------------------
*/

$totalUsers = (int) $pdo->query("
    SELECT COUNT(*) FROM `User`
")->fetchColumn();

$totalStudents = (int) $pdo->query("
    SELECT COUNT(*) FROM `User`
    WHERE role = 'Student'
")->fetchColumn();

$totalStaff = (int) $pdo->query("
    SELECT COUNT(*) FROM `User`
    WHERE role = 'Staff'
")->fetchColumn();

$totalAdmins = (int) $pdo->query("
    SELECT COUNT(*) FROM `User`
    WHERE role = 'Admin'
")->fetchColumn();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>User Management</h1>
    <p>View, search and manage registered users.</p>
</div>

<?php showMessage(); ?>

<div class="dashboard-grid">

    <div class="dashboard-card">
        <h3>Total Users</h3>
        <p class="dashboard-number">
            <?= e($totalUsers) ?>
        </p>
    </div>

    <div class="dashboard-card">
        <h3>Students</h3>
        <p class="dashboard-number">
            <?= e($totalStudents) ?>
        </p>
    </div>

    <div class="dashboard-card">
        <h3>Staff</h3>
        <p class="dashboard-number">
            <?= e($totalStaff) ?>
        </p>
    </div>

    <div class="dashboard-card">
        <h3>Administrators</h3>
        <p class="dashboard-number">
            <?= e($totalAdmins) ?>
        </p>
    </div>

</div>

<section class="content-section">

    <h2>Registered Users</h2>

    <form method="GET"
          action="user_management.php"
          class="search-form">

        <div class="form-group">

            <label for="search">Search User</label>

            <input
                type="text"
                id="search"
                name="search"
                placeholder="Search User ID, Username or Email"
                value="<?= e($search) ?>"
            >

        </div>

        <div class="form-group">

            <label for="role">Filter by Role</label>

            <select id="role" name="role">

                <option value="">All Roles</option>

                <option value="Student"
                    <?= $roleFilter === 'Student' ? 'selected' : '' ?>>
                    Student
                </option>

                <option value="Staff"
                    <?= $roleFilter === 'Staff' ? 'selected' : '' ?>>
                    Staff
                </option>

                <option value="Admin"
                    <?= $roleFilter === 'Admin' ? 'selected' : '' ?>>
                    Admin
                </option>

            </select>

        </div>

        <button type="submit" class="btn btn-primary">
            Search
        </button>

        <a href="user_management.php" class="btn btn-secondary">
            Reset
        </a>

    </form>

    <?php if (count($users) > 0): ?>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>User ID</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Account Status</th>
                        <th>Verification</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($users as $user): ?>

                        <tr>

                            <td>
                                <?= e($user['user_id']) ?>
                            </td>

                            <td>
                                <?= e($user['full_name']) ?>
                            </td>

                            <td>
                                <?= e($user['email']) ?>
                            </td>

                            <td>
                                <?= e($user['role']) ?>
                            </td>

                            <td>

                                <?php if ($user['account_status'] === 'Active'): ?>

                                    <span class="status-badge status-available">
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span class="status-badge status-unavailable">
                                        BlackListed
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>
                                <?= $user['verified_status']
                                    ? 'Verified'
                                    : 'Not Verified' ?>
                            </td>

                            <td>

                                <?php if ((int) $user['user_id'] === $currentAdminId): ?>

                                    <span class="status-badge">
                                        Current Admin
                                    </span>

                                <?php else: ?>

                                    <form method="POST"
                                          action="user_management.php">

                                        <?= csrfField() ?>

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= e($user['user_id']) ?>"
                                        >

                                        <div class="form-group">

                                            <label>Role</label>

                                            <select name="role" required>

                                                <option value="Student"
                                                    <?= $user['role'] === 'Student' ? 'selected' : '' ?>>
                                                    Student
                                                </option>

                                                <option value="Staff"
                                                    <?= $user['role'] === 'Staff' ? 'selected' : '' ?>>
                                                    Staff
                                                </option>

                                                <option value="Admin"
                                                    <?= $user['role'] === 'Admin' ? 'selected' : '' ?>>
                                                    Admin
                                                </option>

                                            </select>

                                        </div>

                                        <div class="form-group">

                                            <label>Account Status</label>

                                            <select name="account_status" required>

                                                <option value="Active"
                                                    <?= $user['account_status'] === 'Active' ? 'selected' : '' ?>>
                                                    Active
                                                </option>

                                                <option value="BlackListed"
                                                    <?= $user['account_status'] === 'BlackListed' ? 'selected' : '' ?>>
                                                    BlackListed
                                                </option>

                                            </select>

                                        </div>

                                        <button
                                            type="submit"
                                            name="update_user"
                                            class="btn btn-primary"
                                            data-confirm="Save these user changes?" data-confirm-title="Save Changes" data-confirm-ok="Save"
                                        >
                                            Update
                                        </button>

                                    </form>

                                    <form method="POST"
                                          action="user_management.php"
                                          data-confirm="Are you sure you want to delete this user? This action cannot be undone." data-confirm-title="Delete User" data-confirm-ok="Delete" data-confirm-danger>

                                        <?= csrfField() ?>

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= e($user['user_id']) ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="delete_user"
                                            class="btn btn-danger"
                                        >
                                            Delete User
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p>No users found.</p>

    <?php endif; ?>

</section>

<?php require_once 'includes/footer.php'; ?>