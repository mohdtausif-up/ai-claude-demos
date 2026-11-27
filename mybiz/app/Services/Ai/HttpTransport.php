<?php
declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;

/** Minimal JSON POST transport. Injected so tests never touch the network. */
interface HttpTransport
{
    /**
     * @param array<int,string> $headers  "Name: value" strings
     * @return array{code:int, body:string}
     * @throws RuntimeException when the service cannot be reached
     */
    public function post(string $url, array $headers, string $body, int $connectTimeout, int $timeout): array;
}
