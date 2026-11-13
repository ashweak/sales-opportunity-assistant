<?php

namespace App\Services;

/**
 * Deterministic bundle pricing (plan §7). All money is integer centavos,
 * all rates are basis points (10000 = 100%). No floating point.
 *
 *   C = Σ qty × unit cost         F = fixed cost per bundle
 *   r = payment fee rate          P = selling price
 *   contribution = P × (1 − r) − C − F
 *   min price    = ceil((C + F) ÷ (1 − r − m))
 */
class Pricing
{
    /** Minimum price meeting margin m, or null when the denominator is invalid (r + m ≥ 100%). */
    public static function minPrice(int $C, int $F, int $rBps, int $mBps): ?int
    {
        $den = 10000 - $rBps - $mBps;
        if ($den <= 0 || $C < 0 || $F < 0) {
            return null;
        }

        return self::ceilDiv(($C + $F) * 10000, $den);
    }

    /** Estimated contribution in centavos, floored (conservative). */
    public static function contribution(int $P, int $C, int $F, int $rBps): int
    {
        return self::floorDiv($P * (10000 - $rBps) - ($C + $F) * 10000, 10000);
    }

    /** Contribution margin in basis points (floored), null when P = 0. */
    public static function marginBps(int $P, int $C, int $F, int $rBps): ?int
    {
        if ($P <= 0) {
            return null;
        }

        return self::floorDiv(($P * (10000 - $rBps) - ($C + $F) * 10000), $P);
    }

    /** Exact check: P × (1 − r − m) ≥ C + F */
    public static function passesFloor(int $P, int $C, int $F, int $rBps, int $mBps): bool
    {
        $den = 10000 - $rBps - $mBps;
        if ($den <= 0 || $P <= 0) {
            return false;
        }

        return $P * $den >= ($C + $F) * 10000;
    }

    /** Payment fee on P, rounded up to the centavo. */
    public static function fee(int $P, int $rBps): int
    {
        return self::ceilDiv($P * $rBps, 10000);
    }

    public static function ceilDiv(int $a, int $b): int
    {
        $q = intdiv($a, $b);

        return ($a % $b !== 0 && (($a > 0) === ($b > 0))) ? $q + 1 : $q;
    }

    public static function floorDiv(int $a, int $b): int
    {
        $q = intdiv($a, $b);

        return ($a % $b !== 0 && (($a < 0) !== ($b < 0))) ? $q - 1 : $q;
    }
}
