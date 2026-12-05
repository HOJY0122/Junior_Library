<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/icons.php';

requireLogin();

$pageTitle = 'My Profile';
$userId = $_SESSION['user_id'];

$uploadDirectory = __DIR__ . '/assets/uploads/profiles/';
$uploadUrl = 'assets/uploads/profiles/';

// Create upload directory.
if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0755, true);
}

// Create CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get current user.
$stmt = $pdo->prepare("
    SELECT
        user_id,
        full_name,
        contact_number,
        email,
        role,
        account_status,
        profile_picture,
        verified_status
    FROM `user`
    WHERE user_id = ?
");

$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    setError('User account not found.');
    redirect('logout.php');
}

/*
|--------------------------------------------------------------------------
| Profile Photo: Upload (from the photo editor) or Remove
|--------------------------------------------------------------------------
| Sent by assets/js/photo-editor.js in the background (no page reload).
| The editor already cropped/rotated/resized the photo in the browser,
| but the server still checks size and real file type.
| Replies with JSON for background requests, or redirects otherwise.
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['photo_action'])) {

    $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    $action = $_POST['photo_action'];

    $reply = function (bool $ok, string $message, ?string $url = null) use ($isAjax) {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => $ok, 'message' => $message, 'url' => $url]);
            exit;
        }
        $ok ? setSuccess($message) : setError($message);
        redirect('profile.php');
    };

    $oldPicture = $user['profile_picture'];

    // Delete an old photo file (only files inside our upload folder).
    $deleteOldFile = function (?string $picture) use ($uploadUrl): void {
        if ($picture && strpos($picture, $uploadUrl) === 0) {
            $oldFile = __DIR__ . '/' . $picture;
            if (is_file($oldFile)) {
                unlink($oldFile);
            }
        }
    };

    try {

        if ($action === 'remove') {

            $stmt = $pdo->prepare("UPDATE `user` SET profile_picture = NULL WHERE user_id = ?");
            $stmt->execute([$userId]);

            $deleteOldFile($oldPicture);

            $reply(true, 'Profile photo removed.');
        }

        if ($action !== 'upload') {
            $reply(false, 'Invalid photo action.');
        }

        $file = $_FILES['profile_picture'] ?? null;

        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $reply(false, 'Please choose a photo.');
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $reply(false, 'Unable to upload profile picture.');
        }

        if ($file['size'] > 2 * 1024 * 1024) {
            $reply(false, 'Profile picture must not exceed 2MB.');
        }

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        // Check the real file content, not just the file name.
        $imageInfo = @getimagesize($file['tmp_name']);
        $mimeType  = $imageInfo['mime'] ?? '';

        if (!isset($allowedTypes[$mimeType])) {
            $reply(false, 'Only JPG, PNG and WEBP images are allowed.');
        }

        $fileName = 'profile_' . $userId . '_' . bin2hex(random_bytes(8))
            . '.' . $allowedTypes[$mimeType];

        if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . $fileName)) {
            $reply(false, 'Failed to save profile picture.');
        }

        $newPicture = $uploadUrl . $fileName;

        $stmt = $pdo->prepare("UPDATE `user` SET profile_picture = ? WHERE user_id = ?");
        $stmt->execute([$newPicture, $userId]);

        $deleteOldFile($oldPicture);

        $reply(true, 'Profile photo updated.', $newPicture);

    } catch (PDOException $e) {

        error_log('Profile photo error: ' . $e->getMessage());

        if (isset($newPicture) && is_file(__DIR__ . '/' . $newPicture)) {
            unlink(__DIR__ . '/' . $newPicture);
        }

        $reply(false, 'Unable to update profile photo. Please try again.');
    }
}

/*
|--------------------------------------------------------------------------
| Process Profile Update
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {

    $username = trim($_POST['full_name'] ?? '');
    $contactNumber = trim($_POST['contact_number'] ?? '');
    $email = trim($_POST['email'] ?? '');

    $errors = [];
    $newProfilePicture = $user['profile_picture'];
    $uploadedFilePath = null;

    // Validate CSRF token.
    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    // Validate username.
    if ($username === '' || strlen($username) > 15) {
        $errors[] = 'Username is required and must not exceed 15 characters.';
    }

    // Validate contact number.
    if ($contactNumber === '') {
        $errors[] = 'Contact number is required.';
    } elseif (!ctype_digit($contactNumber)) {
        $errors[] = 'Contact number must contain numbers only.';
    } elseif (strlen($contactNumber) < 10 || strlen($contactNumber) > 15) {
        $errors[] = 'Contact number must be between 10 and 15 digits.';
    }

    // Validate email.
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } elseif (strlen($email) > 100) {
        $errors[] = 'Email must not exceed 100 characters.';
    }

    // Check duplicate email.
    if (empty($errors)) {

        $stmt = $pdo->prepare("
            SELECT user_id
            FROM `user`
            WHERE email = ?
            AND user_id != ?
        ");

        $stmt->execute([$email, $userId]);

        if ($stmt->fetch()) {
            $errors[] = 'This email address is already registered.';
        }
    }

    // Upload profile picture.
    if (
        isset($_FILES['profile_picture']) &&
        $_FILES['profile_picture']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        $file = $_FILES['profile_picture'];

        if ($file['error'] !== UPLOAD_ERR_OK) {

            $errors[] = 'Unable to upload profile picture.';

        } elseif ($file['size'] > 2 * 1024 * 1024) {

            $errors[] = 'Profile picture must not exceed 2MB.';

        } else {

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            $imageInfo = @getimagesize($file['tmp_name']);
            $mimeType = $imageInfo['mime'] ?? '';

            if (!isset($allowedTypes[$mimeType])) {

                $errors[] = 'Only JPG, PNG and WEBP images are allowed.';

            } else {

                $extension = $allowedTypes[$mimeType];

                $fileName = 'profile_' . $userId . '_' .
                    bin2hex(random_bytes(8)) . '.' . $extension;

                $destination = $uploadDirectory . $fileName;

                if (!move_uploaded_file($file['tmp_name'], $destination)) {

                    $errors[] = 'Failed to save profile picture.';

                } else {

                    $newProfilePicture = $uploadUrl . $fileName;
                    $uploadedFilePath = $destination;
                }
            }
        }
    }

    if (!empty($errors)) {

        foreach ($errors as $error) {
            setError($error);
        }

        // Remove uploaded picture if validation failed.
        if ($uploadedFilePath && is_file($uploadedFilePath)) {
            unlink($uploadedFilePath);
        }

    } else {

        // Initialize token to prevent undefined variable warning.
        $token = null;

        try {

            $emailChanged = ($email !== $user['email']);

            if ($emailChanged) {

                // Generate verification token.
                $token = bin2hex(random_bytes(32));

                // Store only SHA-256 hash in database.
                $tokenHash = hash('sha256', $token);

                // Use MySQL time to avoid timezone differences.
                $stmt = $pdo->prepare("
                    UPDATE `user`
                    SET
                        full_name = ?,
                        contact_number = ?,
                        email = ?,
                        profile_picture = ?,
                        verified_status = 0,
                        verification_link = ?,
                        verification_expires =
                            DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                    WHERE user_id = ?
                ");

                $stmt->execute([
                    $username,
                    $contactNumber,
                    $email,
                    $newProfilePicture,
                    $tokenHash,
                    $userId
                ]);

            } else {

                // Update username, contact number, email and profile picture.
                $stmt = $pdo->prepare("
                    UPDATE `user`
                    SET
                        full_name = ?,
                        contact_number = ?,
                        email = ?,
                        profile_picture = ?
                    WHERE user_id = ?
                ");

                $stmt->execute([
                    $username,
                    $contactNumber,
                    $email,
                    $newProfilePicture,
                    $userId
                ]);
            }

            // Update current login session immediately.
            $_SESSION['full_name'] = $username;

            // Remove old picture after successful update.
            $oldPicture = $user['profile_picture'];

            if (
                $newProfilePicture !== $oldPicture &&
                $oldPicture &&
                strpos($oldPicture, $uploadUrl) === 0
            ) {

                $oldFile = __DIR__ . '/' . $oldPicture;

                if (is_file($oldFile)) {
                    unlink($oldFile);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Send Email Verification Link
            |--------------------------------------------------------------------------
            */

            if ($emailChanged && $token !== null) {

                try {

                    require_once __DIR__ . '/vendor/autoload.php';

                    $mailConfig = require __DIR__ . '/config/mail.php';

                    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

                    $mail->isSMTP();

                    $mail->Host = $mailConfig['host'];
                    $mail->SMTPAuth = $mailConfig['smtp_auth'] ?? true;
                    $mail->Username = $mailConfig['full_name'];
                    $mail->Password = $mailConfig['password'];

                    $mail->SMTPSecure =
                        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;

                    $mail->Port = $mailConfig['port'];
                    $mail->CharSet = 'UTF-8';

                    $mail->setFrom(
                        $mailConfig['from_email'],
                        $mailConfig['from_name']
                    );

                    $mail->addAddress($email, $username);

                    // Build verification URL.
                    $isHttps = (
                        !empty($_SERVER['HTTPS']) &&
                        $_SERVER['HTTPS'] !== 'off'
                    );

                    $protocol = $isHttps ? 'https' : 'http';

                    $basePath = rtrim(
                        str_replace(
                            '\\',
                            '/',
                            dirname($_SERVER['SCRIPT_NAME'])
                        ),
                        '/'
                    );

                    $verificationUrl =
                        $protocol . '://' .
                        $_SERVER['HTTP_HOST'] .
                        $basePath .
                        '/register_verify.php?token=' .
                        urlencode($token);

                    $mail->isHTML(false);

                    $mail->Subject = 'Verify Your New Email Address';

                    $mail->Body =
                        "Hello " . $username . ",\n\n" .
                        "You have changed the email address of your Library Management System account.\n\n" .
                        "Please click the link below to verify your new email address:\n\n" .
                        $verificationUrl . "\n\n" .
                        "This verification link will expire in 30 minutes.\n\n" .
                        "Library Management System";

                    $mail->send();

                    setSuccess(
                        'Profile updated successfully. A new verification link has been sent to your new email address.'
                    );

                } catch (Throwable $mailError) {

                    error_log(
                        'Profile verification email error: ' .
                        $mailError->getMessage()
                    );

                    setError(
                        'Your profile was updated, but the verification email could not be sent. Your new email remains unverified.'
                    );
                }

            } else {

                setSuccess(
                    'Your profile has been updated successfully.'
                );
            }

        } catch (PDOException $e) {

            error_log('Profile update error: ' . $e->getMessage());

            // Remove new picture if database update failed.
            if ($uploadedFilePath && is_file($uploadedFilePath)) {
                unlink($uploadedFilePath);
            }

            setError(
                'Unable to update profile. Please try again.'
            );
        }
    }

    redirect('profile.php');
}

