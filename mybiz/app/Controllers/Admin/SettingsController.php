<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Services\AppSettings;
use App\Services\Audit;
use App\Services\GoogleOAuth;
use App\Services\PageCache;
use App\Services\Slug;

/**
 * Global settings (FR-S10).
 * Non-secret infrastructure values (upload size, SMTP host/port/user/from, Google client id) and secrets
 * (SMTP password, Google client secret) can be set here. Each one falls back to its environment variable
 * when left empty, so .env keeps working. Secrets are encrypted at rest and never shown in full.
 */
final class SettingsController extends Base
{
    protected string $area = 'settings';

    /** Infra keys: [settings key, env name, secret?, label]. */
    private const INFRA = [
        'upload_max_mb' => ['UPLOAD_MAX_MB', false],
        'smtp_host' => ['SMTP_HOST', false],
        'smtp_port' => ['SMTP_PORT', false],
        'smtp_user' => ['SMTP_USER', false],
        'smtp_from' => ['MAIL_FROM', false],
        'smtp_password' => ['SMTP_PASS', true],
        'google_client_id' => ['GOOGLE_CLIENT_ID', false],
        'google_client_secret' => ['GOOGLE_CLIENT_SECRET', true],
    ];

    public function index(): void
    {
        $this->admin();
        $s = [];
        foreach (DB::all('SELECT * FROM settings') as $r) {
            $s[$r['key']] = jdecode($r['value'], null);
        }
        $infra = [];
        foreach (self::INFRA as $key => [$env, $secret]) {
            $infra[$key] = [
                'value' => $secret ? '' : AppSettings::get($key, $env),
                'masked' => $secret ? AppSettings::mask(AppSettings::secret($key, $env)) : '',
                'source' => AppSettings::source($key, $env, $secret),
                'env' => $env,
                'secret' => $secret,
            ];
        }
        $this->view('settings', [
            'title' => 'Settings', 'settings' => $s, 'builtinReserved' => Slug::RESERVED, 'infra' => $infra,
            'env' => ['Google OAuth' => GoogleOAuth::configured() ? 'Configured' : 'Not configured',
                'SMTP' => AppSettings::get('smtp_host', 'SMTP_HOST') !== '' ? 'Configured (' . AppSettings::get('smtp_host', 'SMTP_HOST') . ')' : 'Not configured — mails logged to storage/logs/mail.log',
                'Upload max' => \App\Services\Media::maxUploadMb() . ' MB', 'Environment' => env('APP_ENV', 'production')],
        ]);
    }

    public function save(): void
    {
        $admin = $this->admin(true);
        if (($_POST['action'] ?? '') === 'flush_cache') {
            PageCache::flushAll();
            Audit::admin($admin, 'settings.flush_cache');
            $this->done('Page cache cleared.', '/admin/settings');
        }
        if (($_POST['section'] ?? '') === 'infra') {
            $this->saveInfra($admin);
        }
        $reserved = array_values(array_unique(array_filter(array_map(
            fn($s) => strtolower(trim($s)),
            preg_split('/[\s,]+/', (string)($_POST['reserved_slugs'] ?? '')) ?: []
        ), fn($s) => preg_match('/^[a-z0-9-]{1,40}$/', $s))));
        $maintenance = !empty($_POST['maintenance']);
        foreach (['reserved_slugs' => $reserved, 'maintenance' => $maintenance] as $k => $v) {
            DB::query('INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, jencode($v)]);
        }
        PageCache::flushAll();
        Audit::admin($admin, 'settings.update', 'settings', null, ['reserved_slugs' => $reserved, 'maintenance' => $maintenance]);
        $this->done('Settings saved.', '/admin/settings');
    }

    /** Validate and store the infrastructure section. Never writes or logs a secret value. */
    private function saveInfra(array $admin): never
    {
        $in = $_POST;
        $errors = [];
        $changes = [];

        $mb = trim((string)($in['upload_max_mb'] ?? ''));
        if ($mb !== '' && (!ctype_digit($mb) || (int)$mb < 1 || (int)$mb > 50)) {
            $errors[] = 'Upload size must be a whole number of MB between 1 and 50.';
        }
        $host = trim((string)($in['smtp_host'] ?? ''));
        if ($host !== '' && !preg_match('/^[a-z0-9]([a-z0-9.-]{0,188}[a-z0-9])?$/i', $host)) {
            $errors[] = 'SMTP host must be a host name or IP address (no scheme or port).';
        }
        $port = trim((string)($in['smtp_port'] ?? ''));
        if ($port !== '' && (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535)) {
            $errors[] = 'SMTP port must be between 1 and 65535.';
        }
        $user = trim((string)($in['smtp_user'] ?? ''));
        if (mb_strlen($user) > 190 || preg_match('/[\r\n]/', $user)) {
            $errors[] = 'SMTP user name is too long or contains line breaks.';
        }
        $from = trim((string)($in['smtp_from'] ?? ''));
        if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Mail "from" address must be a valid email address.';
        }
        $gid = trim((string)($in['google_client_id'] ?? ''));
        if ($gid !== '' && !preg_match('/^[A-Za-z0-9._-]{8,200}$/', $gid)) {
            $errors[] = 'Google client ID looks invalid.';
        }
        if ($errors) {
            abort(422, implode(' ', $errors));
        }

        foreach (['upload_max_mb' => $mb, 'smtp_host' => $host, 'smtp_port' => $port, 'smtp_user' => $user, 'smtp_from' => $from, 'google_client_id' => $gid] as $k => $v) {
            AppSettings::set($k, $v);
            $changes[$k] = $v === '' ? 'from environment' : 'set';
        }
        // Secrets: a blank field keeps the stored value; the "clear" box removes the admin override.
        foreach (['smtp_password' => 'smtp_pw', 'google_client_secret' => 'google_secret'] as $k => $field) {
            if (!empty($in['clear_' . $k])) {
                AppSettings::set($k, '');
                $changes[$k] = 'cleared (environment used)';
            } elseif (($newValue = (string)($in[$field] ?? '')) !== '') {
                if (mb_strlen($newValue) > 500) {
                    abort(422, 'Secret is too long.');
                }
                try {
                    AppSettings::set($k, $newValue, true);
                } catch (\RuntimeException $e) {
                    abort(422, $e->getMessage()); // e.g. APP_KEY not configured; never includes the secret
                }
                $changes[$k] = 'replaced';
            }
        }
        PageCache::flushAll();
        Audit::admin($admin, 'settings.infra', 'settings', null, $changes); // values are never logged
        $this->done('Email, sign-in and upload settings saved.', '/admin/settings#infra');
    }
}
