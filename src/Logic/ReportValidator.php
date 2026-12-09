<?php

declare(strict_types=1);

namespace App\Logic;

/**
 * レポートの入力値を検証する。
 */
final class ReportValidator implements ReportValidatorInterface
{
    /**
     * 各入力項目の最大文字数。
     */
    private const MAX_LENGTHS = [
        'name' => 100,
        'project_name' => 200,
        'work_status' => 5000,
        'issues' => 5000,
    ];

    /**
     * 必須項目と文字数を検証する。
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

        // 必須項目を検証する。
        foreach ($requiredFields as $field) {
            $value = $input[$field] ?? '';

            if (trim(str_replace('　', ' ', (string) $value)) === '') {
                $errors[$field] = '必須項目を入力してください。';
            }
        }

        // 各項目の最大文字数を検証する。
        foreach (self::MAX_LENGTHS as $field => $maxLength) {
            $value = (string) ($input[$field] ?? '');

            if (mb_strlen($value, 'UTF-8') > $maxLength) {
                $errors[$field] = '入力できる文字数を超えています。';
            }
        }

        return $errors;
    }
}
