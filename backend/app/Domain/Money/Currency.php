<?php

namespace App\Domain\Money;

use InvalidArgumentException;

/** Divisas soportadas por RN-10. */
enum Currency: string
{
    case MXN = 'MXN';
    case USD = 'USD';
    case EUR = 'EUR';

    public static function fromCode(string $code): self
    {
        $currency = self::tryFrom(strtoupper(trim($code)));

        if ($currency === null) {
            throw new InvalidArgumentException("Divisa no soportada: {$code}");
        }

        return $currency;
    }

    public static function isSupported(string $code): bool
    {
        return self::tryFrom(strtoupper(trim($code))) !== null;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function base(): self
    {
        return self::MXN;
    }

    public function isBase(): bool
    {
        return $this === self::base();
    }
}
