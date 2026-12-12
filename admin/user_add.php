<?php
/**
 * admin/user_add.php - create a user account (Administrator only).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/users_lib.php';

$user      = current_user();
$pageTitle = 'Add User';
$activeNav = 'users';
$pdo       = db();

$errors   = [];
$formData = ['username' => '', 'full_name' => '', 'email' => '', 'role' => 'staff', 'is_active' => '1'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_user_input($pdo, $_POST, null, true);
        $formData = $raw;

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO users (username, full_name, email, password_hash, role, is_active)
                     VALUES (:u, :n, :e, :p, :r, :a)'
                )->execute([
                    ':u' => $clean['username'], ':n' => $clean['full_name'], ':e' => $clean['email'],
                    ':p' => password_hash($clean['password'], PASSWORD_DEFAULT),
                    ':r' => $clean['role'], ':a' => $clean['is_active'],
                ]);
                $newId = (int)$pdo->lastInsertId();
                $pdo->commit();

                log_activity('CREATE', 'users', $newId, "Created user {$clean['username']} (role: {$clean['role']})");
                set_flash('success', "User {$clean['username']} was created.");
                redirect(url('admin/users.php'));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('User add failed: ' . $t->getMessage());
                $errors[] = 'The user could not be created. The username or email may already exist.';
            }
        }
    }
}

$formAction = url('admin/user_add.php');
$cancelUrl  = url('admin/users.php');
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head"><div><h2>Add User</h2><p>Create a login for a PTRI staff member or administrator.</p></div></div>

<?php include __DIR__ . '/_user_form.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
