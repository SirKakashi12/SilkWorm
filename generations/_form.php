<?php
/**
 * generations/_form.php - shared form for add.php and edit.php (not a page on its own).
 * Expects: $formData, $errors, $parents, $formAction, $cancelUrl; optional $editing, $recordCode, $returnKey.
 */
if (!isset($formData, $errors, $parents, $formAction, $cancelUrl)) {
    http_response_code(404);
    exit;
}
$editing   = !empty($editing);
$returnKey = $returnKey ?? '';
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
    <?php if ($returnKey !== ''): ?><input type="hidden" name="return" value="<?= e($returnKey) ?>"><?php endif; ?>
    <div class="card">
        <div class="form-grid">
            <?php if ($editing): ?>
            <div class="form-group">
                <label>Generation ID</label>
                <div><strong><?= e($recordCode ?? '') ?></strong></div>
                <span class="help">Assigned automatically; cannot be changed.</span>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="generation_name">Generation Name <span class="req">*</span></label>
                <input type="text" id="generation_name" name="generation_name" maxlength="100" required
                       value="<?= e($formData['generation_name']) ?>" placeholder="e.g. Generation 1 (F1)">
                <?php if (!$editing): ?><span class="help">The code (GEN-001, GEN-002, ...) is assigned automatically.</span><?php endif; ?>
            </div>

            <div class="form-group">
                <label for="start_date">Start Date</label>
                <input type="date" id="start_date" name="start_date" value="<?= e($formData['start_date']) ?>">
            </div>

            <div class="form-group">
                <label for="parent_generation_id">Parent Generation</label>
                <select id="parent_generation_id" name="parent_generation_id">
                    <option value="">-- None (first generation) --</option>
                    <?php foreach ($parents as $p): ?>
                        <option value="<?= (int)$p['generation_id'] ?>"
                            <?= (string)$formData['parent_generation_id'] === (string)$p['generation_id'] ? 'selected' : '' ?>>
                            <?= e($p['generation_code'] . ' - ' . $p['generation_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($editing): ?><span class="help">Any change of parent is written to this generation's history.</span><?php endif; ?>
            </div>

            <div class="form-group full">
                <label for="notes">Notes</label>
                <textarea id="notes" name="notes" maxlength="2000"><?= e($formData['notes']) ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn"><?= $editing ? 'Save Changes' : 'Save Generation' ?></button>
            <a class="btn btn-outline" href="<?= e($cancelUrl) ?>">Cancel</a>
        </div>
    </div>
</form>
