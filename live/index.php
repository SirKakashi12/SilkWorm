<?php
/**
 * live/index.php - "Live Egg": real-time temperature and status of each monitored egg sensor.
 * Data arrives from the ESP32 over Wi-Fi (api/ingest.php) and is refreshed here every 2 seconds.
 * Open to Administrator and Staff. Only Administrators can reset a "dead" latch.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/live_lib.php';

$user      = current_user();
$pageTitle = 'Live Egg';
$activeNav = 'live';
$pdo       = db();

$tablesMissing = false;
try {
    $payload = live_payload($pdo);
} catch (Throwable $t) {
    error_log('Live page failed: ' . $t->getMessage());
    $tablesMissing = true;
    $payload = ['server_time' => '', 'channels' => []];
}

$eggs = [];
if (!$tablesMissing && $payload['channels']) {
    $eggs = $pdo->query(
        'SELECT egg_id, record_code, batch_name FROM eggs ORDER BY collection_date DESC, egg_id DESC LIMIT 300'
    )->fetchAll();
}

include __DIR__ . '/../includes/header.php';
?>
<style>
    .live-top { display:flex; align-items:center; gap:.6rem; margin-bottom:1rem; font-size:.9rem; color:var(--muted); }
    .dot { width:10px; height:10px; border-radius:50%; background:#9aa5a0; display:inline-block; }
    .dot.on { background:#2e9d57; box-shadow:0 0 0 3px rgba(46,157,87,.2); }
    .dot.off { background:#b3261e; }
    .live-card { margin-bottom:1rem; border-left:6px solid #9aa5a0; }
    .live-card.z-ok { border-left-color:#2e9d57; }
    .live-card.z-warn { border-left-color:#e08a00; }
    .live-card.z-danger { border-left-color:#d4501c; }
    .live-card.z-fault { border-left-color:#8a3ab9; }
    .live-card.z-dead { border-left-color:#b3261e; background:#fff5f4; }
    .live-card.is-offline { border-left-color:#9aa5a0; opacity:.85; }
    .live-main { display:flex; align-items:baseline; gap:.5rem; flex-wrap:wrap; margin:.25rem 0 1rem; }
    .live-temp { font-size:3rem; font-weight:700; line-height:1; font-variant-numeric:tabular-nums; }
    .live-unit { font-size:1.2rem; color:var(--muted); }
    .zone-pill { padding:.25rem .8rem; border-radius:999px; font-weight:600; font-size:.9rem; background:#e8eeea; }
    .z-ok .zone-pill { background:#e8f5ec; color:#1e6b3a; }
    .z-warn .zone-pill { background:#fff1d6; color:#8a5a00; }
    .z-danger .zone-pill { background:#ffe3d6; color:#9a360f; }
    .z-fault .zone-pill { background:#f1e4fa; color:#6b2a92; }
    .z-dead .zone-pill { background:#fdecea; color:#b3261e; }
    .live-grid { grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); }
    .live-grid .form-group div { font-weight:600; }
    .live-chart { width:100%; height:170px; background:#f8fbf9; border:1px solid var(--border); border-radius:6px; margin-top:1rem; }
    .live-actions { display:flex; flex-wrap:wrap; gap:1rem; margin-top:1rem; align-items:flex-end; }
    .live-actions form { display:flex; gap:.5rem; flex-wrap:wrap; align-items:flex-end; }
    .conn-banner { display:none; }
    .conn-banner.show { display:block; }
</style>

<div class="page-head">
    <div>
        <h2>Live Egg Monitor</h2>
        <p>Real-time temperature from the ESP32 sensors. This page refreshes itself every 2 seconds.</p>
    </div>
</div>

<?php if ($tablesMissing): ?>
    <div class="alert alert-error" role="alert">
        The live-monitor tables are missing. In phpMyAdmin, click <strong>silkworm_db</strong>, open the
        <strong>Import</strong> tab and import <code>database_iot.sql</code>, then reload this page.
    </div>
<?php else: ?>

<div class="alert alert-error conn-banner" id="connBanner" role="alert">
    Cannot reach the server. Retrying&hellip; (the readings shown may be out of date)
</div>

<div class="live-top">
    <span class="dot" id="liveDot"></span>
    <span id="liveStatus">Connecting&hellip;</span>
</div>

<div id="liveRoot"
     data-url="<?= e(url('live/data.php')) ?>"
     data-very-cold="<?= e((string)IOT_VERY_COLD_BELOW) ?>"
     data-cold="<?= e((string)IOT_COLD_BELOW) ?>"
     data-hot="<?= e((string)IOT_HOT_FROM) ?>">

<?php if (!$payload['channels']): ?>
    <div class="card">
        <div class="card-head"><h3>No sensor has reported yet</h3></div>
        <p style="margin-top:0">A sensor appears here automatically the first time the ESP32 sends a reading. To connect it:</p>
        <ol>
            <li>Make sure the ESP32 and this computer are on the <strong>same Wi-Fi network</strong>.</li>
            <li>In the ESP32 sketch, set <code>SERVER_URL</code> to this computer's address, e.g.
                <code>http://192.168.1.50/silkworm/api/ingest.php</code>, and use the same API key as in <code>config/iot.php</code>.</li>
            <li>Upload the sketch and open the Serial Monitor. You should see <code>[net] sent OK</code>.</li>
        </ol>
    </div>
<?php endif; ?>

<?php foreach ($payload['channels'] as $c): ?>
    <section class="card live-card" data-channel="<?= (int)$c['id'] ?>" aria-label="<?= e($c['label']) ?>">
        <div class="card-head">
            <h3>
                <?= e($c['label']) ?>
                <?php if ($c['egg_id'] !== null): ?>
                    &middot; <a href="<?= e(url('eggs/view.php?id=' . (int)$c['egg_id'])) ?>"><?= e($c['egg_code']) ?> &ndash; <?= e($c['egg_name']) ?></a>
                <?php else: ?>
                    <span class="help">(no egg record linked)</span>
                <?php endif; ?>
            </h3>
            <span class="help"><?= e($c['device']) ?> &middot; sensor <?= (int)$c['channel_no'] ?></span>
        </div>

        <div class="live-main">
            <span class="live-temp" data-f="temp">&mdash;</span><span class="live-unit">&deg;C</span>
            <span class="zone-pill" data-f="zone">&mdash;</span>
        </div>
        <div class="alert alert-error" data-f="faultbox" style="display:none"></div>

        <div class="form-grid live-grid">
            <div class="form-group"><label>Device</label><div data-f="online">&mdash;</div></div>
            <div class="form-group"><label>Last reading</label><div data-f="age">&mdash;</div></div>
            <div class="form-group"><label>Cold junction</label><div data-f="cj">&mdash;</div></div>
            <div class="form-group"><label>Dead countdown</label><div data-f="dead">&mdash;</div></div>
            <div class="form-group"><label>Fault register</label><div data-f="fault">&mdash;</div></div>
            <div class="form-group"><label>Wi-Fi signal</label><div data-f="rssi">&mdash;</div></div>
            <div class="form-group"><label>Device uptime</label><div data-f="uptime">&mdash;</div></div>
        </div>

        <svg class="live-chart" data-f="chart" viewBox="0 0 640 170" preserveAspectRatio="none" role="img"
             aria-label="Temperature trend, last two hours"></svg>
        <p class="help" style="margin:.3rem 0 0">Trend: about one point per minute (last ~2 hours). Green band = normal range.</p>

        <div class="live-actions no-print">
            <form method="post" action="<?= e(url('live/action.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign">
                <input type="hidden" name="channel_id" value="<?= (int)$c['id'] ?>">
                <div class="form-group"><label for="label<?= (int)$c['id'] ?>">Label</label>
                    <input type="text" id="label<?= (int)$c['id'] ?>" name="label" maxlength="100" value="<?= e($c['label']) ?>"></div>
                <div class="form-group"><label for="egg<?= (int)$c['id'] ?>">Egg batch being monitored</label>
                    <select id="egg<?= (int)$c['id'] ?>" name="egg_id">
                        <option value="">-- None --</option>
                        <?php foreach ($eggs as $eg): ?>
                            <option value="<?= (int)$eg['egg_id'] ?>" <?= $c['egg_id'] === (int)$eg['egg_id'] ? 'selected' : '' ?>>
                                <?= e($eg['record_code'] . ' - ' . $eg['batch_name']) ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <button type="submit" class="btn btn-outline">Save</button>
            </form>

            <?php if (is_admin()): ?>
            <form method="post" action="<?= e(url('live/action.php')) ?>"
                  data-confirm="Reset the DEAD latch for <?= e($c['label']) ?>? Do this only after you have checked the egg and the sensor.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset">
                <input type="hidden" name="channel_id" value="<?= (int)$c['id'] ?>">
                <button type="submit" class="btn btn-danger">Reset dead latch</button>
                <span class="help" data-f="pending"></span>
            </form>
            <?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>
</div>

<script type="application/json" id="liveInitial"><?= json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="<?= e(url('assets/js/live.js')) ?>"></script>

<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
