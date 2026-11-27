<?php
declare(strict_types=1);

/**
 * Create an admin (FR-A3: admins only via CLI/seed or by another admin).
 * Usage: php bin/create-admin.php <email> <password> [super|support] [--totp]
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\DB;
use App\Services\Totp;

[$_, $email, $pass] = array_pad($argv, 3, null);
// Unknown roles must fail loudly: silently defaulting to "super" would create a Super Admin by mistake.
$role = $argv[3] ?? 'super';
if (!array_key_exists($role, \App\Services\AdminAcl::ROLES)) {
    fwrite(STDERR, "Unknown role '$role'. Use one of: " . implode(', ', array_keys(\App\Services\AdminAcl::ROLES)) . "\n");
    exit(1);
}
if (!$email || !$pass || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 10) {
    fwrite(STDERR, "Usage: php bin/create-admin.php <email> <password (10+ chars)> [super|support|finance|moderator] [--totp]\n");
    exit(1);
}
$secret = in_array('--totp', $argv, true) ? Totp::generateSecret() : null;
DB::query(
    'INSERT INTO admins (email, name, password_hash, role, totp_secret) VALUES (?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = VALUES(role), totp_secret = COALESCE(VALUES(totp_secret), totp_secret)',
    [strtolower($email), 'Admin', password_hash($pass, PASSWORD_ARGON2ID), $role, $secret]
);
echo "Admin saved: $email ($role)\n";
if ($secret) {
    echo "TOTP secret: $secret\nAdd to your authenticator app: " . Totp::otpauthUri($secret, $email) . "\n";
}
