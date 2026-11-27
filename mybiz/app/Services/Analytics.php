<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Privacy-friendly analytics: hashed IP/UA only (G03 basic / G04 advanced). */
final class Analytics
{
    public const TYPES = ['view', 'call', 'whatsapp', 'directions', 'link', 'share', 'email'];

    public static function track(int $siteId, string $type, array $meta = []): void
    {
        if (!in_array($type, self::TYPES, true)) {
            return;
        }
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if (preg_match('/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|preview/i', $ua)) {
            return; // link-preview fetchers and crawlers are not visits
        }
        $meta['device'] = preg_match('/Mobile|Android|iPhone/i', $ua) ? 'mobile' : 'desktop';
        DB::insert('analytics_events', [
            'site_id' => $siteId,
            'type' => $type,
            'meta' => jencode($meta),
            'ip_hash' => ip_hash(),
            'ua_hash' => hash('sha256', $ua),
        ]);
    }

    public static function summary(int $siteId, int $days): array
    {
        $from = gmdate('Y-m-d 00:00:00', time() - ($days - 1) * 86400);
        $totals = DB::one(
            "SELECT SUM(type = 'view') AS views, COUNT(DISTINCT CASE WHEN type = 'view' THEN ip_hash END) AS uniques
               FROM analytics_events WHERE site_id = ? AND created_at >= ?",
            [$siteId, $from]
        );
        $clicks = [];
        foreach (DB::all("SELECT type, COUNT(*) c FROM analytics_events WHERE site_id = ? AND created_at >= ? AND type <> 'view' GROUP BY type", [$siteId, $from]) as $r) {
            $clicks[$r['type']] = (int)$r['c'];
        }
        $daily = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $daily[gmdate('Y-m-d', time() - $i * 86400)] = 0;
        }
        foreach (DB::all("SELECT DATE(created_at) d, COUNT(*) c FROM analytics_events WHERE site_id = ? AND type = 'view' AND created_at >= ? GROUP BY DATE(created_at)", [$siteId, $from]) as $r) {
            $daily[$r['d']] = (int)$r['c'];
        }
        $sources = DB::all(
            "SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta, '$.src')), 'direct') src, COUNT(*) c
               FROM analytics_events WHERE site_id = ? AND type = 'view' AND created_at >= ? GROUP BY src ORDER BY c DESC LIMIT 8",
            [$siteId, $from]
        );
        $devices = DB::all(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(meta, '$.device')) device, COUNT(*) c
               FROM analytics_events WHERE site_id = ? AND type = 'view' AND created_at >= ? GROUP BY device",
            [$siteId, $from]
        );
        return [
            'views' => (int)($totals['views'] ?? 0),
            'uniques' => (int)($totals['uniques'] ?? 0),
            'clicks' => $clicks,
            'daily' => $daily,
            'sources' => $sources,
            'devices' => $devices,
            'campaigns' => DB::readAll(
                "SELECT JSON_UNQUOTE(JSON_EXTRACT(meta, '$.campaign')) campaign, SUM(type = 'view') views,
                        SUM(type IN ('call','whatsapp','directions')) actions
                   FROM analytics_events WHERE site_id = ? AND created_at >= ? AND JSON_EXTRACT(meta, '$.campaign') IS NOT NULL
                  GROUP BY campaign ORDER BY views DESC LIMIT 10",
                [$siteId, $from]
            ),
        ];
    }

    /** Advanced analytics (G04): views by weekday × hour in the site's time zone. @return int[7][24] (0 = Monday) */
    public static function heatmap(int $siteId, int $days, string $tz): array
    {
        $grid = array_fill(0, 7, array_fill(0, 24, 0));
        $offset = (new \DateTimeImmutable('now', new \DateTimeZone($tz ?: 'UTC')))->format('P');
        $rows = DB::all(
            "SELECT WEEKDAY(CONVERT_TZ(created_at, '+00:00', ?)) d, HOUR(CONVERT_TZ(created_at, '+00:00', ?)) h, COUNT(*) c
               FROM analytics_events WHERE site_id = ? AND type = 'view' AND created_at >= UTC_TIMESTAMP() - INTERVAL ? DAY GROUP BY d, h",
            [$offset, $offset, $siteId, $days]
        );
        foreach ($rows as $r) {
            $grid[(int)$r['d']][(int)$r['h']] = (int)$r['c'];
        }
        return $grid;
    }

    /** Top clicked link buttons / downloads. */
    public static function topLinks(int $siteId, int $days): array
    {
        return DB::all(
            "SELECT l.label, COUNT(*) c FROM analytics_events a JOIN links l ON l.id = JSON_EXTRACT(a.meta, '$.id') AND l.site_id = a.site_id
              WHERE a.site_id = ? AND a.type = 'link' AND a.created_at >= UTC_TIMESTAMP() - INTERVAL ? DAY GROUP BY l.id ORDER BY c DESC LIMIT 10",
            [$siteId, $days]
        );
    }

    /** Monthly views for the last N months (12-month history). */
    public static function monthly(int $siteId, int $months = 12): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $out[gmdate('Y-m', strtotime("first day of -$i month"))] = 0;
        }
        foreach (DB::all("SELECT DATE_FORMAT(created_at, '%Y-%m') m, COUNT(*) c FROM analytics_events WHERE site_id = ? AND type = 'view'
                           AND created_at >= DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL ? MONTH, '%Y-%m-01') GROUP BY m", [$siteId, $months - 1]) as $r) {
            if (isset($out[$r['m']])) {
                $out[$r['m']] = (int)$r['c'];
            }
        }
        return $out;
    }

    /** Daily CSV export: date, views, uniques and each action type. */
    public static function exportCsv(int $siteId, int $days): string
    {
        $rows = DB::all(
            "SELECT DATE(created_at) d, SUM(type = 'view') views, COUNT(DISTINCT CASE WHEN type = 'view' THEN ip_hash END) uniques,
                    SUM(type = 'call') calls, SUM(type = 'whatsapp') whatsapp, SUM(type = 'directions') directions,
                    SUM(type = 'link') links, SUM(type = 'share') shares, SUM(type = 'email') emails
               FROM analytics_events WHERE site_id = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL ? DAY GROUP BY d ORDER BY d",
            [$siteId, $days]
        );
        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['date', 'views', 'unique_visitors', 'calls', 'whatsapp', 'directions', 'link_clicks', 'shares', 'emails'], ',', '"', '\\');
        foreach ($rows as $r) {
            fputcsv($fh, array_values($r), ',', '"', '\\');
        }
        rewind($fh);
        return (string)stream_get_contents($fh);
    }

    public static function views(int $siteId, int $days = 30): int
    {
        return (int)DB::value(
            "SELECT COUNT(*) FROM analytics_events WHERE site_id = ? AND type = 'view' AND created_at >= UTC_TIMESTAMP() - INTERVAL ? DAY",
            [$siteId, $days]
        );
    }
}
