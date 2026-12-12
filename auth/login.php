<?php
require_once __DIR__ . '/../includes/auth.php';

// Already logged in? Go straight to the dashboard.
if (is_logged_in() && current_user() !== null) {
    redirect(url('admin/dashboard.php'));
}

$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!csrf_verify()) {
        $error = 'Your session expired. Please try again.';
    } elseif (($wait = login_locked_seconds()) > 0) {
        $error = 'Too many failed attempts. Try again in ' . ceil($wait / 60) . ' minute(s).';
    } elseif ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        $userId = attempt_login($username, $password);
        if ($userId !== null) {
            log_activity('LOGIN', 'auth', $userId, 'User logged in', $userId);
            redirect(url('admin/dashboard.php'));
        }
        register_failed_login();
        log_activity('LOGIN_FAILED', 'auth', null, 'Failed login for username: ' . mb_substr($username, 0, 50), null);
        $error = 'Invalid username or password.';
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Silkworm Database Management System</title>
    <style>
        :root { --primary:#2f6b3f; --primary-dark:#24512f; --bg:#f3f6f4; --text:#1f2a24; --muted:#5d6b63; --danger:#b3261e; --border:#cfd8d3; }
        * { box-sizing:border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center;
               background:var(--bg); color:var(--text); font-family:"Segoe UI",Arial,sans-serif; padding:1rem; }
        .card { width:100%; max-width:400px; background:#fff; border:1px solid var(--border);
                border-radius:10px; padding:2rem; box-shadow:0 2px 8px rgba(0,0,0,.06); }
        h1 { font-size:1.35rem; margin:0 0 .25rem; color:var(--primary); }
        p.sub { margin:0 0 1.5rem; color:var(--muted); font-size:.9rem; }
        label { display:block; font-weight:600; font-size:.9rem; margin:1rem 0 .35rem; }
        input[type=text], input[type=password] { width:100%; padding:.65rem .75rem; font-size:1rem;
                border:1px solid var(--border); border-radius:6px; }
        input:focus { outline:2px solid var(--primary); outline-offset:1px; }
        button { width:100%; margin-top:1.5rem; padding:.75rem; font-size:1rem; font-weight:600; color:#fff;
                 background:var(--primary); border:0; border-radius:6px; cursor:pointer; }
        button:hover { background:var(--primary-dark); }
        .alert { padding:.7rem .85rem; border-radius:6px; font-size:.9rem; margin-bottom:1rem; }
        .alert-error { background:#fdecea; color:var(--danger); border:1px solid #f5c2be; }
        .alert-info  { background:#e8f1fb; color:#1a4d8f; border:1px solid #bcd4f0; }
        .foot { margin-top:1.25rem; text-align:center; font-size:.8rem; color:var(--muted); }
    </style>
</head>
<body>
    <main class="card">
        <h1>Silkworm Database Management System</h1>
        <p class="sub">Philippine Textile Research Institute (PTRI)</p>

        <?php if ($error): ?>
            <div class="alert alert-error" role="alert"><?= e($error) ?></div>
        <?php elseif ($flash): ?>
            <div class="alert alert-info" role="status"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('auth/login.php')) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <label for="username">Username</label>
            <input type="text" id="username" name="username" value="<?= e($username) ?>" required autofocus>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>

            <button type="submit">Log in</button>
        </form>
        <div class="foot">Authorized PTRI staff only</div>
    </main>
</body>
</html>
