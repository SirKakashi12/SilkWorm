<?php
/**
 * admin/user_edit.php - edit a user, change role/status, reset password (Administrator only).
 * Safeguards: you cannot deactivate/demote yourself, and the last active administrator is protected.
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/users_lib.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare('SELECT user_id, username, full_name, email, role, is_active FROM users WHERE user_id = :id');
$stmt->execute([':id' => $id]);
$target = $stmt->fetch();

if (!$target) {
    set_flash('error', 'User not found.');
    redirect(url('admin/users.php'));
}

$isSelf    = $id === (int)$user['user_id'];
$pageTitle = 'Edit User';
$activeNav = 'users';
$errors    = [];
$formData  = [
    'username'  => $target['username'],
    'full_name' => $target['full_name'],
    'email'     => (string)($target['email'] ?? ''),
    'role'      => $target['role'],
    'is_active' => (int)$target['is_active'] === 1 ? '1' : '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_user_input($pdo, $_POST, $id, false);
        $raw['username'] = $target['username'];
        $formData = $raw;

        $wasActiveAdmin    = $target['role'] === 'admin' && (int)$target['is_active'] === 1;
        $willBeActiveAdmin = $clean['role'] === 'admin' && $clean['is_active'] === 1;
        if ($isSelf && !$willBeActiveAdmin) {
            $errors[] = 'You cannot deactivate or demote your own account.';
        } elseif ($wasActiveAdmin && !$willBeActiveAdmin && other_active_admins($pdo, $id) === 0) {
            $errors[] = 'At least one active administrator must remain.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $sql = 'UPDATE users SET full_name = :n, email = :e, role = :r, is_active = :a'
                     . ($clean['password'] !== null ? ', password_hash = :p' : '') . ' WHERE user_id = :id';
                $args = [':n' => $clean['full_name'], ':e' => $clean['email'], ':r' => $clean['role'],
                         ':a' => $clean['is_active'], ':id' => $id];
                if ($clean['password'] !== null) { $args[':p'] = password_hash($clean['password'], PASSWORD_DEFAULT); }
                $pdo->prepare($sql)->execute($args);
                $pdo->commit();

                $changes = [];
                if ($target['role'] !== $clean['role']) { $changes[] = "role {$target['role']} -> {$clean['role']}"; }
                if ((int)$target['is_active'] !== $clean['is_active']) { $changes[] = $clean['is_active'] ? 'activated' : 'deactivated'; }
                if ($target['full_name'] !== $clean['full_name']) { $changes[] = 'name changed'; }
                if ((string)$target['email'] !== (string)$clean['email']) { $changes[] = 'email changed'; }
                if ($clean['password'] !== null) { $changes[] = 'password reset'; }

                log_activity('UPDATE', 'users', $id, "Updated user {$target['username']}: " . ($changes ? implode('; ', $changes) : 'no changes'));
                set_flash('success', "User {$target['username']} was updated.");
                redirect(url('admin/users.php'));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('User edit failed: ' . $t->getMessage());
                $errors[] = 'The user could not be updated. Please try again.';
            }
        }
    }
}

$editing    = true;
$formAction = url('admin/user_edit.php?id=' . $id);
$cancelUrl  = url('admin/users.php');
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head"><div><h2>Edit User <?= e($target['username']) ?></h2>
    <p>Setting a new password here resets it for that user.</p></div></div>

<?php include __DIR__ . '/_user_form.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
