<?php
/**
 * eggs/delete.php - delete an egg record (Administrator only, POST + CSRF).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/records.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('eggs/index.php'));
}
if (!csrf_verify()) {
    set_flash('error', 'Your session expired. Please try again.');
    redirect(url('eggs/index.php'));
}

$pdo = db();
$id  = ctype_digit(input_str($_POST, 'id')) ? (int)$_POST['id'] : 0;

$stmt = $pdo->prepare('SELECT record_code, batch_name FROM eggs WHERE egg_id = :id');
$stmt->execute([':id' => $id]);
$egg = $stmt->fetch();

if (!$egg) {
    set_flash('error', 'Egg record not found.');
    redirect(url('eggs/index.php'));
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM eggs WHERE egg_id = :id')->execute([':id' => $id]); // history cascades
    $pdo->commit();
    log_activity('DELETE', 'eggs', $id, "Deleted egg record {$egg['record_code']} ({$egg['batch_name']})");
    set_flash('success', "Egg record {$egg['record_code']} was deleted.");
} catch (Throwable $t) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Egg delete failed: ' . $t->getMessage());
    set_flash('error', 'The record could not be deleted.');
}
redirect(url('eggs/index.php'));
