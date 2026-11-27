<?php
declare(strict_types=1);

namespace App\Services\Social;

use RuntimeException;

/** A failed post. $retryable=false means stop trying (e.g. revoked token); true means back off and retry. */
final class PosterException extends RuntimeException
{
    public function __construct(string $message, private readonly bool $retryable)
    {
        parent::__construct($message);
    }

    public function retryable(): bool
    {
        return $this->retryable;
    }
}
