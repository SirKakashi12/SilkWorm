<?php
/**
 * search.php - centralized digital record search across egg records and larval groups.
 * Searches: Egg Record ID, Larval Group ID, generation, variation name, collection date,
 * observation date and physical characteristics. Open to Administrator and Staff.
 */
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/records.php';

$user      = current_user();
$pageTitle = 'Search Records';
$activeNav = 'search';
$pdo       = db();

/* ---------- Read inputs ---------- */
$q        = input_str($_GET, 'q');
$phys     = input_str($_GET, 'phys');
$type     = input_str($_GET, 'type');
if (!in_array($type, ['eggs', 'larvae'], true)) { $type = ''; }
$genId    = ctype_digit(input_str($_GET, 'generation_id')) ? (int)$_GET['generation_id'] : 0;
$varId    = ctype_digit(input_str($_GET, 'variation_id'))  ? (int)$_GET['variation_id']  : 0;
$dateFrom = input_str($_GET, 'date_from');
$dateTo   = input_str($_GET, 'date_to');
if ($dateFrom !== '' && !valid_date($dateFrom)) { $dateFrom = ''; }
if ($dateTo   !== '' && !valid_date($dateTo))   { $dateTo   = ''; }

$sortMap = [
    'result_type'     => 'result_type',
    'code'            => 'code',
    'name'            => 'name',
    'generation_code' => 'generation_code',
    'variation_name'  => 'variation_name',
    'rec_date'        => 'rec_date',
];
$sortIn = input_str($_GET, 'sort');
$sort   = isset($sortMap[$sortIn]) ? $sortIn : 'rec_date';
$dir    = strtolower(input_str($_GET, 'dir')) === 'asc' ? 'ASC' : 'DESC';
$page   = ctype_digit(input_str($_GET, 'page')) ? (int)$_GET['page'] : 1;

/* ---------- Build the two queries (eggs / larvae) ---------- */
$params = [];

/** "(col1 LIKE :p0 OR col2 LIKE :p1 ...)" with unique parameter names. */
$orLike = function (array $cols, string $prefix, string $like) use (&$params): string {
    $parts = [];
    foreach ($cols as $i => $col) {
        $name = ":$prefix$i";
        $parts[] = "$col LIKE $name";
        $params[$name] = $like;
    }
    return '(' . implode(' OR ', $parts) . ')';
};
$likeQ    = $q !== ''    ? '%' . addcslashes($q, '%_\\') . '%'    : '';
$likePhys = $phys !== '' ? '%' . addcslashes($phys, '%_\\') . '%' : '';

// Eggs
$ec = [];
if ($q !== '') {
    $or = $orLike(['e.record_code', 'e.batch_name', 'e.observations', 'g.generation_code', 'g.generation_name', 'v.variation_name'], 'qe', $likeQ);
    if (valid_date($q)) { $or = '(' . $or . ' OR e.collection_date = :qde)'; $params[':qde'] = $q; }
    $ec[] = $or;
}
if ($phys !== '')      { $ec[] = $orLike(['v.physical_characteristics', 'v.color', 'v.appearance'], 'pe', $likePhys); }
if ($genId > 0)        { $ec[] = 'e.generation_id = :gene';  $params[':gene'] = $genId; }
if ($varId > 0)        { $ec[] = 'e.variation_id = :vare';   $params[':vare'] = $varId; }
if ($dateFrom !== '')  { $ec[] = 'e.collection_date >= :dfe'; $params[':dfe'] = $dateFrom; }
if ($dateTo !== '')    { $ec[] = 'e.collection_date <= :dte'; $params[':dte'] = $dateTo; }

