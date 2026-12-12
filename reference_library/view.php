<?php
/**
 * reference_library/view.php - one library entry (a variation): description,
 * main photo and all additional reference pictures.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare(
    'SELECT v.*, (SELECT COUNT(*) FROM larvae l WHERE l.variation_id = v.variation_id) AS larval_groups
       FROM variations v WHERE v.variation_id = :id'
);
$stmt->execute([':id' => $id]);
$var = $stmt->fetch();

if (!$var) {
    set_flash('error', 'Library entry not found.');
    redirect(url('reference_library/index.php'));
}

$stmt = $pdo->prepare(
    'SELECT r.image_id, r.title, r.file_path, r.caption, r.created_at, u.full_name
       FROM reference_images r LEFT JOIN users u ON u.user_id = r.uploaded_by
      WHERE r.variation_id = :id ORDER BY r.created_at DESC, r.image_id DESC'
);
$stmt->execute([':id' => $id]);
$images = $stmt->fetchAll();

$pageTitle = $var['variation_name'] . ' - Reference Library';
$activeNav = 'reference';
include __DIR__ . '/../includes/header.php';
$dash = '&mdash;';
?>

<div class="page-head">
    <div>
        <h2><?= e($var['variation_name']) ?></h2>
        <p><?= e($var['variation_code']) ?> &middot; <?= (int)$var['larval_groups'] ?> larval group(s) recorded with this variation</p>
    </div>
    <div class="no-print">
        <?php if (is_admin()): ?>
            <a class="btn" href="<?= e(url('reference_library/upload.php?variation_id=' . $id)) ?>">+ Upload Picture</a>
        <?php endif; ?>
        <a class="btn btn-outline" href="<?= e(url('variations/view.php?id=' . $id)) ?>">Variation record</a>
        <button type="button" class="btn btn-outline" onclick="window.print()">Print</button>
        <a class="btn btn-outline" href="<?= e(url('reference_library/index.php')) ?>">Back to library</a>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <?php if ($var['reference_photo']): ?>
        <p><a href="<?= e(url($var['reference_photo'])) ?>" target="_blank" rel="noopener">
            <img src="<?= e(url($var['reference_photo'])) ?>" alt="Main reference photo of <?= e($var['variation_name']) ?>"
                 style="max-width:100%;max-height:360px;border:1px solid var(--border);border-radius:6px"></a></p>
    <?php endif; ?>
    <div class="form-grid">
        <div class="form-group"><label>Color</label><div><?= $var['color'] !== null ? e($var['color']) : $dash ?></div></div>
        <div class="form-group"><label>Appearance</label><div><?= $var['appearance'] !== null ? e($var['appearance']) : $dash ?></div></div>
        <div class="form-group full"><label>Description</label><div><?= $var['description'] !== null ? nl2br(e($var['description'])) : $dash ?></div></div>
        <div class="form-group full"><label>Physical Characteristics</label><div><?= $var['physical_characteristics'] !== null ? nl2br(e($var['physical_characteristics'])) : $dash ?></div></div>
        <div class="form-group full"><label>Additional Notes</label><div><?= $var['notes'] !== null ? nl2br(e($var['notes'])) : $dash ?></div></div>
    </div>
    <p class="help" style="margin-bottom:0">Use this entry as a guide only. A larva's identification must be confirmed by staff.</p>
</div>

<div class="card">
    <div class="card-head"><h3>Additional Reference Pictures</h3></div>
    <?php if (!$images): ?>
        <p class="empty">No additional pictures have been uploaded for this variation.</p>
    <?php else: ?>
    <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
        <?php foreach ($images as $img): ?>
            <figure style="margin:0;border:1px solid var(--border);border-radius:8px;padding:.6rem;background:#fff">
                <a href="<?= e(url($img['file_path'])) ?>" target="_blank" rel="noopener">
                    <img src="<?= e(url($img['file_path'])) ?>" alt="<?= e($img['title']) ?>" loading="lazy"
                         style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:6px">
                </a>
                <figcaption style="margin-top:.4rem">
                    <strong><?= e($img['title']) ?></strong>
                    <?php if ($img['caption'] !== null): ?><div style="font-size:.85rem"><?= nl2br(e($img['caption'])) ?></div><?php endif; ?>
                    <div class="help"><?= e(date('M d, Y', strtotime($img['created_at']))) ?><?= $img['full_name'] !== null ? ' &middot; ' . e($img['full_name']) : '' ?></div>
                    <?php if (is_admin()): ?>
                    <form method="post" action="<?= e(url('reference_library/delete.php')) ?>" class="no-print" style="margin-top:.4rem"
                          data-confirm="Delete the picture &quot;<?= e($img['title']) ?>&quot;? This cannot be undone.">
                        <?= csrf_field() ?>
                        <input type="hidden" name="image_id" value="<?= (int)$img['image_id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                    <?php endif; ?>
                </figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
