<?php
/**
 * reports/_lib.php - shared helpers for all report pages:
 * filter parsing, WHERE building, filter form, table rendering and CSV export.
 */
require_once __DIR__ . '/../includes/records.php';

const REPORT_SCREEN_LIMIT = 1000;

/** Read the common report filters from the query string. */
function report_filters(): array
{
    $df = input_str($_GET, 'date_from');
    $dt = input_str($_GET, 'date_to');
    return [
        'date_from'     => ($df !== '' && valid_date($df)) ? $df : '',
        'date_to'       => ($dt !== '' && valid_date($dt)) ? $dt : '',
        'generation_id' => ctype_digit(input_str($_GET, 'generation_id')) ? (int)$_GET['generation_id'] : 0,
        'variation_id'  => ctype_digit(input_str($_GET, 'variation_id'))  ? (int)$_GET['variation_id']  : 0,
    ];
}

/** Filters that are actually set (for building links). */
function report_active_filters(array $f): array
{
    return array_filter($f, fn($v) => $v !== '' && $v !== 0);
}

/**
 * Build filter conditions. Pass null for a column that does not apply.
 * $sfx makes parameter names unique when several queries are combined.
 * Returns [array $conditions, array $params].
 */
function report_conds(array $f, ?string $dateCol, ?string $genCol, ?string $varCol, string $sfx = ''): array
{
    $c = [];
    $p = [];
    if ($dateCol !== null && $f['date_from'] !== '') { $c[] = "$dateCol >= :df$sfx"; $p[":df$sfx"] = $f['date_from']; }
    if ($dateCol !== null && $f['date_to'] !== '')   { $c[] = "$dateCol <= :dt$sfx"; $p[":dt$sfx"] = $f['date_to']; }
    if ($genCol !== null && $f['generation_id'] > 0) { $c[] = "$genCol = :gen$sfx";   $p[":gen$sfx"] = $f['generation_id']; }
    if ($varCol !== null && $f['variation_id'] > 0)  { $c[] = "$varCol = :var$sfx";   $p[":var$sfx"] = $f['variation_id']; }
    return [$c, $p];
}

function report_where(array $conds): string
{
    return $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
}

