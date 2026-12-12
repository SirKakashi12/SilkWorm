<?php
require_once __DIR__ . '/../includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    log_activity('LOGOUT', 'auth', (int)$_SESSION['user_id'], 'User logged out');
}
logout_user();

// Start a fresh session just to carry the flash message
start_secure_session();
set_flash('info', 'You have been logged out.');
redirect(url('auth/login.php'));
