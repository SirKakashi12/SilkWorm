<?php
/**
 * larvae/view.php - one larval group: details, photo, lineage, related egg batches
 * and development history. Also handles "Add observation" (POST action=add_obs).
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare(
    'SELECT l.*, g.generation_code, g.generation_name, v.variation_name,
            p.group_code AS parent_code, p.group_name AS parent_name, u.full_name AS creator
       FROM larvae l
       JOIN generations g ON g.generation_id = l.generation_id
       LEFT JOIN variations v ON v.variation_id = l.variation_id
       LEFT JOIN larvae p ON p.larva_id = l.parent_larva_id
       LEFT JOIN users u ON u.user_id = l.created_by
      WHERE l.larva_id = :id'
);
$stmt->execute([':id' => $id]);
$larva = $stmt->fetch();

if (!$larva) {
    set_flash('error', 'Larval group not found.');
    redirect(url('larvae/index.php'));
}

/* ---------- Add a development observation ---------- */
$obsErrors = [];
$obsForm   = ['observation_date' => date('Y-m-d'), 'growth_stage' => '', 'development_notes' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && input_str($_POST, 'action') === 'add_obs') {
    foreach ($obsForm as $k => $_) { $obsForm[$k] = input_str($_POST, $k); }

    if (!csrf_verify()) {
        $obsErrors[] = 'Your session expired. Please try again.';
    } else {
        if (!valid_date($obsForm['observation_date'])) {
            $obsErrors[] = 'Please enter a valid date.';
        } elseif ($obsForm['observation_date'] > date('Y-m-d')) {
            $obsErrors[] = 'The date cannot be in the future.';
        }
        if ($obsForm['growth_stage'] !== '' && !in_array($obsForm['growth_stage'], GROWTH_STAGES, true)) {
            $obsErrors[] = 'Please choose a growth stage from the list.';
        }
        if ($obsForm['growth_stage'] === '' && $obsForm['development_notes'] === '') {
            $obsErrors[] = 'Enter a growth stage or some development notes.';
        }
        if (mb_strlen($obsForm['development_notes']) > 2000) {
            $obsErrors[] = 'Notes are limited to 2,000 characters.';
        }

        if (!$obsErrors) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO larval_observations (larva_id, observation_date, growth_stage, development_notes, recorded_by)
                     VALUES (:id, :d, :s, :n, :uid)'
                )->execute([
                    ':id' => $id, ':d' => $obsForm['observation_date'],
                    ':s' => $obsForm['growth_stage'] !== '' ? $obsForm['growth_stage'] : null,
                    ':n' => $obsForm['development_notes'] !== '' ? $obsForm['development_notes'] : null,
                    ':uid' => $user['user_id'],
                ]);
                $pdo->commit();
                log_activity('UPDATE', 'larvae', $id, "Added observation to {$larva['group_code']}");
                set_flash('success', 'Observation added.');
                redirect(url('larvae/view.php?id=' . $id));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Larval observation failed: ' . $t->getMessage());
                $obsErrors[] = 'The observation could not be saved. Please try again.';
            }
        }
    }
}

/* ---------- Related data ---------- */
$stmt = $pdo->prepare(
    'SELECT o.observation_date, o.growth_stage, o.development_notes, u.full_name
       FROM larval_observations o LEFT JOIN users u ON u.user_id = o.recorded_by
      WHERE o.larva_id = :id ORDER BY o.observation_date DESC, o.observation_id DESC'
);
$stmt->execute([':id' => $id]);
$history = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT larva_id, group_code, group_name FROM larvae WHERE parent_larva_id = :id ORDER BY group_code');
$stmt->execute([':id' => $id]);
$children = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT egg_id, record_code, batch_name, egg_count, collection_date FROM eggs
      WHERE parent_larva_id = :id ORDER BY collection_date DESC'
);
$stmt->execute([':id' => $id]);
$eggBatches = $stmt->fetchAll();

$pageTitle = 'Larval Group ' . $larva['group_code'];
$activeNav = 'larvae';
include __DIR__ . '/../includes/header.php';

$dash = '&mdash;';
?>

