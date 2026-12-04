<?php

declare(strict_types=1);

namespace Core\Support;

use DateTimeImmutable;
use DateTimeZone;

final class Clock
{
    private DateTimeZone $timezone;
    private ?DateTimeImmutable $frozen = null;

    public function __construct(string $timezone = 'Asia/Jakarta')
    {
        $this->timezone = new DateTimeZone($timezone);
    }

    public function now(): DateTimeImmutable
    {
        if ($this->frozen !== null) {
            return $this->frozen;
        }

        return new DateTimeImmutable('now', $this->timezone);
    }

    public function nowSql(): string
    {
        return $this->now()->format('Y-m-d H:i:s');
    }

    public function timestamp(): int
    {
        return $this->now()->getTimestamp();
    }

    public function freeze(?DateTimeImmutable $at): void
    {
        $this->frozen = $at?->setTimezone($this->timezone);
    }
}
