<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * "Contact us" for paid plans and paid features while online payments are off.
 * Stores what the visitor typed (plus the plan/feature they came from) and emails the support mailbox.
 */
final class ContactRequests
{
    public const STATUSES = ['new', 'contacted', 'closed'];
    public const MESSAGE_MIN = 10;
    public const MESSAGE_MAX = 2000;

    /** Contact page URL pre-filled with the plan / feature the owner was looking at. */
    public static function ctaUrl(string $plan = '', string $feature = ''): string
    {
        $q = array_filter([
            'plan' => self::cleanKey($plan),
            'feature' => self::cleanKey($feature),
        ], fn($v) => $v !== '');
        return '/contact' . ($q ? '?' . http_build_query($q) : '');
    }

    /** Keys are lowercase slugs; anything else is dropped so query strings can't inject markup. */
    public static function cleanKey(string $v): string
    {
        $v = strtolower(trim($v));
        return preg_match('/^[a-z0-9_-]{1,40}$/', $v) ? $v : '';
    }

    /** Validate the public form. Returns ['data' => cleaned, 'errors' => [field => message]]. */
    public static function validate(array $in): array
    {
        $errors = [];
        $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 120);
        $email = mb_substr(trim((string)($in['email'] ?? '')), 0, 190);
        $business = mb_substr(trim((string)($in['business_name'] ?? '')), 0, 160);
        $phone = mb_substr(trim((string)($in['phone'] ?? '')), 0, 30);
        $message = trim((string)($in['message'] ?? ''));

        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Please enter your name.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($phone !== '' && !preg_match('/^\+?[0-9 ()\-]{6,30}$/', $phone)) {
            $errors['phone'] = 'Please enter a valid phone number, or leave it blank.';
        }
        $len = mb_strlen($message);
        if ($len < self::MESSAGE_MIN || $len > self::MESSAGE_MAX) {
            $errors['message'] = 'Tell us a little more (' . self::MESSAGE_MIN . '–' . self::MESSAGE_MAX . ' characters).';
        }

        return [
            'data' => [
                'name' => $name, 'email' => $email, 'business_name' => $business, 'phone' => $phone,
                'plan_key' => self::cleanKey((string)($in['plan'] ?? $in['plan_key'] ?? '')),
                'feature_key' => self::cleanKey((string)($in['feature'] ?? $in['feature_key'] ?? '')),
                'message' => $message,
            ],
            'errors' => $errors,
        ];
    }

    /** Human label for a plan or feature key, for the admin list and the email. */
    public static function interestLabel(string $plan, string $feature): string
    {
        $parts = [];
        if ($plan !== '') {
            $name = DB::value('SELECT name FROM plans WHERE `key` = ?', [$plan]);
            $parts[] = 'Plan: ' . ($name ?: $plan);
        }
        if ($feature !== '') {
            $f = FeatureRegistry::get($feature);
            $parts[] = 'Feature: ' . ($f['name'] ?? $feature);
        }
        return implode(' · ', $parts);
    }

    /** Store a request and return its public reference (e.g. CR-7F3K9Q2D). */
    public static function create(array $data, ?int $userId, string $ipHash): string
    {
        $ref = 'CR-' . strtoupper(substr(bin2hex(random_bytes(8)), 0, 8));
        DB::insert('contact_requests', [
            'ref' => $ref,
            'name' => $data['name'],
            'email' => $data['email'],
            'business_name' => $data['business_name'],
            'phone' => $data['phone'],
            'plan_key' => $data['plan_key'],
            'feature_key' => $data['feature_key'],
            'message' => $data['message'],
            'user_id' => $userId,
            'ip_hash' => $ipHash,
            'status' => 'new',
        ]);
        return $ref;
    }

    /** Email the support mailbox. Mailer logs instead of sending when SMTP is not configured. */
    public static function notifySupport(string $ref, array $data): bool
    {
        $to = trim((string)env('SUPPORT_EMAIL', ''));
        if ($to === '') {
            $to = 'support@localhost';
        }
        $lines = [
            "New contact request $ref",
            'Name: ' . $data['name'],
            'Email: ' . $data['email'],
            'Business: ' . ($data['business_name'] ?: '-'),
            'Phone: ' . ($data['phone'] ?: '-'),
            'Interest: ' . (self::interestLabel($data['plan_key'], $data['feature_key']) ?: '-'),
            '',
            $data['message'],
        ];
        return Mailer::send($to, "Contact request $ref", implode("\n", $lines));
    }

    /** Admin update: status and internal notes. */
    public static function update(int $id, string $status, string $notes): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Unknown status.');
        }
        DB::update('contact_requests', ['status' => $status, 'admin_notes' => mb_substr($notes, 0, 2000)], ['id' => $id]);
    }
}
