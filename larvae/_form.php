<?php
/**
 * larvae/_form.php - shared form for add.php and edit.php (not a page on its own).
 * Expects: $formData, $errors, $lookups, $formAction; optional $editing, $recordCode, $currentPhoto, $selfId.
 */
if (!isset($formData, $errors, $lookups, $formAction)) {
    http_response_code(404);
    exit;
}
$editing      = !empty($editing);
$currentPhoto = $currentPhoto ?? null;
$selfId       = $selfId ?? 0;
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
                <label>Larval Group ID</label>
                <div><strong><?= e($recordCode ?? '') ?></strong></div>
                <span class="help">Assigned automatically; cannot be changed.</span>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="group_name">Larval Group Name / Identifier <span class="req">*</span></label>
                <input type="text" id="group_name" name="group_name" maxlength="100" required value="<?= e($formData['group_name']) ?>">
            </div>

            <div class="form-group">
                <label for="generation_id">Generation <span class="req">*</span></label>
                <select id="generation_id" name="generation_id" required>
                    <option value="">-- Select generation --</option>
                    <?php foreach ($lookups['generations'] as $g): ?>
                        <option value="<?= (int)$g['generation_id'] ?>" <?= (string)$formData['generation_id'] === (string)$g['generation_id'] ? 'selected' : '' ?>>
                            <?= e($g['generation_code'] . ' - ' . $g['generation_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="help">
                    <?php if (is_admin()): ?>
                        Not in the list? <a href="<?= e(url('generations/add.php?return=larvae')) ?>">Register a new generation</a>
                        (you will come back here; anything typed on this page is not kept).
                    <?php else: ?>
                        Not in the list? Ask an administrator to register the new generation.
                    <?php endif; ?>
                </span>
            </div>

            <div class="form-group">
                <label for="variation_id">Variation (optional)</label>
                <select id="variation_id" name="variation_id">
                    <option value="">-- None / not yet identified --</option>
                    <?php foreach ($lookups['variations'] as $v): ?>
                        <option value="<?= (int)$v['variation_id'] ?>" <?= (string)$formData['variation_id'] === (string)$v['variation_id'] ? 'selected' : '' ?>>
                            <?= e($v['variation_code'] . ' - ' . $v['variation_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="help">Identification is verified by staff; pick the variation you have confirmed.</span>
            </div>

            <div class="form-group">
                <label for="parent_larva_id">Parent Group (optional)</label>
                <select id="parent_larva_id" name="parent_larva_id">
                    <option value="">-- None --</option>
                    <?php foreach ($lookups['larvae'] as $l): ?>
                        <?php if ((int)$l['larva_id'] === (int)$selfId) continue; ?>
                        <option value="<?= (int)$l['larva_id'] ?>" <?= (string)$formData['parent_larva_id'] === (string)$l['larva_id'] ? 'selected' : '' ?>>
                            <?= e($l['group_code'] . ' - ' . $l['group_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="observation_date">Observation Date <span class="req">*</span></label>
                <input type="date" id="observation_date" name="observation_date" required
                       max="<?= e(date('Y-m-d')) ?>" value="<?= e($formData['observation_date']) ?>">
            </div>

            <div class="form-group">
                <label for="color">Color</label>
                <input type="text" id="color" name="color" maxlength="60" value="<?= e($formData['color']) ?>" placeholder="e.g. Creamy white">
            </div>

            <div class="form-group full">
                <label for="appearance">Appearance</label>
                <input type="text" id="appearance" name="appearance" maxlength="255" value="<?= e($formData['appearance']) ?>"
                       placeholder="e.g. Plain body, dark head, no markings">
            </div>

            <div class="form-group full">
                <label for="physical_characteristics">Physical Characteristics</label>
                <textarea id="physical_characteristics" name="physical_characteristics" maxlength="2000"><?= e($formData['physical_characteristics']) ?></textarea>
            </div>

            <div class="form-group full">
                <label for="photo">Photograph</label>
                <?php if ($currentPhoto): ?>
                    <div>
                        <img src="<?= e(url($currentPhoto)) ?>" alt="Current photo" style="max-width:220px;max-height:220px;border:1px solid var(--border);border-radius:6px">
                    </div>
                    <label style="font-weight:400"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label>
                <?php endif; ?>
                <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" data-preview="#photoPreview">
                <span class="help">JPG, PNG or WebP, up to 5 MB.<?= $currentPhoto ? ' Choosing a new file replaces the current photo.' : '' ?></span>
                <img id="photoPreview" class="img-preview" alt="Preview of the selected photo">
            </div>

            <div class="form-group full">
                <label for="remarks">Remarks</label>
                <textarea id="remarks" name="remarks" maxlength="2000"><?= e($formData['remarks']) ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn"><?= $editing ? 'Save Changes' : 'Save Larval Group' ?></button>
            <a class="btn btn-outline" href="<?= e(url('larvae/index.php')) ?>">Cancel</a>
        </div>
    </div>
</form>
