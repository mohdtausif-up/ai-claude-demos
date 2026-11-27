<?php
declare(strict_types=1);

namespace App\Services;

/** Admin roles (A09): Super Admin, Support, Finance, Moderator. Permissions are "{area}.{read|write}". */
final class AdminAcl
{
    public const ROLES = [
        'super' => 'Super Admin — everything',
        'support' => 'Support — users & sites, impersonation, read billing',
        'finance' => 'Finance — billing, coupons, plans (read), users (read)',
        'moderator' => 'Moderator — moderation queue & site suspension',
    ];

    private const GRANTS = [
        'support' => ['dashboard.read', 'users.read', 'users.write', 'sites.read', 'sites.write', 'reports.read', 'billing.read', 'features.read', 'plans.read',
            'support.read', 'support.write'],
        'finance' => ['dashboard.read', 'users.read', 'billing.read', 'billing.write', 'plans.read'],
        'moderator' => ['dashboard.read', 'users.read', 'sites.read', 'sites.write', 'reports.read', 'reports.write'],
    ];

    public static function can(string $role, string $perm): bool
    {
        if ($role === 'super') {
            return true;
        }
        return in_array($perm, self::GRANTS[$role] ?? [], true);
    }

    /** Area that guards each admin nav path (used to hide links the role can't open). */
    public static function areaForPath(string $path): string
    {
        $map = [
            '/admin/users' => 'users', '/admin/sites' => 'sites', '/admin/features' => 'features', '/admin/flags' => 'features',
            '/admin/plans' => 'plans', '/admin/billing' => 'billing', '/admin/coupons' => 'billing', '/admin/catalog' => 'catalog',
            '/admin/reports' => 'reports', '/admin/audit' => 'reports', '/admin/settings' => 'settings', '/admin/admins' => 'admins',
            '/admin/broadcasts' => 'broadcasts', '/admin/analytics' => 'dashboard', '/admin/backups' => 'backups',
            '/admin/support' => 'support', '/admin/help' => 'support', '/admin/abuse' => 'reports',
            '/admin/sponsorships' => 'sites', '/admin/marketplace' => 'catalog', '/admin/contact-requests' => 'support',
        ];
        foreach ($map as $prefix => $area) {
            if (str_starts_with($path, $prefix)) {
                return $area;
            }
        }
        return 'dashboard';
    }
}
