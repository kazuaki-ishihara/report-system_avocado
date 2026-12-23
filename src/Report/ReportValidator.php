<?php

declare(strict_types=1);

namespace App\Report;

/**
 * 登録の入力を検証する（F-04）。
 *
 * 入力は、前後の空白を除いた4項目（項目名をキーとする配列）。
 * 出力は、項目名をキーとする誤りメッセージの配列（誤りがなければ空）。
 *
 * 検証は項目ごとに V-01（必須）→ V-02（1行）→ V-03（文字数上限）の順に行い、
 * 1項目につき最初に見つかった誤りだけを返す（G-03）。
 */
final class ReportValidator
{
    /** 空白（半角・全角スペース、タブ、改行）だけからなる値を表す正規表現 */
    private const BLANK_PATTERN = '/\A[\s\x{3000}]*\z/u';

    /** 改行文字（LF、CR）を含むかを表す正規表現 */
    private const LINE_BREAK_PATTERN = '/[\r\n]/';

    /**
     * 項目名 => [表示名, 文字数の上限, 1行のみか]
     *
     * 検証の順序は、この配列の並びに従う。
     */
    private const RULES = [
        'name' => ['氏名', 100, true],
        'projectName' => ['案件名', 100, true],
        'workStatus' => ['現場作業状況', 500, false],
        'issue' => ['問題や困りごと', 500, false],
    ];

    /**
     * 入力を検証し、項目名をキーとする誤りメッセージの配列を返す。
     *
     * @param array<string, mixed> $values 項目名をキーとする入力値
     * @return array<string, string> 誤りがなければ空の配列
     */
    public function validate(array $values): array
    {
        $errors = [];

        foreach (self::RULES as $field => [$label, $limit, $oneLine]) {
            $value = self::valueOf($values, $field);
            $message = $this->checkField($value, $label, $limit, $oneLine);

            if ($message !== null) {
                $errors[$field] = $message;
            }
        }

        return $errors;
    }

    /**
     * 1項目を V-01 → V-02 → V-03 の順に検証し、最初の誤りのメッセージを返す。
     * 誤りがなければ null を返す。
     */
    private function checkField(string $value, string $label, int $limit, bool $oneLine): ?string
    {
        // V-01 必須：空白だけの値も未入力とみなす
        if (preg_match(self::BLANK_PATTERN, $value) === 1) {
            return "{$label}を入力してください。";
        }

        // V-02 1行：氏名、案件名は改行を含まないこと
        if ($oneLine && preg_match(self::LINE_BREAK_PATTERN, $value) === 1) {
            return "{$label}は1行で入力してください。";
        }

        // V-03 文字数上限：UTF-8 の文字（コードポイント）単位で数える
        if (mb_strlen($value, 'UTF-8') > $limit) {
            return "{$label}は上限文字以内で入力してください。";
        }

        return null;
    }

    /**
     * 項目の値を文字列として取り出す。項目がない場合、または文字列でない場合は空文字とする。
     *
     * @param array<string, mixed> $values
     */
    private static function valueOf(array $values, string $field): string
    {
        $value = $values[$field] ?? '';

        return is_string($value) ? $value : '';
    }
}
