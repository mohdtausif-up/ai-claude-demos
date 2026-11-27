<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\AbuseScan;
use App\Services\Audit;

/** Abuse detection (A14): risk-ranked sites, configurable word lists, on-demand rescans. */
final class AbuseController extends Base
{
    protected string $area = 'reports';

    public function index(): void
    {
        $this->admin();
        $get = fn(string $k) => (array)jdecode(DB::value("SELECT value FROM settings WHERE `key` = ?", [$k]), []);
        $this->view('abuse', [
            'title' => 'Abuse detection', 'threshold' => AbuseScan::THRESHOLD,
            'sites' => DB::all('SELECT s.id, s.name, s.slug, s.status, s.abuse_score, s.updated_at, u.email FROM sites s JOIN users u ON u.id = s.user_id
                                 WHERE s.deleted_at IS NULL AND s.abuse_score > 0 ORDER BY s.abuse_score DESC LIMIT 100'),
            'words' => $get('banned_words'), 'brands' => $get('protected_brands'),
        ]);
    }

    public function scan(string $id): void
    {
        $admin = $this->admin(true);
        $site = DB::one('SELECT * FROM sites WHERE id = ?', [(int)$id]) ?? not_found();
        $r = AbuseScan::score(AbuseScan::facts($site), (array)jdecode(DB::value("SELECT value FROM settings WHERE `key` = 'banned_words'"), []));
        DB::update('sites', ['abuse_score' => $r['score']], ['id' => $site['id']]);
        Audit::admin($admin, 'abuse.scan', 'site', (int)$site['id'], $r);
        $this->done("Score {$r['score']}/100" . ($r['signals'] ? ': ' . implode('; ', $r['signals']) : ' — no signals.'), '/admin/sites/' . $site['id']);
    }

    public function runAll(): void
    {
        $admin = $this->admin(true);
        $log = AbuseScan::run();
        Audit::admin($admin, 'abuse.run', 'abuse', null, ['flagged' => $log]);
        $this->done('Scan complete. ' . (count($log) ? implode(', ', $log) : 'No new sites flagged.'), '/admin/abuse');
    }

    public function settings(): void
    {
        $admin = $this->admin(true);
        $list = fn(string $k) => array_values(array_unique(array_filter(array_map(fn($s) => mb_strtolower(trim($s)), preg_split('/[\n,]+/', (string)($_POST[$k] ?? '')) ?: []))));
        foreach (['banned_words', 'protected_brands'] as $k) {
            DB::query('INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, jencode($list($k))]);
        }
        Audit::admin($admin, 'abuse.settings');
        $this->done('Word lists saved.', '/admin/abuse');
    }
}
