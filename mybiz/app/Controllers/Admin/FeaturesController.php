<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\PageCache;

/** Feature registry (FR-S4). New feature code ships as app/Features/{key}; metadata and tiering are managed here. */
final class FeaturesController extends Base
{
    protected string $area = 'features';

    public function index(): void
    {
        $this->admin();
        $this->view('features', [
            'title' => 'Feature registry',
            'features' => DB::all('SELECT * FROM features ORDER BY kind DESC, sort'),
            'categories' => DB::all('SELECT `key`, name FROM categories ORDER BY sort'),
            'usage' => array_column(DB::all('SELECT feature_id, COUNT(*) n FROM feature_overrides GROUP BY feature_id'), 'n', 'feature_id'),
        ]);
    }

    public function update(string $id): void
    {
        // POST /admin/features/new is matched here first (index.php registers /{id} before the Phase 6 routes).
        if ($id === 'new') {
            $this->create();
        }
        $admin = $this->admin(true);
        $f = DB::one('SELECT * FROM features WHERE id = ?', [(int)$id]) ?? not_found();
        $limits = $this->json((string)($_POST['default_limits'] ?? '{}'), 'default limits', []);
        $cats = array_values(array_filter((array)($_POST['categories'] ?? []), 'is_string'));
        $data = [
            'name' => mb_substr(trim((string)($_POST['name'] ?? $f['name'])), 0, 100),
            'description' => mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255),
            'default_tier' => in_array($_POST['default_tier'] ?? '', ['free', 'premium', 'business'], true) ? $_POST['default_tier'] : $f['default_tier'],
            'default_limits' => jencode((object)$limits),
            'is_active' => $f['is_core'] ? 1 : (!empty($_POST['is_active']) ? 1 : 0),
            'categories' => $cats ? jencode($cats) : null,
        ];
        DB::update('features', $data, ['id' => $f['id']]);
        PageCache::flushAll();
        Audit::admin($admin, 'feature.update', 'feature', (int)$f['id'], ['before' => array_intersect_key($f, $data), 'after' => $data]);
        $this->done("Feature “{$data['name']}” updated.", '/admin/features#f' . $f['id']);
    }

    /** FR-S4: create a capability feature (metadata + folder). Super Admin only. */
    public function newForm(): void
    {
        $admin = $this->admin();
        if (($admin['role'] ?? '') !== 'super') {
            abort(403, 'Only a Super Admin can create features.');
        }
        $this->view('feature_new', ['title' => 'New feature', 'tiers' => \App\Services\FeatureCatalog::TIERS, 'old' => []]);
    }

    public function create(): void
    {
        $admin = $this->admin(true);
        if (($admin['role'] ?? '') !== 'super') {
            abort(403, 'Only a Super Admin can create features.');
        }
        $in = [
            'key' => (string)($_POST['key'] ?? ''), 'name' => (string)($_POST['name'] ?? ''),
            'description' => (string)($_POST['description'] ?? ''), 'icon' => (string)($_POST['icon'] ?? ''),
            'default_tier' => (string)($_POST['default_tier'] ?? 'free'), 'default_limits' => (string)($_POST['default_limits'] ?? ''),
        ];
        try {
            $key = \App\Services\FeatureCatalog::create($in);
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
        Audit::admin($admin, 'feature.create', 'feature', null, ['key' => $key, 'tier' => $in['default_tier']]);
        $this->done("Feature “{$key}” created. Add it to plans under Plans, then configure its editor screens in code.", '/admin/features');
    }
}
