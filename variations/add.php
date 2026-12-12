<?php
/**
 * variations/add.php - register a larval variation (Administrator only).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Register Variation';
$activeNav = 'variations';
$pdo       = db();

$errors   = [];
$formData = ['variation_name' => '', 'color' => '', 'appearance' => '', 'description' => '',
             'physical_characteristics' => '', 'notes' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_variation_input($pdo, $_POST, null);
        $formData = $raw;

        $photo = null;
        if (!$errors) {
            [$photo, $uploadError] = handle_image_upload($_FILES['photo'] ?? [], 'references');
            if ($uploadError) { $errors[] = $uploadError; }
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $code = next_record_code($pdo, 'variations', 'variation_code', 'VAR-', 3);
                $pdo->prepare(
                    'INSERT INTO variations (variation_code, variation_name, description, physical_characteristics,
                                             color, appearance, reference_photo, notes, created_by)
                     VALUES (:code, :name, :descr, :phys, :color, :app, :photo, :notes, :uid)'
                )->execute([
                    ':code' => $code, ':name' => $clean['variation_name'], ':descr' => $clean['description'],
                    ':phys' => $clean['physical_characteristics'], ':color' => $clean['color'],
                    ':app' => $clean['appearance'], ':photo' => $photo, ':notes' => $clean['notes'],
                    ':uid' => $user['user_id'],
                ]);
                $newId = (int)$pdo->lastInsertId();
                $pdo->commit();

                log_activity('CREATE', 'variations', $newId, "Registered variation $code ({$clean['variation_name']})");
                set_flash('success', "Variation $code was saved.");
                redirect(url('variations/view.php?id=' . $newId));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                delete_upload($photo);
                error_log('Variation add failed: ' . $t->getMessage());
                $errors[] = 'The variation could not be saved. Please try again.';
            }
        }
    }
}

$formAction = url('variations/add.php');
$cancelUrl  = url('variations/index.php');
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Register Variation</h2><p>Add a larval type to the reference library. Fields marked * are required.</p></div>
</div>

<?php include __DIR__ . '/_form.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
