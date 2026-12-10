<?php

declare(strict_types=1);

namespace App\Logging;

use Throwable;

interface LoggerInterface
{
    public function error(
        string $message,
        ?Throwable $exception = null
    ): void;
}
