<?php
/**
 * includes/uploads.php
 * Secure image upload helpers (used by larvae now, reference library in Phase 7).
 * Allowed: JPG, PNG, WebP up to 5 MB. Files get random names; only the relative
 * path (e.g. uploads/larvae/ab12....jpg) is stored in the database.
 */

require_once __DIR__ . '/functions.php';

const UPLOAD_MAX_BYTES = 5242880; // 5 MB

/**
 * Handle one uploaded image.
 * Returns [relativePath|null, errorMessage|null].
 * [null, null] means no file was chosen (not an error).
 */
function handle_image_upload(array $file, string $subdir): array
{
    if (!in_array($subdir, ['larvae', 'references'], true)) {
        throw new InvalidArgumentException('Invalid upload folder');
    }
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return [null, 'The photo is too large (maximum 5 MB).'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, 'The photo could not be uploaded. Please try again.'];
    }
    if ($file['size'] > UPLOAD_MAX_BYTES) {
        return [null, 'The photo is too large (maximum 5 MB).'];
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return [null, 'Invalid upload.'];
    }

    // Must really be an image of an allowed type (checks content, not the file name)
    $info = @getimagesize($file['tmp_name']);
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if ($info === false || !isset($allowed[$info[2]])) {
        return [null, 'Only JPG, PNG or WebP images are allowed.'];
    }
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return [null, 'Only JPG, PNG or WebP images are allowed.'];
        }
    }

    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$info[2]];
    $dest = BASE_PATH . '/uploads/' . $subdir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return [null, 'The photo could not be saved on the server (check the uploads folder).'];
    }
    return ['uploads/' . $subdir . '/' . $name, null];
}

/** Delete a previously stored upload. Only paths we generated are accepted. */
function delete_upload(?string $relPath): void
{
    if ($relPath === null || !preg_match('#^uploads/(larvae|references)/[a-f0-9]{32}\.(jpg|png|webp)$#', $relPath)) {
        return;
    }
    $full = BASE_PATH . '/' . $relPath;
    if (is_file($full)) {
        @unlink($full);
    }
}
