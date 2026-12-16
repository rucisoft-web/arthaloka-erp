<?php

namespace App\Support;

/**
 * Aritmetika uang berbasis BCMath; nilai selalu string desimal, tidak pernah float (SRS 5.3).
 */
final class Money
{
    public const SCALE = 4;

    public static function add(string ...$values): string
    {
        $sum = '0';
        foreach ($values as $v) {
            $sum = bcadd($sum, self::norm($v), self::SCALE);
        }

        return $sum;
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub(self::norm($a), self::norm($b), self::SCALE);
    }

    public static function mul(string $a, string $b, int $scale = self::SCALE): string
    {
        return self::round(bcmul(self::norm($a), self::norm($b), $scale + 4), $scale);
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp(self::norm($a), self::norm($b), self::SCALE);
    }

    public static function isZero(string $a): bool
    {
        return self::cmp($a, '0') === 0;
    }

    /** Pembulatan half-up. */
    public static function round(string $value, int $scale = 2): string
    {
        $offset = '0.'.str_repeat('0', $scale).'5';
        $value = self::norm($value);

        return str_starts_with($value, '-')
            ? bcsub($value, $offset, $scale)
            : bcadd($value, $offset, $scale);
    }

    private static function norm(string|int|null $v): string
    {
        return $v === null || $v === '' ? '0' : (string) $v;
    }
}
