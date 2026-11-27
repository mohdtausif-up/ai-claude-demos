<?php
declare(strict_types=1);

namespace App\Services\Social;

/** Default driver: nothing leaves the platform. Posts are marked 'simulated' so owners can see the queue working. */
final class LogPoster implements Poster
{
    public function key(): string
    {
        return 'log';
    }

    public function post(string $pageId, string $token, string $message, string $link): array
    {
        return ['status' => 'simulated', 'external_id' => 'sim-' . bin2hex(random_bytes(6))];
    }

    public function checkConnection(string $pageId, string $token): string
    {
        return 'Simulated page ' . substr($pageId, -4);
    }
}
