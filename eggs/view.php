<?php
/**
 * eggs/view.php - one egg record, its details and egg-count history.
 * Also handles "Record a new count" (POST action=add_count).
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare(
    'SELECT e.*, g.generation_code, g.generation_name, v.variation_name,
            l.group_code AS parent_code, l.group_name AS parent_name, u.full_name AS creator
       FROM eggs e
       JOIN generations g ON g.generation_id = e.generation_id
       LEFT JOIN variations v ON v.variation_id = e.variation_id
       LEFT JOIN larvae l ON l.larva_id = e.parent_larva_id
       LEFT JOIN users u ON u.user_id = e.created_by
      WHERE e.egg_id = :id'
);
$stmt->execute([':id' => $id]);
$egg = $stmt->fetch();

if (!$egg) {
    set_flash('error', 'Egg record not found.');
    redirect(url('eggs/index.php'));
}

/* ---------- Record a new count ---------- */
$countErrors = [];
$countForm   = ['observation_date' => date('Y-m-d'), 'egg_count' => '', 'notes' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && input_str($_POST, 'action') === 'add_count') {
    $countForm = [
        'observation_date' => input_str($_POST, 'observation_date'),
        'egg_count'        => input_str($_POST, 'egg_count'),
        'notes'            => input_str($_POST, 'notes'),
    ];
    if (!csrf_verify()) {
        $countErrors[] = 'Your session expired. Please try again.';
    } else {
        if (!valid_date($countForm['observation_date'])) {
            $countErrors[] = 'Please enter a valid date.';
        } elseif ($countForm['observation_date'] > date('Y-m-d')) {
            $countErrors[] = 'The date cannot be in the future.';
        }
        if (!preg_match('/^\d+$/', $countForm['egg_count']) || (int)$countForm['egg_count'] > 10000000) {
            $countErrors[] = 'Egg count must be a whole number from 0 to 10,000,000.';
        }
        if (mb_strlen($countForm['notes']) > 500) {
            $countErrors[] = 'Notes are limited to 500 characters.';
        }

        if (!$countErrors) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO egg_observations (egg_id, observation_date, egg_count, notes, recorded_by)
                     VALUES (:id, :d, :c, :n, :uid)'
                )->execute([
                    ':id' => $id, ':d' => $countForm['observation_date'], ':c' => (int)$countForm['egg_count'],
                    ':n' => $countForm['notes'] !== '' ? $countForm['notes'] : null, ':uid' => $user['user_id'],
                ]);
                // Current count = the most recent entry in the history
                $pdo->prepare(
                    'UPDATE eggs SET egg_count = (
                        SELECT egg_count FROM egg_observations WHERE egg_id = :id1
                         ORDER BY observation_date DESC, observation_id DESC LIMIT 1)
                      WHERE egg_id = :id2'
                )->execute([':id1' => $id, ':id2' => $id]);
                $pdo->commit();

                log_activity('UPDATE', 'eggs', $id, "Recorded new egg count ({$countForm['egg_count']}) for {$egg['record_code']}");
                set_flash('success', 'New egg count recorded.');
                redirect(url('eggs/view.php?id=' . $id));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Egg count add failed: ' . $t->getMessage());
                $countErrors[] = 'The count could not be saved. Please try again.';
            }
        }
    }
}

/* ---------- Count history ---------- */
$stmt = $pdo->prepare(
    'SELECT o.observation_date, o.egg_count, o.notes, o.created_at, u.full_name
       FROM egg_observations o
       LEFT JOIN users u ON u.user_id = o.recorded_by
      WHERE o.egg_id = :id
      ORDER BY o.observation_date DESC, o.observation_id DESC'
);
$stmt->execute([':id' => $id]);
$history = $stmt->fetchAll();

