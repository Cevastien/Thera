<?php
// Database configuration
// WARNING: Default credentials (root / empty password) are for development only.
// Replace DB_USERNAME and DB_PASSWORD with secure values before production deployment.
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'theracare');

// Attempt to connect to MySQL database
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Check connection
if ($conn->connect_error) {
    // Do not expose database errors to the browser
    error_log('Database connection failed: ' . $conn->connect_error);
    http_response_code(500);
    exit('An internal server error occurred.');
}

// Set charset to handle special characters properly
$conn->set_charset("utf8mb4");

// Error handling configuration
error_reporting(E_ALL);
ini_set('display_errors', 0); // Do not display errors to the browser
ini_set('log_errors', 1);     // Log errors to the server log

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Session idle timeout
define('SESSION_TIMEOUT', 1800); // 30 minutes

if (!defined('DOING_LOGOUT') && isset($_SESSION['user_id'])) {
    if (isset($_SESSION['last_activity']) &&
        (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        session_start();
        header('Location: /TheraCare/authentication/login.php?reason=timeout');
        exit();
    }
    $_SESSION['last_activity'] = time();
}

// Commented out for local development without SSL
/*
// HTTPS enforcement — comment out for local development without SSL
if (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    $url = "https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    header("Location: $url");
    exit();
}
*/

// Security headers
header("X-XSS-Protection: 1; mode=block");
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: SAMEORIGIN");
header("Referrer-Policy: strict-origin");
?>