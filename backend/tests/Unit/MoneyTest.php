<?php

namespace Tests\Unit;

use App\Domain\Money\Currency;
use App\Domain\Money\ExchangeRateSnapshot;
use App\Domain\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_convierte_decimales_a_centavos_con_redondeo_half_up(): void
    {
        $this->assertSame(101, Money::fromDecimal('1.005', Currency::MXN)->cents);
        $this->assertSame(-101, Money::fromDecimal('-1.005', Currency::MXN)->cents);
        $this->assertSame('1000.00', Money::fromCents(100000, Currency::MXN)->format());
    }

    public function test_la_conversion_usa_exclusivamente_el_snapshot_congelado(): void
    {
        // MXN por 1 USD = 20; MXN por 1 EUR = 25.
        $snapshot = ExchangeRateSnapshot::fromRates(
            ['MXN' => '1', 'USD' => '20', 'EUR' => '25'],
            '2026-11-25',
            'api',
            '2026-11-25T12:00:00-06:00',
        );

        $usd = Money::fromDecimal('100.00', Currency::USD);

        $this->assertSame(200000, $snapshot->convert($usd, Currency::MXN)->cents);
        $this->assertSame('2000.00', $snapshot->convert($usd, Currency::MXN)->format());

        // 100 USD × (20/25) = 80 EUR.
        $this->assertSame(8000, $snapshot->convert($usd, Currency::EUR)->cents);
        $this->assertSame('0.80000000', $snapshot->rate(Currency::USD, Currency::EUR));
        $this->assertSame('1.00000000', $snapshot->rate(Currency::MXN, Currency::MXN));
    }

    public function test_rechaza_divisas_no_soportadas_y_tasas_invalidas(): void
    {
        $this->assertFalse(Currency::isSupported('GBP'));
        $this->assertSame(['MXN', 'USD', 'EUR'], Currency::codes());

        $this->expectException(InvalidArgumentException::class);
        ExchangeRateSnapshot::fromRates(['MXN' => '1', 'USD' => '0', 'EUR' => '25'], '2026-11-25', 'api');
    }
}
