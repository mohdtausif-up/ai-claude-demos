<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Pure logic for the category modules (Phase 6 / WS4): fixed option lists, owner config cleaning,
 * batch arrangement, listing price labels and public-form validation. No DB access here, so it is unit-testable.
 */
final class CatModules
{
    /**
     * Owner-chosen hygiene / safety statements. The app never generates claims — it only shows what the owner ticks.
     * Keys are stored; labels are rendered.
     */
    public const HEALTH_BADGES = [
        'sterilised_tools' => 'Tools sterilised between clients',
        'single_use' => 'Single-use disposables',
        'fresh_linen' => 'Fresh linen for every client',
        'hygiene_training' => 'Staff hygiene training',
        'patch_test' => 'Patch test available',
        'hypoallergenic' => 'Hypoallergenic products',
        'female_staff' => 'Female staff available',
        'step_free' => 'Step-free access',
    ];

    public const AVAILABILITY = [
        'weekdays' => 'Weekdays',
        'weekends' => 'Weekends',
        'evenings' => 'Evenings',
        'flexible' => 'Flexible',
    ];

    public const TRIAL_LEVELS = ['Beginner', 'Intermediate', 'Advanced'];
    public const PROPERTY_STATUS = ['available' => 'Available', 'under_offer' => 'Under offer', 'sold' => 'Sold', 'let' => 'Let'];
    public const LISTING_TYPES = ['sale' => 'For sale', 'rent' => 'For rent'];
    public const BATCH_STATUS = ['open' => 'Open', 'full' => 'Full'];

    /** Public-form kinds accepted by the submission endpoint -> lead source + feature key. */
    public const FORM_KINDS = [
        'trial_booking' => ['source' => 'trial', 'label' => 'Free trial request'],
        'volunteer_signup' => ['source' => 'volunteer', 'label' => 'Volunteer sign-up'],
        'property_listings' => ['source' => 'property', 'label' => 'Property enquiry'],
    ];

    /** Owner-configurable features (config only; collections use the generic editor). */
    public const CONFIG_FEATURES = ['health_badges', 'trial_booking', 'donation', 'volunteer_signup'];

    /** @return string[] badge keys, whitelisted and in the fixed list order */
    public static function cleanBadges(mixed $raw): array
    {
        $wanted = array_flip(array_map('strval', is_array($raw) ? $raw : []));
        $out = [];
        foreach (array_keys(self::HEALTH_BADGES) as $key) {
            if (isset($wanted[$key])) {
                $out[] = $key;
            }
        }
        return $out;
    }

