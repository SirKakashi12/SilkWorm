<?php
/**
 * larvae/delete.php - delete a larval group (Administrator only, POST + CSRF).
 * Observations are deleted with it (CASCADE); child groups and egg batches that
 * pointed to it simply lose the parent link (SET NULL). The photo file is removed.
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/records.php';
require_once __DIR__ . '/../includes/uploads.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('larvae/index.php'));
}
if (!csrf_verify()) {
    set_flash('error', 'Your session expired. Please try again.');
    redirect(url('larvae/index.php'));
}

$pdo = db();
$id  = ctype_digit(input_str($_POST, 'id')) ? (int)$_POST['id'] : 0;

$stmt = $pdo->prepare('SELECT group_code, group_name, photo_path FROM larvae WHERE larva_id = :id');
$stmt->execute([':id' => $id]);
$larva = $stmt->fetch();

if (!$larva) {
    set_flash('error', 'Larval group not found.');
    redirect(url('larvae/index.php'));
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM larvae WHERE larva_id = :id')->execute([':id' => $id]);
    $pdo->commit();

    delete_upload($larva['photo_path']);
    log_activity('DELETE', 'larvae', $id, "Deleted larval group {$larva['group_code']} ({$larva['group_name']})");
    set_flash('success', "Larval group {$larva['group_code']} was deleted.");
} catch (Throwable $t) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Larva delete failed: ' . $t->getMessage());
    set_flash('error', 'The record could not be deleted.');
}
redirect(url('larvae/index.php'));
