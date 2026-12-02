<?php

namespace App\Entity;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class RentalPeriod
{
    public function __construct(public DateTimeImmutable $start, public DateTimeImmutable $end)
    {
        if ($end <= $start) {
            throw new InvalidArgumentException('La date de retour doit suivre la date de retrait.');
        }
    }

    public static function fromDates(mixed $start, mixed $end): self
    {
        return new self(self::parseDate($start), self::parseDate($end));
    }

    public function days(): int
    {
        return $this->start->diff($this->end)->days;
    }

    private static function parseDate(mixed $value): DateTimeImmutable
    {
        $date = is_string($value) && preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $value)
            : false;
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Les dates doivent être valides et au format AAAA-MM-JJ.');
        }

        return $date;
    }
}
