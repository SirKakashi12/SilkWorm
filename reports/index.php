<?php
/**
 * reports/index.php - report hub. Open to Administrator and Staff.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Reports';
$activeNav = 'reports';
$pdo       = db();

$totals = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM eggs) AS egg_records,
            (SELECT COALESCE(SUM(egg_count),0) FROM eggs) AS total_eggs,
            (SELECT COUNT(*) FROM larvae) AS larvae,
            (SELECT COUNT(*) FROM generations) AS generations,
            (SELECT COUNT(*) FROM variations) AS variations'
)->fetch();

$reports = [
    ['eggs.php',        'Egg Count Report',          'Egg batches with counts, collection dates, generation and variation. Includes totals and averages.'],
    ['larvae.php',      'Larval Group Report',       'Larval groups with generation, variation, parent group, color, appearance and characteristics.'],
    ['generations.php', 'Generation Report',         'Every generation with its parent, start date, egg batches, total eggs and larval groups.'],
    ['variations.php',  'Variation Report',          'Each variation with usage counts for larval groups and egg batches, and reference pictures.'],
    ['history.php',     'Historical Record Report',  'Chronological log of egg-count changes and larval development observations.'],
];

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Reports</h2><p>All reports are built from the records stored in the database. Each can be filtered, printed and exported to CSV.</p></div>
</div>

<section class="grid grid-stats" aria-label="Database totals">
    <div class="card stat"><div class="stat-label">Egg Records</div><div class="stat-value"><?= number_format((int)$totals['egg_records']) ?></div></div>
    <div class="card stat"><div class="stat-label">Recorded Eggs</div><div class="stat-value"><?= number_format((int)$totals['total_eggs']) ?></div></div>
    <div class="card stat"><div class="stat-label">Larval Groups</div><div class="stat-value"><?= number_format((int)$totals['larvae']) ?></div></div>
    <div class="card stat"><div class="stat-label">Generations</div><div class="stat-value"><?= number_format((int)$totals['generations']) ?></div></div>
    <div class="card stat"><div class="stat-label">Variations</div><div class="stat-value"><?= number_format((int)$totals['variations']) ?></div></div>
</section>

<div class="grid grid-2">
    <?php foreach ($reports as [$file, $title, $desc]): ?>
        <div class="card">
            <div class="card-head"><h3><?= e($title) ?></h3></div>
            <p style="margin-top:0"><?= e($desc) ?></p>
            <a class="btn" href="<?= e(url('reports/' . $file)) ?>">Open report</a>
            <a class="btn btn-outline" href="<?= e(url('reports/' . $file . '?export=csv')) ?>">Export all (CSV)</a>
        </div>
    <?php endforeach; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
