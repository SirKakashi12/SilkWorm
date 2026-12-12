<?php
/**
 * variations/_form.php - shared form for add.php and edit.php (not a page on its own).
 * Expects: $formData, $errors, $formAction, $cancelUrl; optional $editing, $recordCode, $currentPhoto.
 */
if (!isset($formData, $errors, $formAction, $cancelUrl)) {
    http_response_code(404);
    exit;
}
$editing      = !empty($editing);
$currentPhoto = $currentPhoto ?? null;
?>
<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <strong>Please fix the following:</strong>
        <ul style="margin:.4rem 0 0 1.2rem;padding:0">
            <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="card">
        <div class="form-grid">
            <?php if ($editing): ?>
            <div class="form-group">
                <label>Variation ID</label>
                <div><strong><?= e($recordCode ?? '') ?></strong></div>
                <span class="help">Assigned automatically; cannot be changed.</span>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="variation_name">Variation Name <span class="req">*</span></label>
                <input type="text" id="variation_name" name="variation_name" maxlength="100" required value="<?= e($formData['variation_name']) ?>">
            </div>

            <div class="form-group">
                <label for="color">Color</label>
                <input type="text" id="color" name="color" maxlength="60" value="<?= e($formData['color']) ?>" placeholder="e.g. Creamy white">
            </div>

            <div class="form-group full">
                <label for="appearance">Appearance</label>
                <input type="text" id="appearance" name="appearance" maxlength="255" value="<?= e($formData['appearance']) ?>"
                       placeholder="e.g. Plain body with dark head">
            </div>

            <div class="form-group full">
                <label for="description">Description</label>
                <textarea id="description" name="description" maxlength="2000"><?= e($formData['description']) ?></textarea>
            </div>

            <div class="form-group full">
                <label for="physical_characteristics">Physical Characteristics</label>
                <textarea id="physical_characteristics" name="physical_characteristics" maxlength="2000"><?= e($formData['physical_characteristics']) ?></textarea>
            </div>

            <div class="form-group full">
                <label for="photo">Reference Photograph</label>
                <?php if ($currentPhoto): ?>
                    <div><img src="<?= e(url($currentPhoto)) ?>" alt="Current reference photo"
                              style="max-width:220px;max-height:220px;border:1px solid var(--border);border-radius:6px"></div>
                    <label style="font-weight:400"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label>
                <?php endif; ?>
                <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" data-preview="#photoPreview">
                <span class="help">Main picture for this variation. JPG, PNG or WebP, up to 5 MB.
                    More pictures can be added later in the Reference Library.</span>
                <img id="photoPreview" class="img-preview" alt="Preview of the selected photo">
            </div>

            <div class="form-group full">
                <label for="notes">Additional Notes</label>
                <textarea id="notes" name="notes" maxlength="2000"><?= e($formData['notes']) ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn"><?= $editing ? 'Save Changes' : 'Save Variation' ?></button>
            <a class="btn btn-outline" href="<?= e($cancelUrl) ?>">Cancel</a>
        </div>
    </div>
</form>
