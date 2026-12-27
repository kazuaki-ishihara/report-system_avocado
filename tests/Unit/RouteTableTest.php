<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Routing\Route;
use App\Routing\RouteTable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：経路の一覧（F-03）
 * 設計：テスト設計 単体（UT-ROUTING-004〜UT-ROUTING-006）
 *
 * RouteTable は、登録済みの経路の一覧と、パスによる完全一致の検索を行う。
 */
final class RouteTableTest extends TestCase
{
    /**
     * UT-ROUTING-004：登録済みの経路は 2.3 の 4 件である。
     * 対応：F-03、2.3、T-01
     *
     * 前提条件：なし。
     * 操作手順：RouteTable::registered() を呼び、各経路の項目を取得する。
     * 期待される結果：
     *   - 経路は 4 件である。
     *   - パス、メソッド、機能、500 の本文が、詳細設計 2.3 の値と一致する。
     */
    public function testUT204_登録済みの経路は詳細設計2_3の4件である(): void
    {
        // 手順：登録済みの経路の一覧を取得する。
        $routes = RouteTable::registered()->all();

        // 期待：経路は 4 件である。
        $this->assertCount(4, $routes);

        // 各経路を「パス、メソッド、機能、500 の本文」の配列に変換して比較しやすくする。
        $actual = array_map(
            static fn (Route $route): array => [
                $route->path(),
                $route->method(),
                $route->feature(),
                $route->databaseFailureMessage(),
            ],
            $routes,
        );

        // 期待：各経路の値が、詳細設計 2.3 の表と同じ順序で一致する。
        $this->assertSame(
            [
                ['/api/reports', 'POST', 'report-register', '登録できませんでした。時間をおいて再度お試しください。'],
                ['/api/reports', 'GET', 'report-register', '一覧を表示できませんでした。時間をおいて再度お試しください。'],
                ['/api/session', 'GET', 'session', 'ログイン状態を確認できませんでした。時間をおいて再度お試しください。'],
                ['/api/session/logout', 'POST', 'session', 'ログアウトできませんでした。時間をおいて再度お試しください。'],
            ],
            $actual,
        );
    }

    /**
     * UT-ROUTING-005：同じパスとメソッドの重複は拒否する。
     * 対応：F-03、2.1（同じパスでもメソッドが異なれば別の経路）
     *
     * 前提条件：なし。
     * 操作手順：
     *   1. 同じパスとメソッド（`/api/reports`、`GET`）の経路を 2 件含む一覧で RouteTable を生成する。
     *   2. 同じパスで、メソッドが異なる（`GET` と `POST`）経路を含む一覧で RouteTable を生成する。
     * 期待される結果：
     *   - 1 は InvalidArgumentException を投げる。
     *   - 2 は例外を投げず、生成できる。
     */
    public function testUT205_同じパスとメソッドの重複は拒否する(): void
    {
        // 手順 1 の準備：同じパスとメソッドの経路を 2 件用意する。
        $get1 = new Route('/api/reports', 'GET', 'report-register', '一覧を表示できませんでした。');
        $get2 = new Route('/api/reports', 'GET', 'report-register', '一覧を表示できませんでした。');
        // 手順 2 の準備：同じパスで、メソッドだけが異なる経路を用意する。
        $post = new Route('/api/reports', 'POST', 'report-register', '登録できませんでした。');

        // 手順 1：重複を含む一覧は例外で拒否されるはずである。
        // 例外が投げられなかった場合は fail() で失敗させる。
        try {
            new RouteTable([$get1, $get2]);
            $this->fail('同じパスとメソッドの重複が拒否されなかった。');
        } catch (InvalidArgumentException) {
            // 例外が投げられたことは、アサーションを 1 件として数えて記録する。
            // テストに assert* の呼び出しが無いと PHPUnit が「アサーションが無い」として警告するため。
            $this->addToAssertionCount(1);
        }

        // 手順 2：メソッドが異なれば同じパスでも生成でき、2 件とも一覧に残る。
        $table = new RouteTable([$get1, $post]);

        $this->assertCount(2, $table->all());
    }

    /**
     * UT-ROUTING-006：パスは完全一致でのみ検索する。
     * 対応：F-03、P-02（手順 1）、B-1
     *
     * 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
     * 操作手順：findByPath に次のパスを渡し、返された経路の一覧を取得する。
     *           1. `/api/reports`
     *           2. `/api/reports/`
     *           3. `/API/reports`
     *           4. `/api/report`
     *           5. `/api/session/`
     * 期待される結果：
     *   - 1 は 2 件（GET と POST）を返し、どちらも `/api/reports` である。
     *   - 2、3、4、5 は空の一覧を返す。
     */
    public function testUT206_パスは完全一致でのみ検索する(): void
    {
        $table = RouteTable::registered();

        // 手順 1：完全一致するパスで検索する。
        // 期待：GET と POST の 2 件が返り、どちらのパスも `/api/reports` である。
        $matched = $table->findByPath('/api/reports');

        $this->assertCount(2, $matched);
        foreach ($matched as $route) {
            $this->assertSame('/api/reports', $route->path());
        }

        // 手順 2〜5：末尾のスラッシュ、大文字小文字の違い、前方一致になるだけの値では何も返らない。
        // 期待：いずれも空の一覧が返る。
        $this->assertSame([], $table->findByPath('/api/reports/'));
        $this->assertSame([], $table->findByPath('/API/reports'));
        $this->assertSame([], $table->findByPath('/api/report'));
        $this->assertSame([], $table->findByPath('/api/session/'));
    }
}