<div class="page-head">
    <div>
        <h2><?= e($larva['group_code']) ?> &mdash; <?= e($larva['group_name']) ?></h2>
        <p>Generation <?= e($larva['generation_code']) ?> &middot; <?= $larva['variation_name'] !== null ? e($larva['variation_name']) : 'variation not yet assigned' ?></p>
    </div>
    <div class="no-print">
        <a class="btn" href="<?= e(url('larvae/edit.php?id=' . $id)) ?>">Edit</a>
        <button type="button" class="btn btn-outline" onclick="window.print()">Print</button>
        <a class="btn btn-outline" href="<?= e(url('larvae/index.php')) ?>">Back to list</a>
        <?php if (is_admin()): ?>
        <form method="post" action="<?= e(url('larvae/delete.php')) ?>" style="display:inline"
              data-confirm="Delete larval group <?= e($larva['group_code']) ?>? Its observation history and photo will also be deleted. This cannot be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn btn-danger">Delete</button>
        </form>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="card-head"><h3>Details</h3></div>
    <?php if ($larva['photo_path']): ?>
        <p><img src="<?= e(url($larva['photo_path'])) ?>" alt="Photograph of <?= e($larva['group_name']) ?>"
                style="max-width:100%;max-height:340px;border:1px solid var(--border);border-radius:6px"></p>
    <?php endif; ?>
    <div class="form-grid">
        <div class="form-group"><label>Larval Group ID</label><div><?= e($larva['group_code']) ?></div></div>
        <div class="form-group"><label>Group Name</label><div><?= e($larva['group_name']) ?></div></div>
        <div class="form-group"><label>Generation</label><div><?= e($larva['generation_code'] . ' - ' . $larva['generation_name']) ?></div></div>
        <div class="form-group"><label>Variation</label><div><?= $larva['variation_name'] !== null ? e($larva['variation_name']) : $dash ?></div></div>
        <div class="form-group"><label>Parent Group</label>
            <div><?= $larva['parent_code'] !== null
                ? '<a href="' . e(url('larvae/view.php?id=' . (int)$larva['parent_larva_id'])) . '">' . e($larva['parent_code'] . ' - ' . $larva['parent_name']) . '</a>'
                : $dash ?></div></div>
        <div class="form-group"><label>Observation Date</label><div><?= e(date('F d, Y', strtotime($larva['observation_date']))) ?></div></div>
        <div class="form-group"><label>Color</label><div><?= $larva['color'] !== null ? e($larva['color']) : $dash ?></div></div>
        <div class="form-group"><label>Appearance</label><div><?= $larva['appearance'] !== null ? e($larva['appearance']) : $dash ?></div></div>
        <div class="form-group full"><label>Physical Characteristics</label>
            <div><?= $larva['physical_characteristics'] !== null ? nl2br(e($larva['physical_characteristics'])) : $dash ?></div></div>
        <div class="form-group full"><label>Remarks</label>
            <div><?= $larva['remarks'] !== null ? nl2br(e($larva['remarks'])) : $dash ?></div></div>
        <div class="form-group"><label>Recorded By</label><div><?= $larva['creator'] !== null ? e($larva['creator']) : $dash ?></div></div>
        <div class="form-group"><label>Date Created</label><div><?= e(date('M d, Y g:i A', strtotime($larva['created_at']))) ?></div></div>
        <div class="form-group"><label>Last Updated</label><div><?= e(date('M d, Y g:i A', strtotime($larva['updated_at']))) ?></div></div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h3>Child Groups</h3></div>
        <?php if (!$children): ?><p class="empty">No groups descend from this one.</p>
        <?php else: ?><ul style="margin:0;padding-left:1.2rem">
            <?php foreach ($children as $c): ?>
                <li><a href="<?= e(url('larvae/view.php?id=' . (int)$c['larva_id'])) ?>"><?= e($c['group_code']) ?></a> &mdash; <?= e($c['group_name']) ?></li>
            <?php endforeach; ?></ul>
        <?php endif; ?>
    </div>
    <div class="card">
        <div class="card-head"><h3>Egg Batches from this Group</h3></div>
        <?php if (!$eggBatches): ?><p class="empty">No egg batches are linked to this group.</p>
        <?php else: ?><ul style="margin:0;padding-left:1.2rem">
            <?php foreach ($eggBatches as $b): ?>
                <li><a href="<?= e(url('eggs/view.php?id=' . (int)$b['egg_id'])) ?>"><?= e($b['record_code']) ?></a>
                    &mdash; <?= e($b['batch_name']) ?> (<?= number_format((int)$b['egg_count']) ?> eggs)</li>
            <?php endforeach; ?></ul>
        <?php endif; ?>
    </div>
</div>

<div class="card no-print" style="margin:1rem 0">
    <div class="card-head"><h3>Add Development Observation</h3></div>
    <?php if ($obsErrors): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($obsErrors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('larvae/view.php?id=' . $id)) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_obs">
        <div class="form-grid">
            <div class="form-group">
                <label for="observation_date">Date <span class="req">*</span></label>
                <input type="date" id="observation_date" name="observation_date" required
                       max="<?= e(date('Y-m-d')) ?>" value="<?= e($obsForm['observation_date']) ?>">
            </div>
            <div class="form-group">
                <label for="growth_stage">Growth Stage</label>
                <select id="growth_stage" name="growth_stage">
                    <option value="">-- Not specified --</option>
                    <?php foreach (GROWTH_STAGES as $s): ?>
                        <option value="<?= e($s) ?>" <?= $obsForm['growth_stage'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group full">
                <label for="development_notes">Development Notes</label>
                <textarea id="development_notes" name="development_notes" maxlength="2000"><?= e($obsForm['development_notes']) ?></textarea>
            </div>
        </div>
        <div class="form-actions"><button type="submit" class="btn">Save Observation</button></div>
    </form>
</div>

<div class="card">
    <div class="card-head"><h3>Development History</h3></div>
    <?php if (!$history): ?>
        <p class="empty">No observations recorded yet.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Date</th><th>Growth Stage</th><th>Notes</th><th>Recorded By</th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td><?= e(date('M d, Y', strtotime($h['observation_date']))) ?></td>
                    <td><?= $h['growth_stage'] !== null ? e($h['growth_stage']) : $dash ?></td>
                    <td><?= $h['development_notes'] !== null ? nl2br(e($h['development_notes'])) : $dash ?></td>
                    <td><?= $h['full_name'] !== null ? e($h['full_name']) : $dash ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