    /**
     * Only https links are accepted, so owners cannot point donation buttons at javascript:, data: or http pages.
     * Returns the normalised URL or null.
     */
    public static function cleanUrl(string $raw): ?string
    {
        $url = trim($raw);
        if ($url === '' || mb_strlen($url) > 500) {
            return null;
        }
        if (!preg_match('#^https://#i', $url)) {
            return null;
        }
        $host = (string)parse_url($url, PHP_URL_HOST);
        if ($host === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        return $url;
    }

    public static function urlHost(string $url): string
    {
        return (string)parse_url($url, PHP_URL_HOST);
    }

    /**
     * Owner config for one of CONFIG_FEATURES. Unknown keys are dropped. Throws InvalidArgumentException with a message the owner can read.
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public static function cleanConfig(string $feature, array $in): array
    {
        $text = static fn($v, int $max): string => mb_substr(trim(is_scalar($v) ? (string)$v : ''), 0, $max);
        switch ($feature) {
            case 'health_badges':
                return ['badges' => self::cleanBadges($in['badges'] ?? [])];
            case 'trial_booking':
                return ['intro' => $text($in['intro'] ?? '', 500), 'button' => $text($in['button'] ?? '', 40)];
            case 'donation':
                $url = trim((string)($in['url'] ?? ''));
                $clean = $url === '' ? '' : self::cleanUrl($url);
                if ($url !== '' && $clean === null) {
                    throw new InvalidArgumentException('The donation link must start with https:// and be a valid web address.');
                }
                return ['label' => $text($in['label'] ?? '', 40) ?: 'Donate', 'url' => (string)$clean, 'intro' => $text($in['intro'] ?? '', 300)];
            case 'volunteer_signup':
                $skills = [];
                foreach (preg_split('/\R/', (string)($in['skills'] ?? '')) ?: [] as $line) {
                    $s = mb_substr(trim($line), 0, 40);
                    if ($s !== '' && !in_array($s, $skills, true)) {
                        $skills[] = $s;
                    }
                    if (count($skills) >= 12) {
                        break;
                    }
                }
                return ['intro' => $text($in['intro'] ?? '', 500), 'button' => $text($in['button'] ?? '', 40), 'skills' => $skills];
            default:
                throw new InvalidArgumentException('This section has no settings.');
        }
    }

    /**
     * Upcoming batches only, sorted by start date then id. Each row gains 'display_status' (open|full) and 'seats_text'.
     * A batch is "full" when the owner set status=full or seats_left reached 0.
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    public static function batches(array $rows, string $nowLocal): array
    {
        $out = [];
        foreach ($rows as $r) {
            $start = (string)($r['start_date'] ?? '');
            if ($start === '' || $start < $nowLocal) {
                continue; // past batches are hidden (kept in the CMS)
            }
            $left = $r['seats_left'] ?? null;
            $full = ($r['status'] ?? 'open') === 'full' || ($left !== null && $left !== '' && (int)$left <= 0);
            $r['display_status'] = $full ? 'full' : 'open';
            $r['seats_text'] = $left === null || $left === ''
                ? ''
                : ((int)$left <= 0 ? 'No seats left' : ((int)$left === 1 ? '1 seat left' : (int)$left . ' seats left'));
            $out[] = $r;
        }
        usort($out, static fn($a, $b) => [$a['start_date'], (int)$a['id']] <=> [$b['start_date'], (int)$b['id']]);
        return $out;
    }

    /** Listing price label. Null price = "Price on request". Currency formatting comes from Money (ISO minor units). */
    public static function listingPrice(?float $price, string $currency, string $type, string $note): string
    {
        if ($price === null) {
            return 'Price on request';
        }
        $label = Money::format($price, $currency !== '' ? $currency : 'USD');
        if ($type === 'rent') {
            $label .= ' rent';
        }
        $note = trim($note);
        return $note !== '' ? $label . ' · ' . $note : $label;
    }

    /**
     * Validate a visitor's trial-booking request.
     * @return array{0:array<string,string>,1:?string} [clean fields, error]
     */
    public static function validateTrial(array $in, array $levels): array
    {
        $name = trim((string)($in['name'] ?? ''));
        $email = trim((string)($in['email'] ?? ''));
        $phone = trim((string)($in['phone'] ?? ''));
        $slot = mb_substr(trim((string)($in['preferred_slot'] ?? '')), 0, 100);
        $level = trim((string)($in['level'] ?? ''));
        $message = mb_substr(trim((string)($in['message'] ?? '')), 0, 1000);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            return [[], 'Please enter your name.'];
        }
        if ($email === '' && $phone === '') {
            return [[], 'Please enter a phone number or email so we can confirm your trial.'];
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) {
            return [[], 'Please enter a valid email.'];
        }
        if ($level !== '' && !in_array($level, $levels, true)) {
            return [[], 'Please choose a level from the list.'];
        }
        return [[
            'name' => $name, 'email' => $email, 'phone' => mb_substr($phone, 0, 40),
            'preferred_slot' => $slot, 'level' => $level, 'message' => $message,
        ], null];
    }

    /**
     * Validate a volunteer sign-up. Skills must come from the owner's list.
     * @param string[] $ownerSkills
     * @return array{0:array<string,mixed>,1:?string}
     */
    public static function validateVolunteer(array $in, array $ownerSkills): array
    {
        $name = trim((string)($in['name'] ?? ''));
        $email = trim((string)($in['email'] ?? ''));
        $phone = trim((string)($in['phone'] ?? ''));
        $availability = trim((string)($in['availability'] ?? ''));
        $skillsIn = is_array($in['skills'] ?? null) ? array_map('strval', $in['skills']) : [];
        $message = mb_substr(trim((string)($in['message'] ?? '')), 0, 1000);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            return [[], 'Please enter your name.'];
        }
        if ($email === '' && $phone === '') {
            return [[], 'Please enter a phone number or email so we can reach you.'];
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) {
            return [[], 'Please enter a valid email.'];
        }
        if ($availability !== '' && !array_key_exists($availability, self::AVAILABILITY)) {
            return [[], 'Please choose an availability option.'];
        }
        $skills = array_values(array_intersect($ownerSkills, $skillsIn));
        return [[
            'name' => $name, 'email' => $email, 'phone' => mb_substr($phone, 0, 40),
            'availability' => $availability, 'skills' => $skills, 'message' => $message,
        ], null];
    }

    /** Label list for a set of skill keys/labels, e.g. for lead data and CSV. */
    public static function skillsText(array $skills): string
    {
        return implode(', ', array_map('strval', $skills));
    }
}
