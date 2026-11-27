<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;
use App\Services\Backup;
use App\Services\DataExport;

/** Backup status, on-demand backups and per-user data export (A15). Super Admin only. */
final class BackupsController extends Base
{
    protected string $area = 'backups';

    public function index(): void
    {
        $this->admin();
        $this->view('backups', ['title' => 'Backups & data export', 'backups' => Backup::list(), 'keep' => Backup::KEEP]);
    }

    public function run(): void
    {
        $admin = $this->admin(true);
        [$ok, $msg] = Backup::run();
        Audit::admin($admin, $ok ? 'backup.run' : 'backup.failed', 'backup', null, ['result' => $msg]);
        $this->done($ok ? "Backup created: $msg" : $msg, '/admin/backups');
    }

    public function download(string $name): void
    {
        $admin = $this->admin(true);
        $path = Backup::path($name) ?? not_found();
        Audit::admin($admin, 'backup.download', 'backup', null, ['file' => $name]);
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    }

    public function export(): void
    {
        $admin = $this->admin(true);
        $u = DB::one('SELECT id, email FROM users WHERE email = ?', [strtolower(trim((string)($_POST['email'] ?? '')))]) ?? abort(422, 'No user with that email.');
        Audit::admin($admin, 'user.data_export', 'user', (int)$u['id']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="bizpage-user-' . (int)$u['id'] . '-' . gmdate('Y-m-d') . '.json"');
        echo DataExport::forUser((int)$u['id']);
    }
}
