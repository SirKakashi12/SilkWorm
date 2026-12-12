<?php
/**
 * includes/auth.php
 * Login, logout, session timeout, and role-based access control.
 * Include at the top of every protected page, then call require_login().
 */

require_once __DIR__ . '/functions.php';

start_secure_session();

const SESSION_TIMEOUT   = 1800;  // 30 minutes of inactivity
const MAX_LOGIN_TRIES   = 5;     // failed attempts before temporary lockout
const LOGIN_LOCK_SECS   = 300;   // 5-minute lockout

/* ---------- Session state ---------- */

function is_logged_in(): bool
{
    if (empty($_SESSION['user_id'])) {
        return false;
    }
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        logout_user();
        return false;
    }
    $_SESSION['last_activity'] = time();
    return true;
}

/**
 * Current user row (without password hash). Re-checked against the database
 * so deactivated or deleted accounts are logged out immediately.
 */
function current_user(): ?array
{
    static $user = false;

    if ($user !== false) {
        return $user;
    }
    if (empty($_SESSION['user_id'])) {
        return $user = null;
    }
    $stmt = db()->prepare(
        'SELECT user_id, username, full_name, email, role, is_active, last_login
         FROM users WHERE user_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row || (int)$row['is_active'] !== 1) {
        logout_user();
        return $user = null;
    }
    return $user = $row;
}

function is_admin(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === 'admin';
}

/* ---------- Guards ---------- */

function require_login(): void
{
    if (!is_logged_in() || current_user() === null) {
        set_flash('error', 'Please log in to continue.');
        redirect(url('auth/login.php'));
    }
}

/**
 * Allow only the given roles, e.g. require_role(['admin']).
 */
function require_role(array $roles): void
{
    require_login();
    $u = current_user();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        exit('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Access denied</title></head>'
           . '<body style="font-family:sans-serif;padding:2rem">'
           . '<h1>403 - Access denied</h1><p>You do not have permission to view this page.</p>'
           . '<p><a href="' . e(url('admin/dashboard.php')) . '">Back to dashboard</a></p></body></html>');
    }
}

function require_admin(): void
{
    require_role(['admin']);
}

/* ---------- Login throttling (per browser session) ---------- */

function login_locked_seconds(): int
{
    $until = $_SESSION['login_locked_until'] ?? 0;
    return max(0, $until - time());
}

function register_failed_login(): void
{
    $_SESSION['login_fails'] = ($_SESSION['login_fails'] ?? 0) + 1;
    if ($_SESSION['login_fails'] >= MAX_LOGIN_TRIES) {
        $_SESSION['login_locked_until'] = time() + LOGIN_LOCK_SECS;
        $_SESSION['login_fails'] = 0;
    }
}

/* ---------- Login / logout ---------- */

/**
 * Returns the user_id on success, or null on failure (generic on purpose).
 */
function attempt_login(string $username, string $password): ?int
{
    // Dummy hash keeps response time similar when the username does not exist
    static $dummyHash = '$2y$12$WYr1ZtQ/Wp1sUEf2GQ3GlOJgUkLL57d/WJGGO4w2ir6ltNtlzlarO';

    $stmt = db()->prepare(
        'SELECT user_id, password_hash, is_active FROM users WHERE username = :u LIMIT 1'
    );
    $stmt->execute([':u' => $username]);
    $row = $stmt->fetch();

    $hash  = $row['password_hash'] ?? $dummyHash;
    $valid = password_verify($password, $hash);

    if (!$row || !$valid || (int)$row['is_active'] !== 1) {
        return null;
    }

    // Upgrade the hash if PHP's default cost/algorithm has changed
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $up = db()->prepare('UPDATE users SET password_hash = :h WHERE user_id = :id');
        $up->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $row['user_id']]);
    }

    session_regenerate_id(true);   // prevents session fixation
    $_SESSION['user_id']       = (int)$row['user_id'];
    $_SESSION['last_activity'] = time();
    unset($_SESSION['login_fails'], $_SESSION['login_locked_until']);

    db()->prepare('UPDATE users SET last_login = NOW() WHERE user_id = :id')
        ->execute([':id' => $row['user_id']]);

    return (int)$row['user_id'];
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
