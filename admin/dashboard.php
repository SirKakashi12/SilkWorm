<?php
/**
 * admin/dashboard.php
 * Real dashboard: every figure below comes from the database.
 * Accessible to both Administrator and Staff.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();

$user      = current_user();
$pageTitle = 'Dashboard';
$activeNav = 'dashboard';

$pdo = db();

/* ---------- Summary statistics ---------- */
$stats = $pdo->query(
    'SELECT
        (SELECT COUNT(*) FROM eggs)                       AS egg_records,
        (SELECT COALESCE(SUM(egg_count), 0) FROM eggs)    AS total_eggs,
        (SELECT COUNT(*) FROM larvae)                     AS larval_groups,
        (SELECT COUNT(*) FROM generations)                AS generations,
        (SELECT COUNT(*) FROM variations)                 AS variations,
        (SELECT COUNT(*) FROM reference_images)           AS ref_images'
)->fetch();

/* ---------- Latest egg-count entries ---------- */
$recentEggs = $pdo->query(
    'SELECT e.egg_id, e.record_code, e.batch_name, e.egg_count, e.collection_date, g.generation_name
       FROM eggs e
       JOIN generations g ON g.generation_id = e.generation_id
      ORDER BY e.created_at DESC, e.egg_id DESC
      LIMIT 5'
)->fetchAll();

/* ---------- Recently added larvae ---------- */
$recentLarvae = $pdo->query(
    'SELECT l.larva_id, l.group_code, l.group_name, l.observation_date,
            g.generation_name, v.variation_name
       FROM larvae l
       JOIN generations g ON g.generation_id = l.generation_id
       LEFT JOIN variations v ON v.variation_id = l.variation_id
      ORDER BY l.created_at DESC, l.larva_id DESC
      LIMIT 5'
)->fetchAll();

/* ---------- Generation overview ---------- */
$generations = $pdo->query(
    'SELECT g.generation_id, g.generation_code, g.generation_name, g.start_date,
            pg.generation_code AS parent_code,
            (SELECT COUNT(*) FROM eggs e WHERE e.generation_id = g.generation_id)                    AS egg_batches,
            (SELECT COALESCE(SUM(e.egg_count), 0) FROM eggs e WHERE e.generation_id = g.generation_id) AS total_eggs,
            (SELECT COUNT(*) FROM larvae l WHERE l.generation_id = g.generation_id)                  AS larval_groups
       FROM generations g
       LEFT JOIN generations pg ON pg.generation_id = g.parent_generation_id
      ORDER BY g.start_date IS NULL, g.start_date ASC, g.generation_id ASC
      LIMIT 10'
)->fetchAll();

/* ---------- Chart data ---------- */
// 1) Eggs per generation (reuses the overview rows)
$chartGen = [];
foreach ($generations as $g) {
    $chartGen[] = ['label' => $g['generation_code'], 'value' => (int)$g['total_eggs']];
}

// 2) Larval groups per variation (top 8)
$chartVar = [];
$rows = $pdo->query(
    'SELECT v.variation_name, COUNT(l.larva_id) AS total
       FROM variations v
       LEFT JOIN larvae l ON l.variation_id = v.variation_id
      GROUP BY v.variation_id, v.variation_name
      ORDER BY total DESC, v.variation_name ASC
      LIMIT 8'
)->fetchAll();
foreach ($rows as $r) {
    $chartVar[] = ['label' => $r['variation_name'], 'value' => (int)$r['total']];
}

// 3) Eggs collected per month, last 6 months (months with no data show 0)
$byMonth = [];
for ($i = 5; $i >= 0; $i--) {
    $byMonth[date('Y-m', strtotime("first day of -$i month"))] = 0;
}
$rows = $pdo->query(
    "SELECT DATE_FORMAT(collection_date, '%Y-%m') AS ym, SUM(egg_count) AS total
       FROM eggs
      WHERE collection_date >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
      GROUP BY ym"
)->fetchAll();
foreach ($rows as $r) {
    if (isset($byMonth[$r['ym']])) {
        $byMonth[$r['ym']] = (int)$r['total'];
    }
}
$chartMonth = [];
foreach ($byMonth as $ym => $total) {
    $chartMonth[] = ['label' => date('M Y', strtotime($ym . '-01')), 'value' => $total];
}

/**
 * Horizontal bar chart (pure HTML/CSS).
 */
