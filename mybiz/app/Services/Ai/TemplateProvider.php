<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Offline, deterministic drafts. Default provider and the one used in tests.
 * It reads only the context fields passed in by Prompts (whitelisted, no contact details).
 */
final class TemplateProvider implements Provider
{
    public function key(): string
    {
        return 'template';
    }

    public function complete(string $system, string $user, int $maxTokens): string
    {
        // Prompts puts the structured context on a "CONTEXT: {...}" line as JSON.
        $ctx = [];
        if (preg_match('/^CONTEXT: (\{.*\})$/m', $user, $m)) {
            $ctx = json_decode($m[1], true) ?: [];
        }
        $task = (string)($ctx['task'] ?? 'description');
        $name = (string)($ctx['business'] ?? 'our business');
        $cat = (string)($ctx['category'] ?? 'local business');
        $city = trim((string)($ctx['city'] ?? ''));
        $where = $city !== '' ? " in $city" : '';
        $input = trim((string)($ctx['input'] ?? ''));
        $lang = (string)($ctx['language'] ?? 'English');
        // Make the owner's notes read as a sentence when they were typed without punctuation.
        $sentence = $input !== '' ? rtrim($input, '.!? ') . '. ' : '';

        $text = match ($task) {
            'description' => "$name is a $cat$where. " . $sentence
                . 'We focus on quality, friendly service and good value, and we would love to welcome you. Stop by or get in touch to find out more.',
            'catalog_description' => ($input !== '' ? $input : "A popular choice at $name.") . ' Freshly prepared and great value. Ask our team for details.',
            'offer_text' => ($input !== '' ? $input : "Special offer at $name") . ' — limited time only. Mention this offer when you visit.',
            'faq' => "Q: What are your opening hours?\nA: Please see the hours shown on our page.\n\nQ: How can I contact $name?\nA: Use the Call, WhatsApp or Enquiry buttons on this page.",
            'review_reply' => 'Thank you for your feedback' . ($input !== '' ? ': "' . mb_substr($input, 0, 80) . '"' : '') . '. We appreciate you taking the time to write to us, and we look forward to seeing you again at ' . $name . '.',
            'translate' => "[$lang] " . $input,
            default => $input,
        };
        return mb_substr($text, 0, max(1, $maxTokens * 4));
    }
}
