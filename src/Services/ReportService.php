<?php

declare(strict_types=1);

namespace App\Services;

use App\Logic\ReportValidatorInterface;
use App\Repositories\ReportRepositoryInterface;

final class ReportService implements ReportServiceInterface
{
    public function __construct(
        private readonly ReportValidatorInterface $validator,
        private readonly ReportRepositoryInterface $repository
    ) {
    }

    /**
     * レポートを検証し、問題がなければ保存する。
     *
     * @param array $input レポートの入力データ
     * @return array 処理結果
     */
    public function create(array $input): array
    {
        $errors = $this->validator->validate($input);

        if ($errors !== []) {
            return [
                'success' => false,
                'errors' => $errors,
            ];
        }

        $savedReport = $this->repository->save($input);

        return [
            'success' => true,
            'data' => $savedReport,
        ];
    }
}
