<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * MED-101 regression tests: tenant isolation and status filtering.
 *
 * Runs against the trainee's own PHP 8 database (DB_NAME_MIGRATED in .env).
 * Setup is additive only: CREATE TABLE IF NOT EXISTS and INSERT IGNORE from
 * database/*_php8_tables.sql. Nothing is dropped, truncated or updated. If the
 * existing rows differ from the seed, setup fails instead of rewriting them.
 *
 * Expected state until the migration is done: the testSearch* tests ERROR,
 * because classes/PatientManager.php still depends on mysql_*, a PHP 4
 * constructor and each(). testDatabaseReproducesTenantLeakPattern talks to the
 * database through PDO directly and does not depend on that class.
 *
 * Assertions compare MRNs only, so failures do not print patient PII.
 */
final class PatientSearchRegressionTest extends TestCase
{
    private const SUNRISE = 1;
    private const HARBORVIEW = 2;

    /** mrn => [tenant_id, status] */
    private const FIXTURES = [
        'MRN-1001' => [self::SUNRISE, 'active'],
        'MRN-1002' => [self::SUNRISE, 'active'],
        'MRN-1003' => [self::SUNRISE, 'pending'],
        'MRN-1004' => [self::SUNRISE, 'inactive'],
        'MRN-2001' => [self::HARBORVIEW, 'active'],
        'MRN-2002' => [self::HARBORVIEW, 'pending'],
    ];

    private static PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        $database = (string) getenv('DB_NAME');
        $user = (string) getenv('DB_USER');

        if (preg_match('/^medcare_php8_\d{2}$/', $database) !== 1) {
            self::fail('Refusing to run: the target database must be named medcare_php8_XX.');
        }
        if ($user === '' || strtolower($user) === 'root') {
            self::fail('Refusing to run: DB_USER must be a trainee account, never root.');
        }

