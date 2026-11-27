<?php
declare(strict_types=1);

namespace App\Services\Ai;

/** Text-generation provider. Implementations must never log prompts or keys. */
interface Provider
{
    public function key(): string;

    /** @return string raw model text (sanitised by Assistant before it reaches the owner) */
    public function complete(string $system, string $user, int $maxTokens): string;
}
