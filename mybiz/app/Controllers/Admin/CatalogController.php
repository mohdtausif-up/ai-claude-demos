<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\Contrast;
use App\Services\PageCache;

/** Categories, templates & themes managers (FR-S7). */
final class CatalogController extends Base
{
    protected string $area = 'catalog';

    private const TYPES = [
        'categories' => ['table' => 'categories', 'title' => 'Categories', 'json' => ['default_features', 'default_order', 'labels', 'starter'], 'fk' => 'category_id', 'entity' => 'category'],
        'templates' => ['table' => 'templates', 'title' => 'Templates', 'json' => ['config'], 'fk' => 'template_id', 'entity' => 'template'],
        'themes' => ['table' => 'themes', 'title' => 'Themes', 'json' => ['tokens'], 'fk' => 'theme_id', 'entity' => 'theme'],
    ];

    public function index(string $type): void
    {
        $this->admin();
        $t = self::TYPES[$type] ?? not_found();
        $rows = DB::all("SELECT * FROM `{$t['table']}` ORDER BY sort, id");
        $usage = array_column(DB::all("SELECT `{$t['fk']}` AS id, COUNT(*) n FROM sites WHERE deleted_at IS NULL GROUP BY 1"), 'n', 'id');
        $this->view('catalog', ['title' => $t['title'], 'type' => $type, 'rows' => $rows, 'jsonFields' => $t['json'], 'usage' => $usage]);
    }

    public function update(string $type, string $id): void
    {
        $admin = $this->admin(true);
        $t = self::TYPES[$type] ?? not_found();
        $isNew = $id === 'new';
        $row = $isNew ? null : (DB::one("SELECT * FROM `{$t['table']}` WHERE id = ?", [(int)$id]) ?? not_found());
        $data = [
            'name' => mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100),
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            'sort' => (int)($_POST['sort'] ?? 0),
        ];
        if ($data['name'] === '') {
            abort(422, 'Name is required.');
        }
        if ($isNew) {
            $key = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string)($_POST['key'] ?? '')));
            if ($key === '' || DB::value("SELECT id FROM `{$t['table']}` WHERE `key` = ?", [$key])) {
                abort(422, 'A unique key (letters, numbers, underscore) is required.');
            }
            $data['key'] = $key;
        }
        foreach ($t['json'] as $f) {
            $data[$f] = jencode($this->json((string)($_POST[$f] ?? ''), $f, $f === 'default_features' || $f === 'default_order' ? [] : new \stdClass()));
        }
        if ($type === 'categories') {
            $data['schema_org_type'] = preg_replace('/[^A-Za-z]/', '', (string)($_POST['schema_org_type'] ?? 'LocalBusiness')) ?: 'LocalBusiness';
            $data['recommended_template'] = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['recommended_template'] ?? '')) ?: null;
        } else {
            $data['tier'] = ($_POST['tier'] ?? 'free') === 'premium' ? 'premium' : 'free';
        }
        if ($type === 'templates') {
            $data['description'] = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255);
            $key = $data['key'] ?? $row['key'];
            if (!empty($_FILES['css']['name'])) {
                $this->storeTemplateCss((string)$key, $_FILES['css'], $admin);
            }
            if (!is_file(PUBLIC_PATH . '/assets/css/templates/' . $key . '.css')) {
                abort(422, "Template stylesheet public/assets/css/templates/$key.css is missing. Add it before creating the template.");
            }
        }
        if ($type === 'themes') {
            // §17.4 / NFR accessibility: enforce AA contrast for body text on background.
            $tok = json_decode($data['tokens'], true);
            if (!empty($tok['--text']) && !empty($tok['--bg']) && Contrast::ratio($tok['--text'], $tok['--bg']) < 4.5) {
                abort(422, sprintf('Text/background contrast is %.2f:1 — WCAG AA needs at least 4.5:1.', Contrast::ratio($tok['--text'], $tok['--bg'])));
            }
        }
        if ($isNew) {
            $newId = DB::insert($t['table'], $data);
            Audit::admin($admin, $t['entity'] . '.create', $t['entity'], $newId, $data);
        } else {
            DB::update($t['table'], $data, ['id' => $row['id']]);
            Audit::admin($admin, $t['entity'] . '.update', $t['entity'], (int)$row['id'], $data);
        }
        PageCache::flushAll();
        $this->done('Saved.', '/admin/catalog/' . $type);
    }

    /** Null when the stylesheet is acceptable, otherwise the reason it was refused. Pure, so it is unit-tested. */
    public static function cssProblem(string $css): ?string
    {
        // CSS escapes (e.g. u\72l( or \3a) would let a disallowed token slip past the patterns below.
        if (str_contains($css, '\\')) {
            return 'Escape sequences (backslashes) are not allowed in template stylesheets.';
        }
        if (preg_match('/<\s*\/?\s*[a-z!?]|@import|expression\s*\(|javascript:|behavior\s*:|-moz-binding/i', $css)) {
            return 'The stylesheet contains disallowed content (markup, @import, script or behaviour rules).';
        }
        if (preg_match_all('/url\(\s*[\'"]?([^)\'"\s]*)/i', $css, $m)) {
            foreach ($m[1] as $u) {
                if (preg_match('#^(data:|[a-z][a-z0-9+.-]*:|//)#i', $u) || str_contains($u, '..')) {
                    return 'Stylesheets may only reference relative assets (no external or data URLs).';
                }
            }
        }
        return null;
    }

    /**
     * S7 assets: store a template layout stylesheet. Plain CSS only: no markup, no @import, no external URLs.
     * Overwrites public/assets/css/templates/{key}.css. Super Admin / catalog write only (checked by admin(true)).
     */
    private function storeTemplateCss(string $key, array $file, array $admin): void
    {
        if (!preg_match('/^[a-z0-9_]{1,40}$/', $key)) {
            abort(422, 'Template key must use lowercase letters, digits and underscores.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            abort(422, 'Stylesheet upload failed.');
        }
        if (strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'css') {
            abort(422, 'The stylesheet must be a .css file.');
        }
        if ($file['size'] > 200 * 1024) {
            abort(422, 'The stylesheet is larger than 200 KB.');
        }
        $css = (string)file_get_contents($file['tmp_name']);
        if (!mb_check_encoding($css, 'UTF-8')) {
            abort(422, 'The stylesheet must be UTF-8 encoded.');
        }
        if ($problem = self::cssProblem($css)) {
            abort(422, $problem);
        }
        $dir = PUBLIC_PATH . '/assets/css/templates';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if (file_put_contents($dir . '/' . $key . '.css', $css) === false) {
            abort(500, 'Could not save the stylesheet.');
        }
        PageCache::flushAll();
        Audit::admin($admin, 'template.css_upload', 'template', null, ['key' => $key, 'bytes' => strlen($css)]);
    }
}