$pageTitle = 'Egg Record ' . $egg['record_code'];
$activeNav = 'eggs';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h2><?= e($egg['record_code']) ?> &mdash; <?= e($egg['batch_name']) ?></h2>
        <p>Current egg count: <strong><?= number_format((int)$egg['egg_count']) ?></strong></p>
    </div>
    <div class="no-print">
        <a class="btn" href="<?= e(url('eggs/edit.php?id=' . $id)) ?>">Edit</a>
        <button type="button" class="btn btn-outline" onclick="window.print()">Print</button>
        <a class="btn btn-outline" href="<?= e(url('eggs/index.php')) ?>">Back to list</a>
        <?php if (is_admin()): ?>
        <form method="post" action="<?= e(url('eggs/delete.php')) ?>" style="display:inline"
              data-confirm="Delete egg record <?= e($egg['record_code']) ?>? Its egg-count history will also be deleted. This cannot be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn btn-danger">Delete</button>
        </form>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="card-head"><h3>Details</h3></div>
    <div class="form-grid">
        <div class="form-group"><label>Egg Record ID</label><div><?= e($egg['record_code']) ?></div></div>
        <div class="form-group"><label>Batch Name</label><div><?= e($egg['batch_name']) ?></div></div>
        <div class="form-group"><label>Egg Count</label><div><?= number_format((int)$egg['egg_count']) ?></div></div>
        <div class="form-group"><label>Collection Date</label><div><?= e(date('F d, Y', strtotime($egg['collection_date']))) ?></div></div>
        <div class="form-group"><label>Generation</label><div><?= e($egg['generation_code'] . ' - ' . $egg['generation_name']) ?></div></div>
        <div class="form-group"><label>Larval Variation</label><div><?= $egg['variation_name'] !== null ? e($egg['variation_name']) : '&mdash;' ?></div></div>
        <div class="form-group"><label>Parent Larval Group</label><div><?= $egg['parent_code'] !== null ? e($egg['parent_code'] . ' - ' . $egg['parent_name']) : '&mdash;' ?></div></div>
        <div class="form-group"><label>Recorded By</label><div><?= $egg['creator'] !== null ? e($egg['creator']) : '&mdash;' ?></div></div>
        <div class="form-group"><label>Date Created</label><div><?= e(date('M d, Y g:i A', strtotime($egg['created_at']))) ?></div></div>
        <div class="form-group"><label>Last Updated</label><div><?= e(date('M d, Y g:i A', strtotime($egg['updated_at']))) ?></div></div>
        <div class="form-group full"><label>Observations</label>
            <div><?= $egg['observations'] !== null && $egg['observations'] !== '' ? nl2br(e($egg['observations'])) : '&mdash;' ?></div></div>
    </div>
</div>

<div class="card no-print" style="margin-bottom:1rem">
    <div class="card-head"><h3>Record a New Egg Count</h3></div>
    <?php if ($countErrors): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach ($countErrors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('eggs/view.php?id=' . $id)) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_count">
        <div class="form-grid">
            <div class="form-group">
                <label for="observation_date">Date <span class="req">*</span></label>
                <input type="date" id="observation_date" name="observation_date" required
                       max="<?= e(date('Y-m-d')) ?>" value="<?= e($countForm['observation_date']) ?>">
            </div>
            <div class="form-group">
                <label for="egg_count">New Egg Count <span class="req">*</span></label>
                <input type="number" id="egg_count" name="egg_count" min="0" max="10000000" step="1" required
                       value="<?= e($countForm['egg_count']) ?>">
            </div>
            <div class="form-group full">
                <label for="notes">Notes</label>
                <input type="text" id="notes" name="notes" maxlength="500" value="<?= e($countForm['notes']) ?>"
                       placeholder="e.g. Recount after removing unhatched eggs">
            </div>
        </div>
        <div class="form-actions"><button type="submit" class="btn">Save Count</button></div>
    </form>
</div>

<div class="card">
    <div class="card-head"><h3>Egg-Count History</h3></div>
    <?php if (!$history): ?>
        <p class="empty">No history entries.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Date</th><th class="num">Count</th><th class="num">Change</th><th>Notes</th><th>Recorded By</th></tr></thead>
            <tbody>
            <?php foreach ($history as $i => $h):
                $diff = isset($history[$i + 1]) ? (int)$h['egg_count'] - (int)$history[$i + 1]['egg_count'] : null; ?>
                <tr>
                    <td><?= e(date('M d, Y', strtotime($h['observation_date']))) ?></td>
                    <td class="num"><?= number_format((int)$h['egg_count']) ?></td>
                    <td class="num"><?php
                        if ($diff === null)      { echo '&mdash;'; }
                        elseif ($diff > 0)       { echo '+' . number_format($diff); }
                        elseif ($diff < 0)       { echo '-' . number_format(abs($diff)); }
                        else                     { echo '0'; } ?></td>
                    <td><?= $h['notes'] !== null ? e($h['notes']) : '&mdash;' ?></td>
                    <td><?= $h['full_name'] !== null ? e($h['full_name']) : '&mdash;' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
