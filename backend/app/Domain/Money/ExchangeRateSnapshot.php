<?php

namespace App\Domain\Money;

use InvalidArgumentException;

/**
 * Snapshot inmutable de tasas: MXN por 1 unidad de cada divisa soportada.
 *
 * Se guarda completo en cada movimiento (RN-11). Para convertir entre dos
 * divisas se usa `rates[origen] / rates[destino]`, derivado de ese snapshot
 * (RN-12), sin consultar tasas vigentes al momento de reportar.
 */
final readonly class ExchangeRateSnapshot
{
    /**
     * @param  array<string,string>  $rates
     */
    private function __construct(
        public string $date,
        public array $rates,
        public string $source,
        public string $fetchedAt,
    ) {
        //
    }

    /**
     * @param  array<string,string|int|float>  $rates
     */
    public static function fromRates(
        array $rates,
        string $date,
        string $source,
        ?string $fetchedAt = null,
    ): self {
        $normalized = [];

        foreach (Currency::cases() as $currency) {
            $value = (string) ($rates[$currency->value] ?? ($currency->isBase() ? '1' : ''));

            if ($value === '' || bccomp($value, '0', Money::RATE_SCALE) <= 0) {
                throw new InvalidArgumentException("Tasa inválida para {$currency->value}.");
            }

            $normalized[$currency->value] = $currency->isBase()
                ? '1.'.str_repeat('0', Money::RATE_SCALE)
                : bcadd($value, '0', Money::RATE_SCALE);
        }

        return new self($date, $normalized, $source, $fetchedAt ?? now()->toIso8601String());
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        /** @var array<string,string|int|float> $rates */
        $rates = $data['rates'] ?? [];

        return self::fromRates(
            $rates,
            (string) ($data['date'] ?? now()->toDateString()),
            (string) ($data['source'] ?? 'snapshot'),
            isset($data['fetched_at']) ? (string) $data['fetched_at'] : null,
        );
    }

    /** @return array{date:string,source:string,fetched_at:string,rates:array<string,string>} */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'source' => $this->source,
            'fetched_at' => $this->fetchedAt,
            'rates' => $this->rates,
        ];
    }

    /** MXN por 1 unidad de la divisa indicada. */
    public function mxnPerUnit(Currency $currency): string
    {
        return $this->rates[$currency->value];
    }

    /** Tasa para convertir de `$from` a `$to`. */
    public function rate(Currency $from, Currency $to): string
    {
        if ($from === $to) {
            return '1.'.str_repeat('0', Money::RATE_SCALE);
        }

        return bcdiv($this->rates[$from->value], $this->rates[$to->value], Money::RATE_SCALE);
    }

    public function convert(Money $money, Currency $target): Money
    {
        return $money->convertAtRate($this->rate($money->currency, $target), $target);
    }
}
