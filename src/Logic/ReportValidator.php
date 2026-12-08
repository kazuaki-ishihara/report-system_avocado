<?php

declare(strict_types=1);

namespace App\Logic;

/**
 * レポートの入力値を検証する。
 */
final class ReportValidator
{
    /**
     * 必須項目の入力値を検証する。
     *
     * @param array<string, mixed> $input 入力データ
     * @return array<string, string> 項目ごとのエラーメッセージ
     */
    public function validate(array $input): array
    {
        $errors = [];

        $requiredFields = [
            'name',
            'project_name',
            'work_status',
        ];

        foreach ($requiredFields as $field) {
            $value = $input[$field] ?? '';

            if (trim(str_replace('　', ' ', (string) $value)) === '') {
                $errors[$field] = '必須項目を入力してください。';
            }
        }

        return $errors;
    }
}
