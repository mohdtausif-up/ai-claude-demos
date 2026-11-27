<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Visitor submissions for the category modules (trial booking, volunteer sign-up, property enquiry).
 * Each request is stored as a lead with its own `source` so the existing enquiries inbox / CSV / webhooks show it.
 */
final class CatForms
{
    /**
     * @return array{ok:bool,status:int,message:string,captcha?:bool}
     */
    public static function submit(array $site, string $kind, array $in): array
    {
        $meta = CatModules::FORM_KINDS[$kind] ?? null;
        $feature = $kind;
        if (!$meta) {
            return self::fail(404, 'This form is not available.');
        }
        if (Entitlements::status($site, $feature) !== 'on') {
            return self::fail(403, 'This form is not available.');
        }
        // Honeypot: pretend success so bots learn nothing.
        if (!empty($in['website'])) {
            return ['ok' => true, 'status' => 200, 'message' => 'Thank you! We will get back to you soon.'];
        }
        if (!RateLimit::hit('cat:' . $kind . ':' . ip_hash(), 5, 3600)) { // per form kind, so one form does not block the others
            return self::fail(429, 'Too many messages from your network. Please try later.');
        }
        if (!Captcha::verify((string)($in['captcha_token'] ?? ''), (string)($in['captcha_answer'] ?? ''))) {
            return ['ok' => false, 'status' => 422, 'message' => 'Please answer the quick question correctly.', 'captcha' => true];
        }

        $cfg = Sites::featureConfig($site, $feature);
        $data = [];
        $name = '';
        $email = '';
        $phone = '';
        $message = '';
        $details = [];

        if ($kind === 'trial_booking') {
            [$clean, $err] = CatModules::validateTrial($in, CatModules::TRIAL_LEVELS);
            if ($err) {
                return self::fail(422, $err);
            }
            $name = $clean['name'];
            $email = $clean['email'];
            $phone = $clean['phone'];
            $message = $clean['message'];
            $data = ['Request type' => 'Free trial', 'Preferred slot' => $clean['preferred_slot'], 'Level' => $clean['level']];
        } elseif ($kind === 'volunteer_signup') {
            [$clean, $err] = CatModules::validateVolunteer($in, (array)($cfg['skills'] ?? []));
            if ($err) {
                return self::fail(422, $err);
            }
            $name = $clean['name'];
            $email = $clean['email'];
            $phone = $clean['phone'];
            $message = $clean['message'];
            $data = [
                'Request type' => 'Volunteer',
                'Availability' => CatModules::AVAILABILITY[$clean['availability']] ?? '',
                'Skills' => CatModules::skillsText($clean['skills']),
            ];
        } else { // property enquiry
            $propertyId = (int)($in['property_id'] ?? 0);
            $property = $propertyId > 0
                ? DB::one('SELECT id, title FROM property_listings WHERE id = ? AND site_id = ? AND is_active = 1', [$propertyId, $site['id']])
                : null;
            if (!$property) {
                return self::fail(422, 'Please choose a listing to enquire about.');
            }
            $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 100);
            $email = trim((string)($in['email'] ?? ''));
            $phone = mb_substr(trim((string)($in['phone'] ?? '')), 0, 40);
            $message = mb_substr(trim((string)($in['message'] ?? '')), 0, 1000);
            if (mb_strlen($name) < 2) {
                return self::fail(422, 'Please enter your name.');
            }
            if ($email === '' && $phone === '') {
                return self::fail(422, 'Please enter a phone number or email.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return self::fail(422, 'Please enter a valid email.');
            }
            $data = ['Request type' => 'Property enquiry', 'Listing' => (string)$property['title'], 'Listing ID' => (string)$property['id']];
        }

        // Monthly cap for the request forms (trial, volunteer) from the feature's per_month limit (-1 = unlimited).
        // Property enquiries are capped by rate limiting only.
        if ($kind !== 'property_listings') {
            $limit = Entitlements::limit($site, $feature, 'per_month', 0);
            $used = (int)DB::value(
                "SELECT COUNT(*) FROM leads WHERE site_id = ? AND source = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')",
                [$site['id'], $meta['source']]
            );
            if (!Entitlements::withinLimit($used, $limit)) {
                return self::fail(429, 'This form has reached its monthly limit right now — please call or message the business directly.');
            }
        }

        $leadId = DB::insert('leads', [
            'site_id' => $site['id'], 'name' => $name, 'email' => $email, 'phone' => $phone,
            'message' => $message, 'data' => jencode($data), 'ip_hash' => ip_hash(), 'source' => $meta['source'],
        ]);
        $body = "{$meta['label']} from $name";
        if ($phone !== '') {
            $body .= "\nPhone: $phone";
        }
        if ($email !== '') {
            $body .= "\nEmail: $email";
        }
        foreach ($data as $k => $v) {
            if ($v !== '') {
                $body .= "\n$k: $v";
            }
        }
        if ($message !== '') {
            $body .= "\n\n$message";
        }
        Notify::siteOwner($site, 'lead', "{$meta['label']} for {$site['name']}", $body, 'leads');
        Webhooks::emit($site, 'lead.created', ['id' => $leadId, 'name' => $name, 'email' => $email, 'phone' => $phone,
            'message' => $message, 'source' => $meta['source'], 'data' => $data]);

        $thanks = match ($kind) {
            'trial_booking' => 'Thanks! Your free trial request is in. We will confirm a slot soon.',
            'volunteer_signup' => 'Thank you for volunteering! We will be in touch soon.',
            default => 'Thanks! The owner has your enquiry and will reply soon.',
        };
        return ['ok' => true, 'status' => 200, 'message' => $thanks];
    }

    /** @return array{ok:bool,status:int,message:string} */
    private static function fail(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message];
    }
}
