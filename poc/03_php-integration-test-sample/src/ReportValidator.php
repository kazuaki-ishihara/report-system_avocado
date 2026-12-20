<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

namespace App;

/**
 * 入力値の検証（設計書 F-04 の学習用サンプル）。
 *
 * 検証の内容
 *  V-01 必須（空白除去後に空なら誤り）
 *  V-02 1行（氏名、案件名は改行を含むと誤り）
 *  V-03 文字数上限（UTF-8 の文字単位）
 *
 * 処理の流れ: clean() で前後の空白を除く → validate() で検証する
 */
final class ReportValidator
{
    /**
     * 検証する項目の定義。
     * 形式: 項目名 => [表示名（誤りメッセージに使う）, 文字数上限, 1行に限るか]
     */
    private const FIELDS = [
        'name'        => ['氏名', 100, true],
        'project'     => ['案件名', 100, true],
        'site_status' => ['現場作業状況', 500, false],
        'problem'     => ['問題や困りごと', 500, false],
    ];

    /**
     * 前後の空白を除いた値の配列を作る。
     * 入力に無い項目は空文字として扱う（?? は左が未定義・null のとき右を使う）。
     *
     * @param array<string, mixed> $raw 利用者が送ってきた値（そのままの状態）
     * @return array<string, string>    項目名 => 前後の空白を除いた文字列
     */
    public static function clean(array $raw): array
    {
        $clean = [];
        // 定義されている項目だけを順に取り出す（余分な項目は無視される）
        foreach (array_keys(self::FIELDS) as $key) {
            // 値を文字列にし、前後の空白（半角・改行など）を取り除く
            $clean[$key] = trim((string) ($raw[$key] ?? ''));
        }
        return $clean;
    }

    /**
     * 項目ごとに検証し、誤りのあった項目だけを返す。
     * 1つの項目で誤りが見つかったら、その項目の残りの検証は行わない（continue）。
     *
     * @param array<string, string> $input 前後の空白を除いた値（clean() の結果）
     * @return array<string, string>       項目名 => 誤りメッセージ（誤りがなければ空の配列）
     */
    public static function validate(array $input): array
    {
        $errors = [];

        // 定義の順に、項目名・表示名・上限・1行の要否を取り出して検証する
        foreach (self::FIELDS as $key => [$label, $max, $singleLine]) {
            $value = $input[$key] ?? '';

            // V-01 必須: 空なら誤り
            if ($value === '') {
                $errors[$key] = "{$label}を入力してください。";
                continue;
            }
            // V-02 1行: 改行（\r または \n）を含むなら誤り（1行に限る項目のみ）
            if ($singleLine && preg_match('/[\r\n]/', $value) === 1) {
                $errors[$key] = "{$label}は1行で入力してください。";
                continue;
            }
            // V-03 文字数上限: mb_strlen で「文字」単位に数える（日本語 1 文字は 1）
            if (mb_strlen($value, 'UTF-8') > $max) {
                $errors[$key] = "{$label}は{$max}文字以内で入力してください。";
            }
        }

        return $errors;
    }
}
