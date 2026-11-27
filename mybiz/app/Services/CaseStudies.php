<?php
declare(strict_types=1);

namespace App\Services;

/** Public URLs for case-study sub-pages (Phase 6 / WS4). */
final class CaseStudies
{
    /** Root-relative path of one case study. Custom-domain sites live at the domain root. */
    public static function path(array $site, int $id): string
    {
        return Domains::primaryFor($site) !== null
            ? '/case/' . $id
            : '/' . $site['slug'] . '/case/' . $id;
    }
}
