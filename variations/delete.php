<?php
/**
 * variations/delete.php - delete a variation (Administrator only, POST + CSRF).
 * Larval groups and egg batches that used it keep their records and simply become
 * "unassigned" (SET NULL). Its reference pictures are deleted (CASCADE) along with the files.
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/records.php';
require_once __DIR__ . '/../includes/uploads.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('variations/index.php'));
}
if (!csrf_verify()) {
    set_flash('error', 'Your session expired. Please try again.');
    redirect(url('variations/index.php'));
}

$pdo = db();
$id  = ctype_digit(input_str($_POST, 'id')) ? (int)$_POST['id'] : 0;

$stmt = $pdo->prepare('SELECT variation_code, variation_name, reference_photo FROM variations WHERE variation_id = :id');
$stmt->execute([':id' => $id]);
$var = $stmt->fetch();

if (!$var) {
    set_flash('error', 'Variation not found.');
    redirect(url('variations/index.php'));
}

$stmt = $pdo->prepare('SELECT file_path FROM reference_images WHERE variation_id = :id');
$stmt->execute([':id' => $id]);
$files = $stmt->fetchAll(PDO::FETCH_COLUMN);
if ($var['reference_photo']) { $files[] = $var['reference_photo']; }

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM variations WHERE variation_id = :id')->execute([':id' => $id]);
    $pdo->commit();

    foreach ($files as $f) { delete_upload($f); }
    log_activity('DELETE', 'variations', $id, "Deleted variation {$var['variation_code']} ({$var['variation_name']})");
    set_flash('success', "Variation {$var['variation_code']} was deleted.");
} catch (Throwable $t) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Variation delete failed: ' . $t->getMessage());
    set_flash('error', 'The variation could not be deleted.');
}
redirect(url('variations/index.php'));
