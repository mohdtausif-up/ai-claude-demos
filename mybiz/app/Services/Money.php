<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Currency helpers (PRD Phase 5 regional expansion): ISO 4217 minor units, symbols and display grouping.
 * Pure functions, no I/O. Amounts are floats in major units everywhere else in the app.
 */
final class Money
{
    /** ISO 4217 minor-unit digits for currencies BizPage bills or prices in. Unknown codes default to 2. */
    private const MINOR = [
        'USD' => 2, 'EUR' => 2, 'GBP' => 2, 'INR' => 2, 'AUD' => 2, 'CAD' => 2, 'SGD' => 2, 'NZD' => 2,
        'AED' => 2, 'SAR' => 2, 'CHF' => 2, 'MYR' => 2, 'ZAR' => 2, 'BRL' => 2, 'MXN' => 2, 'HKD' => 2,
        'SEK' => 2, 'NOK' => 2, 'DKK' => 2, 'PLN' => 2, 'THB' => 2, 'PHP' => 2, 'IDR' => 2, 'CNY' => 2,
        'JPY' => 0, 'KRW' => 0, 'VND' => 0, 'CLP' => 0, 'ISK' => 0, 'UGX' => 0, 'XAF' => 0, 'XOF' => 0,
        'BHD' => 3, 'KWD' => 3, 'JOD' => 3, 'OMR' => 3, 'TND' => 3,
    ];

    /** Display symbols. Codes without an entry are shown as "CODE 1,234.00". */
    private const SYMBOL = [
        'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'INR' => '₹', 'JPY' => '¥', 'CNY' => '¥', 'KRW' => '₩',
        'AUD' => 'A$', 'CAD' => 'C$', 'NZD' => 'NZ$', 'HKD' => 'HK$', 'SGD' => 'S$', 'PHP' => '₱', 'THB' => '฿',
        'VND' => '₫', 'BRL' => 'R$', 'MXN' => 'MX$', 'ZAR' => 'R', 'NGN' => '₦', 'ILS' => '₪',
    ];

    /** Currencies that use the Indian digit grouping (12,34,567.00). */
    private const LAKH_GROUPING = ['INR'];

    public static function minorUnits(string $currency): int
    {
        return self::MINOR[strtoupper($currency)] ?? 2;
    }

    public static function isValidCode(string $currency): bool
    {
        return (bool)preg_match('/^[A-Z]{3}$/', strtoupper($currency));
    }

    /** Major units → integer minor units (rounded half-up, as the gateways expect). */
    public static function toMinor(float $amount, string $currency): int
    {
        return (int)round($amount * (10 ** self::minorUnits($currency)));
    }

    public static function fromMinor(int $minor, string $currency): float
    {
        return $minor / (10 ** self::minorUnits($currency));
    }

    /** "₹1,234.50", "¥1,200", "CHF 12.00". $showFree renders zero as "Free". */
    public static function format(float $amount, string $currency, bool $showFree = false): string
    {
        $cur = strtoupper($currency);
        if ($showFree && $amount == 0.0) {
            return 'Free';
        }
        $decimals = self::minorUnits($cur);
        $neg = $amount < 0;
        $abs = round(abs($amount), $decimals);
        $num = self::group(number_format($abs, $decimals, '.', ''), in_array($cur, self::LAKH_GROUPING, true));
        $sym = self::SYMBOL[$cur] ?? $cur . ' ';
        return ($neg ? '−' : '') . $sym . $num;
    }

    /** Thousands grouping on a plain "1234567.89" string; lakh grouping when $indian. */
    public static function group(string $plain, bool $indian = false): string
    {
        [$int, $frac] = array_pad(explode('.', $plain, 2), 2, '');
        if ($indian && strlen($int) > 3) {
            // 1234567 → 12,34,567: last three digits, then pairs.
            $last3 = substr($int, -3);
            $head = substr($int, 0, -3);
            $parts = [];
            while (strlen($head) > 2) {
                array_unshift($parts, substr($head, -2));
                $head = substr($head, 0, -2);
            }
            if ($head !== '') {
                array_unshift($parts, $head);
            }
            $int = implode(',', $parts) . ',' . $last3;
        } else {
            $int = number_format((float)$int, 0, '', ',');
        }
        return $frac === '' ? $int : $int . '.' . $frac;
    }
}
