<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Characterisation tests for calculate_invoice_total() in includes/helpers.php.
 *
 * These pin what the code does TODAY, not what billing policy says it should do,
 * so that the PHP 8 migration cannot change invoice maths unnoticed.
 *
 * Known open item (MED-103): GST is calculated before insurance is deducted, and
 * total_due can be negative. database/seed_php8_tables.sql stores GST calculated
 * AFTER insurance for INV-2026-0001, 0002 and 0004, so the seed data and the
 * function disagree. Finance must confirm the rule before any expectation here
 * is changed.
 *
 * No database is needed.
 */
final class BaselineInvoiceHelperTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../includes/helpers.php';
    }

    /**
     * The only place that depends on the legacy parameter order
     * (discount, subtotal, insurance, tax rate). When the signature is reordered
     * for PHP 8, change this method and leave the expectations alone.
     *
     * @return array<string, float>
     */
    private function calculate(
        float $subtotal,
        float $discountPercent = 0.0,
        float $insurance = 0.0,
        ?float $taxRate = null
    ): array {
        return $taxRate === null
            ? calculate_invoice_total($discountPercent, $subtotal, $insurance)
            : calculate_invoice_total($discountPercent, $subtotal, $insurance, $taxRate);
    }

    /**
     * @return iterable<string, array{float, float, float, array<string, float>}>
     */
    public static function currentBehaviour(): iterable
    {
        $expected = static fn (float $sub, float $disc, float $ins, float $tax, float $due): array => [
            'subtotal'           => $sub,
            'discount_amount'    => $disc,
            'insurance_coverage' => $ins,
            'tax_amount'         => $tax,
            'total_due'          => $due,
        ];

        // subtotal, discount %, insurance, expected result
        yield 'INV-2026-0001 inputs (seed stores total 56.68)' => [80.00, 10.00, 20.00, $expected(80.00, 8.00, 20.00, 6.48, 58.48)];
        yield 'INV-2026-0002 inputs (seed stores total 32.70)' => [60.00, 0.00, 30.00, $expected(60.00, 0.00, 30.00, 5.40, 35.40)];
        yield 'INV-2026-0003 inputs (matches seed)'            => [95.00, 5.00, 0.00, $expected(95.00, 4.75, 0.00, 8.12, 98.37)];
        yield 'INV-2026-0004 inputs (seed stores total 65.40)' => [110.00, 0.00, 50.00, $expected(110.00, 0.00, 50.00, 9.90, 69.90)];
        yield 'zero subtotal'                                  => [0.00, 0.00, 0.00, $expected(0.00, 0.00, 0.00, 0.00, 0.00)];
        yield 'full discount'                                  => [80.00, 100.00, 0.00, $expected(80.00, 80.00, 0.00, 0.00, 0.00)];
        yield 'tax rounded to cents'                           => [33.33, 0.00, 0.00, $expected(33.33, 0.00, 0.00, 3.00, 36.33)];
        yield 'MED-103: insurance above subtotal goes negative' => [50.00, 0.00, 100.00, $expected(50.00, 0.00, 100.00, 4.50, -45.50)];
    }

    /**
     * @param array<string, float> $expected
     */
    #[DataProvider('currentBehaviour')]
    public function testCurrentInvoiceTotals(float $subtotal, float $discount, float $insurance, array $expected): void
    {
        self::assertSame($expected, $this->calculate($subtotal, $discount, $insurance));
    }

    public function testDefaultTaxRateIsNinePercentGst(): void
    {
        self::assertSame(0.09, TAX_RATE);
        self::assertSame($this->calculate(100.00, 0.0, 0.0, 0.09), $this->calculate(100.00));
    }

    public function testExplicitTaxRateOverridesDefault(): void
    {
        $result = $this->calculate(200.00, 10.00, 0.00, 0.00);

        self::assertSame(20.00, $result['discount_amount']);
        self::assertSame(0.00, $result['tax_amount']);
        self::assertSame(180.00, $result['total_due']);
    }
}
