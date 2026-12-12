<?php
/**
 * larvae/index.php - list, search, filter, sort and paginate larval groups.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user      = current_user();
$pageTitle = 'Larvae Management';
$activeNav = 'larvae';
$pdo       = db();

$q        = input_str($_GET, 'q');
$genId    = ctype_digit(input_str($_GET, 'generation_id')) ? (int)$_GET['generation_id'] : 0;
$varId    = ctype_digit(input_str($_GET, 'variation_id'))  ? (int)$_GET['variation_id']  : 0;
$dateFrom = input_str($_GET, 'date_from');
$dateTo   = input_str($_GET, 'date_to');
if ($dateFrom !== '' && !valid_date($dateFrom)) { $dateFrom = ''; }
if ($dateTo   !== '' && !valid_date($dateTo))   { $dateTo   = ''; }

$sortMap = [
    'group_code'       => 'l.group_code',
    'group_name'       => 'l.group_name',
    'observation_date' => 'l.observation_date',
    'generation'       => 'g.generation_code',
    'variation'        => 'v.variation_name',
];
$sortIn = input_str($_GET, 'sort');
$sort   = isset($sortMap[$sortIn]) ? $sortIn : 'observation_date';
$dir    = strtolower(input_str($_GET, 'dir')) === 'asc' ? 'ASC' : 'DESC';
$page   = ctype_digit(input_str($_GET, 'page')) ? (int)$_GET['page'] : 1;

$where  = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(l.group_code LIKE :q1 OR l.group_name LIKE :q2 OR l.color LIKE :q3
                 OR l.appearance LIKE :q4 OR l.physical_characteristics LIKE :q5 OR l.remarks LIKE :q6)';
    foreach (['q1','q2','q3','q4','q5','q6'] as $p) { $params[':' . $p] = $like; }
}
if ($genId > 0)       { $where[] = 'l.generation_id = :gen';        $params[':gen'] = $genId; }
if ($varId > 0)       { $where[] = 'l.variation_id = :var';         $params[':var'] = $varId; }
if ($dateFrom !== '') { $where[] = 'l.observation_date >= :dfrom';  $params[':dfrom'] = $dateFrom; }
if ($dateTo !== '')   { $where[] = 'l.observation_date <= :dto';    $params[':dto'] = $dateTo; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM larvae l JOIN generations g ON g.generation_id = l.generation_id
       LEFT JOIN variations v ON v.variation_id = l.variation_id $whereSql"
);
$stmt->execute($params);
$pg = paginate((int)$stmt->fetchColumn(), 10, $page);

$stmt = $pdo->prepare(
    "SELECT l.larva_id, l.group_code, l.group_name, l.observation_date, l.color, l.photo_path,
            g.generation_code, v.variation_name
       FROM larvae l
       JOIN generations g ON g.generation_id = l.generation_id
       LEFT JOIN variations v ON v.variation_id = l.variation_id
       $whereSql
      ORDER BY {$sortMap[$sort]} $dir, l.larva_id DESC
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

$baseQuery = array_filter([
    'q' => $q, 'generation_id' => $genId ?: '', 'variation_id' => $varId ?: '',
    'date_from' => $dateFrom, 'date_to' => $dateTo,
], fn($v) => $v !== '');
$pageQuery = $baseQuery + ['sort' => $sort, 'dir' => strtolower($dir)];

$sortLink = function (string $col, string $label) use ($baseQuery, $sort, $dir): string {
    $nextDir = ($sort === $col && $dir === 'ASC') ? 'desc' : 'asc';
    $arrow   = $sort === $col ? ($dir === 'ASC' ? ' ▲' : ' ▼') : '';
    $qs      = http_build_query($baseQuery + ['sort' => $col, 'dir' => $nextDir]);
    return '<a style="color:inherit;text-decoration:none" href="' . e(url('larvae/index.php') . '?' . $qs) . '">'
         . e($label . $arrow) . '</a>';
};
$isFiltered = (bool)$baseQuery;

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h2>Larval Groups</h2>
        <p><?= number_format($pg['total']) ?> group(s)<?= $isFiltered ? ' (filtered)' : '' ?></p>
    </div>
    <a class="btn" href="<?= e(url('larvae/add.php')) ?>">+ Add Larval Group</a>
</div>

<form method="get" action="<?= e(url('larvae/index.php')) ?>" class="card filter-bar" style="margin-bottom:1rem">
    <div class="form-group" style="flex:2;min-width:200px">
        <label for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="ID, name, color, appearance, characteristics, remarks">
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
    <div class="form-group"><label for="date_from">Observed from</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>"></div>
    <div class="form-group"><label for="date_to">Observed to</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>"></div>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e(strtolower($dir)) ?>">
    <div class="form-group" style="flex-direction:row;gap:.5rem">
        <button type="submit" class="btn">Filter</button>
        <a class="btn btn-outline" href="<?= e(url('larvae/index.php')) ?>">Reset</a>
    </div>
</form>

<div class="card">
    <?php if (!$rows): ?>
        <p class="empty"><?= $isFiltered ? 'No larval groups match your filters.' : 'No larval groups yet. Click "Add Larval Group" to register the first one.' ?></p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Photo</th>
                    <th><?= $sortLink('group_code', 'ID') ?></th>
                    <th><?= $sortLink('group_name', 'Group Name') ?></th>
                    <th><?= $sortLink('generation', 'Generation') ?></th>
                    <th><?= $sortLink('variation', 'Variation') ?></th>
                    <th>Color</th>
                    <th><?= $sortLink('observation_date', 'Observed') ?></th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>
                        <?php if ($r['photo_path']): ?>
                            <img src="<?= e(url($r['photo_path'])) ?>" alt="" loading="lazy"
                                 style="width:44px;height:44px;object-fit:cover;border-radius:4px;border:1px solid var(--border)">
                        <?php else: ?><span class="help">&mdash;</span><?php endif; ?>
                    </td>
                    <td><a href="<?= e(url('larvae/view.php?id=' . (int)$r['larva_id'])) ?>"><?= e($r['group_code']) ?></a></td>
                    <td><?= e($r['group_name']) ?></td>
                    <td><?= e($r['generation_code']) ?></td>
                    <td><?= $r['variation_name'] !== null ? e($r['variation_name']) : '<span class="help">Unassigned</span>' ?></td>
                    <td><?= $r['color'] !== null ? e($r['color']) : '&mdash;' ?></td>
                    <td><?= e(date('M d, Y', strtotime($r['observation_date']))) ?></td>
                    <td style="white-space:nowrap">
                        <a class="btn btn-sm btn-outline" href="<?= e(url('larvae/view.php?id=' . (int)$r['larva_id'])) ?>">View</a>
                        <a class="btn btn-sm btn-outline" href="<?= e(url('larvae/edit.php?id=' . (int)$r['larva_id'])) ?>">Edit</a>
                        <?php if (is_admin()): ?>
                        <form method="post" action="<?= e(url('larvae/delete.php')) ?>" style="display:inline"
                              data-confirm="Delete larval group <?= e($r['group_code']) ?>? Its observation history and photo will also be deleted. This cannot be undone.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$r['larva_id'] ?>">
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
    <?php render_pagination($pg, $pageQuery, url('larvae/index.php')); ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
