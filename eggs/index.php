<?php
/**
 * eggs/index.php - list, search, filter, sort and paginate egg records.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user      = current_user();
$pageTitle = 'Egg Management';
$activeNav = 'eggs';
$pdo       = db();

/* ---------- Read filters ---------- */
$q        = input_str($_GET, 'q');
$genId    = ctype_digit(input_str($_GET, 'generation_id')) ? (int)$_GET['generation_id'] : 0;
$varId    = ctype_digit(input_str($_GET, 'variation_id'))  ? (int)$_GET['variation_id']  : 0;
$dateFrom = input_str($_GET, 'date_from');
$dateTo   = input_str($_GET, 'date_to');
if ($dateFrom !== '' && !valid_date($dateFrom)) { $dateFrom = ''; }
if ($dateTo   !== '' && !valid_date($dateTo))   { $dateTo   = ''; }

$sortMap = [
    'record_code'     => 'e.record_code',
    'batch_name'      => 'e.batch_name',
    'egg_count'       => 'e.egg_count',
    'collection_date' => 'e.collection_date',
    'generation'      => 'g.generation_code',
];
$sortIn = input_str($_GET, 'sort');
$sort   = isset($sortMap[$sortIn]) ? $sortIn : 'collection_date';
$dir    = strtolower(input_str($_GET, 'dir')) === 'asc' ? 'ASC' : 'DESC';
$page   = ctype_digit(input_str($_GET, 'page')) ? (int)$_GET['page'] : 1;
$perPage = 10;