function render_bars(array $items, string $emptyMsg): void
{
    $max = 0;
    foreach ($items as $it) { $max = max($max, $it['value']); }
    if (!$items || $max === 0) {
        echo '<p class="empty">' . e($emptyMsg) . '</p>';
        return;
    }
    echo '<ul class="bars">';
    foreach ($items as $it) {
        $pct = (int)round($it['value'] / $max * 100);
        echo '<li class="bar-row">'
           . '<span class="bar-label" title="' . e($it['label']) . '">' . e($it['label']) . '</span>'
           . '<span class="bar-track"><span class="bar-fill" style="width:' . $pct . '%"></span></span>'
           . '<span class="bar-value">' . number_format($it['value']) . '</span>'
           . '</li>';
    }
    echo '</ul>';
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h2>Welcome, <?= e($user['full_name']) ?></h2>
        <p>Overview of silkworm egg, larval, generation and variation records.</p>
    </div>
    <div>
        <a class="btn" href="<?= e(url('eggs/add.php')) ?>">+ Add Egg Record</a>
        <a class="btn btn-outline" href="<?= e(url('larvae/add.php')) ?>">+ Add Larval Group</a>
    </div>
</div>

<!-- Statistics -->
<section class="grid grid-stats" aria-label="Summary statistics">
    <div class="card stat"><div class="stat-label">Total Egg Records</div><div class="stat-value"><?= number_format((int)$stats['egg_records']) ?></div></div>
    <div class="card stat"><div class="stat-label">Total Recorded Eggs</div><div class="stat-value"><?= number_format((int)$stats['total_eggs']) ?></div></div>
    <div class="card stat"><div class="stat-label">Total Larval Groups</div><div class="stat-value"><?= number_format((int)$stats['larval_groups']) ?></div></div>
    <div class="card stat"><div class="stat-label">Total Generations</div><div class="stat-value"><?= number_format((int)$stats['generations']) ?></div></div>
    <div class="card stat"><div class="stat-label">Registered Variations</div><div class="stat-value"><?= number_format((int)$stats['variations']) ?></div></div>
    <div class="card stat"><div class="stat-label">Reference Images</div><div class="stat-value"><?= number_format((int)$stats['ref_images']) ?></div></div>
</section>

<!-- Charts -->
<section class="grid grid-3" aria-label="Charts">
    <div class="card">
        <div class="card-head"><h3>Eggs per Generation</h3></div>
        <?php render_bars($chartGen, 'No egg records yet.'); ?>
    </div>
    <div class="card">
        <div class="card-head"><h3>Larval Groups per Variation</h3></div>
        <?php render_bars($chartVar, 'No larval groups recorded yet.'); ?>
    </div>
    <div class="card">
        <div class="card-head"><h3>Eggs Collected (Last 6 Months)</h3></div>
        <?php render_bars($chartMonth, 'No eggs collected in the last 6 months.'); ?>
    </div>
</section>

<!-- Recent records -->
<section class="grid grid-2" aria-label="Recent records">
    <div class="card">
        <div class="card-head">
            <h3>Latest Egg-Count Entries</h3>
            <a class="btn btn-sm btn-outline" href="<?= e(url('eggs/index.php')) ?>">View all</a>
        </div>
        <?php if (!$recentEggs): ?>
            <p class="empty">No egg records yet.</p>
        <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>ID</th><th>Batch</th><th class="num">Eggs</th><th>Collected</th><th>Generation</th></tr></thead>
                <tbody>
                <?php foreach ($recentEggs as $r): ?>
                    <tr>
                        <td><a href="<?= e(url('eggs/view.php?id=' . (int)$r['egg_id'])) ?>"><?= e($r['record_code']) ?></a></td>
                        <td><?= e($r['batch_name']) ?></td>
                        <td class="num"><?= number_format((int)$r['egg_count']) ?></td>
                        <td><?= e(date('M d, Y', strtotime($r['collection_date']))) ?></td>
                        <td><?= e($r['generation_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head">
            <h3>Recently Added Larvae</h3>
            <a class="btn btn-sm btn-outline" href="<?= e(url('larvae/index.php')) ?>">View all</a>
        </div>
        <?php if (!$recentLarvae): ?>
            <p class="empty">No larval groups yet.</p>
        <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>ID</th><th>Group</th><th>Generation</th><th>Variation</th><th>Observed</th></tr></thead>
                <tbody>
                <?php foreach ($recentLarvae as $r): ?>
                    <tr>
                        <td><a href="<?= e(url('larvae/view.php?id=' . (int)$r['larva_id'])) ?>"><?= e($r['group_code']) ?></a></td>
                        <td><?= e($r['group_name']) ?></td>
                        <td><?= e($r['generation_name']) ?></td>
                        <td><?= $r['variation_name'] !== null ? e($r['variation_name']) : '<span class="help">Unassigned</span>' ?></td>
                        <td><?= e(date('M d, Y', strtotime($r['observation_date']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- Generation overview -->
<section class="card" style="margin-bottom:1rem" aria-label="Generation overview">
    <div class="card-head">
        <h3>Generation Overview</h3>
        <a class="btn btn-sm btn-outline" href="<?= e(url('generations/index.php')) ?>">View all</a>
    </div>
    <?php if (!$generations): ?>
        <p class="empty">No generations registered yet.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr><th>Code</th><th>Name</th><th>Parent</th><th>Started</th>
                    <th class="num">Egg Batches</th><th class="num">Total Eggs</th><th class="num">Larval Groups</th></tr>
            </thead>
            <tbody>
            <?php foreach ($generations as $g): ?>
                <tr>
                    <td><a href="<?= e(url('generations/view.php?id=' . (int)$g['generation_id'])) ?>"><?= e($g['generation_code']) ?></a></td>
                    <td><?= e($g['generation_name']) ?></td>
                    <td><?= $g['parent_code'] !== null ? e($g['parent_code']) : '&mdash;' ?></td>
                    <td><?= $g['start_date'] ? e(date('M d, Y', strtotime($g['start_date']))) : '&mdash;' ?></td>
                    <td class="num"><?= number_format((int)$g['egg_batches']) ?></td>
                    <td class="num"><?= number_format((int)$g['total_eggs']) ?></td>
                    <td class="num"><?= number_format((int)$g['larval_groups']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<!-- Quick navigation -->
<section class="card" aria-label="Quick navigation">
    <div class="card-head"><h3>Quick Navigation</h3></div>
    <div class="grid grid-links">
        <a class="link-tile" href="<?= e(url('eggs/index.php')) ?>">Egg Management</a>
        <a class="link-tile" href="<?= e(url('larvae/index.php')) ?>">Larvae Management</a>
        <a class="link-tile" href="<?= e(url('generations/index.php')) ?>">Generations</a>
        <a class="link-tile" href="<?= e(url('variations/index.php')) ?>">Variations</a>
        <a class="link-tile" href="<?= e(url('reference_library/index.php')) ?>">Reference Library</a>
        <a class="link-tile" href="<?= e(url('reports/index.php')) ?>">Reports</a>
    </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>