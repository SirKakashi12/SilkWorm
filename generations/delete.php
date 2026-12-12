<?php
/**
 * generations/delete.php - delete a generation (Administrator only, POST + CSRF).
 * Refused while egg batches, larval groups or successor generations still use it,
 * so historical relationships are never silently broken.
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/records.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('generations/index.php'));
}
if (!csrf_verify()) {
    set_flash('error', 'Your session expired. Please try again.');
    redirect(url('generations/index.php'));
}

$pdo = db();
$id  = ctype_digit(input_str($_POST, 'id')) ? (int)$_POST['id'] : 0;

$stmt = $pdo->prepare(
    'SELECT g.generation_code, g.generation_name,
            (SELECT COUNT(*) FROM eggs e WHERE e.generation_id = g.generation_id)   AS eggs_n,
            (SELECT COUNT(*) FROM larvae l WHERE l.generation_id = g.generation_id) AS larvae_n,
            (SELECT COUNT(*) FROM generations c WHERE c.parent_generation_id = g.generation_id) AS children_n
       FROM generations g WHERE g.generation_id = :id'
);
$stmt->execute([':id' => $id]);
$gen = $stmt->fetch();

if (!$gen) {
    set_flash('error', 'Generation not found.');
    redirect(url('generations/index.php'));
}

if ((int)$gen['eggs_n'] > 0 || (int)$gen['larvae_n'] > 0 || (int)$gen['children_n'] > 0) {
    set_flash('error', "Cannot delete {$gen['generation_code']}: it is still used by "
        . (int)$gen['eggs_n'] . ' egg batch(es), ' . (int)$gen['larvae_n'] . ' larval group(s) and '
        . (int)$gen['children_n'] . ' successor generation(s). Reassign or remove those first.');
    redirect(url('generations/view.php?id=' . $id));
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM generations WHERE generation_id = :id')->execute([':id' => $id]);
    $pdo->commit();
    log_activity('DELETE', 'generations', $id, "Deleted generation {$gen['generation_code']} ({$gen['generation_name']})");
    set_flash('success', "Generation {$gen['generation_code']} was deleted.");
} catch (Throwable $t) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Generation delete failed: ' . $t->getMessage());
    set_flash('error', 'The generation could not be deleted.');
}
redirect(url('generations/index.php'));
