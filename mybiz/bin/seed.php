<?php
declare(strict_types=1);

/**
 * Idempotent seed: reference data (categories, templates, themes, features, plans) and the first super admin.
 * Existing rows are not overwritten for admin-managed fields (tier, limits, prices, active flags).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\DB;
use App\Services\FeatureRegistry;

$U = -1; // unlimited

// ---------------------------------------------------------------- categories (§4.6, §15.2)
$categories = [
    ['restaurant', 'Restaurant / Café / Bakery', 'Restaurant', ['catalog', 'hours', 'gallery', 'reviews', 'links', 'contact'],
        ['links', 'catalog', 'hours', 'gallery', 'events', 'reviews', 'contact'], ['catalog' => 'Menu'], 'modern',
        ['tagline' => 'Fresh food, made with love', 'description' => 'Tell visitors what makes your food special — your signature dishes, your story and why locals keep coming back.']],
    ['hotel', 'Hotel / Homestay / Resort', 'Hotel', ['catalog', 'gallery', 'contact', 'reviews', 'links'],
        ['catalog', 'gallery', 'links', 'reviews', 'hours', 'events', 'contact'], ['catalog' => 'Rooms', 'hours' => 'Reception hours'], 'classic',
        ['tagline' => 'Your home away from home', 'description' => 'Describe your rooms, the neighbourhood and what guests love most about staying with you.']],
    ['sports', 'Sports Team / Club', 'SportsTeam', ['events', 'gallery', 'links', 'contact'],
        ['events', 'gallery', 'catalog', 'links', 'reviews', 'hours', 'contact'], ['events' => 'Fixtures & Results', 'catalog' => 'Membership & Merch', 'gallery' => 'Match Gallery'], 'bold',
        ['tagline' => 'One team. One dream.', 'description' => 'Share your club history, achievements and how fans and new players can get involved.']],
    ['store', 'General / Grocery Store', 'Store', ['catalog', 'hours', 'contact', 'links'],
        ['catalog', 'hours', 'links', 'gallery', 'reviews', 'events', 'contact'], ['catalog' => 'Products'], 'classic',
        ['tagline' => 'Everything you need, close to home', 'description' => 'Tell customers what you stock, your delivery options and how to order.']],
    ['flowers', 'Flower Shop', 'Florist', ['catalog', 'gallery', 'contact', 'hours'],
        ['catalog', 'gallery', 'hours', 'links', 'reviews', 'events', 'contact'], ['catalog' => 'Bouquets & Occasions'], 'modern',
        ['tagline' => 'Fresh flowers for every occasion', 'description' => 'Birthdays, weddings, anniversaries — describe your arrangements and same-day delivery.']],
    ['salon', 'Salon / Spa / Clinic', 'BeautySalon', ['catalog', 'hours', 'gallery', 'reviews', 'contact'],
        ['catalog', 'hours', 'gallery', 'reviews', 'links', 'events', 'contact'], ['catalog' => 'Services'], 'modern',
        ['tagline' => 'Look good, feel great', 'description' => 'List your services, your team\'s expertise and how to book an appointment.']],
    ['gym', 'Gym / Yoga / Coaching', 'ExerciseGym', ['catalog', 'hours', 'events', 'gallery', 'contact'],
        ['catalog', 'hours', 'events', 'gallery', 'reviews', 'links', 'contact'], ['catalog' => 'Classes & Memberships', 'events' => 'Batches & Events'], 'bold',
        ['tagline' => 'Stronger every day', 'description' => 'Describe your classes, trainers and membership options. Invite visitors for a free trial.']],
    ['freelancer', 'Photographer / Freelancer / Real Estate', 'ProfessionalService', ['gallery', 'catalog', 'reviews', 'links', 'contact'],
        ['gallery', 'catalog', 'reviews', 'links', 'events', 'hours', 'contact'], ['catalog' => 'Packages', 'gallery' => 'Portfolio'], 'classic',
        ['tagline' => 'Quality work, delivered with care', 'description' => 'Showcase your best work, your packages and how clients can reach you.']],
    ['community', 'Temple / NGO / Community', 'NGO', ['events', 'catalog', 'gallery', 'contact', 'hours'],
        ['blog', 'events', 'catalog', 'payments', 'leads', 'gallery', 'sponsors', 'hours', 'faq', 'contact'], ['catalog' => 'Programmes & Services', 'events' => 'Events & Festivals'], 'elegant',
        ['tagline' => 'Serving our community together', 'description' => 'Share your mission, timings, upcoming events and how people can volunteer or donate.']],
    ['other', 'Other business', 'LocalBusiness', ['catalog', 'hours', 'gallery', 'contact'],
        ['links', 'catalog', 'hours', 'gallery', 'events', 'reviews', 'contact'], [], 'classic',
        ['tagline' => '', 'description' => '']],
];
foreach ($categories as $i => [$key, $name, $schema, $defaults, $order, $labels, $tpl, $starter]) {
    if (!DB::value('SELECT id FROM categories WHERE `key` = ?', [$key])) {
        DB::insert('categories', [
            'key' => $key, 'name' => $name, 'schema_org_type' => $schema,
            'default_features' => jencode($defaults), 'default_order' => jencode($order),
            'labels' => jencode((object)$labels), 'starter' => jencode($starter),
            'recommended_template' => $tpl, 'sort' => $i + 1,
        ]);
    }
}

// ---------------------------------------------------------------- category packs v1 (Phase 3)
$packs = require APP_PATH . '/Data/category_packs.php';
foreach (DB::all('SELECT * FROM categories') as $cat) {
    $pack = $packs[$cat['key']] ?? null;
    $upd = [];
    if ($pack && $cat['config'] === null) {
        $upd['config'] = jencode($pack);
    }
    // Merge labels for new feature keys without overwriting admin edits.
    $labels = (array)jdecode($cat['labels']);
    foreach (($pack['labels'] ?? []) as $k => $v) {
        $labels[$k] ??= $v;
    }
    $upd['labels'] = jencode((object)$labels);
    // Append newly added section features to the default order (pack order first when the pack defines it).
    $order = (array)jdecode($cat['default_order']);
    foreach (($pack['order'] ?? []) as $k) {
        if (!in_array($k, $order, true)) {
            $order[] = $k;
        }
    }
    $upd['default_order'] = jencode(array_values($order));
    DB::update('categories', $upd, ['id' => $cat['id']]);
}

// ---------------------------------------------------------------- templates (§17.4) — 3 in Ph1, 8 from Ph3
$design = require APP_PATH . '/Data/design.php';
foreach ($design['templates'] as $i => [$key, $name, $desc, $cfg, $tier]) {
    if (!DB::value('SELECT id FROM templates WHERE `key` = ?', [$key])) {
        DB::insert('templates', ['key' => $key, 'name' => $name, 'description' => $desc, 'config' => jencode($cfg), 'tier' => $tier, 'sort' => $i + 1]);
    }
}

// ---------------------------------------------------------------- themes (CSS custom properties; AA-contrast checked in tests)
foreach ($design['themes'] as $i => [$key, $name, $tier, $tokens]) {
    if (!DB::value('SELECT id FROM themes WHERE `key` = ?', [$key])) {
        DB::insert('themes', ['key' => $key, 'name' => $name, 'tier' => $tier, 'tokens' => jencode($tokens), 'sort' => $i + 1]);
    }
}

// ---------------------------------------------------------------- features (from app/Features/*/feature.json)
foreach (FeatureRegistry::rebuild() as $key => $d) { // rebuild: pick up feature.json edits and new folders
    $row = [
        'name' => $d['name'], 'icon' => $d['icon'] ?? '', 'description' => $d['description'] ?? '',
        'kind' => $d['kind'] ?? 'section', 'is_core' => !empty($d['is_core']) ? 1 : 0,
        'limit_labels' => jencode((object)($d['limit_labels'] ?? [])), 'sort' => $d['sort'] ?? 100,
        // Category applicability (NULL = all categories). Phase 6 category modules rely on this.
        'categories' => isset($d['categories']) ? jencode($d['categories']) : null,
    ];
    if (DB::value('SELECT id FROM features WHERE `key` = ?', [$key])) {
        DB::update('features', $row, ['key' => $key]); // metadata only; tier/limits/active stay admin-managed
    } else {
        DB::insert('features', $row + [
            'key' => $key, 'default_tier' => $d['default_tier'] ?? 'free',
            'default_limits' => jencode((object)($d['default_limits'] ?? [])),
        ]);
    }
}

