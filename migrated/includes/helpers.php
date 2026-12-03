<?php
/**
 * MedCare CRM - Utility Functions (PHP 8.3)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/**
 * Input sanitizer: trims surrounding whitespace. Null becomes an empty string.
 */
function sanitize_input(string|int|float|null $value): string
{
    return trim((string) $value);
}

/**
 * Validate email format (case-insensitive).
 * The D modifier stops "$" from matching before a trailing newline.
 */
function validate_email_legacy(string $email): bool
{
    return preg_match('/^[a-z0-9._-]+@[a-z0-9.-]+\.[a-z]{2,6}$/iD', $email) === 1;
}

/**
 * Validate phone number: optional leading "+", then 7-18 digits or hyphens.
 */
function validate_phone_legacy(string $phone): bool
{
    return preg_match('/^\+?[0-9-]{7,18}$/D', $phone) === 1;
}

/**
 * Parse comma-separated tags.
 *
 * @return list<string>
 */
function parse_tags_legacy(?string $tag_string): array
{
    if (empty($tag_string)) {
        return [];
    }
    return explode(',', $tag_string);
}

/**
 * Format tags list as a comma-separated string.
 *
 * @param array<int|string, string|int|float> $tags
 */
function format_tags_legacy(array $tags): string
{
    return implode(', ', $tags);
}

/**
 * Calculate invoice totals.
 * BUSINESS BUG (Ticket MED-103): Applies tax BEFORE deducting insurance coverage instead of after
 * discount/insurance rules specified in clinic billing policy, and does not guard against negative total_due.
 * The maths is intentionally unchanged until the billing rule is confirmed.
 *
 * @return array{
 *     subtotal: float,
 *     discount_amount: float,
 *     insurance_coverage: float,
 *     tax_amount: float,
 *     total_due: float
 * }
 */
function calculate_invoice_total(
    float $discount_percent,
    float $subtotal,
    float $insurance_coverage = 0.0,
    float $tax_rate = TAX_RATE
): array {
    $discount_amount = $subtotal * ($discount_percent / 100);
    $after_discount  = $subtotal - $discount_amount;
    $tax_amount      = round($after_discount * $tax_rate, 2);
    $total_due       = round($after_discount - $insurance_coverage + $tax_amount, 2);

    return [
        'subtotal'           => round($subtotal, 2),
        'discount_amount'    => round($discount_amount, 2),
        'insurance_coverage' => round($insurance_coverage, 2),
        'tax_amount'         => $tax_amount,
        'total_due'          => $total_due,
    ];
}

/**
 * Encrypt sensitive patient note with OpenSSL, using the byte layout of the former mcrypt call
 * (MCRYPT_RIJNDAEL_128, CBC mode, zero padding, key NUL-padded to 24 bytes = AES-192).
 *
 * SECURITY HAZARD: static key, static IV and no authentication. Retained only for
 * compatibility with the legacy format; do not use for new data.
 *
 * @throws RuntimeException if LEGACY_CRYPTO_KEY is not set or encryption fails.
 *                          Plaintext is never returned as a fallback.
 */
function encrypt_note_legacy(string $plaintext): string
{
    // An empty key would be NUL-padded and silently accepted by OpenSSL.
    if (LEGACY_CRYPTO_KEY === '') {
        throw new RuntimeException('Note encryption failed: LEGACY_CRYPTO_KEY is not set.');
    }

    $block_size = 16;
    $key        = str_pad(LEGACY_CRYPTO_KEY, 24, "\0");
    $iv         = substr(md5(LEGACY_CRYPTO_KEY), 0, $block_size);
    $blocks     = max(1, (int) ceil(strlen($plaintext) / $block_size));
    $padded     = str_pad($plaintext, $blocks * $block_size, "\0");

    $ciphertext = openssl_encrypt($padded, 'aes-192-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $iv);

    if ($ciphertext === false) {
        throw new RuntimeException('Note encryption failed.');
    }

    return base64_encode($ciphertext);
}

/**
 * Application logger.
 * PCI DSS / PII HAZARD (Module 2): Logs raw context arrays directly to disk without redacting
 * national_id, card_number, or clinical notes.
 *
 * @param array<string, mixed> $context
 */
function log_crm_event(string $level, string $message, array $context = []): void
{
    $timestamp = date('Y-m-d H:i:s');
    $line = sprintf("[%s] [%s] %s %s\n", $timestamp, strtoupper($level), $message, json_encode($context));
    @file_put_contents(LOG_FILE, $line, FILE_APPEND);
}
