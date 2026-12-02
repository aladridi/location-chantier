<?php

namespace App\Entity\Enum;

enum Currency: string
{
    case EUR = 'EUR';
    case TND = 'TND';

    public function decimals(): int
    {
        return $this === self::TND ? 3 : 2;
    }

    public function minorPerUnit(): int
    {
        return 10 ** $this->decimals();
    }

    public function minorAmount(float $amount): int
    {
        return (int) round($amount * $this->minorPerUnit());
    }
}
