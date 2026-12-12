<?php
/**
 * variations/view.php - one variation: details, main photo, and every larval group
 * and egg batch associated with it.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare(
    'SELECT v.*, u.full_name AS creator,
            (SELECT COUNT(*) FROM reference_images r WHERE r.variation_id = v.variation_id) AS image_count
       FROM variations v LEFT JOIN users u ON u.user_id = v.created_by
      WHERE v.variation_id = :id'
);
$stmt->execute([':id' => $id]);
$var = $stmt->fetch();

if (!$var) {
    set_flash('error', 'Variation not found.');
    redirect(url('variations/index.php'));
}

$stmt = $pdo->prepare(
    'SELECT l.larva_id, l.group_code, l.group_name, l.observation_date, g.generation_code
       FROM larvae l JOIN generations g ON g.generation_id = l.generation_id
      WHERE l.variation_id = :id ORDER BY l.observation_date DESC, l.larva_id DESC'
);
$stmt->execute([':id' => $id]);
$larvae = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT e.egg_id, e.record_code, e.batch_name, e.egg_count, e.collection_date
       FROM eggs e WHERE e.variation_id = :id ORDER BY e.collection_date DESC, e.egg_id DESC'
);
$stmt->execute([':id' => $id]);
$eggs = $stmt->fetchAll();

$pageTitle = 'Variation ' . $var['variation_code'];
$activeNav = 'variations';
include __DIR__ . '/../includes/header.php';
$dash = '&mdash;';
?>

<div class="page-head">
    <div>
        <h2><?= e($var['variation_code']) ?> &mdash; <?= e($var['variation_name']) ?></h2>
        <p><?= count($larvae) ?> larval group(s) &middot; <?= count($eggs) ?> egg batch(es) &middot; <?= (int)$var['image_count'] ?> additional picture(s)</p>
    </div>
    <div class="no-print">
        <a class="btn btn-outline" href="<?= e(url('reference_library/view.php?id=' . $id)) ?>">Reference Library entry</a>
        <?php if (is_admin()): ?>
            <a class="btn" href="<?= e(url('variations/edit.php?id=' . $id)) ?>">Edit</a>
        <?php endif; ?>
        <button type="button" class="btn btn-outline" onclick="window.print()">Print</button>
        <a class="btn btn-outline" href="<?= e(url('variations/index.php')) ?>">Back to list</a>
        <?php if (is_admin()): ?>
        <form method="post" action="<?= e(url('variations/delete.php')) ?>" style="display:inline"
              data-confirm="Delete variation <?= e($var['variation_code']) ?>? Its reference pictures will be deleted, and larval groups or egg batches using it will become unassigned. This cannot be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn btn-danger">Delete</button>
        </form>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="card-head"><h3>Details</h3></div>
    <?php if ($var['reference_photo']): ?>
        <p><img src="<?= e(url($var['reference_photo'])) ?>" alt="Reference photo of <?= e($var['variation_name']) ?>"
                style="max-width:100%;max-height:340px;border:1px solid var(--border);border-radius:6px"></p>
    <?php endif; ?>
    <div class="form-grid">
        <div class="form-group"><label>Variation ID</label><div><?= e($var['variation_code']) ?></div></div>
        <div class="form-group"><label>Variation Name</label><div><?= e($var['variation_name']) ?></div></div>
        <div class="form-group"><label>Color</label><div><?= $var['color'] !== null ? e($var['color']) : $dash ?></div></div>
        <div class="form-group"><label>Appearance</label><div><?= $var['appearance'] !== null ? e($var['appearance']) : $dash ?></div></div>
        <div class="form-group full"><label>Description</label><div><?= $var['description'] !== null ? nl2br(e($var['description'])) : $dash ?></div></div>
        <div class="form-group full"><label>Physical Characteristics</label><div><?= $var['physical_characteristics'] !== null ? nl2br(e($var['physical_characteristics'])) : $dash ?></div></div>
        <div class="form-group full"><label>Additional Notes</label><div><?= $var['notes'] !== null ? nl2br(e($var['notes'])) : $dash ?></div></div>
        <div class="form-group"><label>Registered By</label><div><?= $var['creator'] !== null ? e($var['creator']) : $dash ?></div></div>
        <div class="form-group"><label>Date Created</label><div><?= e(date('M d, Y g:i A', strtotime($var['created_at']))) ?></div></div>
        <div class="form-group"><label>Last Updated</label><div><?= e(date('M d, Y g:i A', strtotime($var['updated_at']))) ?></div></div>
    </div>
    <p class="help" style="margin-bottom:0">Reference information only. Identification of a larva is always verified by staff.</p>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h3>Larval Groups with this Variation</h3>
            <a class="btn btn-sm btn-outline no-print" href="<?= e(url('larvae/index.php?variation_id=' . $id)) ?>">Open in list</a>
        </div>
        <?php if (!$larvae): ?><p class="empty">No larval groups are assigned to this variation.</p>
        <?php else: ?>
        <div class="table-wrap"><table class="data">
            <thead><tr><th>ID</th><th>Group</th><th>Generation</th><th>Observed</th></tr></thead>
            <tbody>
            <?php foreach ($larvae as $r): ?>
                <tr>
                    <td><a href="<?= e(url('larvae/view.php?id=' . (int)$r['larva_id'])) ?>"><?= e($r['group_code']) ?></a></td>
                    <td><?= e($r['group_name']) ?></td>
                    <td><?= e($r['generation_code']) ?></td>
                    <td><?= e(date('M d, Y', strtotime($r['observation_date']))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head">
            <h3>Egg Batches with this Variation</h3>
            <a class="btn btn-sm btn-outline no-print" href="<?= e(url('eggs/index.php?variation_id=' . $id)) ?>">Open in list</a>
        </div>
        <?php if (!$eggs): ?><p class="empty">No egg batches are assigned to this variation.</p>
        <?php else: ?>
        <div class="table-wrap"><table class="data">
            <thead><tr><th>ID</th><th>Batch</th><th class="num">Eggs</th><th>Collected</th></tr></thead>
            <tbody>
            <?php foreach ($eggs as $r): ?>
                <tr>
                    <td><a href="<?= e(url('eggs/view.php?id=' . (int)$r['egg_id'])) ?>"><?= e($r['record_code']) ?></a></td>
                    <td><?= e($r['batch_name']) ?></td>
                    <td class="num"><?= number_format((int)$r['egg_count']) ?></td>
                    <td><?= e(date('M d, Y', strtotime($r['collection_date']))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
