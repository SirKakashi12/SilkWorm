<?php
/**
 * config/iot.php - settings for the ESP32 "Live Egg" link.
 * This folder is blocked from the web by .htaccess, so the key is not visible to browsers.
 *
 * IOT_API_KEY must be IDENTICAL to API_KEY in the ESP32 sketch.
 * To change it: edit it here AND in the sketch, then re-upload the sketch.
 */
define('IOT_API_KEY', 'HelloThisIsIOTapiKeysGwapoSiBelo');

define('IOT_OFFLINE_AFTER_SEC', 15);   // no data for this long = device shown as OFFLINE
define('IOT_LOG_INTERVAL_SEC', 60);    // save one history row per sensor this often (and on zone change)

// For the chart only. Keep the same as the sketch (COLD_BELOW_C, VERY_COLD_BELOW_C, HOT_FROM_C).
define('IOT_VERY_COLD_BELOW', 15.0);
define('IOT_COLD_BELOW', 22.0);
define('IOT_HOT_FROM', 32.0);
