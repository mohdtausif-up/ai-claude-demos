<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Services\Auth;
use App\Services\LimitText;

final class HomeController
{
    public function home(): void
    {
        \App\Services\Referrals::capture();
        $categories = DB::all('SELECT name, `key` FROM categories WHERE is_active = 1 ORDER BY sort');
        $demo = DB::all("SELECT s.name, s.slug, s.tagline, c.name AS category FROM sites s JOIN categories c ON c.id = s.category_id
                          WHERE s.status = 'published' AND s.deleted_at IS NULL ORDER BY s.published_at DESC LIMIT 6");
        render('home', ['user' => Auth::user(), 'categories' => $categories, 'demo' => $demo, 'title' => 'BizPage — your business online in minutes'], 'layouts/marketing');
    }

    /** FR-PL1/PL2: matrix is built entirely from DB configuration — nothing hard-coded. */
    public function plans(): void
    {
        $plans = DB::all('SELECT * FROM plans WHERE is_public = 1 ORDER BY sort');
        $features = DB::all('SELECT * FROM features WHERE is_active = 1 ORDER BY kind DESC, sort');
        $cells = [];
        foreach (DB::all('SELECT * FROM plan_features') as $pf) {
            $cells[$pf['plan_id']][$pf['feature_id']] = $pf;
        }
        $matrix = [];
        foreach ($features as $f) {
            $labels = (array)jdecode($f['limit_labels']);
            $defaults = (array)jdecode($f['default_limits']);
            $row = ['name' => $f['name'], 'description' => $f['description'], 'kind' => $f['kind'], 'cells' => []];
            foreach ($plans as $p) {
                $pf = $cells[$p['id']][$f['id']] ?? null;
                $included = $f['is_core'] || ($pf && $pf['is_included']);
                $limits = array_replace($defaults, (array)jdecode($pf['limits'] ?? null));
                $row['cells'][$p['id']] = ['included' => (bool)$included, 'text' => $included ? LimitText::describe($limits, $labels) : ''];
            }
            $matrix[] = $row;
        }
        foreach ($plans as &$p) {
            $p['limits'] = (array)jdecode($p['limits']);
        }
        unset($p);
        // Usage-limit rows (FR-PL2) — pulled from plan + plan_feature limits.
        $usage = [
            ['Business sites per account', fn($p) => LimitText::value($p['limits']['sites'] ?? 0)],
            ['Storage', fn($p) => isset($p['limits']['storage_mb']) ? ((int)$p['limits']['storage_mb'] >= 1024 ? round($p['limits']['storage_mb'] / 1024, 1) . ' GB' : (int)$p['limits']['storage_mb'] . ' MB') : '—'],
            ['Premium templates & themes', fn($p) => !empty($p['limits']['premium_design']) ? '✓' : '—'],
            ['Change page link', fn($p) => empty($p['limits']['slug_change_days']) ? 'Anytime' : 'Once per ' . (int)$p['limits']['slug_change_days'] . ' days'],
        ];
        $featureLimit = function (string $fkey, string $lkey) use ($cells) {
            $f = DB::one('SELECT id, default_limits FROM features WHERE `key` = ?', [$fkey]);
            return function ($p) use ($f, $lkey, $cells) {
                if (!$f) {
                    return '—';
                }
                $pf = $cells[$p['id']][$f['id']] ?? null;
                if (!$pf || !$pf['is_included']) {
                    return '—';
                }
                $l = array_replace((array)jdecode($f['default_limits']), (array)jdecode($pf['limits']));
                return LimitText::value($l[$lkey] ?? null);
            };
        };
        foreach ([['Catalog items', 'catalog', 'items'], ['Gallery photos', 'gallery', 'images'], ['Active events', 'events', 'active'],
                  ['Locations', 'contact', 'locations'], ['Link buttons', 'links', 'links'], ['Analytics history (days)', 'analytics', 'days']] as [$label, $fk, $lk]) {
            $usage[] = [$label, $featureLimit($fk, $lk)];
        }
        render('plans', ['plans' => $plans, 'matrix' => $matrix, 'usage' => $usage, 'user' => Auth::user(), 'title' => 'Plans & pricing — BizPage'], 'layouts/marketing');
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $sites = DB::all("SELECT slug, updated_at FROM sites WHERE status = 'published' AND deleted_at IS NULL ORDER BY id LIMIT 50000");
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (['', 'plans'] as $p) {
            echo '<url><loc>' . e(app_url($p)) . "</loc></url>\n";
        }
        foreach ($sites as $s) {
            echo '<url><loc>' . e(app_url($s['slug'])) . '</loc><lastmod>' . e(substr($s['updated_at'], 0, 10)) . "</lastmod></url>\n";
        }
        echo '</urlset>';
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nDisallow: /dashboard\nDisallow: /admin\nDisallow: /api/\nDisallow: /preview/\nSitemap: " . app_url('sitemap.xml') . "\n";
    }

    public function legal(string $page): void
    {
        $pages = ['terms' => 'Terms of Service', 'privacy' => 'Privacy Policy', 'content' => 'Content Policy'];
        if (!isset($pages[$page])) {
            not_found();
        }
        render('legal', ['page' => $page, 'title' => $pages[$page], 'user' => Auth::user()], 'layouts/marketing');
    }
}
