<?php
declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;

/** Owner-facing AI error. The code is the HTTP status to return (402 = out of credits, 403 = not enabled). */
final class AiException extends RuntimeException
{
}
