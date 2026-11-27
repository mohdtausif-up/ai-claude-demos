<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Template marketplace (PRD §4.6 / A12): designers submit page layouts, admins review and publish them.
 * A published submission becomes a row in `templates`, so owners pick it in the existing template picker and
 * the renderer needs no changes. Revenue share is recorded as data only — no payouts are made here.
 *
 * Lifecycle: draft → submitted → approved → published ⇄ unpublished;  submitted → rejected → (edit) → draft.
 */
final class Marketplace
{
    public const HERO = ['center', 'split', 'cover'];
    public const CARDS = ['grid', 'list'];
    public const TIERS = ['free', 'premium'];
    public const DEFAULT_SHARE = 70.0;

    public const STATUS_LABELS = [
        'draft' => 'Draft', 'submitted' => 'Awaiting review', 'approved' => 'Approved (not live)',
        'rejected' => 'Needs changes', 'published' => 'Live', 'unpublished' => 'Unpublished',
    ];

    /** Allowed transitions by action. */
    public const ACTIONS = [
        'submit' => ['from' => ['draft', 'rejected'], 'to' => 'submitted'],
        'approve' => ['from' => ['submitted'], 'to' => 'approved'],
        'reject' => ['from' => ['submitted'], 'to' => 'rejected'],
        'publish' => ['from' => ['approved', 'unpublished'], 'to' => 'published'],
        'unpublish' => ['from' => ['published'], 'to' => 'unpublished'],
    ];

    public static function canAct(string $status, string $action): bool
    {
        return in_array($status, self::ACTIONS[$action]['from'] ?? [], true);
    }

    /** Pure: the templates.key used for a published marketplace template. */
    public static function templateKey(int $marketplaceId): string
    {
        return 'mp-' . $marketplaceId;
    }

