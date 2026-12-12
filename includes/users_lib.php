<?php
/**
 * includes/users_lib.php - validation and safety helpers for user accounts.
 * Passwords are never logged, never echoed back, and always stored with password_hash().
 */
require_once __DIR__ . '/records.php';

/** Raw (untrimmed) string from $_POST; passwords must not be trimmed. */
function raw_post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}

/** Password rules: 8-72 bytes (bcrypt limit), at least one letter and one number, confirmed. */
function password_errors(string $pw, string $confirm): array
{
    $e = [];
    if (strlen($pw) < 8)  { $e[] = 'Password must be at least 8 characters.'; }
    if (strlen($pw) > 72) { $e[] = 'Password must be 72 characters or fewer.'; }
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
        $e[] = 'Password must contain at least one letter and one number.';
    }
    if ($pw !== $confirm) { $e[] = 'The password confirmation does not match.'; }
    return $e;
}

/** Number of active administrators other than $excludeId. */
function other_active_admins(PDO $pdo, int $excludeId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND user_id <> :id");
    $stmt->execute([':id' => $excludeId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Validate the user form. Returns [$raw, $clean, $errors].
 * $selfId = user being edited (null when adding). Passwords are checked here but kept out of $raw.
 */
function validate_user_input(PDO $pdo, array $in, ?int $selfId, bool $passwordRequired): array
{
    $raw = [
        'username'  => input_str($in, 'username'),
        'full_name' => input_str($in, 'full_name'),
        'email'     => input_str($in, 'email'),
        'role'      => input_str($in, 'role'),
        'is_active' => input_str($in, 'is_active') === '1' ? '1' : '',
    ];
    $errors = [];
    $clean  = [];

    if ($selfId === null) {
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $raw['username'])) {
            $errors[] = 'Username must be 3-50 characters: letters, numbers, dot, dash or underscore.';
        } else {
            $stmt = $pdo->prepare('SELECT 1 FROM users WHERE username = :u LIMIT 1');
            $stmt->execute([':u' => $raw['username']]);
            if ($stmt->fetchColumn()) { $errors[] = 'That username is already taken.'; }
        }
    }
    $clean['username'] = $raw['username'];

    $len = mb_strlen($raw['full_name']);
    if ($len < 1 || $len > 100) { $errors[] = 'Full name is required (maximum 100 characters).'; }
    $clean['full_name'] = $raw['full_name'];

    $clean['email'] = null;
    if ($raw['email'] !== '') {
        if (mb_strlen($raw['email']) > 120 || !filter_var($raw['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = :e AND user_id <> :id LIMIT 1');
            $stmt->execute([':e' => $raw['email'], ':id' => $selfId ?? 0]);
            if ($stmt->fetchColumn()) { $errors[] = 'That email address is already used by another account.'; }
            else { $clean['email'] = $raw['email']; }
        }
    }

    if (!in_array($raw['role'], ['admin', 'staff'], true)) { $errors[] = 'Please choose a role.'; }
    $clean['role']      = $raw['role'] === 'admin' ? 'admin' : 'staff';
    $clean['is_active'] = $raw['is_active'] === '1' ? 1 : 0;

    $pw      = raw_post('password');
    $confirm = raw_post('password_confirm');
    $clean['password'] = null;
    if ($passwordRequired || $pw !== '' || $confirm !== '') {
        $pwErrors = password_errors($pw, $confirm);
        if ($pwErrors) { $errors = array_merge($errors, $pwErrors); }
        else           { $clean['password'] = $pw; }
    }

    return [$raw, $clean, $errors];
}