        self::$pdo = new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                getenv('DB_HOST'),
                (int) (getenv('DB_PORT') ?: 3306),
                $database
            ),
            $user,
            (string) getenv('DB_PASS'),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 10,
            ]
        );

        self::runSqlFile(__DIR__ . '/../database/schema_php8_tables.sql');

        self::$pdo->beginTransaction();
        try {
            self::runSqlFile(__DIR__ . '/../database/seed_php8_tables.sql');
            self::$pdo->commit();
        } catch (Throwable $e) {
            self::$pdo->rollBack();
            throw $e;
        }

        self::assertFixturesIntact();

        $level = error_reporting();
        require_once __DIR__ . '/../classes/PatientManager.php';
        error_reporting($level);
    }

    private static function runSqlFile(string $path): void
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            self::fail('Cannot read ' . basename($path));
        }

        $sql = preg_replace('/^\s*--.*$/m', '', $sql);

        // Split only on semicolons that end a line; some seed strings contain ';'.
        foreach (preg_split('/;\s*$/m', $sql) as $statement) {
            if (trim($statement) !== '') {
                self::$pdo->exec($statement);
            }
        }
    }

    private static function assertFixturesIntact(): void
    {
        $statement = self::$pdo->prepare(
            'SELECT mrn, tenant_id, status FROM patients WHERE tenant_id = ? ORDER BY mrn'
        );

        $actual = [];
        foreach ([self::SUNRISE, self::HARBORVIEW] as $tenantId) {
            $statement->execute([$tenantId]);
            foreach ($statement->fetchAll() as $row) {
                $actual[$row['mrn']] = [(int) $row['tenant_id'], $row['status']];
            }
        }

        self::assertSame(
            self::FIXTURES,
            $actual,
            'Patient rows differ from database/seed_php8_tables.sql. Reset your own trainee database before running.'
        );
    }

    /**
     * Proves the data set can expose MED-101: without parentheses the OR branches
     * escape the tenant filter. The first query is deliberately wrong and exists
     * only here; it is read-only and selects no PII.
     */
    public function testDatabaseReproducesTenantLeakPattern(): void
    {
        $params = [self::SUNRISE, '%Chua%', '%Chua%', 'Chua'];

        $leaky = self::$pdo->prepare(
            'SELECT mrn FROM patients WHERE tenant_id = ? AND first_name LIKE ? OR last_name LIKE ? OR mrn = ? ORDER BY mrn'
        );
        $leaky->execute($params);

        $scoped = self::$pdo->prepare(
            'SELECT mrn FROM patients WHERE tenant_id = ? AND (first_name LIKE ? OR last_name LIKE ? OR mrn = ?) ORDER BY mrn'
        );
        $scoped->execute($params);

        self::assertSame(['MRN-1001', 'MRN-2001'], $leaky->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame(['MRN-1001'], $scoped->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Expected MRNs are in the method's order: last_name, then first_name.
     *
     * @return iterable<string, array{int, string, int|string|null, list<string>}>
     */
    public static function searchCases(): iterable
    {
        $allSunrise = ['MRN-1001', 'MRN-1003', 'MRN-1002', 'MRN-1004'];

        // Tenant isolation
        yield 'surname shared across tenants, Sunrise'    => [self::SUNRISE, 'Chua', '', ['MRN-1001']];
        yield 'surname shared across tenants, Harborview' => [self::HARBORVIEW, 'Chua', '', ['MRN-2001']];
        yield 'other tenant MRN is not found'             => [self::SUNRISE, 'MRN-2001', '', []];
        yield 'own MRN is found'                          => [self::SUNRISE, 'MRN-1003', '', ['MRN-1003']];
        yield 'injection attempt matches nothing'         => [self::SUNRISE, "' OR '1'='1", '', []];

        // Status filter
        yield 'pending, Sunrise'                          => [self::SUNRISE, '', 'pending', ['MRN-1003']];
        yield 'pending, Harborview'                       => [self::HARBORVIEW, '', 'pending', ['MRN-2002']];
        yield 'active'                                    => [self::SUNRISE, '', 'active', ['MRN-1001', 'MRN-1002']];
        yield 'inactive'                                  => [self::SUNRISE, '', 'inactive', ['MRN-1004']];
        yield 'unknown status matches nothing'            => [self::SUNRISE, '', 'abc', []];

        // "All statuses" values
        yield 'empty status'                              => [self::SUNRISE, '', '', $allSunrise];
        yield 'legacy bookmark string zero'               => [self::SUNRISE, '', '0', $allSunrise];
        yield 'integer zero'                              => [self::SUNRISE, '', 0, $allSunrise];
        yield 'missing status (null)'                     => [self::SUNRISE, '', null, $allSunrise];

        // Combined filters
        yield 'keyword and pending'                       => [self::SUNRISE, 'Chua', 'pending', []];
        yield 'keyword and active'                        => [self::SUNRISE, 'Chua', 'active', ['MRN-1001']];
        yield 'other tenant MRN with status'              => [self::SUNRISE, 'MRN-2001', 'active', []];
    }

    /**
     * @param list<string> $expectedMrns
     */
    #[DataProvider('searchCases')]
    public function testSearchPatients(int $tenantId, string $keyword, int|string|null $status, array $expectedMrns): void
    {
        $rows = (new PatientManager($tenantId))->searchPatients($keyword, $status);

        self::assertSame($expectedMrns, array_column($rows, 'mrn'));

        foreach ($rows as $row) {
            self::assertSame($tenantId, (int) $row['tenant_id']);
        }
    }

    public function testSearchResultsDoNotExposeNationalId(): void
    {
        $rows = (new PatientManager(self::SUNRISE))->searchPatients();

        self::assertNotEmpty($rows);
        foreach ($rows as $row) {
            self::assertFalse(array_key_exists('national_id', $row), 'national_id must not be returned by search.');
        }
    }
}
