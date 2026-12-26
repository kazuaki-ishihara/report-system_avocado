<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Routing\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：経路の定義（F-02）
 * 設計：テスト設計 単体（UT-ROUTING-001〜UT-ROUTING-003）
 *
 * Route は、パス、メソッド、振り分け先の機能、500 の本文を保持する。
 */
final class RouteTest extends TestCase
{
    /**
     * UT-ROUTING-001：経路 1 件の生成と項目の取得。
     * 対応：F-02、2.1、R-005
     *
     * 前提条件：なし。
     * 操作手順：パス `/api/reports`、メソッド `GET`、機能 `report-register`、
     *           500 の本文「登録できませんでした。」で Route を生成し、各項目を取得する。
     * 期待される結果：path()、method()、feature()、databaseFailureMessage() が指定した値を返す。
     */
    public function testUT201_経路の項目を取得できる(): void
    {
        $route = new Route('/api/reports', 'GET', 'report-register', '登録できませんでした。');

        $this->assertSame('/api/reports', $route->path());
        $this->assertSame('GET', $route->method());
        $this->assertSame('report-register', $route->feature());
        $this->assertSame('登録できませんでした。', $route->databaseFailureMessage());
    }

    /**
     * UT-ROUTING-002：経路のパスの制約。
     * 対応：F-02、2.1
     *
     * 前提条件：なし。
     * 操作手順：次の 3 通りのパスで Route を生成する。
     *           1. `reports`（`/api/` で始まらない）
     *           2. `/reports`（`/api/` で始まらない）
     *           3. `/api/reports/`（末尾にスラッシュがある）
     * 期待される結果：3 通りとも InvalidArgumentException を投げる。
     */
    #[DataProvider('不正なパスの一覧')]
    public function testUT202_パスの制約を満たさない場合は例外を投げる(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Route($path, 'GET', 'report-register', '登録できませんでした。');
    }

    /**
     * UT-ROUTING-002 の入力データ：不正なパスの一覧。
     * 各要素は、パスの値 1 つ（期待される結果は例外）。
     *
     * @return array<string, array{string}>
     */
    public static function 不正なパスの一覧(): array
    {
        return [
            '/api/ で始まらない（相対）' => ['reports'],
            '/api/ で始まらない（/reports）' => ['/reports'],
            '末尾にスラッシュがある' => ['/api/reports/'],
        ];
    }

    /**
     * UT-ROUTING-003：メソッド、機能、本文の制約。
     * 対応：F-02、2.1、2.2
     *
     * 前提条件：なし。
     * 操作手順：次の 4 通りで Route を生成する。
     *           1. メソッドを `PUT` にする。
     *           2. メソッドを `get`（小文字）にする。
     *           3. 機能を一覧に無い `unknown` にする。
     *           4. 500 の本文を空の文字列にする。
     * 期待される結果：4 通りとも InvalidArgumentException を投げる。
     */
    #[DataProvider('不正な項目の一覧')]
    public function testUT203_メソッド、機能、本文の制約を満たさない場合は例外を投げる(
        string $method,
        string $feature,
        string $message,
    ): void {
        $this->expectException(InvalidArgumentException::class);

        new Route('/api/reports', $method, $feature, $message);
    }

    /**
     * UT-ROUTING-003 の入力データ：不正な項目の一覧。
     * 各要素は、メソッド、機能、500 の本文の順（期待される結果は例外）。
     *
     * @return array<string, array{string, string, string}>
     */
    public static function 不正な項目の一覧(): array
    {
        return [
            'メソッドが PUT' => ['PUT', 'report-register', '登録できませんでした。'],
            'メソッドが小文字の get' => ['get', 'report-register', '登録できませんでした。'],
            '機能が一覧に無い' => ['GET', 'unknown', '登録できませんでした。'],
            '本文が空' => ['GET', 'report-register', ''],
        ];
    }
}
