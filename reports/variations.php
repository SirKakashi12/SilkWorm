<?php
/**
 * reports/variations.php - Variation Report.
 * Date range and generation filters limit the USAGE counts (larval observation date /
 * egg collection date); the variation filter chooses which variations are listed.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Variation Report';
$activeNav = 'reports';
$pdo       = db();

$f       = report_filters();
$lookups = load_lookups($pdo);

$outerF = ['date_from' => '', 'date_to' => '', 'generation_id' => 0, 'variation_id' => $f['variation_id']];
[$oc, $op] = report_conds($outerF, null, null, 'v.variation_id', '_v');
[$lc, $lp] = report_conds($f, 'l.observation_date', 'l.generation_id', null, '_l');
// each named parameter can be used only once per statement, so the two egg sub-queries get separate names
[$ec1, $ep1] = report_conds($f, 'e.collection_date', 'e.generation_id', null, '_e1');
[$ec2, $ep2] = report_conds($f, 'e.collection_date', 'e.generation_id', null, '_e2');
$params = $op + $lp + $ep1 + $ep2;
$lAnd  = $lc  ? ' AND ' . implode(' AND ', $lc)  : '';
$eAnd1 = $ec1 ? ' AND ' . implode(' AND ', $ec1) : '';
$eAnd2 = $ec2 ? ' AND ' . implode(' AND ', $ec2) : '';

$rows = report_fetch($pdo,
    "SELECT v.variation_code, v.variation_name, v.color, v.appearance,
            (SELECT COUNT(*) FROM larvae l WHERE l.variation_id = v.variation_id $lAnd) AS larval_groups,
            (SELECT COUNT(*) FROM eggs e WHERE e.variation_id = v.variation_id $eAnd1) AS egg_batches,
            (SELECT COALESCE(SUM(e.egg_count),0) FROM eggs e WHERE e.variation_id = v.variation_id $eAnd2) AS total_eggs,
            (SELECT COUNT(*) FROM reference_images r WHERE r.variation_id = v.variation_id) AS ref_images
       FROM variations v
       " . report_where($oc) . "
      ORDER BY v.variation_name", $params);

$headers = ['Variation ID', 'Variation Name', 'Color', 'Appearance', 'Larval Groups', 'Egg Batches', 'Total Eggs', 'Reference Pictures'];
$data = array_map(fn($r) => [
    $r['variation_code'], $r['variation_name'], $r['color'], $r['appearance'],
    (int)$r['larval_groups'], (int)$r['egg_batches'], (int)$r['total_eggs'], (int)$r['ref_images'],
], $rows);

if (is_csv_request()) {
    log_activity('EXPORT', 'reports', null, 'Exported Variation Report (CSV, ' . count($data) . ' rows)');
    send_csv('variation_report_' . date('Ymd_His') . '.csv', $headers, $data);
}

include __DIR__ . '/../includes/header.php';

render_report_head('Variation Report', 'Each variation with how many larval groups and egg batches use it.',
    report_csv_url('reports/variations.php', $f), report_filter_label($f, $lookups));
render_report_filters(url('reports/variations.php'), $f, $lookups, 'Usage date');
render_report_summary([
    'Variations'    => number_format(count($data)),
    'Larval Groups' => number_format(array_sum(array_column($data, 4))),
    'Egg Batches'   => number_format(array_sum(array_column($data, 5))),
    'Total Eggs'    => number_format(array_sum(array_column($data, 6))),
]);
?>
<p class="help">The date range and generation filters apply to the counts (larval observation date and egg collection date).</p>
<div class="card">
    <?php render_report_table($headers, $data, [4, 5, 6, 7]); ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
