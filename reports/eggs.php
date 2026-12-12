<?php
/**
 * reports/eggs.php - Egg Count Report (filter by collection date, generation, variation).
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Egg Count Report';
$activeNav = 'reports';
$pdo       = db();

$f       = report_filters();
$lookups = load_lookups($pdo);
[$conds, $params] = report_conds($f, 'e.collection_date', 'e.generation_id', 'e.variation_id');
$where = report_where($conds);

$csv  = is_csv_request();
$rows = report_fetch($pdo,
    "SELECT e.record_code, e.batch_name, e.egg_count, e.collection_date,
            g.generation_code, g.generation_name, v.variation_name, pl.group_code AS parent_code, e.observations
       FROM eggs e
       JOIN generations g ON g.generation_id = e.generation_id
       LEFT JOIN variations v ON v.variation_id = e.variation_id
       LEFT JOIN larvae pl ON pl.larva_id = e.parent_larva_id
       $where
      ORDER BY e.collection_date DESC, e.egg_id DESC",
    $params, $csv ? null : REPORT_SCREEN_LIMIT + 1);

$more = !$csv && count($rows) > REPORT_SCREEN_LIMIT;
if ($more) { $rows = array_slice($rows, 0, REPORT_SCREEN_LIMIT); }

$headers = ['Egg Record ID', 'Batch', 'Egg Count', 'Collection Date', 'Generation', 'Variation', 'Parent Larval Group', 'Observations'];
$data = array_map(fn($r) => [
    $r['record_code'], $r['batch_name'], (int)$r['egg_count'], $r['collection_date'],
    $r['generation_code'] . ' - ' . $r['generation_name'], $r['variation_name'], $r['parent_code'], $r['observations'],
], $rows);

if ($csv) {
    log_activity('EXPORT', 'reports', null, 'Exported Egg Count Report (CSV, ' . count($data) . ' rows)');
    send_csv('egg_count_report_' . date('Ymd_His') . '.csv', $headers, $data);
}

$sum = report_fetch($pdo,
    "SELECT COUNT(*) AS n, COALESCE(SUM(e.egg_count),0) AS total, COALESCE(AVG(e.egg_count),0) AS average
       FROM eggs e $where", $params)[0];

include __DIR__ . '/../includes/header.php';

render_report_head('Egg Count Report', 'Egg batches and their manually recorded counts.',
    report_csv_url('reports/eggs.php', $f), report_filter_label($f, $lookups));
render_report_filters(url('reports/eggs.php'), $f, $lookups, 'Collected');
render_report_summary([
    'Egg Records'   => number_format((int)$sum['n']),
    'Total Eggs'    => number_format((int)$sum['total']),
    'Average / Batch' => number_format((float)$sum['average'], 1),
]);
?>
<div class="card">
    <?php if ($more) report_limit_notice(); ?>
    <?php render_report_table($headers, $data, [2]); ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
