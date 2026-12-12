<?php
/**
 * api/ingest.php - receives readings from the ESP32 over Wi-Fi (HTTP POST, JSON).
 *
 * No login session here (the device cannot log in); it is protected by the secret key in
 * config/iot.php, sent in the "X-API-Key" header. Everything is validated and uses prepared
 * statements. The reply tells the device whether an administrator asked to reset a dead latch.
 *
 * Expected body:
 * {"device":"egg-monitor-1","rssi":-60,"uptime":123,
 *  "channels":[{"ch":1,"temp":28.45,"cj":27.1,"zone":0,"fault":0,"dead_in":null,"latched":0}]}
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/iot.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function api_out(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

/** A number inside [min,max], or null. */
function api_num($v, float $min, float $max): ?float
{
    if (!is_int($v) && !is_float($v)) { return null; }
    $f = (float)$v;
    return ($f >= $min && $f <= $max) ? $f : null;
}

/** A whole number inside [min,max], or null. */
function api_int($v, int $min, int $max): ?int
{
    if (is_bool($v)) { $v = $v ? 1 : 0; }
    if (!is_int($v) && !(is_float($v) && floor($v) === $v)) { return null; }
    $i = (int)$v;
    return ($i >= $min && $i <= $max) ? $i : null;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_out(405, ['ok' => false, 'error' => 'Use POST']);
}
if (IOT_API_KEY === '' || strpos(IOT_API_KEY, 'CHANGE_THIS') === 0) {
    api_out(503, ['ok' => false, 'error' => 'API key not configured on the server']);
}
$sent = $_SERVER['HTTP_X_API_KEY'] ?? '';
if (!is_string($sent) || !hash_equals(IOT_API_KEY, $sent)) {
    usleep(300000);   // slow down guessing
    api_out(401, ['ok' => false, 'error' => 'Invalid API key']);
}

$raw = file_get_contents('php://input', false, null, 0, 4096);
$in  = json_decode($raw === false ? '' : $raw, true);
if (!is_array($in)) {
    api_out(400, ['ok' => false, 'error' => 'Body must be JSON']);
}

$device = $in['device'] ?? '';
if (!is_string($device) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $device)) {
    api_out(400, ['ok' => false, 'error' => 'Invalid device id']);
}
$channels = $in['channels'] ?? null;
if (!is_array($channels) || count($channels) < 1 || count($channels) > 8) {
    api_out(400, ['ok' => false, 'error' => 'channels must contain 1 to 8 items']);
}
$rssi   = api_int($in['rssi'] ?? null, -120, 0);
$uptime = api_int($in['uptime'] ?? null, 0, 2147483647);

$pdo        = db();
$resetMask  = 0;
$saved      = 0;

try {
    $pdo->beginTransaction();

    $ensure = $pdo->prepare(
        'INSERT INTO sensor_channels (device_id, channel_no, label) VALUES (:d, :c, :l)
         ON DUPLICATE KEY UPDATE channel_id = LAST_INSERT_ID(channel_id)'
    );
    $lookup = $pdo->prepare(
        'SELECT reset_requested, last_logged_zone, TIMESTAMPDIFF(SECOND, last_logged, NOW()) AS since_log
           FROM sensor_channels WHERE channel_id = :id FOR UPDATE'
    );
    $latest = $pdo->prepare(
        'UPDATE sensor_channels
            SET temp_c = :t, cj_c = :cj, zone = :z, fault_reg = :f, dead_in_s = :di, dead_latched = :dl,
                wifi_rssi = :rssi, uptime_s = :up, last_seen = NOW(), reset_requested = 0
          WHERE channel_id = :id'
    );
    $history = $pdo->prepare(
        'INSERT INTO sensor_readings (channel_id, temp_c, cj_c, zone, fault_reg) VALUES (:id, :t, :cj, :z, :f)'
    );
    $markLog = $pdo->prepare(
        'UPDATE sensor_channels SET last_logged = NOW(), last_logged_zone = :z WHERE channel_id = :id'
    );

    foreach ($channels as $ch) {
        if (!is_array($ch)) { continue; }
        $no   = api_int($ch['ch'] ?? null, 1, 8);
        $zone = api_int($ch['zone'] ?? null, 0, 5);
        if ($no === null || $zone === null) { continue; }

        $temp  = api_num($ch['temp'] ?? null, -200, 1500);
        $cj    = api_num($ch['cj'] ?? null, -200, 1500);
        $fault = api_int($ch['fault'] ?? 0, 0, 255) ?? 0;
        $deadIn = api_int($ch['dead_in'] ?? null, 0, 86400000);
        $latched = api_int($ch['latched'] ?? 0, 0, 1) ?? 0;

        $ensure->execute([':d' => $device, ':c' => $no, ':l' => 'Egg ' . $no]);
        $channelId = (int)$pdo->lastInsertId();

        $lookup->execute([':id' => $channelId]);
        $state = $lookup->fetch();
        if ($state && (int)$state['reset_requested'] === 1) {
            $resetMask |= (1 << ($no - 1));
        }

        $latest->execute([
            ':t' => $temp, ':cj' => $cj, ':z' => $zone, ':f' => $fault, ':di' => $deadIn, ':dl' => $latched,
            ':rssi' => $rssi, ':up' => $uptime, ':id' => $channelId,
        ]);

        // History: about once a minute, and immediately when the zone changes
        $shouldLog = !$state
            || $state['since_log'] === null
            || $state['last_logged_zone'] === null
            || (int)$state['since_log'] >= IOT_LOG_INTERVAL_SEC
            || (int)$state['last_logged_zone'] !== $zone;
        if ($shouldLog) {
            $history->execute([':id' => $channelId, ':t' => $temp, ':cj' => $cj, ':z' => $zone, ':f' => $fault]);
            $markLog->execute([':z' => $zone, ':id' => $channelId]);
        }
        $saved++;
    }

    $pdo->commit();
} catch (Throwable $t) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Ingest failed: ' . $t->getMessage());
    api_out(500, ['ok' => false, 'error' => 'Server error (is database_iot.sql imported?)']);
}

api_out(200, ['ok' => true, 'saved' => $saved, 'reset_mask' => $resetMask]);
