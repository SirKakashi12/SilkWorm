<?php
/**
 * live/data.php - JSON feed for the Live Egg page (polled every 2 seconds by the browser).
 * Logged-in users only; answers 401 JSON (not a login page) when the session has ended.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/live_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!is_logged_in() || current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'login required']);
    exit;
}

try {
    echo json_encode(live_payload(db()));
} catch (Throwable $t) {
    error_log('Live data failed: ' . $t->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not read live data. Is database_iot.sql imported?']);
}
