<?php
/**
 * eggs/_form.php - shared form for add.php and edit.php (not a page on its own).
 * Expects: $formData, $errors, $lookups, $formAction, optional $editing / $recordCode.
 */
if (!isset($formData, $errors, $lookups, $formAction)) {
    http_response_code(404);
    exit;
}
$editing = !empty($editing);
?>
<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <strong>Please fix the following:</strong>
        <ul style="margin:.4rem 0 0 1.2rem;padding:0">
            <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($formAction) ?>">
    <?= csrf_field() ?>
    <div class="card">
        <div class="form-grid">
            <?php if ($editing): ?>
            <div class="form-group">
                <label>Egg Record ID</label>
                <div><strong><?= e($recordCode ?? '') ?></strong></div>
                <span class="help">Assigned automatically; cannot be changed.</span>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="batch_name">Egg Batch Name / Identifier <span class="req">*</span></label>
                <input type="text" id="batch_name" name="batch_name" maxlength="100" required
                       value="<?= e($formData['batch_name']) ?>">
            </div>

            <div class="form-group">
                <label for="egg_count">Egg Count <span class="req">*</span></label>
                <input type="number" id="egg_count" name="egg_count" min="0" max="10000000" step="1" required
                       value="<?= e($formData['egg_count']) ?>">
                <span class="help">Counted manually by staff.</span>
            </div>

            <div class="form-group">
                <label for="collection_date">Collection Date <span class="req">*</span></label>
                <input type="date" id="collection_date" name="collection_date" max="<?= e(date('Y-m-d')) ?>" required
                       value="<?= e($formData['collection_date']) ?>">
            </div>

            <div class="form-group">
                <label for="generation_id">Generation <span class="req">*</span></label>
                <select id="generation_id" name="generation_id" required>
                    <option value="">-- Select generation --</option>
                    <?php foreach ($lookups['generations'] as $g): ?>
                        <option value="<?= (int)$g['generation_id'] ?>"
                            <?= (string)$formData['generation_id'] === (string)$g['generation_id'] ? 'selected' : '' ?>>
                            <?= e($g['generation_code'] . ' - ' . $g['generation_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="help">
                    <?php if (is_admin()): ?>
                        Not in the list? <a href="<?= e(url('generations/add.php?return=eggs')) ?>">Register a new generation</a>
                        (you will come back here; anything typed on this page is not kept).
                    <?php else: ?>
                        Not in the list? Ask an administrator to register the new generation.
                    <?php endif; ?>
                </span>
            </div>

            <div class="form-group">
                <label for="variation_id">Larval Variation (optional)</label>
                <select id="variation_id" name="variation_id">
                    <option value="">-- None / unknown --</option>
                    <?php foreach ($lookups['variations'] as $v): ?>
                        <option value="<?= (int)$v['variation_id'] ?>"
                            <?= (string)$formData['variation_id'] === (string)$v['variation_id'] ? 'selected' : '' ?>>
                            <?= e($v['variation_code'] . ' - ' . $v['variation_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$lookups['variations']): ?><span class="help">No variations registered yet.</span><?php endif; ?>
            </div>

            <div class="form-group">
                <label for="parent_larva_id">Parent Larval Group (optional)</label>
                <select id="parent_larva_id" name="parent_larva_id">
                    <option value="">-- None / unknown --</option>
                    <?php foreach ($lookups['larvae'] as $l): ?>
                        <option value="<?= (int)$l['larva_id'] ?>"
                            <?= (string)$formData['parent_larva_id'] === (string)$l['larva_id'] ? 'selected' : '' ?>>
                            <?= e($l['group_code'] . ' - ' . $l['group_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$lookups['larvae']): ?><span class="help">No larval groups registered yet.</span><?php endif; ?>
            </div>

            <div class="form-group full">
                <label for="observations">Observations / Remarks</label>
                <textarea id="observations" name="observations" maxlength="2000"><?= e($formData['observations']) ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn"><?= $editing ? 'Save Changes' : 'Save Egg Record' ?></button>
            <a class="btn btn-outline" href="<?= e(url('eggs/index.php')) ?>">Cancel</a>
        </div>
    </div>
</form>
