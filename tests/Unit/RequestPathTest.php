<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Routing\RequestPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：要求のパスの取り出し（F-07）
 * 設計：テスト設計 単体（UT-ROUTING-012、UT-ROUTING-013）
 */
final class RequestPathTest extends TestCase
{
    /**
     * UT-ROUTING-012：クエリ文字列を除いたパスを返す。
     * 対応：F-07、P-01（手順 1）
     *
     * 前提条件：なし。
     * 操作手順：RequestPath::fromUri に `/api/reports?page=2`、`/api/reports` を渡す。
     * 期待される結果：どちらも `/api/reports` を返す（`?` 以降を含まない）。
     */
    #[DataProvider('クエリ文字列の除去の一覧')]
    public function testUT212_クエリ文字列を除いたパスを返す(string $uri, string $expected): void
    {
        // 期待：入力の URI から `?` 以降を取り除いたパスが返る。
        $this->assertSame($expected, RequestPath::fromUri($uri));
    }

    /**
     * UT-ROUTING-012 の入力データ：クエリ文字列の除去の一覧。
     * 各要素は、入力の URI と期待されるパスの順。
     *
     * @return array<string, array{string, string}>
     */
    public static function クエリ文字列の除去の一覧(): array
    {
        return [
            'クエリ文字列あり' => ['/api/reports?page=2', '/api/reports'],
            'クエリ文字列なし' => ['/api/reports', '/api/reports'],
        ];
    }

    /**
     * UT-ROUTING-013：パスは変換せず、取り出せない場合は斜線を返す。
     * 対応：F-07、P-01、T-02、B-1
     *
     * 前提条件：なし。
     * 操作手順：RequestPath::fromUri に次の値を渡す。
     *           1. `/api/%72eports`（パーセントエンコードを含む）
     *           2. `/API/reports`（大文字を含む）
     *           3. `http:///example.com`（parse_url が false を返す値）
     * 期待される結果：
     *   - 1 は `/api/%72eports` をそのまま返す（デコードしない）。
     *   - 2 は `/API/reports` をそのまま返す（小文字に変換しない）。
     *   - 3 は `/` を返す。
     */
    #[DataProvider('変換しない値の一覧')]
    public function testUT213_パスは変換せず取り出せない場合は斜線を返す(string $uri, string $expected): void
    {
        // 手順：データの URI を渡して、取り出したパスを得る。
        $path = RequestPath::fromUri($uri);

        // 期待：パーセントエンコードと大文字を保ったまま返り、取り出せない値は斜線になる。
        $this->assertSame($expected, $path);
    }

    /**
     * UT-ROUTING-013 の入力データ：変換しない値の一覧。
     * 各要素は、入力の URI と期待される値の順。
     *
     * @return array<string, array{string, string}>
     */
    public static function 変換しない値の一覧(): array
    {
        return [
            'パーセントエンコードをデコードしない' => ['/api/%72eports', '/api/%72eports'],
            '大文字を小文字にしない' => ['/API/reports', '/API/reports'],
            '取り出せない場合は斜線' => ['http:///example.com', '/'],
        ];
    }
}