/*
|--------------------------------------------------------------------------
| Refresh User Information
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        user_id,
        full_name,
        contact_number,
        email,
        role,
        account_status,
        profile_picture,
        verified_status
    FROM `user`
    WHERE user_id = ?
");

$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <h1>My Profile</h1>
    <p>View and update your personal information.</p>
</div>

<?php showMessage(); ?>

<section class="content-section">

    <h2>Profile Information</h2>

    <?php
    $hasPhoto = !empty($user['profile_picture'])
        && is_file(__DIR__ . '/' . $user['profile_picture']);
    ?>

    <!-- Profile photo: click to upload / edit / view / remove (assets/js/photo-editor.js) -->
    <div class="photo-uploader"
         data-photo-uploader
         data-has-photo="<?= $hasPhoto ? '1' : '0' ?>"
         data-csrf="<?= e(csrfToken()) ?>">

        <button type="button"
                class="photo-avatar"
                data-photo-trigger
                aria-haspopup="menu"
                aria-expanded="false"
                title="Change profile photo">

            <img src="<?= $hasPhoto ? e($user['profile_picture']) : '' ?>"
                 alt="Profile photo"
                 data-photo-img
                 <?= $hasPhoto ? '' : 'hidden' ?>>

            <span class="photo-initial" data-photo-initial <?= $hasPhoto ? 'hidden' : '' ?>>
                <?= e(strtoupper(substr($user['full_name'], 0, 1))) ?>
            </span>

            <span class="photo-overlay" aria-hidden="true">
                <?= icon('camera') ?>
                <small>Change</small>
            </span>

            <span class="photo-busy" data-photo-busy hidden>
                <span class="spinner"></span>
            </span>
        </button>

        <div class="photo-menu" role="menu" data-photo-menu hidden>
            <button type="button" role="menuitem" data-photo-upload>
                <?= icon('upload') ?> Upload new photo
            </button>
            <button type="button" role="menuitem" data-photo-edit data-needs-photo>
                <?= icon('crop') ?> Edit current photo
            </button>
            <button type="button" role="menuitem" data-photo-view data-needs-photo>
                <?= icon('eye') ?> View photo
            </button>
            <button type="button" role="menuitem" class="danger" data-photo-remove data-needs-photo>
                <?= icon('trash') ?> Remove photo
            </button>
        </div>

        <input type="file"
               accept="image/jpeg,image/png,image/webp"
               data-photo-input
               hidden>

        <p class="photo-hint">
            Click the photo to change it, or drag an image onto it.<br>
            <small>JPG, PNG or WEBP. You can crop, zoom, rotate and flip before saving.</small>
        </p>
    </div>

    <form
        method="POST"
        action="profile.php"
        enctype="multipart/form-data"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['csrf_token']) ?>"
        >

        <div class="form-group">
            <label>User ID</label>

            <input
                type="text"
                value="<?= e($user['user_id']) ?>"
                readonly
            >
        </div>

        <div class="form-group">
            <label for="full_name">Username</label>

            <input
                type="text"
                id="full_name"
                name="full_name"
                maxlength="15"
                value="<?= e($user['full_name']) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="contact_number">Contact Number</label>

            <input
                type="tel"
                id="contact_number"
                name="contact_number"
                maxlength="15"
                value="<?= e($user['contact_number'] ?? '') ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="email">Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                maxlength="100"
                value="<?= e($user['email']) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label>Role</label>

            <input
                type="text"
                value="<?= e($user['role']) ?>"
                readonly
            >
        </div>

        <div class="form-group">
            <label>Account Status</label>

            <input
                type="text"
                value="<?= e($user['account_status']) ?>"
                readonly
            >
        </div>

        <div class="form-group">
            <label>Email Verification</label>

            <input
                type="text"
                value="<?= $user['verified_status'] ? 'Verified' : 'Not Verified' ?>"
                readonly
            >
        </div>

        <button
            type="submit"
            name="update_profile"
            class="btn btn-primary"
        >
            Save Changes
        </button>

    </form>

</section>

<!-- Photo editor pop-up (assets/js/photo-editor.js) -->
<div class="photo-editor" data-photo-editor hidden>
    <div class="photo-editor-box" role="dialog" aria-modal="true" aria-labelledby="photo-editor-title">

        <div class="photo-editor-head">
            <h3 id="photo-editor-title">Edit Profile Photo</h3>
            <button type="button" class="icon-btn" data-editor-close aria-label="Close">
                <?= icon('x') ?>
            </button>
        </div>

        <div class="photo-editor-body">

            <div class="photo-stage-wrap">
                <canvas class="photo-stage" width="640" height="640" data-editor-canvas
                        tabindex="0"
                        aria-label="Photo crop area. Drag or use arrow keys to move, plus and minus to zoom."></canvas>
                <p class="photo-stage-hint">Drag to move &middot; Scroll or pinch to zoom</p>
            </div>

            <div class="photo-controls">

                <div class="photo-preview-row">
                    <canvas class="photo-preview" width="160" height="160" data-editor-preview></canvas>
                    <canvas class="photo-preview small" width="80" height="80" data-editor-preview-small></canvas>
                    <span class="photo-preview-label">Preview</span>
                </div>

                <label class="control-label" for="photo-zoom">Zoom</label>
                <div class="slider-row">
                    <button type="button" class="icon-btn" data-editor-zoom-out aria-label="Zoom out"><?= icon('zoom-out') ?></button>
                    <input type="range" id="photo-zoom" min="1" max="4" step="0.01" value="1" data-editor-zoom>
                    <button type="button" class="icon-btn" data-editor-zoom-in aria-label="Zoom in"><?= icon('zoom-in') ?></button>
                </div>

                <label class="control-label" for="photo-straighten">
                    Straighten <span data-editor-angle-label>0&deg;</span>
                </label>
                <div class="slider-row">
                    <input type="range" id="photo-straighten" min="-45" max="45" step="1" value="0" data-editor-straighten>
                </div>

                <span class="control-label">Rotate &amp; Flip</span>
                <div class="tool-row">
                    <button type="button" class="tool-btn" data-editor-rotate-left title="Rotate left">
                        <?= icon('rotate-ccw') ?><span>Left</span>
                    </button>
                    <button type="button" class="tool-btn" data-editor-rotate-right title="Rotate right">
                        <?= icon('rotate-cw') ?><span>Right</span>
                    </button>
                    <button type="button" class="tool-btn" data-editor-flip-h title="Flip horizontal" aria-pressed="false">
                        <?= icon('flip-h') ?><span>Flip H</span>
                    </button>
                    <button type="button" class="tool-btn" data-editor-flip-v title="Flip vertical" aria-pressed="false">
                        <?= icon('flip-v') ?><span>Flip V</span>
                    </button>
                </div>

                <button type="button" class="btn btn-secondary btn-sm reset-btn" data-editor-reset>
                    <?= icon('reset') ?> Reset
                </button>

            </div>
        </div>

        <div class="photo-editor-foot">
            <button type="button" class="btn btn-secondary" data-editor-change>
                <?= icon('upload') ?> Choose another
            </button>
            <span class="spacer"></span>
            <button type="button" class="btn btn-secondary" data-editor-close>Cancel</button>
            <button type="button" class="btn btn-primary" data-editor-save>
                <?= icon('check') ?> Save Photo
            </button>
        </div>
    </div>
</div>

<!-- Full-size photo viewer -->
<div class="photo-viewer" data-photo-viewer hidden>
    <button type="button" class="icon-btn photo-viewer-close" data-viewer-close aria-label="Close"><?= icon('x') ?></button>
    <img src="" alt="Profile photo (full size)" data-viewer-img>
</div>

<script src="assets/js/photo-editor.js?v=1" defer></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>