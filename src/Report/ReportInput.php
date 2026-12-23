<?php

declare(strict_types=1);

namespace App\Report;

/**
 * 登録の要求の本文から4項目を取り出す（F-03）。
 *
 * 前後の空白（全角スペースを含む）を除く。途中の空白は残す。
 * 項目が送信されていない場合、または文字列でない場合は空文字とする。
 */
final class ReportInput
{
    /** 前後の空白（半角・全角スペース、タブ、改行）を表す正規表現 */
    private const TRIM_PATTERN = '/^[\s\x{3000}]+|[\s\x{3000}]+$/u';

    public function __construct(
        public readonly string $name,
        public readonly string $projectName,
        public readonly string $workStatus,
        public readonly string $issue,
    ) {
    }

    /**
     * 要求の本文（JSON をデコードした配列）から入力を作る。
     *
     * @param array<string, mixed> $body
     */
    public static function fromArray(array $body): self
    {
        return new self(
            self::valueOf($body, 'name'),
            self::valueOf($body, 'projectName'),
            self::valueOf($body, 'workStatus'),
            self::valueOf($body, 'issue'),
        );
    }

    /**
     * 項目の値を文字列にし、前後の空白を除く。
     *
     * @param array<string, mixed> $body
     */
    private static function valueOf(array $body, string $key): string
    {
        $value = $body[$key] ?? '';

        if (!is_string($value)) {
            return '';
        }

        return preg_replace(self::TRIM_PATTERN, '', $value) ?? '';
    }
}
