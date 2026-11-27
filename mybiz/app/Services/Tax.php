<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Tax invoices (PRD Phase 5 regional / Phase 2 leftover). Owners enter their legal name, registration number
 * (GSTIN, VAT ID…), a tax rate and an optional HSN/SAC code. Every invoice stores a snapshot of that profile,
 * so later edits never rewrite past documents.
 *
 * Prices stay tax-INCLUSIVE: the amount charged is unchanged and the tax is shown as a breakdown
 * (net + tax = gross). Whether a given rate or number satisfies a particular country's rules is the
 * owner's responsibility; this class only checks shape and length.
 */
final class Tax
{
    public const DEFAULTS = [
        'legal_name' => '', 'billing_address' => '', 'registration_number' => '', 'tax_label' => 'GST',
        'tax_rate' => 0.0, 'sac_code' => '', 'place_of_supply' => '',
    ];

    public static function profile(int $userId): array
    {
        $row = DB::one('SELECT * FROM tax_profiles WHERE user_id = ?', [$userId]);
        return $row ? array_merge(self::DEFAULTS, $row, ['tax_rate' => (float)$row['tax_rate']]) : self::DEFAULTS;
    }

    /**
     * Pure: validate and normalise owner input.
     * @return array{0:array,1:array} [clean profile, field => error message]
     */
    public static function validate(array $in): array
    {
        $errors = [];
        $clean = [
            'legal_name' => mb_substr(trim((string)($in['legal_name'] ?? '')), 0, 190),
            'billing_address' => mb_substr(trim((string)($in['billing_address'] ?? '')), 0, 500),
            'tax_label' => mb_substr(trim((string)($in['tax_label'] ?? '')) ?: 'Tax', 0, 20),
            'place_of_supply' => mb_substr(trim((string)($in['place_of_supply'] ?? '')), 0, 80),
        ];
        $reg = strtoupper(preg_replace('/\s+/', '', (string)($in['registration_number'] ?? '')));
        if ($reg !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\/-]{3,18}[A-Z0-9]$/', $reg)) {
            $errors['registration_number'] = 'Use 5–20 letters, digits, “-” or “/” (no spaces).';
        }
        $clean['registration_number'] = $reg;

        $rate = $in['tax_rate'] ?? 0;
        if (!is_numeric($rate) || (float)$rate < 0 || (float)$rate > 100) {
            $errors['tax_rate'] = 'Tax rate must be between 0 and 100.';
            $rate = 0;
        }
        $clean['tax_rate'] = round((float)$rate, 2);

        $sac = strtoupper(trim((string)($in['sac_code'] ?? '')));
        if ($sac !== '' && !preg_match('/^[A-Z0-9.]{2,20}$/', $sac)) {
            $errors['sac_code'] = 'Use 2–20 letters or digits.';
        }
        $clean['sac_code'] = $sac;

        if ($clean['tax_rate'] > 0 && $clean['legal_name'] === '') {
            $errors['legal_name'] = 'Enter your legal business name to charge tax.';
        }
        return [$clean, $errors];
    }

    public static function save(int $userId, array $in): array
    {
        [$clean, $errors] = self::validate($in);
        if ($errors) {
            return [null, $errors];
        }
        DB::query(
            'INSERT INTO tax_profiles (user_id, legal_name, billing_address, registration_number, tax_label, tax_rate, sac_code, place_of_supply)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE legal_name = VALUES(legal_name), billing_address = VALUES(billing_address),
               registration_number = VALUES(registration_number), tax_label = VALUES(tax_label), tax_rate = VALUES(tax_rate),
               sac_code = VALUES(sac_code), place_of_supply = VALUES(place_of_supply)',
            [$userId, $clean['legal_name'], $clean['billing_address'], $clean['registration_number'], $clean['tax_label'],
                $clean['tax_rate'], $clean['sac_code'], $clean['place_of_supply']]
        );
        return [$clean, []];
    }

    /**
     * Pure: split a tax-inclusive gross amount into net and tax at a percentage rate.
     * @return array{net:float,tax:float}
     */
    public static function split(float $gross, float $ratePct): array
    {
        if ($ratePct <= 0 || $gross <= 0) {
            return ['net' => round($gross, 2), 'tax' => 0.0];
        }
        $tax = round($gross - $gross / (1 + $ratePct / 100), 2);
        return ['net' => round($gross - $tax, 2), 'tax' => $tax];
    }

    /** Invoice columns for a new invoice: the owner's current tax profile, frozen, plus the computed tax. */
    public static function forInvoice(int $userId, float $amount): array
    {
        $p = self::profile($userId);
        $rate = (float)$p['tax_rate'];
        return [
            'tax_rate' => $rate,
            'tax_amount' => self::split($amount, $rate)['tax'],
            'tax_label' => $rate > 0 ? (string)$p['tax_label'] : '',
            'tax_number' => $rate > 0 ? (string)$p['registration_number'] : '',
            'legal_name' => (string)$p['legal_name'],
            'billing_address' => (string)$p['billing_address'],
            'sac_code' => (string)$p['sac_code'],
            'place_of_supply' => (string)$p['place_of_supply'],
        ];
    }
}
