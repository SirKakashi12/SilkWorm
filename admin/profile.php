<?php
/**
 * admin/profile.php - every logged-in user (Administrator or Staff) can update their own
 * name/email and change their own password. Role and status can only be changed by an administrator.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/users_lib.php';

$user      = current_user();
$pageTitle = 'My Profile';
$activeNav = 'profile';
$pdo       = db();
$uid       = (int)$user['user_id'];

$infoErrors = [];
$pwErrors   = [];
$info       = ['full_name' => $user['full_name'], 'email' => (string)($user['email'] ?? '')];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input_str($_POST, 'action');

    if (!csrf_verify()) {
        $infoErrors[] = 'Your session expired. Please try again.';
    } elseif ($action === 'info') {
        $info = ['full_name' => input_str($_POST, 'full_name'), 'email' => input_str($_POST, 'email')];

        $len = mb_strlen($info['full_name']);
        if ($len < 1 || $len > 100) { $infoErrors[] = 'Full name is required (maximum 100 characters).'; }
        $email = null;
        if ($info['email'] !== '') {
            if (mb_strlen($info['email']) > 120 || !filter_var($info['email'], FILTER_VALIDATE_EMAIL)) {
                $infoErrors[] = 'Please enter a valid email address.';
            } else {
                $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = :e AND user_id <> :id LIMIT 1');
                $stmt->execute([':e' => $info['email'], ':id' => $uid]);
                if ($stmt->fetchColumn()) { $infoErrors[] = 'That email address is already used by another account.'; }
                else { $email = $info['email']; }
            }
        }
        if (!$infoErrors) {
            try {
                $pdo->prepare('UPDATE users SET full_name = :n, email = :e WHERE user_id = :id')
                    ->execute([':n' => $info['full_name'], ':e' => $email, ':id' => $uid]);
                log_activity('UPDATE', 'users', $uid, "{$user['username']} updated their profile");
                set_flash('success', 'Your profile was updated.');
                redirect(url('admin/profile.php'));
            } catch (Throwable $t) {
                error_log('Profile update failed: ' . $t->getMessage());
                $infoErrors[] = 'Your profile could not be updated. Please try again.';
            }
        }
    } elseif ($action === 'password') {
        $current = raw_post('current_password');
        $new     = raw_post('password');
        $confirm = raw_post('password_confirm');

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = :id');
        $stmt->execute([':id' => $uid]);
        $hash = (string)$stmt->fetchColumn();

        if (!password_verify($current, $hash)) {
            $pwErrors[] = 'Your current password is incorrect.';
        }
        $pwErrors = array_merge($pwErrors, password_errors($new, $confirm));
        if (!$pwErrors && $new === $current) {
            $pwErrors[] = 'The new password must be different from the current one.';
        }

        if (!$pwErrors) {
            try {
                $pdo->prepare('UPDATE users SET password_hash = :p WHERE user_id = :id')
                    ->execute([':p' => password_hash($new, PASSWORD_DEFAULT), ':id' => $uid]);
                session_regenerate_id(true);
                log_activity('UPDATE', 'users', $uid, "{$user['username']} changed their password");
                set_flash('success', 'Your password was changed.');
                redirect(url('admin/profile.php'));
            } catch (Throwable $t) {
                error_log('Password change failed: ' . $t->getMessage());
                $pwErrors[] = 'Your password could not be changed. Please try again.';
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>My Profile</h2><p>Signed in as <strong><?= e($user['username']) ?></strong> &middot;
        <span class="badge badge-<?= e($user['role']) ?>"><?= e(ucfirst($user['role'])) ?></span></p></div>
</div>

<div class="grid grid-2">
    <form method="post" action="<?= e(url('admin/profile.php')) ?>" class="card">
        <div class="card-head"><h3>Account Details</h3></div>
        <?php if ($infoErrors): ?>
            <div class="alert alert-error" role="alert"><?php foreach ($infoErrors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div>
        <?php endif; ?>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="info">
        <div class="form-group"><label for="full_name">Full Name <span class="req">*</span></label>
            <input type="text" id="full_name" name="full_name" maxlength="100" required value="<?= e($info['full_name']) ?>"></div>
        <div class="form-group" style="margin-top:1rem"><label for="email">Email</label>
            <input type="email" id="email" name="email" maxlength="120" value="<?= e($info['email']) ?>"></div>
        <div class="form-actions"><button type="submit" class="btn">Save Details</button></div>
    </form>

    <form method="post" action="<?= e(url('admin/profile.php')) ?>" class="card" autocomplete="off">
        <div class="card-head"><h3>Change Password</h3></div>
        <?php if ($pwErrors): ?>
            <div class="alert alert-error" role="alert"><?php foreach ($pwErrors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div>
        <?php endif; ?>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="form-group"><label for="current_password">Current Password <span class="req">*</span></label>
            <input type="password" id="current_password" name="current_password" required autocomplete="current-password"></div>
        <div class="form-group" style="margin-top:1rem"><label for="password">New Password <span class="req">*</span></label>
            <input type="password" id="password" name="password" required autocomplete="new-password">
            <span class="help">At least 8 characters with a letter and a number.</span></div>
        <div class="form-group" style="margin-top:1rem"><label for="password_confirm">Confirm New Password <span class="req">*</span></label>
            <input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password"></div>
        <div class="form-actions"><button type="submit" class="btn">Change Password</button></div>
    </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
