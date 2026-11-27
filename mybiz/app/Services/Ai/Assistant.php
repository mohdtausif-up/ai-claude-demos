<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\DB;
use App\Services\Entitlements;
use App\Services\Sites;
use RuntimeException;

/**
 * G17 AI content assistant. Opt-in per site, metered per owner account per calendar month.
 * Drafts are returned to the owner; nothing is published without their explicit accept.
 */
final class Assistant
{
    public const FEATURE = 'ai_assistant';
    public const MAX_OUTPUT_CHARS = 1500;

    // ---------------------------------------------------------------- pure decisions (unit tested)

    /** Credit gate. $limit: plan limit (-1 = unlimited, 0 = none). */
    public static function creditDecision(int $limit, int $used, int $cost): array
    {
        if ($limit === Entitlements::UNLIMITED) {
            return ['ok' => true, 'remaining' => -1];
        }
        $remaining = max(0, $limit - $used);
        return ['ok' => $cost > 0 && $remaining >= $cost, 'remaining' => $remaining];
    }

    /** Strip scripts/markup and control characters; collapse blank lines; cap length. */
    public static function sanitize(string $text): string
    {
        $t = (string)preg_replace('#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>#is', '', $text);
        $t = strip_tags($t);
        $t = (string)preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', '', $t);
        $t = (string)preg_replace("/\n{3,}/", "\n\n", $t);
        return mb_substr(trim($t), 0, self::MAX_OUTPUT_CHARS);
    }

    /** Validate an owner request before any credit is spent. Returns an error message or null. */
    public static function validateRequest(string $task, string $input): ?string
    {
        if (!isset(Prompts::TASKS[$task])) {
            return 'Unknown writing task.';
        }
        // Tasks that need the owner's notes to say something useful.
        $needsInput = ['catalog_description', 'offer_text', 'review_reply', 'translate'];
        if (in_array($task, $needsInput, true) && trim($input) === '') {
            return 'Add a few notes or the text to work from first.';
        }
        if (mb_strlen($input) > Prompts::MAX_INPUT) {
            return 'Keep your notes under ' . Prompts::MAX_INPUT . ' characters.';
        }
        return null;
    }

    // ---------------------------------------------------------------- state

    public static function period(): string
    {
        return gmdate('Y-m');
    }

    /** Whether the owner has switched the assistant on for this page and the plan includes it. */
    public static function enabled(array $site): bool
    {
        if (!Entitlements::can($site, self::FEATURE)) {
            return false;
        }
        return !empty(Sites::featureConfig($site, self::FEATURE)['enabled']);
    }

    /** @return array{limit:int,used:int,remaining:int} limit -1 = unlimited */
    public static function credits(array $site, array $user): array
    {
        $limit = (int)Entitlements::limit($site, self::FEATURE, 'credits_per_month', 0);
        $used = (int)DB::value('SELECT COALESCE(SUM(credits),0) FROM ai_usage WHERE user_id = ? AND period = ?', [$user['id'], self::period()]);
        $d = self::creditDecision($limit, $used, 1);
        return ['limit' => $limit, 'used' => $used, 'remaining' => $d['remaining']];
    }

    /** @throws AiException 503 when the configured provider is missing its configuration */
    public static function provider(): Provider
    {
        return Providers::make();
    }

    /** Safe, secret-free status for the owner page and admin. */
    public static function status(): array
    {
        return Providers::status();
    }

    // ---------------------------------------------------------------- generation

    /**
     * Generate a draft. Credits are reserved before the provider call and refunded if it fails,
     * so a failed call never costs the owner a credit.
     * @throws AiException with an HTTP-status code
     */
    public static function generate(array $site, array $user, string $task, string $input, string $language = ''): array
    {
        if (!self::enabled($site)) {
            throw new AiException('The AI assistant is off for this page. Switch it on in AI assistant settings first.', 403);
        }
        if ($err = self::validateRequest($task, $input)) {
            throw new AiException($err, 422);
        }
        [, $maxTokens, $cost] = Prompts::TASKS[$task];

        // Check configuration before any credit is reserved.
        $provider = self::provider();

        $limit = (int)Entitlements::limit($site, self::FEATURE, 'credits_per_month', 0);
        $used = (int)DB::value('SELECT COALESCE(SUM(credits),0) FROM ai_usage WHERE user_id = ? AND period = ?', [$user['id'], self::period()]);
        if (!self::creditDecision($limit, $used, $cost)['ok']) {
            throw new AiException('You have used all AI credits for this month. They refresh next month, or contact us about a larger plan.', 402);
        }

        $reservation = DB::insert('ai_usage', [
            'user_id' => (int)$user['id'], 'site_id' => (int)$site['id'], 'period' => self::period(),
            'task' => $task, 'provider' => $provider->key(), 'credits' => $cost,
        ]);
        // Optimistic re-check: if a concurrent request also reserved credits past the limit, back out.
        $after = (int)DB::value('SELECT COALESCE(SUM(credits),0) FROM ai_usage WHERE user_id = ? AND period = ?', [$user['id'], self::period()]);
        if ($limit !== Entitlements::UNLIMITED && $after > $limit) {
            DB::delete('ai_usage', ['id' => $reservation]);
            throw new AiException('You have used all AI credits for this month.', 402);
        }

        try {
            $category = (string)DB::value('SELECT name FROM categories WHERE id = ?', [$site['category_id']]);
            $city = (string)(Sites::featureConfig($site, 'contact')['city'] ?? '');
            [$system, $prompt] = Prompts::build($task, ['name' => $site['name'], 'city' => $city], $category, $input, $language);
            $raw = $provider->complete($system, $prompt, $maxTokens);
        } catch (RuntimeException $e) {
            DB::delete('ai_usage', ['id' => $reservation]); // refund
            throw new AiException($e->getMessage(), 502);
        }

        $text = self::sanitize($raw);
        if ($text === '') {
            DB::delete('ai_usage', ['id' => $reservation]);
            throw new AiException('The draft came back empty. Please try again.', 502);
        }
        return [
            'text' => $text,
            'task' => $task,
            'provider' => $provider->key(),
            'credits_used' => $cost,
            'remaining' => $limit === Entitlements::UNLIMITED ? -1 : max(0, $limit - $after),
        ];
    }

    // ---------------------------------------------------------------- admin visibility

    /**
     * Platform usage for the admin area: totals per provider and the top accounts by credits.
     * Returns user ids only (no contact details).
     */
    public static function usageReport(?string $period = null, int $top = 20): array
    {
        $period ??= self::period();
        return [
            'period' => $period,
            'by_provider' => DB::all('SELECT provider, COUNT(*) AS calls, SUM(credits) AS credits FROM ai_usage WHERE period = ? GROUP BY provider', [$period]),
            'by_task' => DB::all('SELECT task, COUNT(*) AS calls FROM ai_usage WHERE period = ? GROUP BY task ORDER BY calls DESC', [$period]),
            'top_accounts' => DB::all('SELECT user_id, SUM(credits) AS credits FROM ai_usage WHERE period = ? GROUP BY user_id ORDER BY credits DESC LIMIT ' . max(1, min(200, $top)), [$period]),
        ];
    }
}
