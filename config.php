<?php
/**
 * FinancePro - Global Configuration
 * Handles: DB connection (mysqli, prepared-statement ready), session start,
 * error reporting, and site-wide constants.
 * Location: /FinancePro/config.php
 */

// ---- Error reporting (turn off display_errors in production) ----
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ---- Security Headers (Phase 2) ----
header("X-Frame-Options: SAMEORIGIN");
header("X-XSS-Protection: 1; mode=block");
header("X-Content-Type-Options: nosniff");
header("Strict-Transport-Security: max-age=31536000; includeSubDomains");

// ---- Secure session settings (must be set BEFORE session_start) ----
ini_set('session.cookie_httponly', 1);   // JS cannot read session cookie
ini_set('session.use_strict_mode', 1);
// ini_set('session.cookie_secure', 1);   // enable once served over HTTPS

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ---- Database credentials (default XAMPP values) ----
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'financepro');
define('DB_PORT', 3307);

// ---- Site constants ----
define('SITE_NAME', 'FinancePro');
define('BASE_URL', 'http://localhost/FinancePro/');
define('CURRENCY', 'Rs.');
define('UPLOAD_PROFILE_DIR', __DIR__ . '/uploads/profile/');
define('UPLOAD_LOGO_DIR', __DIR__ . '/uploads/logos/');

// ---- Database connection (mysqli - used with prepared statements) ----
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

/**
 * Sanitize any output string to prevent XSS.
 * Use this whenever echoing user-supplied data back into HTML.
 */
function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
