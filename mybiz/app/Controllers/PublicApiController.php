<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Services\Analytics;
use App\Services\Captcha;
use App\Services\Entitlements;
use App\Services\Media;
use App\Services\Notify;
use App\Services\PageCache;
use App\Services\Profanity;
use App\Services\RateLimit;
use App\Services\Sites;
use App\Services\Visitor;

/** Anonymous visitor endpoints. No session; same-origin check instead of CSRF tokens; all rate limited. */
final class PublicApiController
{
    private const TARGETS = ['page' => null, 'catalog_item' => 'catalog_items', 'gallery_item' => 'gallery_items', 'event' => 'events', 'fanwall_post' => 'fanwall_posts'];

    public function review(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'reviews')) {
            json_response(['error' => 'Reviews are not available.'], 403);
        }
        $in = input();
        if (!empty($in['website'])) {
            json_response(['ok' => true, 'message' => 'Thanks! Your review will appear once approved.']); // honeypot: silently drop
        }
        if (!RateLimit::hit('review:' . ip_hash(), 5, 3600)) {
            json_response(['error' => 'Too many reviews from your network. Please try later.'], 429);
        }
        $rating = (int)($in['rating'] ?? 0);
        $comment = str_in($in, 'comment', 1000);
        [$visitor, $name, $verified] = $this->identify($in);
        if ($rating < 1 || $rating > 5 || mb_strlen($name) < 2) {
            json_response(['error' => 'Please choose a star rating and enter your name.'], 422);
        }
        if (DB::value('SELECT id FROM reviews WHERE site_id = ? AND visitor_id = ?', [$site['id'], $visitor['id']])) {
            json_response(['error' => 'You have already reviewed this business.'], 409);
        }
        // F8: one optional photo, re-encoded and charged to the owner's storage quota. Shown only once the review is approved.
        $mediaId = null;
        if (!empty($_FILES['photo']['name'])) {
            $owner = DB::one('SELECT * FROM users WHERE id = ?', [$site['user_id']]);
            [$m, $err] = Media::upload($owner, (int)$site['id'], $_FILES['photo'], 'Review photo');
            if ($err) {
                json_response(['error' => $err], 422);
            }
            $mediaId = (int)$m['id'];
        }
        $id = DB::insert('reviews', [
            'site_id' => $site['id'], 'visitor_id' => $visitor['id'], 'verified' => $verified ? 1 : 0,
            'author_name' => Profanity::clean($name), 'rating' => $rating, 'comment' => Profanity::clean($comment),
            'status' => 'pending', 'media_id' => $mediaId,
        ]);
        $this->autoFlag($site, 'review', $id, $name . ' ' . $comment);
        Notify::siteOwner($site, 'review', "New $rating★ review for {$site['name']}", "$name left a $rating-star review. Approve it to show it on your page.", 'reviews');
        \App\Services\Webhooks::emit($site, 'review.created', ['id' => $id, 'rating' => $rating, 'author_name' => Profanity::clean($name), 'comment' => Profanity::clean($comment), 'status' => 'pending']); // Phase 5 M15
        json_response(['ok' => true, 'message' => 'Thanks! Your review will appear once the business approves it.']);
    }

    public function react(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'likes')) {
            json_response(['error' => 'Likes are not available.'], 403);
        }
        if (!RateLimit::hit('react:' . ip_hash(), 60, 60)) {
            json_response(['error' => 'Slow down a little.'], 429);
        }
        $in = input();
        $type = (string)($in['target_type'] ?? 'page');
        $tid = $type === 'page' ? 0 : (int)($in['target_id'] ?? 0);
        if (!array_key_exists($type, self::TARGETS)) {
            json_response(['error' => 'Invalid target.'], 422);
        }
        if ($table = self::TARGETS[$type]) {
            if (!DB::value("SELECT id FROM `$table` WHERE id = ? AND site_id = ?", [$tid, $site['id']])) {
                json_response(['error' => 'Invalid target.'], 422);
            }
        }
        $visitor = Visitor::current();
        $where = [$site['id'], $type, $tid, $visitor['id']];
        $existing = DB::value("SELECT id FROM reactions WHERE site_id = ? AND target_type = ? AND target_id = ? AND visitor_id = ? AND type = 'like'", $where);
        if ($existing) {
            DB::delete('reactions', ['id' => $existing]);
        } else {
            DB::query("INSERT IGNORE INTO reactions (site_id, target_type, target_id, visitor_id, type) VALUES (?, ?, ?, ?, 'like')", $where);
        }
        $count = (int)DB::value('SELECT COUNT(*) FROM reactions WHERE site_id = ? AND target_type = ? AND target_id = ?', [$site['id'], $type, $tid]);
        PageCache::forgetSlug($site['slug']);
        json_response(['liked' => !$existing, 'count' => $count]);
    }

    public function track(string $slug): void
    {
        $site = $this->site($slug);
        if (!RateLimit::hit('track:' . ip_hash(), 120, 60)) {
            json_response(['ok' => false], 429);
        }
        $in = input();
        $type = (string)($in['type'] ?? '');
        $meta = [];
        $src = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($in['src'] ?? '')));
        if ($src !== '') {
            $meta['src'] = substr($src, 0, 30);
        }
        $ref = (string)($in['ref'] ?? '');
        if ($ref !== '' && ($host = parse_url($ref, PHP_URL_HOST)) && $host !== parse_url(app_url(), PHP_URL_HOST)) {
            $meta['src'] ??= substr(preg_replace('/^www\./', '', $host), 0, 60);
        }
        $camp = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($in['campaign'] ?? '')));
        if ($camp !== '') {
            $meta['campaign'] = substr($camp, 0, 40); // G16 UTM campaigns
        }
        if (isset($in['id'])) {
            $meta['id'] = (int)$in['id'];
        }
        Analytics::track((int)$site['id'], $type, $meta);
        json_response(['ok' => true]);
    }

    public function report(string $slug): void
    {
        $site = $this->site($slug);
        if (!RateLimit::hit('report:' . ip_hash(), 5, 86400)) {
            json_response(['error' => 'Too many reports. Please try later.'], 429);
        }
        $in = input();
        $reasons = ['scam', 'impersonation', 'offensive', 'spam', 'illegal', 'other'];
        $reason = (string)($in['reason'] ?? '');
        if (!in_array($reason, $reasons, true)) {
            json_response(['error' => 'Please choose a reason.'], 422);
        }
        DB::insert('reports', [
            'site_id' => $site['id'], 'target_type' => 'site', 'reason' => $reason,
            'details' => str_in($in, 'details', 2000), 'reporter' => 'visitor', 'ip_hash' => ip_hash(),
        ]);
        json_response(['ok' => true, 'message' => 'Thank you. Our team will review this page.']);
    }

    // ---------------------------------------------------------------- Phase 2 endpoints

    public function captcha(string $slug): void
    {
        $this->site($slug);
        json_response(Captcha::issue());
    }

    /** Signed-in visitor state for the (cached, cookie-free) page. */
    public function me(string $slug): void
    {
        $this->site($slug);
        $v = Visitor::current(false);
        json_response(Visitor::isVerified($v)
            ? ['signed_in' => true, 'name' => $v['display_name'], 'avatar' => $v['avatar_url']]
            : ['signed_in' => false]);
    }

    public function fanwall(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'fanwall')) {
            json_response(['error' => 'The fanwall is not available.'], 403);
        }
        $in = input();
        if (!empty($in['website'])) {
            json_response(['ok' => true, 'message' => 'Thanks! Your post will appear once approved.']);
        }
        if (!RateLimit::hit('fanwall:' . ip_hash(), 3, 3600)) {
            json_response(['error' => 'You are posting too fast. Please try later.'], 429);
        }
        $limit = (int)Entitlements::limit($site, 'fanwall', 'posts_per_month', 0);
        $used = (int)DB::value("SELECT COUNT(*) FROM fanwall_posts WHERE site_id = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
        if (!Entitlements::withinLimit($used, $limit)) {
            json_response(['error' => 'The wall is full for this month — please come back next month!'], 429);
        }
        [$visitor, $name, $verified] = $this->identify($in);
        $body = str_in($in, 'body', 1000);
        if (mb_strlen($name) < 2 || mb_strlen($body) < 2) {
            json_response(['error' => 'Please enter your name and a message.'], 422);
        }
        $mediaId = null;
        if (!empty($_FILES['photo']['name'])) {
            $owner = DB::one('SELECT * FROM users WHERE id = ?', [$site['user_id']]);
            [$m, $err] = Media::upload($owner, (int)$site['id'], $_FILES['photo'], 'Fan photo');
            if ($err) {
                json_response(['error' => $err], 422);
            }
            $mediaId = (int)$m['id'];
        }
        $id = DB::insert('fanwall_posts', [
            'site_id' => $site['id'], 'visitor_id' => $visitor['id'], 'author_name' => Profanity::clean($name),
            'body' => Profanity::clean($body), 'media_id' => $mediaId, 'verified' => $verified ? 1 : 0,
        ]);
        $this->autoFlag($site, 'fanwall_post', $id, $name . ' ' . $body);
        Notify::siteOwner($site, 'fanwall', 'New fanwall post awaiting approval', "$name posted on your wall: “" . mb_substr($body, 0, 120) . '”', 'fanwall');
        json_response(['ok' => true, 'message' => 'Thanks! Your post will appear once the business approves it.']);
    }

    public function lead(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'leads')) {
            json_response(['error' => 'This form is not available.'], 403);
        }
        $in = input();
        if (!empty($in['website'])) {
            json_response(['ok' => true, 'message' => 'Thank you! We will get back to you soon.']);
        }
        if (!RateLimit::hit('lead:' . ip_hash(), 5, 3600)) {
            json_response(['error' => 'Too many messages from your network. Please try later.'], 429);
        }
        if (!Captcha::verify((string)($in['captcha_token'] ?? ''), (string)($in['captcha_answer'] ?? ''))) {
            json_response(['error' => 'Please answer the quick question correctly.', 'captcha' => true], 422);
        }
        $name = str_in($in, 'name', 100);
        $email = str_in($in, 'email', 190);
        $phone = str_in($in, 'phone', 40);
        if (mb_strlen($name) < 2 || ($email === '' && $phone === '')) {
            json_response(['error' => 'Please enter your name and a phone number or email.'], 422);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['error' => 'Please enter a valid email.'], 422);
        }
        $limit = Entitlements::limit($site, 'leads', 'per_month', 0);
        $used = (int)DB::value("SELECT COUNT(*) FROM leads WHERE site_id = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
        if (!Entitlements::withinLimit($used, $limit)) {
            if (RateLimit::hit('lead-limit-notice:' . $site['id'] . ':' . gmdate('Y-m'), 1, 86400 * 31)) {
                Notify::siteOwner($site, 'limit', 'Your enquiry form reached its monthly limit',
                    "Your page received $used enquiries this month. Contact us to keep receiving enquiries online.", 'leads');
            }
            json_response(['error' => 'This business cannot receive more online enquiries right now — please call or message them directly.'], 429);
        }
        // Custom fields (Premium) — labels come from the owner's saved config, never from the request.
        $data = [];
        if (Entitlements::limit($site, 'leads', 'custom_fields', false)) {
            foreach (array_slice((array)(Sites::featureConfig($site, 'leads')['fields'] ?? []), 0, 8) as $i => $f) {
                $v = str_in($in, 'f' . $i, 300);
                if (!empty($f['required']) && $v === '') {
                    json_response(['error' => ($f['label'] ?? 'A field') . ' is required.'], 422);
                }
                if (($f['type'] ?? '') === 'select' && $v !== '' && !in_array($v, (array)($f['options'] ?? []), true)) {
                    json_response(['error' => ($f['label'] ?? 'A field') . ' has an invalid value.'], 422);
                }
                if ($v !== '') {
                    $data[(string)$f['label']] = $v;
                }
            }
        }
        $message = str_in($in, 'message', 3000);
        $leadId = DB::insert('leads', ['site_id' => $site['id'], 'name' => $name, 'email' => $email, 'phone' => $phone,
            'message' => $message, 'data' => $data ? jencode($data) : null, 'ip_hash' => ip_hash(),
            'source' => preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($in['src'] ?? 'form'))) ?: 'form']);
        $details = "From: $name" . ($phone ? "\nPhone: $phone" : '') . ($email ? "\nEmail: $email" : '');
        foreach ($data as $k => $v) {
            $details .= "\n$k: $v";
        }
        Notify::siteOwner($site, 'lead', "New enquiry for {$site['name']}", $details . ($message ? "\n\n$message" : ''), 'leads');
        \App\Services\Webhooks::emit($site, 'lead.created', ['id' => $leadId, 'name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $message, 'source' => 'form', 'data' => $data]); // Phase 5 M15
        json_response(['ok' => true, 'message' => 'Thank you! We will get back to you soon.']);
    }

    // ---------------------------------------------------------------- Phase 4 visitor endpoints

    /** V04: follow (double opt-in). */
    public function follow(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'followers')) {
            json_response(['error' => 'Following is not available.'], 403);
        }
        $in = input();
        if (!empty($in['website'])) {
            json_response(['ok' => true, 'message' => 'Almost done — check your inbox to confirm.']);
        }
        if (!RateLimit::hit('follow:' . ip_hash(), 5, 3600)) {
            json_response(['error' => 'Too many requests. Please try later.'], 429);
        }
        [$ok, $msg] = \App\Services\Followers::subscribe($site, (string)($in['email'] ?? ''), str_in($in, 'name', 100));
        json_response($ok ? ['ok' => true, 'message' => $msg] : ['error' => $msg], $ok ? 200 : 422);
    }

    /** V02: save / unsave a business (signed-in visitors). */
    public function save(string $slug): void
    {
        $site = $this->site($slug);
        $v = Visitor::current(false);
        if (!Visitor::isVerified($v)) {
            json_response(['error' => 'Sign in to save businesses.', 'login' => true], 401);
        }
        $exists = DB::value('SELECT 1 FROM visitor_saves WHERE visitor_id = ? AND site_id = ?', [$v['id'], $site['id']]);
        if ($exists) {
            DB::delete('visitor_saves', ['visitor_id' => $v['id'], 'site_id' => $site['id']]);
        } else {
            DB::query('INSERT IGNORE INTO visitor_saves (visitor_id, site_id) VALUES (?, ?)', [$v['id'], $site['id']]);
        }
        json_response(['saved' => !$exists]);
    }

    public function saved(string $slug): void
    {
        $site = $this->site($slug);
        $v = Visitor::current(false);
        json_response(['saved' => Visitor::isVerified($v) && (bool)DB::value('SELECT 1 FROM visitor_saves WHERE visitor_id = ? AND site_id = ?', [$v['id'], $site['id']])]);
    }

    public function vote(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'polls')) {
            json_response(['error' => 'Polls are not available.'], 403);
        }
        if (!RateLimit::hit('vote:' . ip_hash(), 30, 3600)) {
            json_response(['error' => 'Too many votes from your network.'], 429);
        }
        $in = input();
        [$r, $err] = \App\Services\Polls::vote($site, (int)($in['poll'] ?? 0), (int)($in['option'] ?? -1), (int)Visitor::current()['id']);
        json_response($err ? ['error' => $err] : $r, $err ? 422 : 200);
    }

    public function loyalty(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'loyalty')) {
            json_response(['error' => 'Not available.'], 403);
        }
        $v = Visitor::current();
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $c = \App\Services\Loyalty::card($site, (int)$v['id']);
            json_response(['stamps' => (int)$c['stamps'], 'rewards' => (int)$c['rewards_earned'], 'needed' => \App\Services\Loyalty::settings($site)['stamps']]);
        }
        if (!RateLimit::hit('stamp:' . ip_hash(), 10, 3600)) {
            json_response(['error' => 'Too many attempts. Please try later.'], 429);
        }
        [$state, $err] = \App\Services\Loyalty::stamp($site, (int)$v['id'], (string)(input()['pin'] ?? ''));
        json_response($err ? ['error' => $err] : $state + ['ok' => true], $err ? 422 : 200);
    }

    /** C23: reservation / appointment / stay request. */
    public function booking(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'booking')) {
            json_response(['error' => 'Online booking is not available.'], 403);
        }
        $in = input();
        if (!empty($in['website'])) {
            json_response(['ok' => true, 'message' => 'Request sent!']);
        }
        if (!RateLimit::hit('booking:' . ip_hash(), 5, 3600)) {
            json_response(['error' => 'Too many requests from your network. Please try later.'], 429);
        }
        if (!Captcha::verify((string)($in['captcha_token'] ?? ''), (string)($in['captcha_answer'] ?? ''))) {
            json_response(['error' => 'Please answer the quick question correctly.', 'captcha' => true], 422);
        }
        $name = str_in($in, 'name', 100);
        $phone = str_in($in, 'phone', 40);
        $email = str_in($in, 'email', 190);
        if (mb_strlen($name) < 2 || strlen(preg_replace('/\D+/', '', $phone)) < 6) {
            json_response(['error' => 'Please enter your name and a phone number.'], 422);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['error' => 'Please enter a valid email.'], 422);
        }
        $settings = \App\Services\Booking::settings($site);
        [$clean, $err] = \App\Services\Booking::validate($in, $settings, Sites::localNow($site));
        if ($err) {
            json_response(['error' => $err], 422);
        }
        $limit = Entitlements::limit($site, 'booking', 'per_month', 0);
        $used = (int)DB::value("SELECT COUNT(*) FROM reservations WHERE site_id = ? AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')", [$site['id']]);
        if (!Entitlements::withinLimit($used, $limit)) {
            json_response(['error' => 'Online booking is full right now — please call the business directly.'], 429);
        }
        $row = $clean + ['site_id' => $site['id'], 'name' => $name, 'phone' => $phone, 'email' => $email, 'message' => str_in($in, 'message', 1000), 'ip_hash' => ip_hash()];
        $bookingId = DB::insert('reservations', $row);
        Notify::siteOwner($site, 'lead', 'New booking request: ' . \App\Services\Booking::describe($row),
            "From $name ($phone" . ($email ? ", $email" : '') . ")" . ($row['message'] ? "\n\n" . $row['message'] : '') . "\n\nConfirm or decline it in your dashboard.", 'booking');
        $hookData = $row;
        unset($hookData['ip_hash']);
        \App\Services\Webhooks::emit($site, 'booking.created', ['id' => $bookingId] + $hookData); // Phase 5 M15
        json_response(['ok' => true, 'message' => 'Request sent! The business will confirm' . ($email ? ' by email' : '') . ' soon.']);
    }

    public function claim(string $slug): void
    {
        $site = $this->site($slug);
        if (!Entitlements::can($site, 'offers')) {
            json_response(['error' => 'Offers are not available.'], 403);
        }
        $id = (int)(input()['id'] ?? 0);
        $now = \App\Services\Sites::localNow($site)->format('Y-m-d H:i:s');
        $offer = DB::one("SELECT * FROM offers WHERE id = ? AND site_id = ? AND is_active = 1 AND code <> ''
                           AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at > ?)", [$id, $site['id'], $now, $now]);
        if (!$offer) {
            json_response(['error' => 'This offer has ended.'], 404);
        }
        // Count each visitor network once per offer per day.
        if (RateLimit::hit('claim:' . $offer['id'] . ':' . ip_hash(), 1, 86400)) {
            DB::query('UPDATE offers SET claims = claims + 1 WHERE id = ?', [$offer['id']]);
        }
        json_response(['code' => $offer['code'], 'claims' => (int)DB::value('SELECT claims FROM offers WHERE id = ?', [$offer['id']])]);
    }

    /** Signed-in visitors skip the captcha and get a verified badge; anonymous visitors must solve it. */
    private function identify(array $in): array
    {
        $visitor = Visitor::current();
        if (Visitor::isVerified($visitor)) {
            return [$visitor, $visitor['display_name'] ?: str_in($in, 'name', 100), true];
        }
        if (!Captcha::verify((string)($in['captcha_token'] ?? ''), (string)($in['captcha_answer'] ?? ''))) {
            json_response(['error' => 'Please answer the quick question correctly.', 'captcha' => true], 422);
        }
        return [$visitor, str_in($in, 'name', 100), false];
    }

    /** Content safety: profane submissions are masked and also raised to the admin moderation queue. */
    private function autoFlag(array $site, string $type, int $id, string $text): void
    {
        if (Profanity::contains($text)) {
            DB::insert('reports', ['site_id' => $site['id'], 'target_type' => $type, 'target_id' => $id,
                'reason' => 'profanity', 'details' => 'Auto-flagged by the profanity filter.', 'reporter' => 'system']);
        }
    }

    private function site(string $slug): array
    {
        $site = DB::one("SELECT * FROM sites WHERE slug = ? AND status = 'published' AND deleted_at IS NULL", [strtolower($slug)]);
        if (!$site) {
            json_response(['error' => 'Not found'], 404);
        }
        // Same-origin check: the platform host, or one of this site's own active custom domains (M12).
        $origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
        $oh = strtolower((string)parse_url($origin, PHP_URL_HOST));
        if ($origin !== '' && $oh !== parse_url(app_url(), PHP_URL_HOST)
            && !DB::value("SELECT 1 FROM domains WHERE hostname = ? AND site_id = ? AND status = 'active'", [$oh, $site['id']])) {
            json_response(['error' => 'Cross-site request rejected.'], 403);
        }
        return $site;
    }
}
