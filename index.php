<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in() && current_user() !== null) {
    redirect(url('admin/dashboard.php'));
}
redirect(url('auth/login.php'));