    /**
     * Pure: validate designer-editable fields of a template submission.
     * @return array{0:?array,1:array} [clean, field => message]
     */
    public static function validateTemplate(array $in): array
    {
        $errors = [];
        $title = trim((string)($in['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 100) {
            $errors['title'] = 'Title must be 3–100 characters.';
        }
        $hero = (string)($in['hero'] ?? '');
        if (!in_array($hero, self::HERO, true)) {
            $errors['hero'] = 'Choose a hero style.';
        }
        $cards = (string)($in['cards'] ?? '');
        if (!in_array($cards, self::CARDS, true)) {
            $errors['cards'] = 'Choose a card layout.';
        }
        $tier = (string)($in['tier'] ?? 'premium');
        if (!in_array($tier, self::TIERS, true)) {
            $errors['tier'] = 'Choose free or premium.';
        }
        if ($errors) {
            return [null, $errors];
        }
        return [[
            'title' => mb_substr($title, 0, 100),
            'description' => mb_substr(trim((string)($in['description'] ?? '')), 0, 255),
            'layout' => ['hero' => $hero, 'cards' => $cards],
            'tier' => $tier,
        ], []];
    }

    /** Pure: validate designer profile fields. */
    public static function validateDesigner(array $in): array
    {
        $errors = [];
        $name = trim((string)($in['display_name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['display_name'] = 'Display name must be 2–100 characters.';
        }
        $email = trim((string)($in['contact_email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['contact_email'] = 'Enter a valid contact email.';
        }
        $web = trim((string)($in['website'] ?? ''));
        if ($web !== '' && !preg_match('#^https://[^\s/]+\.[^\s/]+#i', $web)) {
            $errors['website'] = 'Website must start with https://';
        }
        if ($errors) {
            return [null, $errors];
        }
        return [['display_name' => mb_substr($name, 0, 100), 'contact_email' => mb_substr($email, 0, 190), 'website' => mb_substr($web, 0, 255)], []];
    }

    /** Pure: revenue share as a percentage, 0–100, two decimals. */
    public static function validateShare(mixed $v): ?float
    {
        if (!is_numeric($v) || (float)$v < 0 || (float)$v > 100) {
            return null;
        }
        return round((float)$v, 2);
    }

    public static function designerFor(int $userId): ?array
    {
        return DB::one('SELECT * FROM designer_profiles WHERE user_id = ?', [$userId]);
    }

    public static function saveDesigner(int $userId, array $clean): int
    {
        $existing = self::designerFor($userId);
        if ($existing) {
            DB::update('designer_profiles', $clean, ['id' => $existing['id']]);
            return (int)$existing['id'];
        }
        return DB::insert('designer_profiles', $clean + ['user_id' => $userId]);
    }

    /** Designer's own submissions. */
    public static function forDesigner(int $designerId): array
    {
        return DB::all('SELECT * FROM marketplace_templates WHERE designer_id = ? ORDER BY updated_at DESC', [$designerId]);
    }

    /**
     * Create or update a designer's draft (editing a submitted/approved item is not allowed until it is back in draft).
     * @return array{0:?int,1:array} [id, errors]
     */
    public static function saveDraft(int $designerId, ?int $id, array $clean, ?int $previewMediaId): array
    {
        if (isset($clean['layout']) && is_array($clean['layout'])) {
            $clean['layout'] = jencode($clean['layout']);
        }
        if ($id) {
            $row = DB::one('SELECT * FROM marketplace_templates WHERE id = ? AND designer_id = ?', [$id, $designerId]);
            if (!$row) {
                return [null, ['form' => 'Submission not found.']];
            }
            if (!in_array($row['status'], ['draft', 'rejected'], true)) {
                return [null, ['form' => 'This template is under review or live. Ask an admin to unpublish it before editing.']];
            }
            $data = $clean + ['status' => 'draft'];
            if ($previewMediaId) {
                $data['preview_media_id'] = $previewMediaId;
            }
            DB::update('marketplace_templates', $data, ['id' => $id]);
            return [$id, []];
        }
        $data = $clean + ['designer_id' => $designerId, 'status' => 'draft', 'preview_media_id' => $previewMediaId];
        return [DB::insert('marketplace_templates', $data), []];
    }

    /** Apply a lifecycle action. @return array{0:bool,1:string} [ok, message] */
    public static function act(int $id, string $action, array $admin, ?string $note = null, ?float $share = null, ?int $designerId = null): array
    {
        $row = $designerId
            ? DB::one('SELECT * FROM marketplace_templates WHERE id = ? AND designer_id = ?', [$id, $designerId])
            : DB::one('SELECT * FROM marketplace_templates WHERE id = ?', [$id]);
        if (!$row) {
            return [false, 'Template not found.'];
        }
        if (!isset(self::ACTIONS[$action])) {
            return [false, 'Unknown action.'];
        }
        if (!self::canAct((string)$row['status'], $action)) {
            return [false, 'Cannot ' . $action . ' a template that is “' . (self::STATUS_LABELS[$row['status']] ?? $row['status']) . '”.'];
        }
        $note = mb_substr(trim((string)$note), 0, 500);
        switch ($action) {
            case 'submit':
                DB::update('marketplace_templates', ['status' => 'submitted', 'submitted_at' => now_sql(), 'review_note' => ''], ['id' => $id]);
                return [true, 'Submitted for review. We will let you know the outcome.'];
            case 'approve':
                DB::update('marketplace_templates', [
                    'status' => 'approved', 'review_note' => $note, 'reviewed_at' => now_sql(), 'reviewed_by' => $admin['id'] ?? null,
                    'revenue_share_pct' => $share ?? self::DEFAULT_SHARE,
                ], ['id' => $id]);
                return [true, 'Approved. Publish it when you are ready.'];
            case 'reject':
                DB::update('marketplace_templates', ['status' => 'rejected', 'review_note' => $note, 'reviewed_at' => now_sql(), 'reviewed_by' => $admin['id'] ?? null], ['id' => $id]);
                return [true, 'Sent back to the designer with your note.'];
            case 'publish':
                self::publish($row);
                DB::update('marketplace_templates', ['status' => 'published', 'reviewed_at' => now_sql()], ['id' => $id]);
                return [true, 'Published — owners can now pick this template.'];
            case 'unpublish':
                if ($row['template_id']) {
                    // Existing sites keep their template (the renderer does not check is_active); only new picks stop.
                    DB::update('templates', ['is_active' => 0], ['id' => $row['template_id']]);
                }
                DB::update('marketplace_templates', ['status' => 'unpublished'], ['id' => $id]);
                return [true, 'Unpublished. Sites already using it keep their design.'];
        }
        return [false, 'Unknown action.'];
    }

    /** Create or reactivate the templates row that owners pick from. */
    private static function publish(array $row): void
    {
        $layout = jdecode($row['layout'], []);
        $data = [
            'name' => (string)$row['title'], 'description' => (string)$row['description'],
            'config' => jencode(['hero' => $layout['hero'] ?? 'center', 'cards' => $layout['cards'] ?? 'grid']),
            'tier' => (string)$row['tier'], 'is_active' => 1,
        ];
        if ($row['template_id']) {
            DB::update('templates', $data, ['id' => $row['template_id']]);
            return;
        }
        $key = self::templateKey((int)$row['id']);
        $tplId = DB::insert('templates', $data + ['key' => $key, 'sort' => 100 + (int)$row['id']]);
        DB::update('marketplace_templates', ['template_id' => $tplId], ['id' => $row['id']]);
    }
}
