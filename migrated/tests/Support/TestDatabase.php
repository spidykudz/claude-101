<?php

declare(strict_types=1);

namespace MedCare\Tests\Support;

use PDO;
use PDOException;

/**
 * Test-only helper: opens a PDO connection to the isolated trainee target DB
 * (DB_NAME_MIGRATED from .env, e.g. medcare_php8_07) and seeds synthetic fixtures.
 * Never connects as root. Fixtures are synthetic; no real PII or card data.
 */
final class TestDatabase
{
    public const TENANT_A = 9001;
    public const TENANT_B = 9002;

    /** @throws PDOException|\RuntimeException when not configured or unreachable */
    public static function connect(): PDO
    {
        $name = getenv('DB_NAME_MIGRATED');
        $user = getenv('DB_USER');
        if (!$name || !$user || $user === 'root') {
            throw new \RuntimeException('DB_NAME_MIGRATED / non-root DB_USER not configured in .env.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            getenv('DB_HOST') ?: '127.0.0.1',
            getenv('DB_PORT') ?: '3306',
            $name
        );

        return new PDO($dsn, $user, (string)getenv('DB_PASS'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    /** Insert two synthetic tenants and six patients. Call inside a transaction and roll back afterwards. */
    public static function seedPatientFixtures(PDO $pdo): void
    {
        $tenant = $pdo->prepare('INSERT INTO tenants (id, clinic_code, clinic_name) VALUES (?, ?, ?)');
        $tenant->execute([self::TENANT_A, 'TEST-9001', 'Test Clinic A']);
        $tenant->execute([self::TENANT_B, 'TEST-9002', 'Test Clinic B']);

        $patient = $pdo->prepare(
            'INSERT INTO patients (tenant_id, mrn, first_name, last_name, status) VALUES (?, ?, ?, ?, ?)'
        );
        $patient->execute([self::TENANT_A, 'T-A-1', 'Daniel',  'Chua',  'active']);
        $patient->execute([self::TENANT_A, 'T-A-2', 'Siti',    'Nadia', 'active']);
        $patient->execute([self::TENANT_A, 'T-A-3', 'Raymond', 'Koh',   'pending']);
        $patient->execute([self::TENANT_A, 'T-A-4', 'Grace',   'Wong',  'inactive']);
        $patient->execute([self::TENANT_B, 'T-B-1', 'Liam',    'Chua',  'active']);
        $patient->execute([self::TENANT_B, 'T-B-2', 'Farah',   'Aziz',  'pending']);
    }
}
