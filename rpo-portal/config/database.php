<?php
/**
 * RPO Portal — Database Configuration
 *
 * Reads DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASS / DB_SSL from environment
 * variables (used on Render). Falls back to XAMPP defaults for local development.
 */

define('DB_HOST',   getenv('DB_HOST') ?: 'localhost');
define('DB_PORT',   getenv('DB_PORT') ?: '3306');
define('DB_NAME',   getenv('DB_NAME') ?: 'rpo_portal');
define('DB_USER',   getenv('DB_USER') ?: 'root');
define('DB_PASS',   getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_CHARSET','utf8mb4');
define('DB_SSL',    in_array(strtolower((string) getenv('DB_SSL')), ['1', 'true', 'yes'], true));

/**
 * Returns a shared PDO connection.
 * Throws PDOException on failure (caught at bootstrap level).
 */
function get_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
    );
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,  // use real prepared statements
    ];
    if (DB_SSL) {
        // Hosted MySQL (Aiven, TiDB Cloud, ...) usually requires TLS.
        $options[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
    }
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}
