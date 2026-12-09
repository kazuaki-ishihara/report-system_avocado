<?php

declare(strict_types=1);

namespace App\Services;

interface ReportServiceInterface
{
    public function create(array $input): array;
}
