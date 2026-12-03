<?php
/**
 * PDO connection factory and connection test (PHP 8.3+).
 *
 * Loads migrated/.env, then delegates to db_connect() in config/db.php so the DSN,
 * PDO attributes and sql_mode are defined in one place only.
 *
 * Usage from code:
 *     require_once __DIR__ . '/../database/ConnectionFactory.php';
 *     $pdo = ConnectionFactory::create();
 *
 * Connection test from the command line (run inside migrated/):
 *     php database/ConnectionFactory.php
 *
 * Never print the loaded environment values: they include the database password.
 */

declare(strict_types=1);

final class ConnectionFactory
{
    private const ENV_FILE = __DIR__ . '/../.env';

    /**
     * Returns the shared PDO connection to the PHP 8 database (DB_NAME_MIGRATED).
     *
     * @throws RuntimeException if the configuration is incomplete or the connection fails.
     */
    public static function create(): PDO
    {
        self::loadEnvironment();

        // Required only now: config.php copies the environment into constants on load.
        require_once __DIR__ . '/../config/db.php';

        return db_connect();
    }

    /**
     * Opens the connection and runs a read-only query that touches no tables.
     *
     * @return array{database: string, server_version: string}
     *
     * @throws RuntimeException if the configuration is incomplete or the connection fails.
     * @throws PDOException     if the test query fails.
     */
    public static function test(): array
    {
        $row = self::create()
            ->query('SELECT DATABASE() AS database_name, VERSION() AS server_version')
            ->fetch();

        return [
            'database'       => (string) $row['database_name'],
            'server_version' => (string) $row['server_version'],
        ];
    }

    /**
     * Exports the DB_* settings that config/config.php reads through getenv().
     * Real environment variables (for example from Docker) take precedence over .env.
     *
     * @throws RuntimeException if a required setting is missing.
     */
    private static function loadEnvironment(): void
    {
        $file = self::readEnvFile(self::ENV_FILE);

        $read = static function (string $key) use ($file): string {
            $value = getenv($key);

            return ($value !== false && $value !== '') ? $value : ($file[$key] ?? '');
        };

        $settings = [
            'DB_HOST' => $read('DB_HOST'),
            'DB_PORT' => $read('DB_PORT'),
            'DB_USER' => $read('DB_USER'),
            'DB_PASS' => $read('DB_PASS'),
            // Inside the php83 container the migrated database is injected as DB_NAME.
            // The legacy DB_NAME in .env is deliberately never used as a fallback.
            'DB_NAME' => $read('DB_NAME_MIGRATED') ?: (string) getenv('DB_NAME'),
        ];

        // DB_PORT is optional: db_connect() omits it from the DSN when empty.
        foreach (['DB_HOST', 'DB_USER', 'DB_PASS', 'DB_NAME'] as $key) {
            if ($settings[$key] === '') {
                $source = $key === 'DB_NAME' ? 'DB_NAME_MIGRATED' : $key;

                throw new RuntimeException("Missing database setting: {$source}.");
            }
        }

        foreach ($settings as $key => $value) {
            putenv($key . '=' . $value);
        }
    }

    /**
     * Parses KEY=value lines. Parsed by hand because parse_ini_file() mangles
     * values containing characters such as '#', which passwords may include.
     *
     * @return array<string, string> Empty if the file is not readable.
     */
    private static function readEnvFile(string $path): array
    {
        if (!is_readable($path)) {
            return [];
        }

        $values = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = trim(trim($value), "\"'");
        }

        return $values;
    }
}

// Run the connection test only when this file is executed directly, not when included.
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $result = ConnectionFactory::test();

        printf(
            "Connection OK. Database: %s, server version: %s\n",
            $result['database'],
            $result['server_version']
        );
        exit(0);
    } catch (PDOException $e) {
        // Driver messages are not printed: they can contain connection details.
        fwrite(STDERR, 'Connection test query failed (SQLSTATE ' . $e->getCode() . ").\n");
        exit(1);
    } catch (RuntimeException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
}
