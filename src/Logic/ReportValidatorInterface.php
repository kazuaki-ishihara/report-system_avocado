<?php

declare(strict_types=1);

namespace App\Logic;

interface ReportValidatorInterface
{
    public function validate(array $input): array;
}