// ---------------------------------------------------------------- plans (§4.9 / §18 proposal)
$plans = [
    'free' => ['Free', 'Everything you need to get online', 0, 0, 0, 1, 0,
        ['sites' => 1, 'storage_mb' => 50, 'slug_change_days' => 30, 'premium_design' => false]],
    'premium' => ['Premium', 'Grow with more content, insights and your own brand', 9, 90, 14, 0, 1,
        ['sites' => 5, 'storage_mb' => 2048, 'slug_change_days' => 0, 'premium_design' => true]],
    'business' => ['Business', 'For agencies and multi-branch businesses', 29, 290, 14, 0, 0,
        ['sites' => 25, 'storage_mb' => 20480, 'slug_change_days' => 0, 'premium_design' => true]],
];
$planFeatureLimits = [
    'free' => [
        'catalog' => ['items' => 10, 'categories' => 3], 'gallery' => ['images' => 6, 'albums' => false],
        'events' => ['active' => 3, 'archive' => false], 'contact' => ['locations' => 1], 'hours' => ['special_days' => false],
        'links' => ['links' => 3], 'reviews' => ['reply' => false], 'likes' => [], 'social' => [], 'hero' => [],
        'analytics' => ['days' => 7, 'clicks' => false],
    ],
    'premium' => [
        'catalog' => ['items' => 500, 'categories' => $U], 'gallery' => ['images' => 100, 'albums' => true],
        'events' => ['active' => $U, 'archive' => true], 'contact' => ['locations' => 5], 'hours' => ['special_days' => true],
        'links' => ['links' => 20], 'reviews' => ['reply' => true], 'likes' => [], 'social' => [], 'hero' => [],
        'analytics' => ['days' => 365, 'clicks' => true], 'remove_branding' => [], 'seo_tools' => [], 'custom_colors' => [],
    ],
    'business' => [
        'catalog' => ['items' => 5000, 'categories' => $U], 'gallery' => ['images' => 500, 'albums' => true],
        'events' => ['active' => $U, 'archive' => true], 'contact' => ['locations' => 25], 'hours' => ['special_days' => true],
        'links' => ['links' => 50], 'reviews' => ['reply' => true], 'likes' => [], 'social' => [], 'hero' => [],
        'analytics' => ['days' => 365, 'clicks' => true], 'remove_branding' => [], 'seo_tools' => [], 'custom_colors' => [],
    ],
];
// Phase 2 modules (§15.1 / §18).
$planFeatureLimits['free'] += [
    'offers' => ['offers' => 1], 'faq' => ['items' => 10], 'announcement' => ['items' => 3], 'whatsapp_order' => [],
    'leads' => ['per_month' => 20, 'custom_fields' => false, 'export' => false],
];
$planFeatureLimits['premium'] += [
    'offers' => ['offers' => $U], 'faq' => ['items' => $U], 'announcement' => ['items' => $U], 'whatsapp_order' => [],
    'leads' => ['per_month' => 500, 'custom_fields' => true, 'export' => true], 'fanwall' => ['posts_per_month' => 200], 'qr_branded' => [],
];
$planFeatureLimits['business'] += [
    'offers' => ['offers' => $U], 'faq' => ['items' => $U], 'announcement' => ['items' => $U], 'whatsapp_order' => [],
    'leads' => ['per_month' => $U, 'custom_fields' => true, 'export' => true], 'fanwall' => ['posts_per_month' => $U], 'qr_branded' => [],
];
// Phase 3 modules & pro tools (§15 tiers: F(limit)/P).
$planFeatureLimits['free'] += [
    'team' => ['members' => 5], 'downloads' => ['files' => 1], 'countdown' => ['items' => 1], 'delivery' => [],
];
foreach (['premium' => 500, 'business' => $U] as $p => $bookings) {
    $planFeatureLimits[$p] += [
        'team' => ['members' => $U], 'downloads' => ['files' => $U], 'countdown' => ['items' => $U], 'delivery' => [],
        'video' => ['videos' => $p === 'premium' ? 10 : $U], 'pricing_plans' => ['plans' => $U], 'testimonials' => ['items' => 12],
        'social_feed' => ['posts' => $p === 'premium' ? 6 : 24], 'booking' => ['per_month' => $bookings], 'live_status' => [],
        'scheduler' => [], 'tracking_tags' => [], 'share_cards' => [], 'csv_import' => [], 'duplicate_site' => [],
        'revisions' => ['keep' => $p === 'premium' ? 10 : 30], 'style_customizer' => [], 'crm' => [],
    ];
    $planFeatureLimits[$p]['analytics'] = ['days' => 365, 'clicks' => true, 'export' => true];
}
// Phase 4 (§18): Business tier gets domains, agency view, embeds; staff seats Premium 1 / Business 10.
$planFeatureLimits['premium'] += [
    'staff' => ['seats' => 1], 'multilang' => ['languages' => 1], 'pwa' => [], 'followers' => ['emails_per_month' => 1000], 'insights' => [], 'utm' => [],
    'blog' => ['posts' => $U], 'sponsors' => ['sponsors' => 20], 'loyalty' => [], 'polls' => ['polls' => 3], 'payments' => [],
];
$planFeatureLimits['business'] += [
    'staff' => ['seats' => 10], 'multilang' => ['languages' => 5], 'pwa' => [], 'followers' => ['emails_per_month' => 10000], 'insights' => [], 'utm' => [],
    'blog' => ['posts' => $U], 'sponsors' => ['sponsors' => $U], 'loyalty' => [], 'polls' => ['polls' => $U], 'payments' => [],
    'custom_domain' => ['domains' => 3], 'agency' => [], 'embed_block' => ['embeds' => 10],
];
// Phase 5 (PRD §16): API & webhooks, AI assistant (credits), social auto-post, A/B tests, referrals, push, sponsored slots, orders, marketplace.
$planFeatureLimits['premium'] += [
    'ai_assistant' => ['credits_per_month' => 50], 'order_requests' => ['per_month' => 200], 'web_push' => ['daily_sends' => 1],
];
$planFeatureLimits['business'] += [
    'api_access' => [], 'ai_assistant' => ['credits_per_month' => 500], 'social_autopost' => ['posts_per_day' => 10],
    'ab_test' => [], 'visitor_referrals' => [], 'web_push' => ['daily_sends' => 20], 'sponsored_listing' => [],
    'order_requests' => ['per_month' => $U],
];
// Phase 6 (WS2–WS4): awards/press, category modules A and B.
$planFeatureLimits['free'] += [
    'trial_booking' => ['per_month' => 20], 'volunteer_signup' => ['per_month' => 20], 'health_badges' => [], 'donation' => [],
    'check_in' => ['entries' => 1], 'amenities' => ['items' => 8], 'ota_links' => ['links' => 2], 'nearby' => ['items' => 5],
    'merch' => [], 'product_search' => [], 'whatsapp_list' => [], 'occasions' => [],
];
$planFeatureLimits['premium'] += [
    'awards' => ['awards' => 20, 'press' => 20],
    'before_after' => ['items' => 6], 'batches' => ['items' => 10], 'property_listings' => ['listings' => 20],
    'case_study' => ['case_studies' => 10], 'trial_booking' => ['per_month' => 200], 'volunteer_signup' => ['per_month' => 200],
    'health_badges' => [], 'donation' => [],
    'happy_hour' => ['windows' => 3], 'combo' => ['combos' => 20], 'qr_table_menu' => ['tables' => 30],
    'league_table' => ['rows' => 200], 'airport_pickup' => ['per_month' => 50], 'bouquet_request' => ['per_month' => 50],
    'season_archive' => [], 'occasions' => [],
];
$planFeatureLimits['business'] += [
    'awards' => ['awards' => $U, 'press' => $U],
    'before_after' => ['items' => $U], 'batches' => ['items' => $U], 'property_listings' => ['listings' => $U],
    'case_study' => ['case_studies' => $U], 'trial_booking' => ['per_month' => $U], 'volunteer_signup' => ['per_month' => $U],
    'health_badges' => [], 'donation' => [],
    'happy_hour' => ['windows' => $U], 'combo' => ['combos' => $U], 'qr_table_menu' => ['tables' => $U],
    'league_table' => ['rows' => $U], 'airport_pickup' => ['per_month' => $U], 'bouquet_request' => ['per_month' => $U],
    'season_archive' => [], 'occasions' => [],
];
$sort = 0;
foreach ($plans as $key => [$name, $tagline, $pm, $py, $trial, $isDefault, $hl, $limits]) {
    $sort++;
    $planId = DB::value('SELECT id FROM plans WHERE `key` = ?', [$key]);
    if (!$planId) {
        $planId = DB::insert('plans', [
            'key' => $key, 'name' => $name, 'tagline' => $tagline, 'price_monthly' => $pm, 'price_yearly' => $py,
            'trial_days' => $trial, 'is_default' => $isDefault, 'is_highlighted' => $hl, 'limits' => jencode($limits), 'sort' => $sort,
        ]);
    }
    // Add plan_features rows for features that have none yet (new modules) — never overwrites admin edits.
    foreach (DB::all('SELECT id, `key`, default_tier, default_limits FROM features') as $f) {
        if (DB::value('SELECT 1 FROM plan_features WHERE plan_id = ? AND feature_id = ?', [$planId, $f['id']])) {
            continue;
        }
        $map = $planFeatureLimits[$key];
        if (array_key_exists($f['key'], $map)) {
            DB::insert('plan_features', ['plan_id' => $planId, 'feature_id' => $f['id'], 'is_included' => 1, 'limits' => jencode((object)$map[$f['key']])]);
        } else {
            $rank = ['free' => 0, 'premium' => 1, 'business' => 2];
            $included = ($rank[$f['default_tier']] ?? 0) <= ($rank[$key] ?? 0);
            DB::insert('plan_features', ['plan_id' => $planId, 'feature_id' => $f['id'], 'is_included' => $included ? 1 : 0, 'limits' => $f['default_limits']]);
        }
    }
}

