<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Builds prompts from a whitelisted set of fields. Contact details, owner identity and
 * customer personal data are never part of the context.
 */
final class Prompts
{
    public const MAX_INPUT = 1000;

    /** task => [label, max output tokens, credits per generation] */
    public const TASKS = [
        'description' => ['About / description', 300, 1],
        'catalog_description' => ['Catalog item description', 200, 1],
        'offer_text' => ['Offer text', 150, 1],
        'faq' => ['FAQ entries', 500, 1],
        'review_reply' => ['Reply to a review', 250, 1],
        'translate' => ['Translate text', 600, 1],
    ];

    public const LANGUAGES = ['English', 'Hindi', 'Tamil', 'Telugu', 'Kannada', 'Malayalam', 'Bengali', 'Marathi', 'Gujarati', 'Spanish', 'French', 'German', 'Arabic', 'Portuguese'];

    /** @return array{0:string,1:string,2:array} [system, user, context] */
    public static function build(string $task, array $site, string $categoryLabel, string $input, string $language = ''): array
    {
        $ctx = [
            'task' => $task,
            'business' => mb_substr((string)($site['name'] ?? ''), 0, 120),
            'category' => mb_substr($categoryLabel !== '' ? $categoryLabel : 'local business', 0, 60),
            'city' => mb_substr((string)($site['city'] ?? ''), 0, 60),
            'input' => mb_substr(trim($input), 0, self::MAX_INPUT),
        ];
        if ($task === 'translate') {
            $ctx['language'] = in_array($language, self::LANGUAGES, true) ? $language : 'English';
        }
        $system = 'You write short, friendly, factual marketing copy for a small local business web page. '
            . 'Plain text only: no HTML, no markdown headings. Do not invent prices, awards or claims that are not in the input. '
            . 'Keep it short. The owner will review your draft before it is published.';
        $instruction = match ($task) {
            'description' => 'Write a 2 to 4 sentence About text for this business. Use the notes if provided.',
            'catalog_description' => 'Write a one-sentence appealing description for this catalog item.',
            'offer_text' => 'Write one short, clear offer announcement (at most 2 sentences).',
            'faq' => 'Write 3 common customer questions and short answers for this business, as "Q: ... / A: ..." pairs.',
            'review_reply' => 'Write a warm, professional reply to this customer review. Do not name the reviewer.',
            'translate' => 'Translate the text into ' . ($ctx['language'] ?? 'English') . '. Keep the meaning and tone. Output only the translation.',
            default => 'Write helpful text.',
        };
        $user = $instruction . "\n\nCONTEXT: " . json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return [$system, $user, $ctx];
    }
}
