<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Services\Captcha;
use App\Services\CategoryModules;
use App\Services\Entitlements;
use App\Services\Notify;
use App\Services\RateLimit;
use App\Services\Sites;

/**
 * Public enquiry forms for the category modules (PRD §15.2): bouquet requests and airport pickups.
 * Both are stored as leads with their own source, so the lead inbox and CSV export already cover them.
 * Visitor endpoint: published sites only, same-origin check, honeypot, rate limit, captcha, monthly limit.
 */
final class Phase6CatRequestController
{
    /** kind => [validator, owner-facing title, thank-you message] */
    private const KINDS = [
        'bouquet_request' => ['validateBouquet', 'Custom bouquet request', 'Thank you! We will reply with a quote soon.'],
        'airport_pickup' => ['validateAirport', 'Airport pickup request', 'Thank you! We will confirm your pickup soon.'],
    ];

    public function request(string $slug, string $kind): void
    {
        $site = DB::one("SELECT * FROM sites WHERE slug = ? AND status = 'published' AND deleted_at IS NULL", [strtolower($slug)]);
        if (!$site || !isset(self::KINDS[$kind])) {
            json_response(['error' => 'Not found'], 404);
        }
        // Same-origin check, as on the other visitor endpoints.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
        $oh = strtolower((string)parse_url($origin, PHP_URL_HOST));
        if ($origin !== '' && $oh !== parse_url(app_url(), PHP_URL_HOST)
            && !DB::value("SELECT 1 FROM domains WHERE hostname = ? AND site_id = ? AND status = 'active'", [$oh, $site['id']])) {
            json_response(['error' => 'Cross-site request rejected.'], 403);
        }
        if (!Entitlements::can($site, $kind)) {
            json_response(['error' => 'This form is not available.'], 403);
        }
        $in = input();
        [$validator, $title, $thanks] = self::KINDS[$kind];
        if (!empty($in['website'])) {
            json_response(['ok' => true, 'message' => $thanks]); // honeypot: pretend success
        }
        if (!RateLimit::hit('cat-request:' . ip_hash(), 10, 3600)) {
            json_response(['error' => 'Too many requests from your network. Please try later.'], 429);
        }
        if (!Captcha::verify((string)($in['captcha_token'] ?? ''), (string)($in['captcha_answer'] ?? ''))) {
            json_response(['error' => 'Please answer the quick question correctly.', 'captcha' => true], 422);
        }
        [$data, $err] = CategoryModules::$validator($in, Sites::localNow($site));
        if ($err !== null) {
            json_response(['error' => $err], 422);
        }
        $limit = (int)Entitlements::limit($site, $kind, 'per_month', 0);
        $used = (int)DB::value(
            "SELECT COUNT(*) FROM leads WHERE site_id = ? AND source = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')",
            [$site['id'], $kind]
        );
        if (!Entitlements::withinLimit($used, $limit)) {
            json_response(['error' => 'This form is closed for this month. Please call or message the business directly.'], 429);
        }
        $extra = array_diff_key($data, array_flip(['name', 'phone', 'email', 'notes']));
        DB::insert('leads', [
            'site_id' => $site['id'],
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'message' => $data['notes'] ?? '',
            'data' => jencode(['kind' => $kind] + $extra),
            'source' => $kind,
            'ip_hash' => ip_hash(),
        ]);
        Notify::siteOwner($site, 'lead', $title . ' from ' . $data['name'], 'Open your lead inbox for the details and to reply.', 'leads');
        json_response(['ok' => true, 'message' => $thanks]);
    }
}
