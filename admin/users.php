<?php
/**
 * admin/users.php - list and search user accounts (Administrator only).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/../includes/users_lib.php';

$user      = current_user();
$pageTitle = 'User Management';
$activeNav = 'users';
$pdo       = db();

$q      = input_str($_GET, 'q');
$role   = input_str($_GET, 'role');
$status = input_str($_GET, 'status');
if (!in_array($role, ['admin', 'staff'], true)) { $role = ''; }
if (!in_array($status, ['active', 'inactive'], true)) { $status = ''; }
$page = ctype_digit(input_str($_GET, 'page')) ? (int)$_GET['page'] : 1;

$where  = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(username LIKE :q1 OR full_name LIKE :q2 OR email LIKE :q3)';
    $params[':q1'] = $params[':q2'] = $params[':q3'] = $like;
}
if ($role !== '')   { $where[] = 'role = :role';   $params[':role'] = $role; }
if ($status === 'active')   { $where[] = 'is_active = 1'; }
if ($status === 'inactive') { $where[] = 'is_active = 0'; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM users $whereSql");
$stmt->execute($params);
$pg = paginate((int)$stmt->fetchColumn(), 10, $page);

$stmt = $pdo->prepare(
    "SELECT user_id, username, full_name, email, role, is_active, last_login, created_at
       FROM users $whereSql ORDER BY role ASC, username ASC LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) { $stmt->bindValue($k, $v, PDO::PARAM_STR); }
$stmt->bindValue(':lim', $pg['per'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pg['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$baseQuery  = array_filter(['q' => $q, 'role' => $role, 'status' => $status], fn($v) => $v !== '');
$isFiltered = (bool)$baseQuery;

include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>User Accounts</h2><p><?= number_format($pg['total']) ?> account(s)<?= $isFiltered ? ' (filtered)' : '' ?></p></div>
    <a class="btn" href="<?= e(url('admin/user_add.php')) ?>">+ Add User</a>
</div>

<form method="get" action="<?= e(url('admin/users.php')) ?>" class="card filter-bar" style="margin-bottom:1rem">
    <div class="form-group" style="flex:2;min-width:200px">
        <label for="q">Search</label>
        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Username, full name or email">
    </div>
    <div class="form-group"><label for="role">Role</label>
        <select id="role" name="role">
            <option value="">All</option>
            <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Administrator</option>
            <option value="staff" <?= $role === 'staff' ? 'selected' : '' ?>>Staff</option>
        </select></div>
    <div class="form-group"><label for="status">Status</label>
        <select id="status" name="status">
            <option value="">All</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select></div>
    <div class="form-group" style="flex-direction:row;gap:.5rem">
        <button type="submit" class="btn">Filter</button>
        <a class="btn btn-outline" href="<?= e(url('admin/users.php')) ?>">Reset</a>
    </div>
</form>

<div class="card">
    <?php if (!$rows): ?>
        <p class="empty">No users match your filters.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Username</th><th>Full Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last Login</th><th>Created</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $isMe = (int)$r['user_id'] === (int)$user['user_id']; ?>
                <tr>
                    <td><strong><?= e($r['username']) ?></strong><?= $isMe ? ' <span class="help">(you)</span>' : '' ?></td>
                    <td><?= e($r['full_name']) ?></td>
                    <td><?= $r['email'] !== null ? e($r['email']) : '&mdash;' ?></td>
                    <td><span class="badge badge-<?= e($r['role']) ?>"><?= e(ucfirst($r['role'])) ?></span></td>
                    <td><?= (int)$r['is_active'] === 1 ? 'Active' : '<span style="color:var(--danger)">Inactive</span>' ?></td>
                    <td><?= $r['last_login'] ? e(date('M d, Y g:i A', strtotime($r['last_login']))) : 'Never' ?></td>
                    <td><?= e(date('M d, Y', strtotime($r['created_at']))) ?></td>
                    <td style="white-space:nowrap">
                        <a class="btn btn-sm btn-outline" href="<?= e(url('admin/user_edit.php?id=' . (int)$r['user_id'])) ?>">Edit</a>
                        <?php if (!$isMe): ?>
                        <form method="post" action="<?= e(url('admin/user_delete.php')) ?>" style="display:inline"
                              data-confirm="Delete user <?= e($r['username']) ?>? Records they created are kept, but will no longer show their name. Consider deactivating instead. This cannot be undone.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$r['user_id'] ?>">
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
    <?php render_pagination($pg, $baseQuery, url('admin/users.php')); ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
