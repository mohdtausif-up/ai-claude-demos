<?php
declare(strict_types=1);

use App\Services\Embeds;
use App\Services\Sites;

return function (array $site, array $ent, array $ctx): ?array {
    $cfg = Sites::featureConfig($site, 'social_feed');
    $limit = (int)($ent['limits']['posts'] ?? 0);
    $posts = [];
    foreach ((array)($cfg['instagram'] ?? []) as $u) {
        if (($e = Embeds::instagram((string)$u)) && ($limit === -1 || count($posts) < $limit)) {
            $posts[] = $e;
        }
    }
    $fb = !empty($cfg['facebook']) ? Embeds::facebookPage((string)$cfg['facebook']) : null;
    return ($posts || $fb) ? ['instagram' => $posts, 'facebook' => $fb] : null;
};
