<?php
/**
 * admin/_user_form.php - shared form for user_add.php and user_edit.php (not a page on its own).
 * Expects: $formData, $errors, $formAction, $cancelUrl; optional $editing, $isSelf.
 */
if (!isset($formData, $errors, $formAction, $cancelUrl)) {
    http_response_code(404);
    exit;
}
$editing = !empty($editing);
$isSelf  = !empty($isSelf);
?>
<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <strong>Please fix the following:</strong>
        <ul style="margin:.4rem 0 0 1.2rem;padding:0">
            <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($formAction) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <div class="card">
        <div class="form-grid">
            <div class="form-group">
                <label for="username">Username <?= $editing ? '' : '<span class="req">*</span>' ?></label>
                <?php if ($editing): ?>
                    <div><strong><?= e($formData['username']) ?></strong></div>
                    <span class="help">The username cannot be changed.</span>
                <?php else: ?>
                    <input type="text" id="username" name="username" maxlength="50" required value="<?= e($formData['username']) ?>">
                    <span class="help">Letters, numbers, dot, dash or underscore (3-50 characters).</span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="full_name">Full Name <span class="req">*</span></label>
                <input type="text" id="full_name" name="full_name" maxlength="100" required value="<?= e($formData['full_name']) ?>">
            </div>

            <div class="form-group">
                <label for="email">Email (optional)</label>
                <input type="email" id="email" name="email" maxlength="120" value="<?= e($formData['email']) ?>">
            </div>

            <div class="form-group">
                <label for="role">Role <span class="req">*</span></label>
                <?php if ($isSelf): ?>
                    <div><span class="badge badge-admin">Admin</span></div>
                    <input type="hidden" name="role" value="admin">
                    <span class="help">You cannot change your own role.</span>
                <?php else: ?>
                    <select id="role" name="role" required>
                        <option value="staff" <?= $formData['role'] === 'staff' ? 'selected' : '' ?>>Staff (view, add and update records, reports)</option>
                        <option value="admin" <?= $formData['role'] === 'admin' ? 'selected' : '' ?>>Administrator (full access, users, deletes)</option>
                    </select>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="is_active">Account status</label>
                <?php if ($isSelf): ?>
                    <div>Active</div>
                    <input type="hidden" name="is_active" value="1">
                    <span class="help">You cannot deactivate your own account.</span>
                <?php else: ?>
                    <label style="font-weight:400"><input type="checkbox" id="is_active" name="is_active" value="1" <?= $formData['is_active'] === '1' ? 'checked' : '' ?>> Active (can log in)</label>
                    <span class="help">Deactivate instead of deleting to keep the user's history.</span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="password"><?= $editing ? 'New Password' : 'Password <span class="req">*</span>' ?></label>
                <input type="password" id="password" name="password" autocomplete="new-password" <?= $editing ? '' : 'required' ?>>
                <span class="help"><?= $editing ? 'Leave blank to keep the current password. ' : '' ?>At least 8 characters with a letter and a number.</span>
            </div>

            <div class="form-group">
                <label for="password_confirm">Confirm Password</label>
                <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" <?= $editing ? '' : 'required' ?>>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn"><?= $editing ? 'Save Changes' : 'Create User' ?></button>
            <a class="btn btn-outline" href="<?= e($cancelUrl) ?>">Cancel</a>
        </div>
    </div>
</form>
