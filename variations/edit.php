<?php
/**
 * variations/edit.php - update a variation; can replace or remove its main photo (Administrator only).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/_lib.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare('SELECT * FROM variations WHERE variation_id = :id');
$stmt->execute([':id' => $id]);
$var = $stmt->fetch();

if (!$var) {
    set_flash('error', 'Variation not found.');
    redirect(url('variations/index.php'));
}

$pageTitle = 'Edit Variation';
$activeNav = 'variations';
$errors    = [];
$formData  = [];
foreach (['variation_name', 'color', 'appearance', 'description', 'physical_characteristics', 'notes'] as $k) {
    $formData[$k] = (string)($var[$k] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_variation_input($pdo, $_POST, $id);
        $formData = $raw;

        $newPhoto = null;
        if (!$errors) {
            [$newPhoto, $uploadError] = handle_image_upload($_FILES['photo'] ?? [], 'references');
            if ($uploadError) { $errors[] = $uploadError; }
        }

        if (!$errors) {
            $oldPhoto  = $var['reference_photo'];
            $photoPath = $oldPhoto;
            $removeOld = false;
            if ($newPhoto !== null) {
                $photoPath = $newPhoto;
                $removeOld = $oldPhoto !== null;
            } elseif (input_str($_POST, 'remove_photo') === '1') {
                $photoPath = null;
                $removeOld = $oldPhoto !== null;
            }

            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'UPDATE variations SET variation_name = :name, description = :descr,
                            physical_characteristics = :phys, color = :color, appearance = :app,
                            reference_photo = :photo, notes = :notes
                      WHERE variation_id = :id'
                )->execute([
                    ':name' => $clean['variation_name'], ':descr' => $clean['description'],
                    ':phys' => $clean['physical_characteristics'], ':color' => $clean['color'],
                    ':app' => $clean['appearance'], ':photo' => $photoPath, ':notes' => $clean['notes'], ':id' => $id,
                ]);
                $pdo->commit();

                if ($removeOld) { delete_upload($oldPhoto); }
                log_activity('UPDATE', 'variations', $id, "Updated variation {$var['variation_code']}");
                set_flash('success', "Variation {$var['variation_code']} was updated.");
                redirect(url('variations/view.php?id=' . $id));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                delete_upload($newPhoto);
                error_log('Variation edit failed: ' . $t->getMessage());
                $errors[] = 'The variation could not be updated. Please try again.';
            }
        }
    }
}

$editing      = true;
$recordCode   = $var['variation_code'];
$currentPhoto = $var['reference_photo'];
$formAction   = url('variations/edit.php?id=' . $id);
$cancelUrl    = url('variations/view.php?id=' . $id);
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Edit Variation <?= e($var['variation_code']) ?></h2></div>
</div>

<?php include __DIR__ . '/_form.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
