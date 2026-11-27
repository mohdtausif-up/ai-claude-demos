<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\Audit;

/** Promo & trial codes (A07). */
final class CouponsController extends Base
{
    protected string $area = 'billing';

    public function index(): void
    {
        $this->admin();
        $this->view('coupons', [
            'title' => 'Coupons',
            'coupons' => DB::all('SELECT c.*, p.name AS plan_name FROM coupons c LEFT JOIN plans p ON p.id = c.plan_id ORDER BY c.id DESC'),
            'plans' => DB::all('SELECT id, name FROM plans WHERE is_default = 0 ORDER BY sort'),
        ]);
    }

    public function save(string $id): void
    {
        $admin = $this->admin(true);
        $isNew = $id === 'new';
        $row = $isNew ? null : (DB::one('SELECT * FROM coupons WHERE id = ?', [(int)$id]) ?? not_found());
        $type = in_array($_POST['type'] ?? '', ['percent', 'fixed', 'trial'], true) ? $_POST['type'] : 'percent';
        $value = (float)($_POST['value'] ?? 0);
        if ($value <= 0 || ($type === 'percent' && $value > 100) || ($type === 'trial' && $value > 365)) {
            abort(422, 'Invalid value: percent 1–100, trial 1–365 days, fixed > 0.');
        }
        $data = [
            'type' => $type, 'value' => $value,
            'plan_id' => (int)($_POST['plan_id'] ?? 0) ?: null,
            'max_redemptions' => ($_POST['max_redemptions'] ?? '') === '' ? null : max(1, (int)$_POST['max_redemptions']),
            'expires_at' => $this->dt($_POST['expires_at'] ?? null),
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255),
        ];
        if ($isNew) {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['code'] ?? '')));
            if (strlen($code) < 3 || DB::value('SELECT id FROM coupons WHERE code = ?', [$code])) {
                abort(422, 'Code must be unique, 3+ characters (letters, digits, - or _).');
            }
            $data['code'] = $code;
            $newId = DB::insert('coupons', $data);
            Audit::admin($admin, 'coupon.create', 'coupon', $newId, $data);
        } else {
            DB::update('coupons', $data, ['id' => $row['id']]);
            Audit::admin($admin, 'coupon.update', 'coupon', (int)$row['id'], $data);
        }
        $this->done('Coupon saved.', '/admin/coupons');
    }
}
