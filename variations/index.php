<?php
/**
 * variations/index.php - list, search, filter, sort and paginate variations.
 * Visible to Administrator and Staff; management buttons are Administrator only.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user      = current_user();
$pageTitle = 'Variations';
$activeNav = 'variations';
$pdo       = db();

$q     = input_str($_GET, 'q');
$photo = input_str($_GET, 'photo');
if (!in_array($photo, ['with', 'without'], true)) { $photo = ''; }

$sortMap = [
    'variation_code' => 'v.variation_code',
    'variation_name' => 'v.variation_name',
    'color'          => 'v.color',
    'larval_groups'  => 'larval_groups',
    'egg_batches'    => 'egg_batches',
];
$sortIn = input_str($_GET, 'sort');
$sort   = isset($sortMap[$sortIn]) ? $sortIn : 'variation_name';
$dir    = strtolower(input_str($_GET, 'dir')) === 'desc' ? 'DESC' : 'ASC';
$page   = ctype_digit(input_str($_GET, 'page')) ? (int)$_GET['page'] : 1;

$where  = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(v.variation_code LIKE :q1 OR v.variation_name LIKE :q2 OR v.color LIKE :q3
                 OR v.appearance LIKE :q4 OR v.description LIKE :q5 OR v.physical_characteristics LIKE :q6)';
    foreach (['q1','q2','q3','q4','q5','q6'] as $p) { $params[':' . $p] = $like; }
}
if ($photo === 'with')    { $where[] = 'v.reference_photo IS NOT NULL'; }
if ($photo === 'without') { $where[] = 'v.reference_photo IS NULL'; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM variations v $whereSql");
$stmt->execute($params);
$pg = paginate((int)$stmt->fetchColumn(), 10, $page);

$stmt = $pdo->prepare(
    "SELECT v.variation_id, v.variation_code, v.variation_name, v.color, v.appearance, v.reference_photo,
            (SELECT COUNT(*) FROM larvae l WHERE l.variation_id = v.variation_id) AS larval_groups,
            (SELECT COUNT(*) FROM eggs e WHERE e.variation_id = v.variation_id)   AS egg_batches
       FROM variations v
       $whereSql
      ORDER BY {$sortMap[$sort]} $dir, v.variation_id ASC
      LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) { $stmt->bindValue($k, $v, PDO::PARAM_STR); }
$stmt->bindValue(':lim', $pg['per'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$baseQuery = array_filter(['q' => $q, 'photo' => $photo], fn($v) => $v !== '');
$pageQuery = $baseQuery + ['sort' => $sort, 'dir' => strtolower($dir)];
$sortLink = function (string $col, string $label) use ($baseQuery, $sort, $dir): string {
    $nextDir = ($sort === $col && $dir === 'ASC') ? 'desc' : 'asc';
    $arrow   = $sort === $col ? ($dir === 'ASC' ? ' ▲' : ' ▼') : '';
    $qs      = http_build_query($baseQuery + ['sort' => $col, 'dir' => $nextDir]);
    return '<a style="color:inherit;text-decoration:none" href="' . e(url('variations/index.php') . '?' . $qs) . '">'
         . e($label . $arrow) . '</a>';
};
$isFiltered = (bool)$baseQuery;

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h2>Larval Variations</h2>
        <p><?= number_format($pg['total']) ?> variation(s)<?= $isFiltered ? ' (filtered)' : '' ?></p>
    </div>
    <div>
        <a class="btn btn-outline" href="<?= e(url('reference_library/index.php')) ?>">Open Reference Library</a>
        <?php if (is_admin()): ?>
            <a class="btn" href="<?= e(url('variations/add.php')) ?>">+ Register Variation</a>
        <?php endif; ?>
    </div>
</div>

<form method="get" action="<?= e(url('variations/index.php')) ?>" class="card filter-bar" style="margin-bottom:1rem">
    <div class="form-group" style="flex:2;min-width:200px">
        <label for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="ID, name, color, appearance, description, characteristics">
    </div>
    <div class="form-group">
        <label for="photo">Reference photo</label>
        <select id="photo" name="photo">
            <option value="">Any</option>
            <option value="with" <?= $photo === 'with' ? 'selected' : '' ?>>Has photo</option>
            <option value="without" <?= $photo === 'without' ? 'selected' : '' ?>>No photo yet</option>
        </select>
    </div>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e(strtolower($dir)) ?>">
    <div class="form-group" style="flex-direction:row;gap:.5rem">
        <button type="submit" class="btn">Filter</button>
        <a class="btn btn-outline" href="<?= e(url('variations/index.php')) ?>">Reset</a>
    </div>
</form>

<div class="card">
    <?php if (!$rows): ?>
        <p class="empty"><?= $isFiltered ? 'No variations match your filters.' : 'No variations registered yet.' ?></p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Photo</th>
                    <th><?= $sortLink('variation_code', 'ID') ?></th>
                    <th><?= $sortLink('variation_name', 'Name') ?></th>
                    <th><?= $sortLink('color', 'Color') ?></th>
                    <th>Appearance</th>
                    <th class="num"><?= $sortLink('larval_groups', 'Larval Groups') ?></th>
                    <th class="num"><?= $sortLink('egg_batches', 'Egg Batches') ?></th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>
                        <?php if ($r['reference_photo']): ?>
                            <img src="<?= e(url($r['reference_photo'])) ?>" alt="" loading="lazy"
                                 style="width:44px;height:44px;object-fit:cover;border-radius:4px;border:1px solid var(--border)">
                        <?php else: ?><span class="help">&mdash;</span><?php endif; ?>
                    </td>
                    <td><a href="<?= e(url('variations/view.php?id=' . (int)$r['variation_id'])) ?>"><?= e($r['variation_code']) ?></a></td>
                    <td><?= e($r['variation_name']) ?></td>
                    <td><?= $r['color'] !== null ? e($r['color']) : '&mdash;' ?></td>
                    <td><?= $r['appearance'] !== null ? e($r['appearance']) : '&mdash;' ?></td>
                    <td class="num"><?= number_format((int)$r['larval_groups']) ?></td>
                    <td class="num"><?= number_format((int)$r['egg_batches']) ?></td>
                    <td style="white-space:nowrap">
                        <a class="btn btn-sm btn-outline" href="<?= e(url('variations/view.php?id=' . (int)$r['variation_id'])) ?>">View</a>
                        <?php if (is_admin()): ?>
                        <a class="btn btn-sm btn-outline" href="<?= e(url('variations/edit.php?id=' . (int)$r['variation_id'])) ?>">Edit</a>
                        <form method="post" action="<?= e(url('variations/delete.php')) ?>" style="display:inline"
                              data-confirm="Delete variation <?= e($r['variation_code']) ?>? Its reference pictures will be deleted, and larval groups or egg batches using it will become unassigned. This cannot be undone.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$r['variation_id'] ?>">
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
    <?php render_pagination($pg, $pageQuery, url('variations/index.php')); ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
