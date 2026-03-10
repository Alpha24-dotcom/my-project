<?php
require_once '../../config/config.php';
requireLogin();

$db = (new Database())->getConnection();
$id = getCurrentUserId();
ensureProfilePhotosSchema($db);

$stmt = $db->prepare("SELECT id, username, full_name, email, status, created_at FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();
$profilePhotoUrl = getProfilePhotoUrl($db, 'user', (int)$id);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'update_profile';
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';

    if ($action === 'upload_photo') {
        if (!isset($_FILES['profile_photo'])) {
            $errors[] = 'Please choose an image file.';
        } else {
            $upload = saveProfilePhoto($db, 'user', (int)$id, $_FILES['profile_photo']);
            if (!$upload['success']) {
                $errors[] = $upload['error'] ?? 'Failed to upload profile photo.';
            } else {
                $_SESSION['success_message'] = 'Profile photo updated successfully';
                header('Location: profile.php');
                exit();
            }
        }
    } else {
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format';
        }

        if (!empty($new_password)) {
            if (empty($password)) {
                $errors[] = 'Current password is required to change password';
            } else {
                $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$id]);
                $current = $stmt->fetch();
                if (!password_verify($password, $current['password'])) {
                    $errors[] = 'Current password is incorrect';
                }
            }
        }

        if (empty($errors)) {
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, password = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$full_name ?: null, $email ?: null, $hashed_password, $id]);
            } else {
                $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$full_name ?: null, $email ?: null, $id]);
            }

            $_SESSION['full_name'] = $full_name;
            $_SESSION['email'] = $email;
            $_SESSION['success_message'] = 'Profile updated successfully';
            header('Location: profile.php');
            exit();
        } else {
            $_POST['full_name'] = $full_name;
            $_POST['email'] = $email;
        }
    }
} else {
    $_POST = $user;
}
if (!isset($_POST['full_name']) || trim((string)$_POST['full_name']) === '') {
    $_POST['full_name'] = $user['full_name'] ?? '';
}
if (!isset($_POST['email']) || trim((string)$_POST['email']) === '') {
    $_POST['email'] = $user['email'] ?? '';
}

$profilePhotoUrl = getProfilePhotoUrl($db, 'user', (int)$id);

$displayName = trim((string)($_POST['full_name'] ?? $user['full_name'] ?? $user['username'] ?? 'U'));
$parts = preg_split('/\s+/', $displayName) ?: [];
$initials = '';
foreach ($parts as $p) {
    if ($p !== '') $initials .= strtoupper(substr($p, 0, 1));
    if (strlen($initials) >= 2) break;
}
if ($initials === '') $initials = 'U';

$page_title = 'My Profile';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Profile Photo</h5></div>
            <div class="card-body text-center">
                <?php if ($profilePhotoUrl): ?>
                    <img src="<?php echo htmlspecialchars($profilePhotoUrl); ?>?t=<?php echo time(); ?>" alt="Profile Photo" class="profile-avatar mb-3">
                <?php else: ?>
                    <div class="profile-avatar profile-avatar-fallback mb-3"><?php echo htmlspecialchars($initials); ?></div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="upload_photo">
                    <div class="mb-2">
                        <input type="file" name="profile_photo" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif" required>
                    </div>
                    <button type="submit" class="btn btn-outline-primary w-100"><i class="fas fa-image"></i> Upload Photo</button>
                    <div class="form-text mt-2">Allowed: JPG, PNG, WEBP, GIF. Max 5MB.</div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">My Profile</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <input type="hidden" name="action" value="update_profile">
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username']); ?>" disabled>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                    </div>
                    <hr>
                    <h6>Change Password</h6>
                    <div class="mb-3">
                        <label class="form-label">Current Password</label>
                        <input type="password" name="password" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control">
                        <small class="text-muted">Leave blank to keep current password</small>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Profile</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>




