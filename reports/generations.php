<?php
/**
 * reports/generations.php - Generation Report.
 * Date range = generation start date. A variation filter limits the egg/larval counts to that variation.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Generation Report';
$activeNav = 'reports';
$pdo       = db();

$f       = report_filters();
$lookups = load_lookups($pdo);
[$conds, $params] = report_conds($f, 'g.start_date', 'g.generation_id', null);
$where = report_where($conds);

$eVar1 = $eVar2 = $lVar = '';
if ($f['variation_id'] > 0) {
    // each named parameter can be used only once per statement, so use separate names
    $eVar1 = ' AND e.variation_id = :var_e1';
    $eVar2 = ' AND e.variation_id = :var_e2';
    $lVar  = ' AND l.variation_id = :var_l';
    $params[':var_e1'] = $f['variation_id'];
    $params[':var_e2'] = $f['variation_id'];
    $params[':var_l']  = $f['variation_id'];
}

$rows = report_fetch($pdo,
    "SELECT g.generation_code, g.generation_name, pg.generation_code AS parent_code, g.start_date,
            (SELECT COUNT(*) FROM eggs e WHERE e.generation_id = g.generation_id $eVar1) AS egg_batches,
            (SELECT COALESCE(SUM(e.egg_count),0) FROM eggs e WHERE e.generation_id = g.generation_id $eVar2) AS total_eggs,
            (SELECT COUNT(*) FROM larvae l WHERE l.generation_id = g.generation_id $lVar) AS larval_groups,
            g.notes
       FROM generations g
       LEFT JOIN generations pg ON pg.generation_id = g.parent_generation_id
       $where
      ORDER BY g.start_date IS NULL, g.start_date, g.generation_id", $params);

$headers = ['Generation ID', 'Name', 'Parent Generation', 'Start Date', 'Egg Batches', 'Total Eggs', 'Larval Groups', 'Notes'];
$data = array_map(fn($r) => [
    $r['generation_code'], $r['generation_name'], $r['parent_code'], $r['start_date'],
    (int)$r['egg_batches'], (int)$r['total_eggs'], (int)$r['larval_groups'], $r['notes'],
], $rows);

if (is_csv_request()) {
    log_activity('EXPORT', 'reports', null, 'Exported Generation Report (CSV, ' . count($data) . ' rows)');
    send_csv('generation_report_' . date('Ymd_His') . '.csv', $headers, $data);
}

$sumBatches = array_sum(array_column($data, 4));
$sumEggs    = array_sum(array_column($data, 5));
$sumLarvae  = array_sum(array_column($data, 6));

include __DIR__ . '/../includes/header.php';

render_report_head('Generation Report', 'Generations, their parents and the egg and larval records linked to each.',
    report_csv_url('reports/generations.php', $f), report_filter_label($f, $lookups));
render_report_filters(url('reports/generations.php'), $f, $lookups, 'Started');
render_report_summary([
    'Generations'   => number_format(count($data)),
    'Egg Batches'   => number_format($sumBatches),
    'Total Eggs'    => number_format($sumEggs),
    'Larval Groups' => number_format($sumLarvae),
]);
?>
<div class="card">
    <?php render_report_table($headers, $data, [4, 5, 6]); ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
