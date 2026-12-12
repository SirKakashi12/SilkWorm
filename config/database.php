<?php
/**
 * config/database.php
 * Application constants and the shared PDO connection.
 * XAMPP defaults: user "root", empty password.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'silkworm_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// URL path of the app (no trailing slash). Change to '' if the app is at the web root.
define('BASE_URL', '/silkworm');

// Absolute filesystem path of the project root
define('BASE_PATH', dirname(__DIR__));

date_default_timezone_set('Asia/Manila');

/**
 * Returns one shared PDO instance (created on first use).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("SET time_zone = '+08:00'");
        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            exit('Database connection failed. Make sure MySQL is running in XAMPP and silkworm_db has been imported.');
        }
    }
    return $pdo;
}
