<?php
/**
 * includes/live_lib.php - shared helpers for the Live Egg page and its data feed.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/iot.php';

/** Zone code (same numbers as the ESP32 sketch) -> [label, css class]. */
function zone_info(int $z): array
{
    static $map = [
        0 => ['Normal', 'ok'],
        1 => ['Cold', 'warn'],
        2 => ['Very cold - countdown', 'danger'],
        3 => ['Hot', 'warn'],
        4 => ['Sensor fault', 'fault'],
        5 => ['Egg declared DEAD', 'dead'],
    ];
    return $map[$z] ?? ['Unknown', 'fault'];
}

/** MAX31856 fault register -> list of plain-English problems. */
function fault_list(int $f): array
{
    $bits = [
        0x01 => 'Thermocouple open (wire disconnected)',
        0x02 => 'Over/under voltage',
        0x04 => 'Thermocouple temperature too low',
        0x08 => 'Thermocouple temperature too high',
        0x10 => 'Cold-junction too low',
        0x20 => 'Cold-junction too high',
        0x40 => 'Thermocouple out of range',
        0x80 => 'Cold-junction out of range',
    ];
    $out = [];
    foreach ($bits as $mask => $text) {
        if ($f & $mask) { $out[] = $text; }
    }
    return $out;
}

/** Recent history for the chart: [['t' => 'HH:MM', 'v' => 28.4], ...] oldest first. */
function live_trend(PDO $pdo, int $channelId, int $limit = 120): array
{
    $stmt = $pdo->prepare(
        'SELECT temp_c, recorded_at FROM sensor_readings
          WHERE channel_id = :id AND temp_c IS NOT NULL
          ORDER BY recorded_at DESC LIMIT ' . (int)$limit
    );
    $stmt->execute([':id' => $channelId]);
    $rows = array_reverse($stmt->fetchAll());
    return array_map(fn($r) => ['t' => date('H:i', strtotime($r['recorded_at'])), 'v' => (float)$r['temp_c']], $rows);
}

/** Everything the Live Egg page needs, as plain arrays (also used as the JSON feed). */
function live_payload(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT c.*, e.record_code, e.batch_name,
                TIMESTAMPDIFF(SECOND, c.last_seen, NOW()) AS age_s
           FROM sensor_channels c
           LEFT JOIN eggs e ON e.egg_id = c.egg_id
          ORDER BY c.device_id, c.channel_no'
    )->fetchAll();

    $channels = [];
    foreach ($rows as $r) {
        $age    = $r['age_s'] !== null ? max(0, (int)$r['age_s']) : null;
        $online = $age !== null && $age <= IOT_OFFLINE_AFTER_SEC;
        [$zoneText, $zoneClass] = zone_info((int)$r['zone']);
        $channels[] = [
            'id'            => (int)$r['channel_id'],
            'device'        => $r['device_id'],
            'channel_no'    => (int)$r['channel_no'],
            'label'         => $r['label'] ?? ('Egg ' . (int)$r['channel_no']),
            'egg_id'        => $r['egg_id'] !== null ? (int)$r['egg_id'] : null,
            'egg_code'      => $r['record_code'],
            'egg_name'      => $r['batch_name'],
            'temp'          => $r['temp_c'] !== null ? (float)$r['temp_c'] : null,
            'cj'            => $r['cj_c'] !== null ? (float)$r['cj_c'] : null,
            'zone'          => (int)$r['zone'],
            'zone_text'     => $zoneText,
            'zone_class'    => $zoneClass,
            'fault'         => (int)$r['fault_reg'],
            'fault_text'    => fault_list((int)$r['fault_reg']),
            'dead_in'       => $r['dead_in_s'] !== null ? (int)$r['dead_in_s'] : null,
            'latched'       => (int)$r['dead_latched'] === 1,
            'rssi'          => $r['wifi_rssi'] !== null ? (int)$r['wifi_rssi'] : null,
            'uptime'        => $r['uptime_s'] !== null ? (int)$r['uptime_s'] : null,
            'age'           => $age,
            'online'        => $online,
            'reset_pending' => (int)$r['reset_requested'] === 1,
            'trend'         => live_trend($pdo, (int)$r['channel_id']),
        ];
    }
    return ['server_time' => date('g:i:s A'), 'channels' => $channels];
}
