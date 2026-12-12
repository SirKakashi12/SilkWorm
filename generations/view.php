<?php
/**
 * generations/view.php - one generation: lineage (ancestors and successors), linked egg
 * batches and larval groups, and its change history (from activity_logs).
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare(
    'SELECT g.*, p.generation_code AS parent_code, p.generation_name AS parent_name, u.full_name AS creator
       FROM generations g
       LEFT JOIN generations p ON p.generation_id = g.parent_generation_id
       LEFT JOIN users u ON u.user_id = g.created_by
      WHERE g.generation_id = :id'
);
$stmt->execute([':id' => $id]);
$gen = $stmt->fetch();

if (!$gen) {
    set_flash('error', 'Generation not found.');
    redirect(url('generations/index.php'));
}

[$byParent, $byId] = load_generation_tree($pdo);
$ancestors = gen_ancestors($byId, $id);

$stmt = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(egg_count), 0) FROM eggs WHERE generation_id = :id');
$stmt->execute([':id' => $id]);
[$eggBatches, $eggTotal] = $stmt->fetch(PDO::FETCH_NUM);

$stmt = $pdo->prepare(
    'SELECT egg_id, record_code, batch_name, egg_count, collection_date FROM eggs
      WHERE generation_id = :id ORDER BY collection_date DESC, egg_id DESC LIMIT 10'
);
$stmt->execute([':id' => $id]);
$eggs = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM larvae WHERE generation_id = :id');
$stmt->execute([':id' => $id]);
$larvaeCount = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT l.larva_id, l.group_code, l.group_name, l.observation_date, v.variation_name
       FROM larvae l LEFT JOIN variations v ON v.variation_id = l.variation_id
      WHERE l.generation_id = :id ORDER BY l.observation_date DESC, l.larva_id DESC LIMIT 10'
);
$stmt->execute([':id' => $id]);
$larvae = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT a.created_at, a.action, a.description, u.full_name
       FROM activity_logs a LEFT JOIN users u ON u.user_id = a.user_id
      WHERE a.module = :m AND a.record_id = :id
      ORDER BY a.created_at DESC, a.log_id DESC LIMIT 20'
);
$stmt->execute([':m' => 'generations', ':id' => $id]);
$history = $stmt->fetchAll();

$pageTitle = 'Generation ' . $gen['generation_code'];
$activeNav = 'generations';
include __DIR__ . '/../includes/header.php';
$dash = '&mdash;';
?>

<div class="page-head">
    <div>
        <h2><?= e($gen['generation_code']) ?> &mdash; <?= e($gen['generation_name']) ?></h2>
        <p><?= number_format((int)$eggBatches) ?> egg batch(es) &middot; <?= number_format((int)$eggTotal) ?> egg(s) &middot; <?= $larvaeCount ?> larval group(s)</p>
    </div>
    <div class="no-print">
        <?php if (is_admin()): ?>
            <a class="btn" href="<?= e(url('generations/edit.php?id=' . $id)) ?>">Edit</a>
        <?php endif; ?>
        <button type="button" class="btn btn-outline" onclick="window.print()">Print</button>
        <a class="btn btn-outline" href="<?= e(url('generations/index.php')) ?>">Back to list</a>
        <?php if (is_admin()): ?>
        <form method="post" action="<?= e(url('generations/delete.php')) ?>" style="display:inline"
              data-confirm="Delete generation <?= e($gen['generation_code']) ?>? This only works if nothing uses it. This cannot be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn btn-danger">Delete</button>
        </form>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="card-head"><h3>Lineage</h3></div>
    <p style="margin:.2rem 0 .8rem">
        <?php foreach ($ancestors as $a): ?>
            <a href="<?= e(url('generations/view.php?id=' . (int)$a['generation_id'])) ?>"><?= e($a['generation_code']) ?></a> &rarr;
        <?php endforeach; ?>
        <strong><?= e($gen['generation_code']) ?></strong>
        <?php if (!$ancestors): ?><span class="help">(first generation &mdash; no parent)</span><?php endif; ?>
    </p>
    <h4 style="margin:.4rem 0">Successor generations</h4>
    <?php if (empty($byParent[$id])): ?>
        <p class="empty">No generation descends from this one yet.</p>
    <?php else: render_generation_tree($byParent, $id); endif; ?>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="card-head"><h3>Details</h3></div>
    <div class="form-grid">
        <div class="form-group"><label>Generation ID</label><div><?= e($gen['generation_code']) ?></div></div>
        <div class="form-group"><label>Name</label><div><?= e($gen['generation_name']) ?></div></div>
        <div class="form-group"><label>Parent Generation</label>
            <div><?= $gen['parent_code'] !== null
                ? '<a href="' . e(url('generations/view.php?id=' . (int)$gen['parent_generation_id'])) . '">' . e($gen['parent_code'] . ' - ' . $gen['parent_name']) . '</a>'
                : $dash ?></div></div>
        <div class="form-group"><label>Start Date</label><div><?= $gen['start_date'] ? e(date('F d, Y', strtotime($gen['start_date']))) : $dash ?></div></div>
        <div class="form-group"><label>Registered By</label><div><?= $gen['creator'] !== null ? e($gen['creator']) : $dash ?></div></div>
        <div class="form-group"><label>Date Created</label><div><?= e(date('M d, Y g:i A', strtotime($gen['created_at']))) ?></div></div>
        <div class="form-group"><label>Last Updated</label><div><?= e(date('M d, Y g:i A', strtotime($gen['updated_at']))) ?></div></div>
        <div class="form-group full"><label>Notes</label><div><?= $gen['notes'] !== null ? nl2br(e($gen['notes'])) : $dash ?></div></div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h3>Egg Batches</h3>
            <a class="btn btn-sm btn-outline" href="<?= e(url('eggs/index.php?generation_id=' . $id)) ?>">View all</a>
        </div>
        <?php if (!$eggs): ?><p class="empty">No egg records in this generation.</p>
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

    <div class="card">
        <div class="card-head">
            <h3>Larval Groups</h3>
            <a class="btn btn-sm btn-outline" href="<?= e(url('larvae/index.php?generation_id=' . $id)) ?>">View all</a>
        </div>
        <?php if (!$larvae): ?><p class="empty">No larval groups in this generation.</p>
        <?php else: ?>
        <div class="table-wrap"><table class="data">
            <thead><tr><th>ID</th><th>Group</th><th>Variation</th><th>Observed</th></tr></thead>
            <tbody>
            <?php foreach ($larvae as $r): ?>
                <tr>
                    <td><a href="<?= e(url('larvae/view.php?id=' . (int)$r['larva_id'])) ?>"><?= e($r['group_code']) ?></a></td>
                    <td><?= e($r['group_name']) ?></td>
                    <td><?= $r['variation_name'] !== null ? e($r['variation_name']) : $dash ?></td>
                    <td><?= e(date('M d, Y', strtotime($r['observation_date']))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:1rem">
    <div class="card-head"><h3>Generation History</h3></div>
    <?php if (!$history): ?>
        <p class="empty">No history entries.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="data">
        <thead><tr><th>When</th><th>Action</th><th>Details</th><th>By</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
            <tr>
                <td style="white-space:nowrap"><?= e(date('M d, Y g:i A', strtotime($h['created_at']))) ?></td>
                <td><?= e($h['action']) ?></td>
                <td><?= $h['description'] !== null ? e($h['description']) : $dash ?></td>
                <td><?= $h['full_name'] !== null ? e($h['full_name']) : $dash ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
