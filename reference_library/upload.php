<?php
/**
 * reference_library/upload.php - add a reference picture to a variation (Administrator only).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/records.php';
require_once __DIR__ . '/../includes/uploads.php';

$user      = current_user();
$pageTitle = 'Upload Reference Picture';
$activeNav = 'reference';
$pdo       = db();

$variations = load_lookups($pdo)['variations'];
$errors     = [];
$formData   = [
    'variation_id' => input_str($_GET, 'variation_id'),
    'title'        => '',
    'caption'      => '',
];

if ($variations && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($formData as $k => $_) { $formData[$k] = input_str($_POST, $k); }

    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        $varId = 0;
        if ($formData['variation_id'] === '' || !ctype_digit($formData['variation_id'])
            || !row_exists($pdo, 'variations', (int)$formData['variation_id'])) {
            $errors[] = 'Please select a valid variation.';
        } else {
            $varId = (int)$formData['variation_id'];
        }
        $tl = mb_strlen($formData['title']);
        if ($tl < 1 || $tl > 150) { $errors[] = 'Picture title is required (maximum 150 characters).'; }
        if (mb_strlen($formData['caption']) > 1000) { $errors[] = 'Caption is limited to 1,000 characters.'; }

        $path = null;
        if (!$errors) {
            if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Please choose a picture to upload.';
            } else {
                [$path, $uploadError] = handle_image_upload($_FILES['photo'], 'references');
                if ($uploadError) { $errors[] = $uploadError; }
            }
        }

        if (!$errors && $path !== null) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO reference_images (variation_id, title, file_path, caption, uploaded_by)
                     VALUES (:v, :t, :p, :c, :u)'
                )->execute([
                    ':v' => $varId, ':t' => $formData['title'], ':p' => $path,
                    ':c' => $formData['caption'] !== '' ? $formData['caption'] : null, ':u' => $user['user_id'],
                ]);
                $imageId = (int)$pdo->lastInsertId();
                $pdo->commit();

                log_activity('CREATE', 'reference_library', $imageId, "Uploaded reference picture '{$formData['title']}' for variation #$varId");
                set_flash('success', 'Reference picture uploaded.');
                redirect(url('reference_library/view.php?id=' . $varId));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                delete_upload($path);
                error_log('Reference upload failed: ' . $t->getMessage());
                $errors[] = 'The picture could not be saved. Please try again.';
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Upload Reference Picture</h2><p>Add a picture and description to the digital reference library.</p></div>
</div>

<?php if (!$variations): ?>
    <div class="alert alert-warning" role="alert">
        No variations exist yet. <a href="<?= e(url('variations/add.php')) ?>">Register a variation</a> first.
    </div>
<?php else: ?>

<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <strong>Please fix the following:</strong>
        <ul style="margin:.4rem 0 0 1.2rem;padding:0">
            <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('reference_library/upload.php')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="card">
        <div class="form-grid">
            <div class="form-group">
                <label for="variation_id">Variation <span class="req">*</span></label>
                <select id="variation_id" name="variation_id" required>
                    <option value="">-- Select variation --</option>
                    <?php foreach ($variations as $v): ?>
                        <option value="<?= (int)$v['variation_id'] ?>" <?= $formData['variation_id'] === (string)$v['variation_id'] ? 'selected' : '' ?>>
                            <?= e($v['variation_code'] . ' - ' . $v['variation_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="title">Picture Title <span class="req">*</span></label>
                <input type="text" id="title" name="title" maxlength="150" required value="<?= e($formData['title']) ?>"
                       placeholder="e.g. 3rd instar, side view">
            </div>
            <div class="form-group full">
                <label for="caption">Caption / Description</label>
                <textarea id="caption" name="caption" maxlength="1000"><?= e($formData['caption']) ?></textarea>
            </div>
            <div class="form-group full">
                <label for="photo">Picture <span class="req">*</span></label>
                <input type="file" id="photo" name="photo" required accept="image/jpeg,image/png,image/webp" data-preview="#photoPreview">
                <span class="help">JPG, PNG or WebP, up to 5 MB.</span>
                <img id="photoPreview" class="img-preview" alt="Preview of the selected picture">
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn">Upload Picture</button>
            <a class="btn btn-outline" href="<?= e(url('reference_library/index.php')) ?>">Cancel</a>
        </div>
    </div>
</form>

<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
