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

    /**
     * レポート一覧を取得する。
     *
     * @return array<int, array<string, mixed>> レポート一覧
     */
    public function findAll(): array
    {
        return $this->repository->findAll();
    }

    /**
     * 指定IDのレポートを取得する。
     *
     * @param int $id レポートID
     * @return array<string, mixed>|null レポート。存在しない場合はnull
     */
    public function findById(int $id): ?array
    {
        return $this->repository->findById($id);
    }
}
