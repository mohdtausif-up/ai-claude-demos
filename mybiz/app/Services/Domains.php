<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Custom domains (M12). Ownership is proven by DNS: either a TXT record `_bizpage.<host>` containing the
 * verification token, or a CNAME pointing at the platform host. TLS is issued on demand by the edge proxy
 * (Caddy `on_demand_tls`), which asks /internal/tls-ask whether a hostname is an active domain.
 */
final class Domains
{
    /** Pure: normalise and validate a hostname. @return array{0:?string,1:?string} [host, error] */
    public static function normalize(string $input, string $platformHost): array
    {
        $h = strtolower(trim($input));
        $h = preg_replace('#^https?://#', '', $h);
        $h = rtrim(explode('/', $h)[0], '.');
        $h = preg_replace('/:\d+$/', '', $h);
        if (strlen($h) > 190 || !preg_match('/^(?=.{1,253}$)(?!-)([a-z0-9-]{1,63}(?<!-)\.)+[a-z]{2,63}$/', $h)) {
            return [null, 'Enter a domain like www.mycafe.com'];
        }
        $platform = strtolower($platformHost);
        if ($h === $platform || str_ends_with($h, '.' . $platform)) {
            return [null, 'That domain belongs to BizPage.'];
        }
        return [$h, null];
    }

    public static function platformHost(): string
    {
        return (string)(parse_url(app_url(), PHP_URL_HOST) ?: 'localhost');
    }

    public static function cnameTarget(): string
    {
        return (string)env('CUSTOM_DOMAIN_CNAME', self::platformHost());
    }

    /** @return array{0:?array,1:?string} */
    public static function add(array $site, string $input): array
    {
        [$host, $err] = self::normalize($input, self::platformHost());
        if ($err) {
            return [null, $err];
        }
        $limit = Entitlements::limit($site, 'custom_domain', 'domains', 0);
        $count = (int)DB::value("SELECT COUNT(*) FROM domains WHERE site_id = ? AND status <> 'disabled'", [$site['id']]);
        if (!Entitlements::withinLimit($count, $limit)) {
            return [null, "Your plan allows $limit custom domain(s)."];
        }
        if (DB::value('SELECT id FROM domains WHERE hostname = ?', [$host])) {
            return [null, 'That domain is already connected to a BizPage site.'];
        }
        $id = DB::insert('domains', ['site_id' => $site['id'], 'hostname' => $host, 'verify_token' => bin2hex(random_bytes(16)),
            'is_primary' => $count === 0 ? 1 : 0]);
        return [DB::one('SELECT * FROM domains WHERE id = ?', [$id]), null];
    }

    /**
     * Pure decision over DNS answers (unit tested).
     * @param string[] $txt TXT values at _bizpage.<host> @param string[] $cnames CNAME targets of <host>
     */
    public static function decide(string $token, array $txt, array $cnames, string $target): bool
    {
        foreach ($txt as $t) {
            if (trim($t, " \"") === 'bizpage-verify=' . $token) {
                return true;
            }
        }
        foreach ($cnames as $c) {
            if (rtrim(strtolower($c), '.') === strtolower($target)) {
                return true;
            }
        }
        return false;
    }

    public static function verify(array $domain): array
    {
        $txt = array_column(@dns_get_record('_bizpage.' . $domain['hostname'], DNS_TXT) ?: [], 'txt');
        $cn = array_column(@dns_get_record($domain['hostname'], DNS_CNAME) ?: [], 'target');
        $ok = self::decide($domain['verify_token'], $txt, $cn, self::cnameTarget());
        // Local development: allow *.localhost / *.test hostnames to be activated without DNS.
        if (!$ok && is_local() && preg_match('/\.(localhost|test)$/', $domain['hostname'])) {
            $ok = true;
        }
        $data = ['last_check_at' => now_sql()];
        if ($ok) {
            $data += ['status' => 'active', 'error' => null, 'verified_at' => $domain['verified_at'] ?? now_sql()];
        } elseif ($domain['status'] === 'active') {
            $data += ['status' => 'failed', 'error' => 'DNS records were removed — the domain stopped pointing to BizPage.'];
        } else {
            $data += ['error' => 'DNS not found yet. Records can take up to 24 hours to appear.'];
        }
        DB::update('domains', $data, ['id' => $domain['id']]);
        PageCache::forgetSite((int)$domain['site_id']);
        return DB::one('SELECT * FROM domains WHERE id = ?', [$domain['id']]);
    }

    /** Site served on a custom hostname (active domain, published site, entitlement still on). */
    public static function siteForHost(string $host): ?array
    {
        $d = DB::one("SELECT d.site_id FROM domains d WHERE d.hostname = ? AND d.status = 'active'", [strtolower($host)]);
        if (!$d) {
            return null;
        }
        $site = DB::one("SELECT * FROM sites WHERE id = ? AND deleted_at IS NULL", [$d['site_id']]);
        return ($site && Entitlements::can($site, 'custom_domain')) ? $site : null;
    }

    public static function primaryFor(array $site): ?string
    {
        if (!Entitlements::can($site, 'custom_domain')) {
            return null;
        }
        return DB::value("SELECT hostname FROM domains WHERE site_id = ? AND status = 'active' ORDER BY is_primary DESC, id LIMIT 1", [$site['id']]) ?: null;
    }

    public static function isAllowedHost(string $host): bool
    {
        return (bool)DB::value("SELECT 1 FROM domains WHERE hostname = ? AND status = 'active'", [strtolower($host)]);
    }

    public static function recheckAll(): array
    {
        $log = [];
        foreach (DB::all("SELECT * FROM domains WHERE (status = 'pending' AND created_at > UTC_TIMESTAMP() - INTERVAL 7 DAY)
                           OR (status = 'active' AND (last_check_at IS NULL OR last_check_at < UTC_TIMESTAMP() - INTERVAL 1 DAY))") as $d) {
            $r = self::verify($d);
            $log[] = "{$d['hostname']}: {$r['status']}";
        }
        return $log;
    }
}
