<?php
declare(strict_types=1);

namespace App\Services\Social;

/** Outbound social posting driver. Tokens are passed in decrypted and must never be logged. */
interface Poster
{
    public function key(): string;

    /**
     * @return array{status:string,external_id:?string} status 'sent' (went out) or 'simulated' (log driver)
     * @throws PosterException
     */
    public function post(string $pageId, string $token, string $message, string $link): array;

    /**
     * Confirm the page and token work before saving them.
     * @return string page display name
     * @throws PosterException
     */
    public function checkConnection(string $pageId, string $token): string;
}
