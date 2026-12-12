<?php
/**
 * admin/user_delete.php - delete a user (Administrator only, POST + CSRF).
 * Records the user created are kept (created_by becomes empty). Deactivating is usually better.
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/users_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('admin/users.php'));
}
if (!csrf_verify()) {
    set_flash('error', 'Your session expired. Please try again.');
    redirect(url('admin/users.php'));
}

$pdo  = db();
$me   = current_user();
$id   = ctype_digit(input_str($_POST, 'id')) ? (int)$_POST['id'] : 0;

$stmt = $pdo->prepare('SELECT username, role, is_active FROM users WHERE user_id = :id');
$stmt->execute([':id' => $id]);
$target = $stmt->fetch();

if (!$target) {
    set_flash('error', 'User not found.');
} elseif ($id === (int)$me['user_id']) {
    set_flash('error', 'You cannot delete your own account.');
} elseif ($target['role'] === 'admin' && (int)$target['is_active'] === 1 && other_active_admins($pdo, $id) === 0) {
    set_flash('error', 'At least one active administrator must remain.');
} else {
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM users WHERE user_id = :id')->execute([':id' => $id]);
        $pdo->commit();
        log_activity('DELETE', 'users', $id, "Deleted user {$target['username']} (role: {$target['role']})");
        set_flash('success', "User {$target['username']} was deleted.");
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('User delete failed: ' . $t->getMessage());
        set_flash('error', 'The user could not be deleted.');
    }
}
redirect(url('admin/users.php'));
