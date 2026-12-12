<?php
/**
 * reports/larvae.php - Larval Group Report (filter by observation date, generation, variation).
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Larval Group Report';
$activeNav = 'reports';
$pdo       = db();

$f       = report_filters();
$lookups = load_lookups($pdo);
[$conds, $params] = report_conds($f, 'l.observation_date', 'l.generation_id', 'l.variation_id');
$where = report_where($conds);

$csv  = is_csv_request();
$rows = report_fetch($pdo,
    "SELECT l.group_code, l.group_name, g.generation_code, g.generation_name, v.variation_name,
            p.group_code AS parent_code, l.observation_date, l.color, l.appearance,
            l.physical_characteristics, l.remarks
       FROM larvae l
       JOIN generations g ON g.generation_id = l.generation_id
       LEFT JOIN variations v ON v.variation_id = l.variation_id
       LEFT JOIN larvae p ON p.larva_id = l.parent_larva_id
       $where
      ORDER BY l.observation_date DESC, l.larva_id DESC",
    $params, $csv ? null : REPORT_SCREEN_LIMIT + 1);

$more = !$csv && count($rows) > REPORT_SCREEN_LIMIT;
if ($more) { $rows = array_slice($rows, 0, REPORT_SCREEN_LIMIT); }

$headers = ['Larval Group ID', 'Group Name', 'Generation', 'Variation', 'Parent Group', 'Observation Date',
            'Color', 'Appearance', 'Physical Characteristics', 'Remarks'];
$data = array_map(fn($r) => [
    $r['group_code'], $r['group_name'], $r['generation_code'] . ' - ' . $r['generation_name'], $r['variation_name'],
    $r['parent_code'], $r['observation_date'], $r['color'], $r['appearance'], $r['physical_characteristics'], $r['remarks'],
], $rows);

if ($csv) {
    log_activity('EXPORT', 'reports', null, 'Exported Larval Group Report (CSV, ' . count($data) . ' rows)');
    send_csv('larval_group_report_' . date('Ymd_His') . '.csv', $headers, $data);
}

$sum = report_fetch($pdo,
    "SELECT COUNT(*) AS n, COUNT(l.variation_id) AS with_var, COUNT(DISTINCT l.generation_id) AS gens
       FROM larvae l $where", $params)[0];

include __DIR__ . '/../includes/header.php';

render_report_head('Larval Group Report', 'Larval groups with their generation, variation and physical description.',
    report_csv_url('reports/larvae.php', $f), report_filter_label($f, $lookups));
render_report_filters(url('reports/larvae.php'), $f, $lookups, 'Observed');
render_report_summary([
    'Larval Groups'      => number_format((int)$sum['n']),
    'With Variation'     => number_format((int)$sum['with_var']),
    'Without Variation'  => number_format((int)$sum['n'] - (int)$sum['with_var']),
    'Generations Covered' => number_format((int)$sum['gens']),
]);
?>
<div class="card">
    <?php if ($more) report_limit_notice(); ?>
    <?php render_report_table($headers, $data); ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