// Larval groups
$lc = [];
if ($q !== '') {
    $or = $orLike(['l.group_code', 'l.group_name', 'l.color', 'l.appearance', 'l.physical_characteristics', 'l.remarks',
                   'g.generation_code', 'g.generation_name', 'v.variation_name'], 'ql', $likeQ);
    if (valid_date($q)) { $or = '(' . $or . ' OR l.observation_date = :qdl)'; $params[':qdl'] = $q; }
    $lc[] = $or;
}
if ($phys !== '')      { $lc[] = $orLike(['l.physical_characteristics', 'l.color', 'l.appearance', 'v.physical_characteristics'], 'pl', $likePhys); }
if ($genId > 0)        { $lc[] = 'l.generation_id = :genl';  $params[':genl'] = $genId; }
if ($varId > 0)        { $lc[] = 'l.variation_id = :varl';   $params[':varl'] = $varId; }
if ($dateFrom !== '')  { $lc[] = 'l.observation_date >= :dfl'; $params[':dfl'] = $dateFrom; }
if ($dateTo !== '')    { $lc[] = 'l.observation_date <= :dtl'; $params[':dtl'] = $dateTo; }

$eggSql = "SELECT 'Egg record' AS result_type, e.egg_id AS rec_id, e.record_code AS code, e.batch_name AS name,
                  g.generation_code AS generation_code, v.variation_name AS variation_name,
                  e.collection_date AS rec_date, CONCAT(FORMAT(e.egg_count, 0), ' eggs') AS detail
             FROM eggs e
             JOIN generations g ON g.generation_id = e.generation_id
             LEFT JOIN variations v ON v.variation_id = e.variation_id"
        . ($ec ? ' WHERE ' . implode(' AND ', $ec) : '');

$larvaSql = "SELECT 'Larval group', l.larva_id, l.group_code, l.group_name,
                    g.generation_code, v.variation_name, l.observation_date,
                    CONCAT_WS(' / ', l.color, l.appearance)
               FROM larvae l
               JOIN generations g ON g.generation_id = l.generation_id
               LEFT JOIN variations v ON v.variation_id = l.variation_id"
          . ($lc ? ' WHERE ' . implode(' AND ', $lc) : '');

$parts = [];
if ($type !== 'larvae') { $parts[] = $eggSql; }
if ($type !== 'eggs')   { $parts[] = $larvaSql; }
$union = implode(' UNION ALL ', $parts);

// Keep only the parameters that the chosen parts actually use
$used = [];
foreach ($params as $k => $v) {
    if (strpos($union, $k) !== false && preg_match('/' . preg_quote($k, '/') . '(?![A-Za-z0-9_])/', $union)) { $used[$k] = $v; }
}
$bind = function (PDOStatement $stmt) use ($used): void {
    foreach ($used as $k => $v) { $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR); }
};

$stmt = $pdo->prepare("SELECT COUNT(*) FROM ($union) t");
$bind($stmt);
$stmt->execute();
$pg = paginate((int)$stmt->fetchColumn(), 15, $page);

