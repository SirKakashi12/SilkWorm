<?php
/**
 * reference_library/index.php - visual catalogue of larval variations (digital logbook pictures).
 * Everyone can browse; only Administrators can upload pictures.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user      = current_user();
$pageTitle = 'Reference Library';
$activeNav = 'reference';
$pdo       = db();

$q      = input_str($_GET, 'q');
$filter = input_str($_GET, 'show');
if (!in_array($filter, ['with', 'without'], true)) { $filter = ''; }
$page   = ctype_digit(input_str($_GET, 'page')) ? (int)$_GET['page'] : 1;

$where  = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(v.variation_code LIKE :q1 OR v.variation_name LIKE :q2 OR v.color LIKE :q3
                 OR v.appearance LIKE :q4 OR v.description LIKE :q5 OR v.physical_characteristics LIKE :q6)';
    foreach (['q1','q2','q3','q4','q5','q6'] as $p) { $params[':' . $p] = $like; }
}
$hasPicture = '(v.reference_photo IS NOT NULL OR EXISTS (SELECT 1 FROM reference_images r WHERE r.variation_id = v.variation_id))';
if ($filter === 'with')    { $where[] = $hasPicture; }
if ($filter === 'without') { $where[] = 'NOT ' . $hasPicture; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM variations v $whereSql");
$stmt->execute($params);
$pg = paginate((int)$stmt->fetchColumn(), 12, $page);

$stmt = $pdo->prepare(
    "SELECT v.variation_id, v.variation_code, v.variation_name, v.color, v.appearance,
            COALESCE(v.reference_photo,
                (SELECT r.file_path FROM reference_images r WHERE r.variation_id = v.variation_id
                  ORDER BY r.created_at DESC, r.image_id DESC LIMIT 1)) AS cover,
            (SELECT COUNT(*) FROM reference_images r WHERE r.variation_id = v.variation_id) AS image_count
       FROM variations v
       $whereSql
      ORDER BY v.variation_name ASC
      LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) { $stmt->bindValue($k, $v, PDO::PARAM_STR); }
$stmt->bindValue(':lim', $pg['per'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$baseQuery  = array_filter(['q' => $q, 'show' => $filter], fn($v) => $v !== '');
$isFiltered = (bool)$baseQuery;

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h2>Reference Library</h2>
        <p>Pictures and descriptions of larval types. Reference only; identification is verified by staff.</p>
    </div>
    <?php if (is_admin()): ?>
        <a class="btn" href="<?= e(url('reference_library/upload.php')) ?>">+ Upload Picture</a>
    <?php endif; ?>
</div>

<form method="get" action="<?= e(url('reference_library/index.php')) ?>" class="card filter-bar" style="margin-bottom:1rem">
    <div class="form-group" style="flex:2;min-width:200px">
        <label for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, color, appearance, description, characteristics">
    </div>
    <div class="form-group">
        <label for="show">Pictures</label>
        <select id="show" name="show">
            <option value="">All variations</option>
            <option value="with" <?= $filter === 'with' ? 'selected' : '' ?>>With pictures</option>
            <option value="without" <?= $filter === 'without' ? 'selected' : '' ?>>Without pictures</option>
        </select>
    </div>
    <div class="form-group" style="flex-direction:row;gap:.5rem">
        <button type="submit" class="btn">Search</button>
        <a class="btn btn-outline" href="<?= e(url('reference_library/index.php')) ?>">Reset</a>
    </div>
</form>

<?php if (!$rows): ?>
    <div class="card"><p class="empty"><?= $isFiltered ? 'No variations match your search.' : 'The library is empty. An administrator can register variations first.' ?></p></div>
<?php else: ?>
<div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr))">
    <?php foreach ($rows as $r): ?>
        <a class="card" href="<?= e(url('reference_library/view.php?id=' . (int)$r['variation_id'])) ?>"
           style="text-decoration:none;color:inherit;display:block;padding:.75rem">
            <div style="aspect-ratio:4/3;background:#eef3ef;border-radius:6px;overflow:hidden;display:flex;align-items:center;justify-content:center">
                <?php if ($r['cover']): ?>
                    <img src="<?= e(url($r['cover'])) ?>" alt="<?= e($r['variation_name']) ?>" loading="lazy"
                         style="width:100%;height:100%;object-fit:cover">
                <?php else: ?>
                    <span class="help">No picture yet</span>
                <?php endif; ?>
            </div>
            <div style="margin-top:.6rem">
                <strong><?= e($r['variation_name']) ?></strong>
                <div class="help"><?= e($r['variation_code']) ?><?= $r['color'] !== null ? ' &middot; ' . e($r['color']) : '' ?></div>
                <?php if ($r['appearance'] !== null): ?>
                    <div style="font-size:.85rem;margin-top:.25rem"><?= e(mb_strimwidth($r['appearance'], 0, 70, '…')) ?></div>
                <?php endif; ?>
                <div class="help" style="margin-top:.25rem"><?= (int)$r['image_count'] ?> additional picture(s)</div>
            </div>
        </a>
    <?php endforeach; ?>
</div>
<p class="help" style="margin-top:.75rem">Showing <?= $pg['offset'] + 1 ?>&ndash;<?= $pg['offset'] + count($rows) ?> of <?= number_format($pg['total']) ?></p>
<?php render_pagination($pg, $baseQuery, url('reference_library/index.php')); ?>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
