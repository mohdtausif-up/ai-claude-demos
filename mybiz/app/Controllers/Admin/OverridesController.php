<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\PageCache;

/** Per-user / per-site feature overrides with optional expiry (FR-S5). */
final class OverridesController extends Base
{
    protected string $area = 'features';

    public function save(): void
    {
        $admin = $this->admin(true);
        $scope = ($_POST['scope'] ?? '') === 'site' ? 'site' : 'user';
        $scopeId = (int)($_POST['scope_id'] ?? 0);
        $feature = DB::one('SELECT * FROM features WHERE id = ?', [(int)($_POST['feature_id'] ?? 0)]) ?? abort(422, 'Unknown feature');
        $exists = $scope === 'site' ? DB::value('SELECT id FROM sites WHERE id = ?', [$scopeId]) : DB::value('SELECT id FROM users WHERE id = ?', [$scopeId]);
        if (!$exists) {
            abort(422, 'Unknown ' . $scope);
        }
        $limits = $this->json((string)($_POST['limits'] ?? ''), 'limits', null);
        if ($limits !== null && !is_array($limits)) {
            abort(422, 'Limits must be a JSON object, e.g. {"items": 100}');
        }
        $expires = $this->dt($_POST['expires_at'] ?? null);
        $days = (int)($_POST['days'] ?? 0);
        if (!$expires && $days > 0) {
            $expires = gmdate('Y-m-d H:i:s', time() + $days * 86400);
        }
        $row = [
            'is_enabled' => ($_POST['is_enabled'] ?? '1') === '1' ? 1 : 0,
            'limits' => $limits !== null ? jencode((object)$limits) : null,
            'expires_at' => $expires,
            'set_by_admin_id' => $admin['id'],
            'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255),
        ];
        DB::query(
            'INSERT INTO feature_overrides (scope, scope_id, feature_id, is_enabled, limits, expires_at, set_by_admin_id, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled), limits = VALUES(limits), expires_at = VALUES(expires_at),
                                     set_by_admin_id = VALUES(set_by_admin_id), note = VALUES(note), created_at = UTC_TIMESTAMP()',
            [$scope, $scopeId, $feature['id'], $row['is_enabled'], $row['limits'], $row['expires_at'], $row['set_by_admin_id'], $row['note']]
        );
        $this->flush($scope, $scopeId);
        Audit::admin($admin, 'override.set', $scope, $scopeId, ['feature' => $feature['key']] + $row);
        $this->done("Override saved: {$feature['name']} " . ($row['is_enabled'] ? 'ON' : 'OFF') . ($expires ? " until $expires UTC" : ''), (string)($_POST['back'] ?? '/admin'));
    }

    public function delete(string $id): void
    {
        $admin = $this->admin(true);
        $o = DB::one('SELECT * FROM feature_overrides WHERE id = ?', [(int)$id]) ?? not_found();
        DB::delete('feature_overrides', ['id' => $o['id']]);
        $this->flush($o['scope'], (int)$o['scope_id']);
        Audit::admin($admin, 'override.delete', $o['scope'], (int)$o['scope_id'], ['feature_id' => $o['feature_id']]);
        $this->done('Override removed — plan defaults apply again.', (string)($_POST['back'] ?? '/admin'));
    }

    private function flush(string $scope, int $id): void
    {
        $scope === 'site' ? PageCache::forgetSite($id) : PageCache::forgetUser($id);
    }
}
