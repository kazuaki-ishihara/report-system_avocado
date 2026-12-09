<?php

declare(strict_types=1);

namespace App\Repositories;

interface ReportRepositoryInterface
{
    public function save(array $input): array;
}
