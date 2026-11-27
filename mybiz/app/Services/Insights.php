<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Weekly smart-insights email (G13): "Your page got 320 views, 41 calls; add 3 photos to rank higher". */
final class Insights
{
    /** Pure: percentage change with a friendly label. */
    public static function trend(int $now, int $before): string
    {
        if ($before === 0) {
            return $now > 0 ? 'new this week' : 'no change';
        }
        $p = (int)round(($now - $before) / $before * 100);
        return $p === 0 ? 'same as last week' : ($p > 0 ? "▲ $p% vs last week" : '▼ ' . abs($p) . '% vs last week');
    }

    public static function build(array $site): array
    {
        $q = fn(string $type, int $fromDays, int $toDays) => (int)DB::value(
            "SELECT COUNT(*) FROM analytics_events WHERE site_id = ? AND type = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL ? DAY AND created_at < UTC_TIMESTAMP() - INTERVAL ? DAY",
            [$site['id'], $type, $fromDays, $toDays]
        );
        $views = $q('view', 7, 0);
        $prevViews = $q('view', 14, 7);
        $actions = $q('call', 7, 0) + $q('whatsapp', 7, 0) + $q('directions', 7, 0);
        $prevActions = $q('call', 14, 7) + $q('whatsapp', 14, 7) + $q('directions', 14, 7);
        $leads = (int)DB::value('SELECT COUNT(*) FROM leads WHERE site_id = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY', [$site['id']]);
        $bookings = (int)DB::value('SELECT COUNT(*) FROM reservations WHERE site_id = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY', [$site['id']]);
        $reviews = (int)DB::value("SELECT COUNT(*) FROM reviews WHERE site_id = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY", [$site['id']]);
        $pending = (int)DB::value("SELECT COUNT(*) FROM reviews WHERE site_id = ? AND status = 'pending'", [$site['id']]);
        $src = DB::value("SELECT JSON_UNQUOTE(JSON_EXTRACT(meta, '$.src')) s FROM analytics_events WHERE site_id = ? AND type = 'view' AND created_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY
                           AND JSON_EXTRACT(meta, '$.src') IS NOT NULL GROUP BY s ORDER BY COUNT(*) DESC LIMIT 1", [$site['id']]);
        $tips = [];
        if ($pending) {
            $tips[] = "Approve $pending pending review" . ($pending > 1 ? 's' : '') . ' — reviews add stars to your Google result.';
        }
        foreach (SeoAudit::forSite($site)['checks'] as $c) {
            if (!$c['ok'] && count($tips) < 3) {
                $tips[] = $c['label'] . ' — ' . $c['hint'];
            }
        }
        $photos = (int)DB::value('SELECT COUNT(*) FROM gallery_items WHERE site_id = ? AND is_active = 1', [$site['id']]);
        if ($photos < 6 && count($tips) < 3) {
            $tips[] = 'Add ' . (6 - $photos) . ' more photo' . (6 - $photos > 1 ? 's' : '') . ' — pages with 6+ photos keep visitors longer.';
        }
        return compact('views', 'prevViews', 'actions', 'prevActions', 'leads', 'bookings', 'reviews', 'src', 'tips');
    }

    public static function text(array $site, array $d): string
    {
        $lines = [
            "Your week on BizPage — {$site['name']}",
            '',
            "👀 {$d['views']} page views (" . self::trend($d['views'], $d['prevViews']) . ')',
            "📞 {$d['actions']} taps on Call / WhatsApp / Directions (" . self::trend($d['actions'], $d['prevActions']) . ')',
        ];
        if ($d['leads'] || $d['bookings']) {
            $lines[] = "📨 {$d['leads']} enquiries · {$d['bookings']} booking requests";
        }
        if ($d['reviews']) {
            $lines[] = "⭐ {$d['reviews']} new review(s)";
        }
        if ($d['src']) {
            $lines[] = "🔗 Top source: {$d['src']}";
        }
        if ($d['tips']) {
            $lines[] = '';
            $lines[] = 'Ideas to grow this week:';
            foreach ($d['tips'] as $t) {
                $lines[] = "• $t";
            }
        }
        $lines[] = '';
        $lines[] = 'Open your dashboard: ' . app_url('/dashboard/sites/' . $site['id'] . '?tab=analytics');
        return implode("\n", $lines);
    }

    /** Cron: once per ISO week per published, entitled site. */
    public static function runWeekly(): array
    {
        $log = [];
        $week = gmdate('o-W');
        foreach (DB::all("SELECT s.*, u.email FROM sites s JOIN users u ON u.id = s.user_id WHERE s.status = 'published' AND s.deleted_at IS NULL AND u.deleted_at IS NULL") as $site) {
            if (!Entitlements::can($site, 'insights') || !RateLimit::hit("insights:{$site['id']}:$week", 1, 8 * 86400)) {
                continue;
            }
            $d = self::build($site);
            Mailer::send($site['email'], "Your week: {$d['views']} views, {$d['actions']} customer taps — {$site['name']}", self::text($site, $d));
            $log[] = "insights sent for {$site['slug']}";
        }
        return $log;
    }
}
