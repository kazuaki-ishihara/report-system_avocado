<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

namespace Tests\Unit;

use App\ReportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ReportService のうち、DB を使わない計算部分の単体テスト。
 *
 * 対象: parsePage（ページ番号の解釈）、totalPages（総ページ数）、resolvePage（表示ページの決定）
 * 対象外: register / listPage（ReportRepository を使うため結合テストで確認する）
 */
#[CoversClass(ReportService::class)]
final class ReportServiceTest extends TestCase
{
    /** 正しいページ番号は、そのまま整数として返る */
    #[Test]
    public function parsePageReturnsGivenNumber(): void
    {
        $this->assertSame(3, ReportService::parsePage('3'));
    }

    /**
     * 解釈できない値・1未満の値は 1 ページ目になる
     * （null、空文字、数値でない文字、0、負数、小数）
     */
    #[Test]
    #[DataProvider('invalidPageProvider')]
    public function parsePageFallsBackToFirstPage(?string $raw): void
    {
        $this->assertSame(1, ReportService::parsePage($raw));
    }

    /** @return array<string, array{0: ?string}> */
    public static function invalidPageProvider(): array
    {
        return [
            'null（指定なし）' => [null],
            '空文字' => [''],
            '数値でない' => ['abc'],
            '0' => ['0'],
            '負数' => ['-1'],
            '小数' => ['1.5'],
        ];
    }

    /** 件数が 0 なら 0 ページ */
    #[Test]
    public function totalPagesIsZeroWhenNoRecords(): void
    {
        $this->assertSame(0, ReportService::totalPages(0));
    }

    /**
     * 1ページ 20 件で切り上げる境界値
     * 1件 → 1ページ、20件 → 1ページ、21件 → 2ページ、40件 → 2ページ、41件 → 3ページ
     */
    #[Test]
    #[DataProvider('totalPagesProvider')]
    public function totalPagesRoundsUpBy20(int $totalCount, int $expected): void
    {
        $this->assertSame($expected, ReportService::totalPages($totalCount));
    }

    /** @return array<string, array{0: int, 1: int}> */
    public static function totalPagesProvider(): array
    {
        return [
            '1件' => [1, 1],
            '20件（1ページちょうど）' => [20, 1],
            '21件（2ページ目が必要）' => [21, 2],
            '40件（2ページちょうど）' => [40, 2],
            '41件' => [41, 3],
        ];
    }

    /** 要求が範囲内なら、そのページを返す */
    #[Test]
    public function resolvePageKeepsRequestedPageWithinRange(): void
    {
        $this->assertSame(2, ReportService::resolvePage(2, 3));
    }

    /** 要求が最後のページより大きい場合は、最後のページに寄せる */
    #[Test]
    public function resolvePageClampsToLastPageWhenTooLarge(): void
    {
        $this->assertSame(2, ReportService::resolvePage(99, 2));
    }

    /** 総ページが 0（件数 0）のときは、要求に関係なく 1 ページ目 */
    #[Test]
    public function resolvePageIsFirstPageWhenNoPages(): void
    {
        $this->assertSame(1, ReportService::resolvePage(3, 0));
    }

    /** 1ページ 20 件の定数は 20 */
    #[Test]
    public function pageSizeIsTwenty(): void
    {
        $this->assertSame(20, ReportService::PAGE_SIZE);
    }
}
