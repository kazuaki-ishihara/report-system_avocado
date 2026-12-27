<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Routing\Route;
use App\Routing\RouteOutcome;
use App\Routing\RouteResult;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：判定結果（F-05、F-06）
 * 設計：テスト設計 単体（UT-ROUTING-011）
 */
final class RouteResultTest extends TestCase
{
    /**
     * UT-ROUTING-011：判定結果の種類と経路を取得できる。
     * 対応：F-05、F-06、P-02（出力）、P-04（入力）
     *
     * 前提条件：なし。
     * 操作手順：
     *   1. RouteResult::notFound() を呼ぶ。
     *   2. RouteResult::methodNotAllowed() を呼ぶ。
     *   3. Route（パス `/api/reports`、メソッド `GET`）を渡して RouteResult::matched() を呼ぶ。
     * 期待される結果：
     *   - 1 の種類は NotFound、経路は null である。
     *   - 2 の種類は MethodNotAllowed、経路は null である。
     *   - 3 の種類は Matched、経路は渡した Route と同じものである。
     */
    public function testUT211_判定結果の種類と経路を取得できる(): void
    {
        // 手順 1：NotFound の判定結果を作る。
        $notFound = RouteResult::notFound();
        // 期待 1：種類は NotFound、経路は null。
        $this->assertSame(RouteOutcome::NotFound, $notFound->outcome());
        $this->assertNull($notFound->route());

        // 手順 2：MethodNotAllowed の判定結果を作る。
        $methodNotAllowed = RouteResult::methodNotAllowed();
        // 期待 2：種類は MethodNotAllowed、経路は null。
        $this->assertSame(RouteOutcome::MethodNotAllowed, $methodNotAllowed->outcome());
        $this->assertNull($methodNotAllowed->route());

        // 手順 3：経路を渡して Matched の判定結果を作る。
        $route = new Route('/api/reports', 'GET', 'report-register', '一覧を表示できませんでした。');
        $matched = RouteResult::matched($route);
        // 期待 3：種類は Matched、経路は渡した Route と同じもの。
        $this->assertSame(RouteOutcome::Matched, $matched->outcome());
        $this->assertSame($route, $matched->route());
    }
}
