<?php

namespace App\Support;

/** Integer-centavo money helpers. Never uses floats for stored values. */
class Money
{
    public static function format(?int $centavos): string
    {
        if ($centavos === null) {
            return '—';
        }
        $neg = $centavos < 0;
        $c = abs($centavos);
        $s = '₱'.number_format(intdiv($c, 100)).'.'.str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);

        return $neg ? '−'.$s : $s;
    }

    /** Parse "1,234.5" / "350" into centavos. Returns null if invalid. */
    public static function parse(null|string|int $input): ?int
    {
        if ($input === null) {
            return null;
        }
        $s = str_replace([',', '₱', ' '], '', trim((string) $input));
        if ($s === '' || ! preg_match('/^\d{1,9}(\.\d{1,2})?$/', $s)) {
            return null;
        }
        [$whole, $frac] = array_pad(explode('.', $s, 2), 2, '0');

        return (int) $whole * 100 + (int) str_pad($frac, 2, '0');
    }

    /** Centavos → "350.00" for form inputs */
    public static function input(?int $centavos): string
    {
        if ($centavos === null) {
            return '';
        }

        return intdiv($centavos, 100).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function pct(int $bps): string
    {
        return rtrim(rtrim(number_format($bps / 100, 2), '0'), '.').'%';
    }
}
