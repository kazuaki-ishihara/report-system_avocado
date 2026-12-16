<?php

declare(strict_types=1);

namespace App\Repositories;

interface ReportRepositoryInterface
{
    public function save(array $input): array;

    /**
     * レポート一覧を取得する。
     *
     * @return array<int, array<string, mixed>> レポート一覧
     */
    public function findAll(): array;

    /**
     * 指定IDのレポートを取得する。
     *
     * @param int $id レポートID
     * @return array<string, mixed>|null レポート。存在しない場合はnull
     */
    public function findById(int $id): ?array;
}