$stmt = $pdo->prepare(
    "SELECT * FROM ($union) t ORDER BY {$sortMap[$sort]} $dir, code ASC LIMIT :lim OFFSET :off"
);
$bind($stmt);
$stmt->bindValue(':lim', $pg['per'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$lookups = load_lookups($pdo);

/* ---------- Links that keep the filters ---------- */
$baseQuery = array_filter([
    'q' => $q, 'phys' => $phys, 'type' => $type,
    'generation_id' => $genId ?: '', 'variation_id' => $varId ?: '',
    'date_from' => $dateFrom, 'date_to' => $dateTo,
], fn($v) => $v !== '');
$pageQuery = $baseQuery + ['sort' => $sort, 'dir' => strtolower($dir)];
$sortLink = function (string $col, string $label) use ($baseQuery, $sort, $dir): string {
    $nextDir = ($sort === $col && $dir === 'ASC') ? 'desc' : 'asc';
    $arrow   = $sort === $col ? ($dir === 'ASC' ? ' ▲' : ' ▼') : '';
    $qs      = http_build_query($baseQuery + ['sort' => $col, 'dir' => $nextDir]);
    return '<a style="color:inherit;text-decoration:none" href="' . e(url('search.php') . '?' . $qs) . '">' . e($label . $arrow) . '</a>';
};
$isFiltered = (bool)$baseQuery;

include __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <h2>Search Records</h2>
        <p>Find egg records and larval groups by ID, generation, variation, dates or physical characteristics.</p>
    </div>
</div>

<form method="get" action="<?= e(url('search.php')) ?>" class="card" style="margin-bottom:1rem">
    <div class="form-grid">
        <div class="form-group full">
            <label for="q">Search</label>
            <input type="search" id="q" name="q" value="<?= e($q) ?>" autofocus
                   placeholder="Egg Record ID, Larval Group ID, name, generation, variation, or an exact date (YYYY-MM-DD)">
        </div>
        <div class="form-group">
            <label for="phys">Physical characteristics</label>
            <input type="search" id="phys" name="phys" value="<?= e($phys) ?>" placeholder="e.g. striped, dark head, white">
            <span class="help">Matches color, appearance and characteristics of larvae and their variation.</span>
        </div>
        <div class="form-group">
            <label for="type">Record type</label>
            <select id="type" name="type">
                <option value="">Egg records and larval groups</option>
                <option value="eggs" <?= $type === 'eggs' ? 'selected' : '' ?>>Egg records only</option>
                <option value="larvae" <?= $type === 'larvae' ? 'selected' : '' ?>>Larval groups only</option>
            </select>
        </div>
        <div class="form-group">
            <label for="generation_id">Generation</label>
            <select id="generation_id" name="generation_id">
                <option value="">All</option>
                <?php foreach ($lookups['generations'] as $g): ?>
                    <option value="<?= (int)$g['generation_id'] ?>" <?= $genId === (int)$g['generation_id'] ? 'selected' : '' ?>>
                        <?= e($g['generation_code'] . ' - ' . $g['generation_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="variation_id">Variation</label>
            <select id="variation_id" name="variation_id">
                <option value="">All</option>
                <?php foreach ($lookups['variations'] as $v): ?>
                    <option value="<?= (int)$v['variation_id'] ?>" <?= $varId === (int)$v['variation_id'] ? 'selected' : '' ?>>
                        <?= e($v['variation_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="date_from">Date from</label>
            <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
            <span class="help">Collection date (eggs) or observation date (larvae).</span>
        </div>
        <div class="form-group">
            <label for="date_to">Date to</label>
            <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
        </div>
    </div>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e(strtolower($dir)) ?>">
    <div class="form-actions">
        <button type="submit" class="btn">Search</button>
        <a class="btn btn-outline" href="<?= e(url('search.php')) ?>">Reset</a>
    </div>
</form>

<div class="card">
    <div class="card-head"><h3><?= number_format($pg['total']) ?> result(s)<?= $isFiltered ? '' : ' (all records)' ?></h3></div>
    <?php if (!$rows): ?>
        <p class="empty">No records match your search.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th><?= $sortLink('result_type', 'Type') ?></th>
                    <th><?= $sortLink('code', 'ID') ?></th>
                    <th><?= $sortLink('name', 'Name') ?></th>
                    <th><?= $sortLink('generation_code', 'Generation') ?></th>
                    <th><?= $sortLink('variation_name', 'Variation') ?></th>
                    <th><?= $sortLink('rec_date', 'Date') ?></th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
                $isEgg = $r['result_type'] === 'Egg record';
                $href  = url(($isEgg ? 'eggs' : 'larvae') . '/view.php?id=' . (int)$r['rec_id']); ?>
                <tr>
                    <td><span class="badge <?= $isEgg ? 'badge-admin' : 'badge-staff' ?>"><?= e($r['result_type']) ?></span></td>
                    <td><a href="<?= e($href) ?>"><?= e($r['code']) ?></a></td>
                    <td><?= e($r['name']) ?></td>
                    <td><?= e($r['generation_code']) ?></td>
                    <td><?= $r['variation_name'] !== null ? e($r['variation_name']) : '<span class="help">&mdash;</span>' ?></td>
                    <td><?= e(date('M d, Y', strtotime($r['rec_date']))) ?></td>
                    <td><?= $r['detail'] !== null && $r['detail'] !== '' ? e($r['detail']) : '<span class="help">&mdash;</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="help" style="margin-top:.75rem">Showing <?= $pg['offset'] + 1 ?>&ndash;<?= $pg['offset'] + count($rows) ?> of <?= number_format($pg['total']) ?></p>
    <?php render_pagination($pg, $pageQuery, url('search.php')); ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
