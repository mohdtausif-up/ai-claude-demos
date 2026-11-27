<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Services\Ai\AiException;
use App\Services\Ai\Assistant;
use App\Services\Ai\Prompts;
use App\Services\Auth;
use App\Services\Entitlements;
use App\Services\Sites;

/** G17 AI writing assistant — owner pages and JSON API. Drafts are never published without an explicit accept. */
final class AiController
{
    private function guard(string $id, string $need): array
    {
        $user = Auth::requireOwner();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Csrf::check();
        }
        return [$user, Sites::forOwner($id, $user, $need)];
    }

    private function requireFeature(array $site): void
    {
        $st = Entitlements::status($site, Assistant::FEATURE);
        if ($st !== 'on') {
            json_response(['error' => $st === 'locked'
                ? 'The AI assistant is part of a higher plan. Contact us to unlock it.'
                : 'The AI assistant is turned off for your account.', 'locked' => true], 403);
        }
    }

    /** GET /dashboard/sites/{id}/ai */
    public function page(string $id): void
    {
        [$user, $site] = $this->guard($id, 'view');
        $status = Entitlements::status($site, Assistant::FEATURE);
        render('dashboard/ai_assistant', [
            'title' => 'AI writing assistant · ' . $site['name'],
            'user' => $user,
            'site' => $site,
            'status' => $status,
            'enabled' => Assistant::enabled($site),
            'aiStatus' => Assistant::status(),
            'credits' => Assistant::credits($site, $user),
            'tasks' => Prompts::TASKS,
            'languages' => Prompts::LANGUAGES,
            'canEdit' => in_array('edit', \App\Services\Sites::ROLE_CAN[$site['_role']] ?? [], true),
            'description' => (string)$site['description'],
        ], 'layouts/dashboard');
    }

    /** POST /api/sites/{id}/ai/settings  {enabled: bool} — the owner opts the page in. */
    public function settings(string $id): void
    {
        [, $site] = $this->guard($id, 'edit');
        $this->requireFeature($site);
        $in = input();
        $enabled = !empty($in['enabled']) && $in['enabled'] !== 'false';
        Sites::saveFeatureConfig($site, Assistant::FEATURE, ['enabled' => $enabled]);
        json_response(['ok' => true, 'enabled' => $enabled, 'message' => $enabled ? 'AI assistant is on for this page.' : 'AI assistant is off.']);
    }

    /** POST /api/sites/{id}/ai/generate  {task, input, language?} → draft text (not saved anywhere). */
    public function generate(string $id): void
    {
        [$user, $site] = $this->guard($id, 'edit');
        $this->requireFeature($site);
        $in = input();
        try {
            $draft = Assistant::generate(
                $site,
                $user,
                (string)($in['task'] ?? ''),
                str_in($in, 'input', Prompts::MAX_INPUT + 1),
                str_in($in, 'language', 40)
            );
        } catch (AiException $e) {
            json_response(['error' => $e->getMessage(), 'out_of_credits' => $e->getCode() === 402], $e->getCode() ?: 500);
        }
        json_response(['ok' => true, 'draft' => $draft]);
    }

    /**
     * POST /api/sites/{id}/ai/apply  {target: 'description', text}
     * The owner's accept step: copies the reviewed draft into the About field. Other fields are copied by the owner.
     */
    public function apply(string $id): void
    {
        [, $site] = $this->guard($id, 'edit');
        $this->requireFeature($site);
        $in = input();
        if (($in['target'] ?? '') !== 'description') {
            json_response(['error' => 'Choose a field to apply the draft to.'], 422);
        }
        $text = trim(\App\Services\Ai\Assistant::sanitize((string)($in['text'] ?? '')));
        if ($text === '') {
            json_response(['error' => 'The draft is empty.'], 422);
        }
        DB::update('sites', ['description' => $text], ['id' => $site['id']]);
        Sites::touch($site);
        json_response(['ok' => true, 'message' => 'Added to your About text. Review it, then save.']);
    }
}
