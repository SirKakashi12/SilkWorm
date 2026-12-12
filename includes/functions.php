<?php
/**
 * includes/functions.php
 * Shared helpers: sessions, escaping, CSRF, flash messages, activity log.
 */

require_once __DIR__ . '/../config/database.php';

/* ---------- Session ---------- */

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('SILKWORM_SESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL === '' ? '/' : BASE_URL . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

/* ---------- Output escaping (XSS protection) ---------- */

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------- Navigation ---------- */

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    start_secure_session();
    $sent = $_POST['csrf_token'] ?? '';
    return is_string($sent)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $sent);
}

/* ---------- Flash messages ---------- */

function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    start_secure_session();
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/* ---------- Misc ---------- */

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
}

/**
 * Write an entry to activity_logs. Never breaks the page if logging fails.
 */
function log_activity(string $action, string $module, ?int $recordId = null, ?string $description = null, ?int $userId = null): void
{
    try {
        start_secure_session();
        $userId = $userId ?? ($_SESSION['user_id'] ?? null);
        $stmt = db()->prepare(
            'INSERT INTO activity_logs (user_id, action, module, record_id, description, ip_address)
             VALUES (:uid, :action, :module, :rid, :descr, :ip)'
        );
        $stmt->execute([
            ':uid'    => $userId,
            ':action' => $action,
            ':module' => $module,
            ':rid'    => $recordId,
            ':descr'  => $description !== null ? mb_substr($description, 0, 255) : null,
            ':ip'     => client_ip(),
        ]);
    } catch (Throwable $e) {
        error_log('Activity log failed: ' . $e->getMessage());
    }
}
