<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Routing\RouteOutcome;
use App\Routing\RouteResolver;
use App\Routing\RouteTable;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：経路の判定（F-04）
 * 設計：テスト設計 単体（UT-ROUTING-007〜UT-ROUTING-010）
 *
 * RouteResolver は、パスとメソッドから判定結果（RouteResult）を返す。DB には触れない。
 */
final class RouteResolverTest extends TestCase
{
    /**
     * UT-ROUTING-007：経路が無い場合は NotFound を返す。
     * 対応：F-04、P-02（手順 2）、R-003
     *
     * 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
     * 操作手順：resolve に、パス `/api/unknown`、メソッド `GET` を渡す。
     * 期待される結果：判定結果の種類は NotFound、経路は null である。
     */
    public function testUT207_経路が無い場合はNotFoundを返す(): void
    {
        // 手順：登録済みの経路から、パスもメソッドも一致しない組み合わせで判定する。
        $result = (new RouteResolver())->resolve(RouteTable::registered(), '/api/unknown', 'GET');

        // 期待：NotFound と経路 null が返る。
        $this->assertSame(RouteOutcome::NotFound, $result->outcome());
        $this->assertNull($result->route());
    }

    /**
     * UT-ROUTING-008：パスは一致するがメソッドが対応しない場合は MethodNotAllowed を返す。
     * 対応：F-04、P-02（手順 3）、R-004
     *
     * 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
     * 操作手順：resolve に、パス `/api/session`、メソッド `POST` を渡す。
     * 期待される結果：判定結果の種類は MethodNotAllowed、経路は null である。
     */
    public function testUT208_メソッドが対応しない場合はMethodNotAllowedを返す(): void
    {
        // 手順：パスは登録済み（/api/session）だが、登録のない POST で判定する。
        $result = (new RouteResolver())->resolve(RouteTable::registered(), '/api/session', 'POST');

        // 期待：MethodNotAllowed と経路 null が返る（NotFound にはならない）。
        $this->assertSame(RouteOutcome::MethodNotAllowed, $result->outcome());
        $this->assertNull($result->route());
    }

    /**
     * UT-ROUTING-009：経路が決まった場合は Matched を返す。
     * 対応：F-04、P-02（手順 4）、R-002
     *
     * 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
     * 操作手順：resolve に、パス `/api/session/logout`、メソッド `POST` を渡す。
     * 期待される結果：
     *   - 判定結果の種類は Matched である。
     *   - 経路のパスは `/api/session/logout`、メソッドは `POST`、機能は `session` である。
     */
    public function testUT209_経路が決まった場合はMatchedを返す(): void
    {
        // 手順：登録済みの経路（ログアウト）と一致するパスとメソッドで判定する。
        $result = (new RouteResolver())->resolve(RouteTable::registered(), '/api/session/logout', 'POST');

        // 期待：Matched が返り、経路の内容が登録どおりである。
        $this->assertSame(RouteOutcome::Matched, $result->outcome());
        $route = $result->route();
        // 経路が null でないことを確認してから、中身を比べる。
        $this->assertNotNull($route);
        $this->assertSame('/api/session/logout', $route->path());
        $this->assertSame('POST', $route->method());
        $this->assertSame('session', $route->feature());
    }

    /**
     * UT-ROUTING-010：メソッドの比較は大文字と小文字を変換しない。
     * 対応：F-04（メソッドの比較は完全一致）
     *
     * 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
     * 操作手順：resolve に、パス `/api/reports`、メソッド `get`（小文字）を渡す。
     * 期待される結果：判定結果の種類は MethodNotAllowed である（GET に変換しない）。
     */
    public function testUT210_メソッドは大文字と小文字を変換せず比較する(): void
    {
        // 手順：登録済みの GET 経路に対し、小文字の get で判定する。
        $result = (new RouteResolver())->resolve(RouteTable::registered(), '/api/reports', 'get');

        // 期待：GET に変換されず、MethodNotAllowed が返る。
        $this->assertSame(RouteOutcome::MethodNotAllowed, $result->outcome());
    }
}
