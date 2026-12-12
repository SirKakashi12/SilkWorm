<?php
/**
 * admin/activity_logs.php - view, filter and export the audit trail (Administrator only).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../reports/_lib.php';   // send_csv() and shared helpers

$user      = current_user();
$pageTitle = 'Activity Logs';
$activeNav = 'logs';
$pdo       = db();

$q        = input_str($_GET, 'q');
$userId   = input_str($_GET, 'user_id');
$action   = input_str($_GET, 'action');
$module   = input_str($_GET, 'module');
$dateFrom = input_str($_GET, 'date_from');
$dateTo   = input_str($_GET, 'date_to');
if ($dateFrom !== '' && !valid_date($dateFrom)) { $dateFrom = ''; }
if ($dateTo   !== '' && !valid_date($dateTo))   { $dateTo   = ''; }
if ($userId !== 'none' && !ctype_digit($userId)) { $userId = ''; }
$page = ctype_digit(input_str($_GET, 'page')) ? (int)$_GET['page'] : 1;

$where  = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(a.description LIKE :q1 OR a.ip_address LIKE :q2)';
    $params[':q1'] = $params[':q2'] = $like;
}
if ($userId === 'none')   { $where[] = 'a.user_id IS NULL'; }
elseif ($userId !== '')   { $where[] = 'a.user_id = :uid'; $params[':uid'] = (int)$userId; }
if ($action !== '')       { $where[] = 'a.action = :action'; $params[':action'] = $action; }
if ($module !== '')       { $where[] = 'a.module = :module'; $params[':module'] = $module; }
if ($dateFrom !== '')     { $where[] = 'a.created_at >= :df'; $params[':df'] = $dateFrom . ' 00:00:00'; }
if ($dateTo !== '')       { $where[] = 'a.created_at <= :dt'; $params[':dt'] = $dateTo . ' 23:59:59'; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$select = "SELECT a.created_at, u.username, u.full_name, a.action, a.module, a.record_id, a.description, a.ip_address
             FROM activity_logs a LEFT JOIN users u ON u.user_id = a.user_id
             $whereSql ORDER BY a.created_at DESC, a.log_id DESC";

/* ---------- CSV export of the filtered log (max 20,000 rows) ---------- */
if (is_csv_request()) {
    $rows = report_fetch($pdo, $select, $params, 20000);
    $headers = ['Date/Time', 'User', 'Action', 'Module', 'Record ID', 'Description', 'IP Address'];
    $data = array_map(fn($r) => [$r['created_at'], $r['username'] ?? '(deleted or unknown)', $r['action'],
                                 $r['module'], $r['record_id'], $r['description'], $r['ip_address']], $rows);
    log_activity('EXPORT', 'activity_logs', null, 'Exported activity log (CSV, ' . count($data) . ' rows)');
    send_csv('activity_log_' . date('Ymd_His') . '.csv', $headers, $data);
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs a $whereSql");
$stmt->execute($params);
$pg = paginate((int)$stmt->fetchColumn(), 25, $page);

$stmt = $pdo->prepare($select . ' LIMIT :lim OFFSET :off');
foreach ($params as $k => $v) { $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR); }
$stmt->bindValue(':lim', $pg['per'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$users   = $pdo->query('SELECT user_id, username FROM users ORDER BY username')->fetchAll();
$actions = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$modules = $pdo->query('SELECT DISTINCT module FROM activity_logs ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);

$baseQuery = array_filter(['q' => $q, 'user_id' => $userId, 'action' => $action, 'module' => $module,
                           'date_from' => $dateFrom, 'date_to' => $dateTo], fn($v) => $v !== '');
$isFiltered = (bool)$baseQuery;

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Activity Logs</h2><p>Audit trail of logins and record changes. <?= number_format($pg['total']) ?> entr<?= $pg['total'] === 1 ? 'y' : 'ies' ?><?= $isFiltered ? ' (filtered)' : '' ?>.</p></div>
    <a class="btn btn-outline" href="<?= e(url('admin/activity_logs.php') . '?' . http_build_query($baseQuery + ['export' => 'csv'])) ?>">Export CSV</a>
</div>

<form method="get" action="<?= e(url('admin/activity_logs.php')) ?>" class="card filter-bar" style="margin-bottom:1rem">
    <div class="form-group" style="flex:2;min-width:180px"><label for="q">Search description / IP</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="e.g. EGG-0001 or 127.0.0.1"></div>
    <div class="form-group"><label for="user_id">User</label>
        <select id="user_id" name="user_id">
            <option value="">All</option>
            <option value="none" <?= $userId === 'none' ? 'selected' : '' ?>>(no user / failed login)</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int)$u['user_id'] ?>" <?= $userId === (string)$u['user_id'] ? 'selected' : '' ?>><?= e($u['username']) ?></option>
            <?php endforeach; ?>
        </select></div>
    <div class="form-group"><label for="action">Action</label>
        <select id="action" name="action"><option value="">All</option>
            <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
        </select></div>
    <div class="form-group"><label for="module">Module</label>
        <select id="module" name="module"><option value="">All</option>
            <?php foreach ($modules as $m): ?><option value="<?= e($m) ?>" <?= $module === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
        </select></div>
    <div class="form-group"><label for="date_from">From</label><input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>"></div>
    <div class="form-group"><label for="date_to">To</label><input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>"></div>
    <div class="form-group" style="flex-direction:row;gap:.5rem">
        <button type="submit" class="btn">Filter</button>
        <a class="btn btn-outline" href="<?= e(url('admin/activity_logs.php')) ?>">Reset</a>
    </div>
</form>

<div class="card">
    <?php if (!$rows): ?>
        <p class="empty">No log entries match your filters.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>When</th><th>User</th><th>Action</th><th>Module</th><th>Record</th><th>Description</th><th>IP</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td style="white-space:nowrap"><?= e(date('M d, Y g:i:s A', strtotime($r['created_at']))) ?></td>
                    <td><?= $r['username'] !== null ? e($r['username']) : '<span class="help">&mdash;</span>' ?></td>
                    <td><span class="badge badge-staff"><?= e($r['action']) ?></span></td>
                    <td><?= e($r['module']) ?></td>
                    <td><?= $r['record_id'] !== null ? (int)$r['record_id'] : '&mdash;' ?></td>
                    <td><?= $r['description'] !== null ? e($r['description']) : '&mdash;' ?></td>
                    <td><?= $r['ip_address'] !== null ? e($r['ip_address']) : '&mdash;' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="help" style="margin-top:.75rem">Showing <?= $pg['offset'] + 1 ?>&ndash;<?= $pg['offset'] + count($rows) ?> of <?= number_format($pg['total']) ?></p>
    <?php render_pagination($pg, $baseQuery, url('admin/activity_logs.php')); ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
