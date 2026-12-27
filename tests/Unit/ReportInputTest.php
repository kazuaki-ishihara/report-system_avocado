<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Report\ReportInput;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：入力の取り出し（F-03）
 * 設計：テスト設計 3.1
 */
final class ReportInputTest extends TestCase
{
    /**
     * UT-REPORT_REGISTER-001：4項目の前後の空白（全角スペースを含む）が除かれ、途中の空白は残る。
     * 対応：F-03、G-07、P-01 手順1、K-02
     *
     * 前提条件：4項目の前後に半角スペース、全角スペース、タブ、改行を含む。
     *           項目の途中に空白を含む値もある。
     * 操作手順：要求の本文から入力を取り出す。
     * 期待される結果：4項目の前後の空白がすべて除かれる。途中の空白は残る。
     */
    public function testUT001_前後の空白を除き_途中の空白は残す(): void
    {
        $body = [
            'name' => " \t山田　太郎\n",
            'projectName' => "\r\n　 基幹 システム　更改 \t",
            'workStatus' => "　\n設計書の 作成　 \t",
            'issue' => " 　\t問題 なし\n　",
        ];

        $input = ReportInput::fromArray($body);

        $this->assertSame('山田　太郎', $input->name);
        $this->assertSame('基幹 システム　更改', $input->projectName);
        $this->assertSame('設計書の 作成', $input->workStatus);
        $this->assertSame('問題 なし', $input->issue);
    }
}
