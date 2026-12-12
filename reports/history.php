<?php
/**
 * reports/history.php - Historical Record Report: egg-count history and larval
 * development observations in one chronological list.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Historical Record Report';
$activeNav = 'reports';
$pdo       = db();

$f       = report_filters();
$lookups = load_lookups($pdo);

[$ca, $pa] = report_conds($f, 'o.observation_date', 'e.generation_id', 'e.variation_id', '_a');
[$cb, $pb] = report_conds($f, 'o.observation_date', 'l.generation_id', 'l.variation_id', '_b');
$params = $pa + $pb;

$fromA = "FROM egg_observations o
          JOIN eggs e ON e.egg_id = o.egg_id
          JOIN generations g ON g.generation_id = e.generation_id
          LEFT JOIN variations v ON v.variation_id = e.variation_id
          LEFT JOIN users u ON u.user_id = o.recorded_by " . report_where($ca);
$fromB = "FROM larval_observations o
          JOIN larvae l ON l.larva_id = o.larva_id
          JOIN generations g ON g.generation_id = l.generation_id
          LEFT JOIN variations v ON v.variation_id = l.variation_id
          LEFT JOIN users u ON u.user_id = o.recorded_by " . report_where($cb);

$union = "SELECT o.observation_date AS rec_date, 'Egg count' AS entry_type, e.record_code AS record_code,
                 g.generation_code AS generation_code, v.variation_name AS variation_name,
                 CONCAT(o.egg_count, ' eggs') AS detail, o.notes AS notes, u.full_name AS recorded_by
            $fromA
          UNION ALL
          SELECT o.observation_date, 'Larval observation', l.group_code, g.generation_code, v.variation_name,
                 o.growth_stage, o.development_notes, u.full_name
            $fromB";

$csv  = is_csv_request();
$rows = report_fetch($pdo, "SELECT * FROM ($union) t ORDER BY rec_date DESC, record_code ASC", $params,
                     $csv ? null : REPORT_SCREEN_LIMIT + 1);
$more = !$csv && count($rows) > REPORT_SCREEN_LIMIT;
if ($more) { $rows = array_slice($rows, 0, REPORT_SCREEN_LIMIT); }

$headers = ['Date', 'Entry Type', 'Record ID', 'Generation', 'Variation', 'Detail', 'Notes', 'Recorded By'];
$data = array_map(fn($r) => [
    $r['rec_date'], $r['entry_type'], $r['record_code'], $r['generation_code'], $r['variation_name'],
    $r['detail'], $r['notes'], $r['recorded_by'],
], $rows);

if ($csv) {
    log_activity('EXPORT', 'reports', null, 'Exported Historical Record Report (CSV, ' . count($data) . ' rows)');
    send_csv('historical_record_report_' . date('Ymd_His') . '.csv', $headers, $data);
}

$eggN = (int)report_fetch($pdo, "SELECT COUNT(*) AS n $fromA", $pa)[0]['n'];
$larN = (int)report_fetch($pdo, "SELECT COUNT(*) AS n $fromB", $pb)[0]['n'];

include __DIR__ . '/../includes/header.php';

render_report_head('Historical Record Report', 'Egg-count changes and larval development observations, newest first.',
    report_csv_url('reports/history.php', $f), report_filter_label($f, $lookups));
render_report_filters(url('reports/history.php'), $f, $lookups, 'Recorded');
render_report_summary([
    'History Entries'       => number_format($eggN + $larN),
    'Egg-Count Entries'     => number_format($eggN),
    'Larval Observations'   => number_format($larN),
]);
?>
<div class="card">
    <?php if ($more) report_limit_notice(); ?>
    <?php render_report_table($headers, $data); ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
