<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Csrf;
use App\Core\Session;
use App\Services\Auth;

abstract class Base
{
    /** Permission area for this controller (A09 roles); overridden per controller. */
    protected string $area = 'dashboard';

    protected function admin(bool $write = false): array
    {
        $a = Auth::requireAdmin();
        if (!\App\Services\AdminAcl::can($a['role'], $this->area . ($write ? '.write' : '.read'))) {
            abort(403, 'Your admin role (' . $a['role'] . ') cannot ' . ($write ? 'change' : 'view') . ' this area.');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Csrf::check();
        }
        return $a;
    }

    protected function view(string $name, array $data): never
    {
        render('admin/' . $name, $data + ['admin' => Auth::admin()], 'layouts/admin');
    }

    protected function done(string $msg, string $to): never
    {
        if (!str_starts_with($to, '/admin')) {
            $to = '/admin'; // never redirect outside the admin area (open-redirect guard)
        }
        Session::flash('admin', $msg);
        redirect($to);
    }

    /** Parse a JSON textarea; abort with a readable message on invalid JSON. */
    protected function json(string $raw, string $field, mixed $default = []): mixed
    {
        $raw = trim($raw);
        if ($raw === '') {
            return $default;
        }
        $v = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            abort(422, "Invalid JSON in $field: " . json_last_error_msg());
        }
        return $v;
    }

    protected function dt(?string $v): ?string
    {
        $v = trim((string)$v);
        if ($v === '') {
            return null;
        }
        $d = date_create_immutable(str_replace('T', ' ', $v), new \DateTimeZone('UTC'));
        return $d ? $d->format('Y-m-d H:i:s') : null;
    }
}
