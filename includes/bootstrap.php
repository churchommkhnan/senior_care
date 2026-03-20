<?php
declare(strict_types=1);

// Single entry include for CareNest pages.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

// Class files (simple autoload for /classes)
spl_autoload_register(function (string $class): void {
    $p = __DIR__ . '/../classes/' . $class . '.php';
    if (is_file($p)) {
        require_once $p;
    }
});

