<?php
/**
 * generations/index.php - list, search, sort and paginate generations, plus a lineage tree.
 * Visible to Administrator and Staff; management buttons are Administrator only.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Generations';
$activeNav = 'generations';
$pdo       = db();

$q        = input_str($_GET, 'q');
$dateFrom = input_str($_GET, 'date_from');
$dateTo   = input_str($_GET, 'date_to');
if ($dateFrom !== '' && !valid_date($dateFrom)) { $dateFrom = ''; }
if ($dateTo   !== '' && !valid_date($dateTo))   { $dateTo   = ''; }

$sortMap = [
    'generation_code' => 'g.generation_code',
    'generation_name' => 'g.generation_name',
    'start_date'      => 'g.start_date',
    'egg_batches'     => 'egg_batches',
    'total_eggs'      => 'total_eggs',
    'larval_groups'   => 'larval_groups',
];
$sortIn = input_str($_GET, 'sort');
$sort   = isset($sortMap[$sortIn]) ? $sortIn : 'generation_code';
$dir    = strtolower(input_str($_GET, 'dir')) === 'desc' ? 'DESC' : 'ASC';
$page   = ctype_digit(input_str($_GET, 'page')) ? (int)$_GET['page'] : 1;

$where  = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(g.generation_code LIKE :q1 OR g.generation_name LIKE :q2 OR g.notes LIKE :q3)';
    $params[':q1'] = $params[':q2'] = $params[':q3'] = $like;
}
if ($dateFrom !== '') { $where[] = 'g.start_date >= :dfrom'; $params[':dfrom'] = $dateFrom; }
if ($dateTo !== '')   { $where[] = 'g.start_date <= :dto';   $params[':dto'] = $dateTo; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM generations g $whereSql");
$stmt->execute($params);
$pg = paginate((int)$stmt->fetchColumn(), 10, $page);

$stmt = $pdo->prepare(
    "SELECT g.generation_id, g.generation_code, g.generation_name, g.start_date,
            pg.generation_code AS parent_code,
            (SELECT COUNT(*) FROM eggs e WHERE e.generation_id = g.generation_id)                     AS egg_batches,
            (SELECT COALESCE(SUM(e.egg_count), 0) FROM eggs e WHERE e.generation_id = g.generation_id) AS total_eggs,
            (SELECT COUNT(*) FROM larvae l WHERE l.generation_id = g.generation_id)                   AS larval_groups
       FROM generations g
       LEFT JOIN generations pg ON pg.generation_id = g.parent_generation_id
       $whereSql
      ORDER BY {$sortMap[$sort]} $dir, g.generation_id ASC
      LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) { $stmt->bindValue($k, $v, PDO::PARAM_STR); }
$stmt->bindValue(':lim', $pg['per'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

[$byParent] = load_generation_tree($pdo);

$baseQuery = array_filter(['q' => $q, 'date_from' => $dateFrom, 'date_to' => $dateTo], fn($v) => $v !== '');
$pageQuery = $baseQuery + ['sort' => $sort, 'dir' => strtolower($dir)];
$sortLink = function (string $col, string $label) use ($baseQuery, $sort, $dir): string {
    $nextDir = ($sort === $col && $dir === 'ASC') ? 'desc' : 'asc';
    $arrow   = $sort === $col ? ($dir === 'ASC' ? ' ▲' : ' ▼') : '';
    $qs      = http_build_query($baseQuery + ['sort' => $col, 'dir' => $nextDir]);
    return '<a style="color:inherit;text-decoration:none" href="' . e(url('generations/index.php') . '?' . $qs) . '">'
         . e($label . $arrow) . '</a>';
};
$isFiltered = (bool)$baseQuery;

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h2>Generations</h2>
        <p><?= number_format($pg['total']) ?> generation(s)<?= $isFiltered ? ' (filtered)' : '' ?></p>
    </div>
    <?php if (is_admin()): ?>
        <a class="btn" href="<?= e(url('generations/add.php')) ?>">+ Register Generation</a>
    <?php endif; ?>
</div>

<form method="get" action="<?= e(url('generations/index.php')) ?>" class="card filter-bar" style="margin-bottom:1rem">
    <div class="form-group" style="flex:2;min-width:200px">
        <label for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Code, name or notes">
    </div>
    <div class="form-group"><label for="date_from">Started from</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>"></div>
    <div class="form-group"><label for="date_to">Started to</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>"></div>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e(strtolower($dir)) ?>">
    <div class="form-group" style="flex-direction:row;gap:.5rem">
        <button type="submit" class="btn">Filter</button>
        <a class="btn btn-outline" href="<?= e(url('generations/index.php')) ?>">Reset</a>
    </div>
</form>

<div class="card" style="margin-bottom:1rem">
    <?php if (!$rows): ?>
        <p class="empty"><?= $isFiltered ? 'No generations match your filters.' : 'No generations registered yet.' ?></p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th><?= $sortLink('generation_code', 'ID') ?></th>
                    <th><?= $sortLink('generation_name', 'Name') ?></th>
                    <th>Parent</th>
                    <th><?= $sortLink('start_date', 'Started') ?></th>
                    <th class="num"><?= $sortLink('egg_batches', 'Egg Batches') ?></th>
                    <th class="num"><?= $sortLink('total_eggs', 'Total Eggs') ?></th>
                    <th class="num"><?= $sortLink('larval_groups', 'Larval Groups') ?></th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><a href="<?= e(url('generations/view.php?id=' . (int)$r['generation_id'])) ?>"><?= e($r['generation_code']) ?></a></td>
                    <td><?= e($r['generation_name']) ?></td>
                    <td><?= $r['parent_code'] !== null ? e($r['parent_code']) : '&mdash;' ?></td>
                    <td><?= $r['start_date'] ? e(date('M d, Y', strtotime($r['start_date']))) : '&mdash;' ?></td>
                    <td class="num"><?= number_format((int)$r['egg_batches']) ?></td>
                    <td class="num"><?= number_format((int)$r['total_eggs']) ?></td>
                    <td class="num"><?= number_format((int)$r['larval_groups']) ?></td>
                    <td style="white-space:nowrap">
                        <a class="btn btn-sm btn-outline" href="<?= e(url('generations/view.php?id=' . (int)$r['generation_id'])) ?>">View</a>
                        <?php if (is_admin()): ?>
                        <a class="btn btn-sm btn-outline" href="<?= e(url('generations/edit.php?id=' . (int)$r['generation_id'])) ?>">Edit</a>
                        <form method="post" action="<?= e(url('generations/delete.php')) ?>" style="display:inline"
                              data-confirm="Delete generation <?= e($r['generation_code']) ?>? This only works if nothing uses it. This cannot be undone.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$r['generation_id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="help" style="margin-top:.75rem">Showing <?= $pg['offset'] + 1 ?>&ndash;<?= $pg['offset'] + count($rows) ?> of <?= number_format($pg['total']) ?></p>
    <?php render_pagination($pg, $pageQuery, url('generations/index.php')); ?>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-head"><h3>Generation Lineage</h3></div>
    <?php if (!$byParent): ?>
        <p class="empty">No generations registered yet.</p>
    <?php else: ?>
        <p class="help" style="margin-top:0">Each generation is shown under the generation it came from.</p>
        <?php render_generation_tree($byParent, 0); ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
