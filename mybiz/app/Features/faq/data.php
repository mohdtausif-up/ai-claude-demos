<?php
declare(strict_types=1);

use App\Core\DB;

return function (array $site, array $ent, array $ctx): ?array {
    $limit = (int)($ent['limits']['items'] ?? 10);
    $rows = DB::all('SELECT id, question, answer FROM faqs WHERE site_id = ? AND is_active = 1 ORDER BY sort_order, id' . ($limit === -1 ? '' : ' LIMIT ' . max(0, $limit)), [$site['id']]);
    $rows = \App\Services\Translator::rows('faqs', $rows);
    if (!$rows) {
        return null;
    }
    return [
        'faqs' => $rows,
        // Extra structured data merged into the page by SiteRenderer.
        '_jsonld' => ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => [
            '@type' => 'Question', 'name' => $f['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']],
        ], $rows)],
    ];
};
