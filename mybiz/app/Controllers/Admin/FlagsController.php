<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;

/** Feature flags / staged rollout (A16). */
final class FlagsController extends Base
{
    protected string $area = 'features';

    public function index(): void
    {
        $this->admin();
        $this->view('flags', ['title' => 'Feature flags', 'flags' => DB::all('SELECT * FROM feature_flags ORDER BY `key`')]);
    }

    public function save(string $key): void
    {
        $admin = $this->admin(true);
        $isNew = $key === 'new';
        $k = $isNew ? strtolower(preg_replace('/[^a-z0-9_]/i', '', (string)($_POST['key'] ?? ''))) : $key;
        if ($k === '' || (!$isNew && !DB::value('SELECT 1 FROM feature_flags WHERE `key` = ?', [$k]))) {
            abort(422, 'Unknown or invalid flag key.');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,]+/', (string)($_POST['user_ids'] ?? '')) ?: []))));
        $data = [
            'description' => mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255),
            'mode' => in_array($_POST['mode'] ?? '', ['off', 'all', 'percent', 'users'], true) ? $_POST['mode'] : 'off',
            'percent' => max(0, min(100, (int)($_POST['percent'] ?? 0))),
            'user_ids' => jencode($ids),
        ];
        DB::query(
            'INSERT INTO feature_flags (`key`, description, mode, percent, user_ids) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE description = VALUES(description), mode = VALUES(mode), percent = VALUES(percent), user_ids = VALUES(user_ids)',
            [$k, $data['description'], $data['mode'], $data['percent'], $data['user_ids']]
        );
        Audit::admin($admin, 'flag.update', 'flag', null, ['key' => $k] + $data);
        $this->done("Flag “{$k}” saved.", '/admin/flags');
    }
}
