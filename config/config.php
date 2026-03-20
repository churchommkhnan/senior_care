<?php
/**
 * Application configuration.
 *
 * Course note (CS251): Keep configuration simple and OO-friendly.
 * Avoid frameworks; use plain PHP arrays/constants.
 */

declare(strict_types=1);

return [
    // Database
    'db' => [
        'host' => getenv('DB_HOST') ?: ($_SERVER['DB_HOST'] ?? '127.0.0.1'),
        'port' => (int) (getenv('DB_PORT') ?: ($_SERVER['DB_PORT'] ?? 3306)),
        'name' => getenv('DB_NAME') ?: ($_SERVER['DB_NAME'] ?? 'senior_care_system'),
        'user' => getenv('DB_USER') ?: ($_SERVER['DB_USER'] ?? 'root'),
        'pass' => getenv('DB_PASS') ?: ($_SERVER['DB_PASS'] ?? ''),
        'charset' => 'utf8mb4',
    ],

    // App
    'app' => [
        // If you deploy behind a reverse proxy, you can override this.
        //
        // For XAMPP local dev (project under htdocs as /senior_care_system/),
        // we try to auto-detect the base URL from the current script location.
        'base_url' => (function (): string {
            $env = (string) (getenv('BASE_URL') ?: ($_SERVER['BASE_URL'] ?? ''));
            if ($env !== '') {
                return rtrim($env, '/');
            }

            // If the root index.php is loaded: /senior_care_system/index.php
            // If public/index.php is loaded: /senior_care_system/public/index.php
            $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
            if ($script === '') {
                return '/senior_care_system';
            }

            $base = preg_replace('#/public/index\\.php$#', '', $script);
            if ($base === $script) {
                $base = preg_replace('#/index\\.php$#', '', $script);
            }

            $base = (string) $base;
            if ($base === '' || $base === '/') {
                // Fallback for cases where auto-detection fails.
                return '/senior_care_system';
            }
            return rtrim($base, '/');
        })(),
        'timezone' => 'America/New_York',
    ],
];