/* ---------- Build WHERE ---------- */
$where  = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(e.record_code LIKE :q1 OR e.batch_name LIKE :q2 OR e.observations LIKE :q3)';
    $params[':q1'] = $params[':q2'] = $params[':q3'] = $like;
}
if ($genId > 0)      { $where[] = 'e.generation_id = :gen';       $params[':gen'] = $genId; }
if ($varId > 0)      { $where[] = 'e.variation_id = :var';        $params[':var'] = $varId; }
if ($dateFrom !== '') { $where[] = 'e.collection_date >= :dfrom'; $params[':dfrom'] = $dateFrom; }
if ($dateTo !== '')   { $where[] = 'e.collection_date <= :dto';   $params[':dto'] = $dateTo; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/* ---------- Count + totals ---------- */
$stmt = $pdo->prepare(
    "SELECT COUNT(*), COALESCE(SUM(e.egg_count), 0)
       FROM eggs e JOIN generations g ON g.generation_id = e.generation_id $whereSql"
);
$stmt->execute($params);
[$totalRows, $totalEggs] = $stmt->fetch(PDO::FETCH_NUM);
$pg = paginate((int)$totalRows, $perPage, $page);

/* ---------- Page of data ---------- */
$orderSql = $sortMap[$sort] . ' ' . $dir . ', e.egg_id DESC';
$stmt = $pdo->prepare(
    "SELECT e.egg_id, e.record_code, e.batch_name, e.egg_count, e.collection_date,
            g.generation_code, g.generation_name, v.variation_name
       FROM eggs e
       JOIN generations g ON g.generation_id = e.generation_id
       LEFT JOIN variations v ON v.variation_id = e.variation_id
       $whereSql
      ORDER BY $orderSql
      LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue(':lim', $pg['per'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$lookups = load_lookups($pdo);

/* ---------- Links that keep the current filters ---------- */
$baseQuery = array_filter([
    'q' => $q, 'generation_id' => $genId ?: '', 'variation_id' => $varId ?: '',
    'date_from' => $dateFrom, 'date_to' => $dateTo,
], fn($v) => $v !== '');
$pageQuery = $baseQuery + ['sort' => $sort, 'dir' => strtolower($dir)];

$sortLink = function (string $col, string $label) use ($baseQuery, $sort, $dir): string {
    $nextDir = ($sort === $col && $dir === 'ASC') ? 'desc' : 'asc';
    $arrow   = $sort === $col ? ($dir === 'ASC' ? ' ▲' : ' ▼') : '';
    $qs      = http_build_query($baseQuery + ['sort' => $col, 'dir' => $nextDir]);
    return '<a style="color:inherit;text-decoration:none" href="' . e(url('eggs/index.php') . '?' . $qs) . '">'
         . e($label . $arrow) . '</a>';
};

$isFiltered = (bool)$baseQuery;

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h2>Egg Records</h2>
        <p><?= number_format((int)$totalRows) ?> record(s) &middot; <?= number_format((int)$totalEggs) ?> egg(s) in total<?= $isFiltered ? ' (filtered)' : '' ?></p>
    </div>
    <a class="btn" href="<?= e(url('eggs/add.php')) ?>">+ Add Egg Record</a>
</div>

<form method="get" action="<?= e(url('eggs/index.php')) ?>" class="card filter-bar" style="margin-bottom:1rem">
    <div class="form-group" style="flex:2;min-width:200px">
        <label for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Record ID, batch name or observations">
    </div>
    <div class="form-group">
        <label for="generation_id">Generation</label>
        <select id="generation_id" name="generation_id">
            <option value="">All</option>
            <?php foreach ($lookups['generations'] as $g): ?>
                <option value="<?= (int)$g['generation_id'] ?>" <?= $genId === (int)$g['generation_id'] ? 'selected' : '' ?>>
                    <?= e($g['generation_code'] . ' - ' . $g['generation_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="variation_id">Variation</label>
        <select id="variation_id" name="variation_id">
            <option value="">All</option>
            <?php foreach ($lookups['variations'] as $v): ?>
                <option value="<?= (int)$v['variation_id'] ?>" <?= $varId === (int)$v['variation_id'] ? 'selected' : '' ?>>
                    <?= e($v['variation_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="date_from">Collected from</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div class="form-group">
        <label for="date_to">Collected to</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e(strtolower($dir)) ?>">
    <div class="form-group" style="flex-direction:row;gap:.5rem">
        <button type="submit" class="btn">Filter</button>
        <a class="btn btn-outline" href="<?= e(url('eggs/index.php')) ?>">Reset</a>
    </div>
</form>

<div class="card">
    <?php if (!$rows): ?>
        <p class="empty"><?= $isFiltered ? 'No egg records match your filters.' : 'No egg records yet. Click "Add Egg Record" to create the first one.' ?></p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th><?= $sortLink('record_code', 'ID') ?></th>
                    <th><?= $sortLink('batch_name', 'Batch') ?></th>
                    <th class="num"><?= $sortLink('egg_count', 'Egg Count') ?></th>
                    <th><?= $sortLink('collection_date', 'Collected') ?></th>
                    <th><?= $sortLink('generation', 'Generation') ?></th>
                    <th>Variation</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><a href="<?= e(url('eggs/view.php?id=' . (int)$r['egg_id'])) ?>"><?= e($r['record_code']) ?></a></td>
                    <td><?= e($r['batch_name']) ?></td>
                    <td class="num"><?= number_format((int)$r['egg_count']) ?></td>
                    <td><?= e(date('M d, Y', strtotime($r['collection_date']))) ?></td>
                    <td><?= e($r['generation_code']) ?></td>
                    <td><?= $r['variation_name'] !== null ? e($r['variation_name']) : '<span class="help">&mdash;</span>' ?></td>
                    <td style="white-space:nowrap">
                        <a class="btn btn-sm btn-outline" href="<?= e(url('eggs/view.php?id=' . (int)$r['egg_id'])) ?>">View</a>
                        <a class="btn btn-sm btn-outline" href="<?= e(url('eggs/edit.php?id=' . (int)$r['egg_id'])) ?>">Edit</a>
                        <?php if (is_admin()): ?>
                        <form method="post" action="<?= e(url('eggs/delete.php')) ?>" style="display:inline"
                              data-confirm="Delete egg record <?= e($r['record_code']) ?>? Its egg-count history will also be deleted. This cannot be undone.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$r['egg_id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="help" style="margin-top:.75rem">
        Showing <?= $pg['offset'] + 1 ?>&ndash;<?= $pg['offset'] + count($rows) ?> of <?= number_format($pg['total']) ?>
    </p>
    <?php render_pagination($pg, $pageQuery, url('eggs/index.php')); ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
