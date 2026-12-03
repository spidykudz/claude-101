<?php
/**
 * Pre-launch test gate (PHP 8.3+).
 *
 * The php83-target container runs this before Apache starts (see
 * docker/Dockerfile.php83). Exit code 0 lets the application go live; any other
 * exit code stops the container, so untested code is never served.
 *
 * Steps, in order; the first failure stops the run:
 *     1. PHP version and extensions required by composer.json
 *     2. tests/BaselineInvoiceHelperTest.php    (no database)
 *     3. Connection test through database/ConnectionFactory.php
 *     4. tests/PatientSearchRegressionTest.php  (tenant isolation, MED-101)
 *
 * Step 4 adds missing tables and seed rows to the PHP 8 database, and fails if
 * the patient rows of tenants 1 and 2 differ from the seed. See that test.
 *
 * Manual run (inside migrated/):
 *     php tests/tests.php
 *
 * This file is not a PHPUnit test case: its name does not end in "Test.php", so
 * the suite in phpunit.xml does not pick it up.
 *
 * Never print environment values: they include the database password.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/../database/ConnectionFactory.php';

(static function (): never {
    $root = dirname(__DIR__);

    $say = static function (string $message): void {
        fwrite(STDOUT, "[startup-tests] {$message}\n");
    };

    $abort = static function (string $message): never {
        fwrite(STDERR, "[startup-tests] FAILED: {$message}\n");
        fwrite(STDERR, "[startup-tests] The application will not be started.\n");
        exit(1);
    };

    // 1. Platform requirements, as declared in composer.json "require".
    $say('Checking PHP version and extensions.');

    if (PHP_VERSION_ID < 80300) {
        $abort('PHP 8.3 or newer is required, found ' . PHP_VERSION . '.');
    }

    $missing = array_filter(
        ['json', 'mbstring', 'openssl', 'pdo', 'pdo_mysql'],
        static fn (string $extension): bool => !extension_loaded($extension)
    );

    if ($missing !== []) {
        $abort('Missing PHP extensions: ' . implode(', ', $missing) . '.');
    }

    // The Docker image keeps dependencies outside the mounted source folder.
    $vendor = getenv('MEDCARE_VENDOR_DIR') ?: $root . '/vendor';
    $phpunit = $vendor . '/phpunit/phpunit/phpunit';

    if (!is_file($phpunit)) {
        $abort('PHPUnit is not installed. Rebuild the image, or run "composer install" inside migrated/.');
    }

    /**
     * Runs one test file in its own PHP process, so that constants and
     * environment changes cannot leak between suites. A suite that is skipped,
     * incomplete, risky or empty counts as a failure.
     */
    $runSuite = static function (string $file) use ($root, $phpunit, $say, $abort): void {
        $path = __DIR__ . '/' . $file;

        if (!is_file($path)) {
            $abort("Test file is missing: tests/{$file}.");
        }

        $say("Running tests/{$file}.");

        $process = proc_open(
            [
                PHP_BINARY,
                $phpunit,
                '--configuration', $root . '/phpunit.xml',
                '--colors=never',
                '--do-not-cache-result',
                '--fail-on-empty-test-suite',
                '--fail-on-incomplete',
                '--fail-on-risky',
                '--fail-on-skipped',
                '--fail-on-warning',
                $path,
            ],
            [0 => STDIN, 1 => STDOUT, 2 => STDERR],
            $pipes,
            $root
        );

        if ($process === false) {
            $abort("Could not start PHPUnit for tests/{$file}.");
        }

        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            $abort("tests/{$file} did not pass (PHPUnit exit code {$exitCode}).");
        }
    };

    // 2. Invoice maths. Needs no database, so it runs first.
    $runSuite('BaselineInvoiceHelperTest.php');

    // 3. Database connection. Read-only.
    $say('Testing the database connection.');

    try {
        $connection = ConnectionFactory::test();
    } catch (PDOException $e) {
        // Driver messages are not printed: they can contain connection details.
        $abort('Connection test query failed (SQLSTATE ' . $e->getCode() . ').');
    } catch (RuntimeException $e) {
        $abort($e->getMessage());
    }

    // Checked before the regression test, which writes seed data.
    if (preg_match('/^medcare_php8_\d{2}$/D', $connection['database']) !== 1) {
        $abort('The target database must be named medcare_php8_XX.');
    }

    if (strtolower((string) getenv('DB_USER')) === 'root') {
        $abort('DB_USER must be a trainee account, never root.');
    }

    $say("Connected to {$connection['database']}.");

    // 4. Tenant isolation and status filtering against that database.
    $runSuite('PatientSearchRegressionTest.php');

    $say('All pre-launch tests passed.');
    exit(0);
})();
