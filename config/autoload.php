<?php
declare(strict_types=1);

/**
 * Very small autoloader for this pure-PHP MVC course project.
 *
 * We keep class files located at:
 * - /models/*.php for model/state/engine classes
 * - /controllers/*.php for controllers
 * - /config/*.php for core helpers (DB, etc.)
 */

spl_autoload_register(function (string $class): void {
    $paths = [
        __DIR__ . '/../models/' . $class . '.php',
        __DIR__ . '/../controllers/' . $class . '.php',
        // Config helpers are mostly named with lowercase filenames (e.g. db.php).
        __DIR__ . '/'. $class . '.php',
        __DIR__ . '/' . strtolower($class) . '.php',
    ];

    if ($class === 'DB') {
        $paths[] = __DIR__ . '/db.php';
    }

    // Some course scaffold domain classes are grouped into a single file to keep
    // related types together (e.g., VisitStateMachine + VisitModel in Visit.php).
    if (str_starts_with($class, 'Visit')) {
        $paths[] = __DIR__ . '/../models/Visit.php';
    }

    if (
        in_array($class, ['MemberPersona', 'SeniorPersona', 'FamilyProxyPersona', 'PalPersona', 'MemberPersonaFactory'], true)
    ) {
        $paths[] = __DIR__ . '/../models/MemberPersona.php';
    }

    foreach ($paths as $p) {
        if (is_file($p)) {
            require_once $p;
            return;
        }
    }
});

