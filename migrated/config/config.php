<?php
/**
 * MedCare CRM - Application Configuration (PHP 8.3+)
 *
 * Fixed values are declared with const. Values from the environment need
 * define(), and are always strings: an unset variable becomes ''.
 *
 * Environment: DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME,
 *              LEGACY_CRYPTO_KEY (only for the legacy note format).
 */

declare(strict_types=1);

// Report everything, but only to the log: error output can expose internals and PII.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
// Keeps function arguments (passwords, patient data) out of logged stack traces.
ini_set('zend.exception_ignore_args', '1');

date_default_timezone_set('Asia/Singapore');

const APP_NAME    = 'MedCare CRM';
const APP_VERSION = '5.7.2';   // Product version, not the PHP version.
const TAX_RATE    = 0.09;      // 9% GST
const LOG_FILE    = __DIR__ . '/../logs/app.log';

define('DB_HOST', (string) getenv('DB_HOST'));
define('DB_PORT', (string) getenv('DB_PORT'));
define('DB_USER', (string) getenv('DB_USER'));
define('DB_PASS', (string) getenv('DB_PASS'));
define('DB_NAME', (string) getenv('DB_NAME'));

// Static key of the legacy note format (see encrypt_note_legacy()). Never hard-code it.
define('LEGACY_CRYPTO_KEY', (string) getenv('LEGACY_CRYPTO_KEY'));