/** Execute a prepared statement with typed bindings; optional LIMIT. */
function report_fetch(PDO $pdo, string $sql, array $params, ?int $limit = null): array
{
    if ($limit !== null) { $sql .= ' LIMIT ' . (int)$limit; }
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Human-readable description of the filters (shown on screen and when printed). */
function report_filter_label(array $f, array $lookups, bool $date = true, bool $gen = true, bool $var = true): string
{
    $parts = [];
    if ($date) {
        if ($f['date_from'] !== '' || $f['date_to'] !== '') {
            $parts[] = 'Dates: ' . ($f['date_from'] !== '' ? date('M d, Y', strtotime($f['date_from'])) : 'any')
                     . ' to ' . ($f['date_to'] !== '' ? date('M d, Y', strtotime($f['date_to'])) : 'any');
        }
    }
    if ($gen && $f['generation_id'] > 0) {
        foreach ($lookups['generations'] as $g) {
            if ((int)$g['generation_id'] === $f['generation_id']) { $parts[] = 'Generation: ' . $g['generation_code'] . ' - ' . $g['generation_name']; }
        }
    }
    if ($var && $f['variation_id'] > 0) {
        foreach ($lookups['variations'] as $v) {
            if ((int)$v['variation_id'] === $f['variation_id']) { $parts[] = 'Variation: ' . $v['variation_name']; }
        }
    }
    return $parts ? implode('  |  ', $parts) : 'No filters (all records)';
}

/** Filter form shared by all reports. */
function render_report_filters(string $action, array $f, array $lookups, string $dateLabel, bool $showGen = true, bool $showVar = true): void
{
    ?>
    <form method="get" action="<?= e($action) ?>" class="card filter-bar no-print" style="margin-bottom:1rem">
        <div class="form-group"><label for="date_from"><?= e($dateLabel) ?> from</label>
            <input type="date" id="date_from" name="date_from" value="<?= e($f['date_from']) ?>"></div>
        <div class="form-group"><label for="date_to"><?= e($dateLabel) ?> to</label>
            <input type="date" id="date_to" name="date_to" value="<?= e($f['date_to']) ?>"></div>
        <?php if ($showGen): ?>
        <div class="form-group"><label for="generation_id">Generation</label>
            <select id="generation_id" name="generation_id">
                <option value="">All</option>
                <?php foreach ($lookups['generations'] as $g): ?>
                    <option value="<?= (int)$g['generation_id'] ?>" <?= $f['generation_id'] === (int)$g['generation_id'] ? 'selected' : '' ?>>
                        <?= e($g['generation_code'] . ' - ' . $g['generation_name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <?php endif; ?>
        <?php if ($showVar): ?>
        <div class="form-group"><label for="variation_id">Variation</label>
            <select id="variation_id" name="variation_id">
                <option value="">All</option>
                <?php foreach ($lookups['variations'] as $v): ?>
                    <option value="<?= (int)$v['variation_id'] ?>" <?= $f['variation_id'] === (int)$v['variation_id'] ? 'selected' : '' ?>>
                        <?= e($v['variation_name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <?php endif; ?>
        <div class="form-group" style="flex-direction:row;gap:.5rem">
            <button type="submit" class="btn">Apply</button>
            <a class="btn btn-outline" href="<?= e($action) ?>">Reset</a>
        </div>
    </form>
    <?php
}

/** Title block + action buttons. */
function render_report_head(string $title, string $description, string $csvUrl, string $filterLabel): void
{
    $u = current_user();
    ?>
    <div class="page-head">
        <div><h2><?= e($title) ?></h2><p><?= e($description) ?></p></div>
        <div class="no-print">
            <a class="btn" href="<?= e($csvUrl) ?>">Export CSV</a>
            <button type="button" class="btn btn-outline" onclick="window.print()">Print</button>
            <a class="btn btn-outline" href="<?= e(url('reports/index.php')) ?>">All reports</a>
        </div>
    </div>
    <p class="help" style="margin-top:-.5rem">
        <strong>Filters:</strong> <?= e($filterLabel) ?><br>
        Generated <?= e(date('F d, Y g:i A')) ?> by <?= e($u['full_name']) ?> &middot; Philippine Textile Research Institute (PTRI)
    </p>
    <?php
}

/** Summary cards: [label => value]. */
function render_report_summary(array $items): void
{
    echo '<section class="grid grid-stats" aria-label="Summary">';
    foreach ($items as $label => $value) {
        echo '<div class="card stat"><div class="stat-label">' . e($label) . '</div>'
           . '<div class="stat-value" style="font-size:1.5rem">' . e($value) . '</div></div>';
    }
    echo '</section>';
}

/** Table of raw rows. $numCols = column indexes to right-align and number-format. */
function render_report_table(array $headers, array $rows, array $numCols = []): void
{
    if (!$rows) {
        echo '<p class="empty">No records match the selected filters.</p>';
        return;
    }
    echo '<div class="table-wrap"><table class="data"><thead><tr>';
    foreach ($headers as $i => $h) {
        echo '<th' . (in_array($i, $numCols, true) ? ' class="num"' : '') . '>' . e($h) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach (array_values($row) as $i => $cell) {
            $isNum = in_array($i, $numCols, true);
            if ($cell === null || $cell === '') {
                $txt = '—';
            } elseif ($isNum && is_numeric($cell)) {
                $txt = number_format((float)$cell);
            } else {
                $txt = (string)$cell;
            }
            echo '<td' . ($isNum ? ' class="num"' : '') . '>' . nl2br(e($txt)) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

function report_limit_notice(): void
{
    echo '<div class="alert alert-warning no-print">More than ' . number_format(REPORT_SCREEN_LIMIT)
       . ' records match. Only the first ' . number_format(REPORT_SCREEN_LIMIT)
       . ' are shown here; use <strong>Export CSV</strong> to get all of them.</div>';
}

/** Stop formulas in spreadsheet programs from running (CSV injection). */
function csv_safe($v): string
{
    $s = (string)($v ?? '');
    return ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false) ? "'" . $s : $s;
}

/** Send a CSV download (UTF-8 with BOM so Excel shows accents correctly) and stop. */
function send_csv(string $filename, array $headers, array $rows): void
{
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map('csv_safe', $headers));
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_safe', array_values($row)));
    }
    fclose($out);
    exit;
}

/** URL of this report with the active filters plus export=csv. */
function report_csv_url(string $path, array $f): string
{
    return url($path) . '?' . http_build_query(report_active_filters($f) + ['export' => 'csv']);
}

function is_csv_request(): bool
{
    return input_str($_GET, 'export') === 'csv';
}
