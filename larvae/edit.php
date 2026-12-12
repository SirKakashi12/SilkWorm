<?php
/**
 * larvae/edit.php - update a larval group; can replace or remove the photograph.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare('SELECT * FROM larvae WHERE larva_id = :id');
$stmt->execute([':id' => $id]);
$larva = $stmt->fetch();

if (!$larva) {
    set_flash('error', 'Larval group not found.');
    redirect(url('larvae/index.php'));
}

$pageTitle = 'Edit Larval Group';
$activeNav = 'larvae';
$lookups   = load_lookups($pdo);
$errors    = [];
$formData  = [];
foreach (['group_name', 'generation_id', 'variation_id', 'parent_larva_id', 'observation_date',
          'color', 'appearance', 'physical_characteristics', 'remarks'] as $k) {
    $formData[$k] = (string)($larva[$k] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_larva_input($pdo, $_POST, $id);
        $formData = $raw;

        $newPhoto = null;
        if (!$errors) {
            [$newPhoto, $uploadError] = handle_image_upload($_FILES['photo'] ?? [], 'larvae');
            if ($uploadError) { $errors[] = $uploadError; }
        }

        if (!$errors) {
            $oldPhoto  = $larva['photo_path'];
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
                    'UPDATE larvae SET group_name = :name, generation_id = :gen, variation_id = :var,
                            parent_larva_id = :par, observation_date = :odate,
                            physical_characteristics = :phys, color = :color, appearance = :app,
                            photo_path = :photo, remarks = :rem
                      WHERE larva_id = :id'
                )->execute([
                    ':name' => $clean['group_name'], ':gen' => $clean['generation_id'],
                    ':var' => $clean['variation_id'], ':par' => $clean['parent_larva_id'],
                    ':odate' => $clean['observation_date'], ':phys' => $clean['physical_characteristics'],
                    ':color' => $clean['color'], ':app' => $clean['appearance'], ':photo' => $photoPath,
                    ':rem' => $clean['remarks'], ':id' => $id,
                ]);
                $pdo->commit();

                if ($removeOld) { delete_upload($oldPhoto); }
                log_activity('UPDATE', 'larvae', $id, "Updated larval group {$larva['group_code']}");
                set_flash('success', "Larval group {$larva['group_code']} was updated.");
                redirect(url('larvae/view.php?id=' . $id));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                delete_upload($newPhoto);
                error_log('Larva edit failed: ' . $t->getMessage());
                $errors[] = 'The record could not be updated. Please try again.';
            }
        }
    }
}

$editing      = true;
$recordCode   = $larva['group_code'];
$currentPhoto = $larva['photo_path'];
$selfId       = $id;
$formAction   = url('larvae/edit.php?id=' . $id);
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Edit Larval Group <?= e($larva['group_code']) ?></h2></div>
</div>

<?php include __DIR__ . '/_form.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
