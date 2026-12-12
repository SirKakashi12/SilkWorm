<?php
/**
 * live/action.php - POST actions from the Live Egg page:
 *   assign : set a sensor's label and the egg batch it monitors (Administrator or Staff)
 *   reset  : ask the device to reset its "dead" latch (Administrator only)
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('live/index.php'));
}
if (!csrf_verify()) {
    set_flash('error', 'Your session expired. Please try again.');
    redirect(url('live/index.php'));
}

$pdo    = db();
$action = input_str($_POST, 'action');
$id     = ctype_digit(input_str($_POST, 'channel_id')) ? (int)$_POST['channel_id'] : 0;

$stmt = $pdo->prepare('SELECT channel_id, device_id, channel_no, label FROM sensor_channels WHERE channel_id = :id');
$stmt->execute([':id' => $id]);
$ch = $stmt->fetch();
if (!$ch) {
    set_flash('error', 'Sensor not found.');
    redirect(url('live/index.php'));
}
$name = $ch['label'] ?? ('Egg ' . $ch['channel_no']);

try {
    if ($action === 'assign') {
        $label = input_str($_POST, 'label');
        $eggRaw = input_str($_POST, 'egg_id');
        $eggId = null;
        if (mb_strlen($label) > 100) {
            throw new RuntimeException('The label is limited to 100 characters.');
        }
        if ($eggRaw !== '') {
            if (!ctype_digit($eggRaw) || !row_exists($pdo, 'eggs', (int)$eggRaw)) {
                throw new RuntimeException('The selected egg record does not exist.');
            }
            $eggId = (int)$eggRaw;
        }
        $pdo->prepare('UPDATE sensor_channels SET label = :l, egg_id = :e WHERE channel_id = :id')
            ->execute([':l' => $label !== '' ? $label : null, ':e' => $eggId, ':id' => $id]);
        log_activity('UPDATE', 'live', $id, "Updated sensor {$ch['device_id']} #{$ch['channel_no']}: label/egg assignment");
        set_flash('success', 'Sensor details saved.');

    } elseif ($action === 'reset') {
        require_admin();
        $pdo->prepare('UPDATE sensor_channels SET reset_requested = 1 WHERE channel_id = :id')->execute([':id' => $id]);
        log_activity('UPDATE', 'live', $id, "Requested dead-latch reset for $name ({$ch['device_id']} #{$ch['channel_no']})");
        set_flash('success', 'Reset sent. The device receives it within a few seconds.');

    } else {
        throw new RuntimeException('Unknown action.');
    }
} catch (RuntimeException $e) {
    set_flash('error', $e->getMessage());
} catch (Throwable $t) {
    error_log('Live action failed: ' . $t->getMessage());
    set_flash('error', 'The action could not be completed.');
}
redirect(url('live/index.php'));
