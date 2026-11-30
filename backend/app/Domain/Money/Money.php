<?php

namespace App\Domain\Money;

use InvalidArgumentException;

/**
 * Dinero en centavos enteros. Toda conversión usa BCMath para no introducir
 * coma flotante en importes financieros.
 */
final readonly class Money
{
    public const CENTS_SCALE = 2;

    public const RATE_SCALE = 8;

    public function __construct(
        public int $cents,
        public Currency $currency,
    ) {
        //
    }

    public static function fromCents(int $cents, Currency|string $currency): self
    {
        return new self($cents, self::currency($currency));
    }

    public static function zero(Currency|string $currency): self
    {
        return self::fromCents(0, $currency);
    }

    public static function fromDecimal(string|int|float $amount, Currency|string $currency): self
    {
        $value = is_float($amount)
            ? number_format($amount, self::RATE_SCALE, '.', '')
            : (string) $amount;

        return new self(self::centsFromDecimal($value), self::currency($currency));
    }

    public function add(self ...$amounts): self
    {
        $total = (string) $this->cents;

        foreach ($amounts as $amount) {
            $this->assertSameCurrency($amount);
            $total = bcadd($total, (string) $amount->cents, 0);
        }

        return new self((int) $total, $this->currency);
    }

    public function subtract(self $amount): self
    {
        $this->assertSameCurrency($amount);

        return new self((int) bcsub((string) $this->cents, (string) $amount->cents, 0), $this->currency);
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    public function greaterThan(self $amount): bool
    {
        $this->assertSameCurrency($amount);

        return bccomp((string) $this->cents, (string) $amount->cents, 0) > 0;
    }

    /**
     * Convierte los centavos con una tasa `monto_en_destino / monto_en_origen`.
     * El redondeo a centavos es half up, tanto para positivos como negativos.
     */
    public function convertAtRate(string $rate, Currency $target): self
    {
        if (bccomp($rate, '0', self::RATE_SCALE) <= 0) {
            throw new InvalidArgumentException('La tasa de cambio debe ser mayor que cero.');
        }

        $converted = bcmul((string) $this->cents, $rate, self::RATE_SCALE);

        return new self(self::roundToInt($converted), $target);
    }

    /** Importe decimal con dos posiciones, derivado de los centavos. */
    public function format(): string
    {
        return bcdiv((string) $this->cents, '100', self::CENTS_SCALE);
    }

    /** @return array{cents:int,currency:string,amount:string} */
    public function toArray(): array
    {
        return [
            'cents' => $this->cents,
            'currency' => $this->currency->value,
            'amount' => $this->format(),
        ];
    }

    private static function currency(Currency|string $currency): Currency
    {
        return $currency instanceof Currency ? $currency : Currency::fromCode($currency);
    }

    /** Importe decimal redondeado a centavos, convertido a centavos enteros. */
    private static function centsFromDecimal(string $value): int
    {
        $isNegative = bccomp($value, '0', self::RATE_SCALE) < 0;
        $rounded = bcadd($value, $isNegative ? '-0.005' : '0.005', self::CENTS_SCALE);

        return (int) bcmul($rounded, '100', 0);
    }

    /** Redondeo half up de un decimal (en centavos) a centavos enteros. */
    private static function roundToInt(string $value): int
    {
        $isNegative = bccomp($value, '0', self::RATE_SCALE) < 0;

        return (int) bcadd($value, $isNegative ? '-0.5' : '0.5', 0);
    }

    private function assertSameCurrency(self $amount): void
    {
        if ($this->currency !== $amount->currency) {
            throw new InvalidArgumentException(
                "No se pueden operar {$this->currency->value} con {$amount->currency->value}.",
            );
        }
    }
}