// Add newly introduced limit keys to existing plan rows (never overwrites existing values).
foreach ($planFeatureLimits as $planKey => $map) {
    foreach ($map as $fkey => $limits) {
        $row = DB::one('SELECT pf.plan_id, pf.feature_id, pf.limits, f.default_limits FROM plan_features pf JOIN plans p ON p.id = pf.plan_id JOIN features f ON f.id = pf.feature_id
                         WHERE p.`key` = ? AND f.`key` = ?', [$planKey, $fkey]);
        if (!$row) {
            continue;
        }
        $cur = (array)jdecode($row['limits']);
        // A row still at the feature's default was never tuned by an admin, so the plan's intended limits replace it.
        // Any other stored value is an admin edit and is kept (only missing keys are added).
        $untouched = $cur == (array)jdecode($row['default_limits']);
        $merged = $untouched && $limits ? $limits : $cur + $limits;
        if ($merged != $cur) {
            DB::update('plan_features', ['limits' => jencode((object)$merged)], ['plan_id' => $row['plan_id'], 'feature_id' => $row['feature_id']]);
        }
    }
}

// ---------------------------------------------------------------- settings
$defaults = ['reserved_slugs' => [], 'maintenance' => false];
foreach ($defaults as $k => $v) {
    DB::query('INSERT IGNORE INTO settings (`key`, value) VALUES (?, ?)', [$k, jencode($v)]);
}

// ---------------------------------------------------------------- Phase 2: flags & launch coupon
if (DB::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'feature_flags'")) {
    DB::query("INSERT IGNORE INTO feature_flags (`key`, description, mode) VALUES
        ('online_payments', 'Self-serve checkout on the billing page', 'all')");
    $premiumId = DB::value("SELECT id FROM plans WHERE `key` = 'premium'");
    DB::query("INSERT IGNORE INTO coupons (code, type, value, plan_id, note) VALUES ('LAUNCH30', 'trial', 30, ?, '30-day Premium launch trial')", [$premiumId]);
}

// ---------------------------------------------------------------- Phase 4: starter help-centre articles (A13)
if (DB::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'help_articles'")
    && !DB::value('SELECT COUNT(*) FROM help_articles')) {
    $articles = [
        ['create-your-page', 'Getting started', 'Create your page in 10 minutes', "Sign in with Google, then follow the 6-step wizard.\n\n- Pick a name and your page link\n- Choose your business category — it sets up the right sections\n- Pick a layout and colours (you can change them anytime)\n\n## Next steps\nAdd your logo and cover photo in **Design**, your products or menu, and your opening hours. When you're happy, press **Publish**."],
        ['share-your-page', 'Getting started', 'Share your page on WhatsApp, Instagram and print', "Open **Share & QR** in the editor.\n\n- Copy your link into your Instagram bio\n- Download the QR poster or table tent and print it\n- Send the review-request link to happy customers"],
        ['custom-domain', 'Business plan', 'Connect your own domain', "Open the **Custom domain** tab and enter a domain like www.mycafe.com.\n\nAt your domain provider, add the CNAME record shown. Verification usually takes a few minutes but can take up to 24 hours. Your SSL certificate is issued automatically."],
        ['team-accounts', 'Premium & Business', 'Invite staff to help manage your page', "Open **Team accounts** and invite people by email.\n\n- **Editor** — edit content and design, publish\n- **Moderator** — reviews, fan posts, enquiries and bookings\n- **Viewer** — read-only\n\nOnly the owner can change billing, the page link, or delete the site."],
        ['downgrade', 'Billing', 'What happens if I downgrade?', 'Nothing is ever deleted. Your page shows what your new plan includes (for example the first 10 catalog items), and everything comes back when you upgrade again.'],
        ['stamp-card', 'Premium & Business', 'Run a digital stamp card', "Turn on the **Stamp card** section. Each day your dashboard shows a 4-digit code — tell it to customers at the counter. They type it on your page to collect a stamp; when the card is full they show the screen to claim the reward."],
    ];
    foreach ($articles as $i => [$slug, $cat, $title, $body]) {
        DB::insert('help_articles', ['slug' => $slug, 'category' => $cat, 'title' => $title, 'body' => $body, 'sort' => $i]);
    }
}

// ---------------------------------------------------------------- first super admin
if (!DB::value('SELECT COUNT(*) FROM admins')) {
    $email = env('ADMIN_EMAIL');
    $pass = env('ADMIN_PASSWORD');
    if ($email && $pass) {
        DB::insert('admins', ['email' => strtolower($email), 'name' => 'Super Admin', 'password_hash' => password_hash($pass, PASSWORD_ARGON2ID), 'role' => 'super']);
        echo "Created super admin $email\n";
    } else {
        echo "No admin exists. Create one with: php bin/create-admin.php <email> <password>\n";
    }
}

echo "Seed complete.\n";
