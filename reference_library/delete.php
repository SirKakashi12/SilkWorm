<?php
/**
 * reference_library/delete.php - delete one reference picture (Administrator only, POST + CSRF).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/records.php';
require_once __DIR__ . '/../includes/uploads.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('reference_library/index.php'));
}
if (!csrf_verify()) {
    set_flash('error', 'Your session expired. Please try again.');
    redirect(url('reference_library/index.php'));
}

$pdo = db();
$id  = ctype_digit(input_str($_POST, 'image_id')) ? (int)$_POST['image_id'] : 0;

$stmt = $pdo->prepare('SELECT variation_id, title, file_path FROM reference_images WHERE image_id = :id');
$stmt->execute([':id' => $id]);
$img = $stmt->fetch();

if (!$img) {
    set_flash('error', 'Picture not found.');
    redirect(url('reference_library/index.php'));
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM reference_images WHERE image_id = :id')->execute([':id' => $id]);
    $pdo->commit();

    delete_upload($img['file_path']);
    log_activity('DELETE', 'reference_library', $id, "Deleted reference picture '{$img['title']}'");
    set_flash('success', 'Reference picture deleted.');
} catch (Throwable $t) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Reference delete failed: ' . $t->getMessage());
    set_flash('error', 'The picture could not be deleted.');
}
redirect(url('reference_library/view.php?id=' . (int)$img['variation_id']));
