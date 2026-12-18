<?php
declare(strict_types=1);

namespace App\Support;

final class Clock
{
    public static function nowUtc(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public static function nowUtcString(): string
    {
        return self::nowUtc()->format('Y-m-d H:i:s');
    }

    public static function todayUtcString(): string
    {
        return self::nowUtc()->format('Y-m-d');
    }

    public static function toTehran(?string $utcTs): ?\DateTimeImmutable
    {
        if ($utcTs === null || $utcTs === '') {
            return null;
        }
        return (new \DateTimeImmutable($utcTs, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Tehran'));
    }
}
