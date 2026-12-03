<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap.
 *
 * Loads migrated/.env and points DB_NAME at the PHP 8 database (DB_NAME_MIGRATED).
 * This must happen before any test loads config/config.php, because that file
 * copies the environment into constants that cannot be changed afterwards.
 *
 * Never print the loaded values: they include the database password.
 */

// The Docker image sets MEDCARE_VENDOR_DIR because the source volume hides /var/www/html.
require_once (getenv('MEDCARE_VENDOR_DIR') ?: __DIR__ . '/../vendor') . '/autoload.php';

(static function (): void {
    $file = [];
    $path = __DIR__ . '/../.env';

    if (is_readable($path)) {
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $file[trim($key)] = trim(trim($value), "\"'");
        }
    }

    // Real environment variables (for example from Docker) take precedence over .env.
    $read = static function (string $key) use ($file): string {
        $env = getenv($key);

        return ($env !== false && $env !== '') ? $env : ($file[$key] ?? '');
    };

    foreach (['DB_HOST', 'DB_PORT', 'DB_USER', 'DB_PASS'] as $key) {
        putenv($key . '=' . $read($key));
    }

    // Inside the php83 container the migrated database is injected as DB_NAME.
    // PatientSearchRegressionTest refuses any name that is not a medcare_php8_XX database.
    $database = $read('DB_NAME_MIGRATED') ?: (getenv('DB_NAME') ?: '');
    putenv('DB_NAME=' . $database);

    // Tests must exercise the SQL. A cached result could hide a regression.
    putenv('CACHE_ENABLED=0');
})();
