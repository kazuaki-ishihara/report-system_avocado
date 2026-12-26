<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Report\ReportService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：一覧のページ計算（F-05 の P-02 部分）
 * 設計：テスト設計 3.1
 *
 * 外部の DB や HTTP は使わない。ページ計算は、静的メソッドとして呼び出す。
 */
final class ReportServiceTest extends TestCase
{
    /**
     * UT-REPORT_REGISTER-007：ページ番号の解釈。省略、数値でない、1未満は1とする。
     * 対応：P-02 手順1、K-08、F-05
     *
     * 前提条件：ページ番号として、省略（null）、「abc」、「0」、「-1」、「2」を用いる。
     * 操作手順：ページ番号を解釈する。
     * 期待される結果：省略、「abc」、「0」、「-1」は1になる。「2」は2になる。
     *
     */
    #[DataProvider('ページ番号の一覧')]
    public function testUT007_ページ番号を整数として解釈し_不正値は1とする(?string $raw, int $expected): void
    {
        $this->assertSame($expected, ReportService::parsePage($raw));
    }

    /**
     * @return array<int|string, array{?string, int}>
     */
    public static function ページ番号の一覧(): array
    {
        return [
            '省略' => [null, 1],
            '数値でない（abc）' => ['abc', 1],
            '0' => ['0', 1],
            '負の数（-1）' => ['-1', 1],
            '2' => ['2', 2],
        ];
    }

    /**
     * UT-REPORT_REGISTER-008：総件数から総ページ数を求める（1ページ20件）。
     * 対応：P-02 手順3、F-05
     *
     * 前提条件：総件数として、0、1、20、21、40、41を用いる。
     * 操作手順：総ページ数を求める。
     * 期待される結果：順に 0、1、1、2、2、3 となる。
     */
    public function testUT008_総件数から総ページ数を求める(): void
    {
        $counts = [0, 1, 20, 21, 40, 41];
        $expected = [0, 1, 1, 2, 2, 3];

        $actual = array_map(
            static fn (int $count): int => ReportService::totalPages($count),
            $counts
        );

        $this->assertSame($expected, $actual);
    }

    /**
     * UT-REPORT_REGISTER-009：要求ページが総ページ数を超える場合は最後のページ、総ページ数が0なら1とする。
     * 対応：P-02 手順4、K-08、F-05
     *
     * 前提条件：(a) 総ページ数3、要求ページ7。(b) 総ページ数0、要求ページ2。
     * 操作手順：表示するページを決める。
     * 期待される結果：(a) は3、(b) は1 となる。
     */
    public function testUT009_要求ページが範囲外なら最後のページ_総ページ0なら1(): void
    {
        $this->assertSame(3, ReportService::resolvePage(7, 3));
        $this->assertSame(1, ReportService::resolvePage(2, 0));
    }
}
