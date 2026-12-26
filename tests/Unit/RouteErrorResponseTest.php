<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Routing\Route;
use App\Routing\RouteErrorResponse;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：経路のエラー応答（F-09）
 * 設計：テスト設計 単体（UT-ROUTING-017〜UT-ROUTING-021）
 *
 * 応答は F-11（JsonResponse）の形式（status、headers、body）で確認し、body は JSON として解析して比較する。
 */
final class RouteErrorResponseTest extends TestCase
{
    // 期待する Content-Type。F-11（JsonResponse）と同じ値である。
    private const CONTENT_TYPE = 'application/json; charset=UTF-8';

    /**
     * UT-ROUTING-017：404 の応答。
     * 対応：F-09、P-02（404）、B-3、R-003、R-007
     *
     * 前提条件：なし。
     * 操作手順：RouteErrorResponse::notFound() を呼ぶ。
     * 期待される結果：
     *   - ステータスは 404 である。
     *   - 本文は {"message": "見つかりません。"} のみである。
     *   - Content-Type は application/json; charset=UTF-8 である。
     */
    public function testUT217_404の応答を返す(): void
    {
        // 手順：404 の応答を生成する。
        $response = RouteErrorResponse::notFound();

        // 期待：ステータス、Content-Type、本文を確認する。
        $this->assertSame(404, $response['status']);
        $this->assertSame(self::CONTENT_TYPE, $response['headers']['Content-Type']);
        $this->assertSame(
            ['message' => '見つかりません。'],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * UT-ROUTING-018：405 の応答。
     * 対応：F-09、P-02（405）、B-3、R-004、R-007
     *
     * 前提条件：なし。
     * 操作手順：RouteErrorResponse::methodNotAllowed() を呼ぶ。
     * 期待される結果：
     *   - ステータスは 405 である。
     *   - 本文は {"message": "許可されていないメソッドです。"} のみである。
     *   - Content-Type は application/json; charset=UTF-8 である。
     */
    public function testUT218_405の応答を返す(): void
    {
        // 手順：405 の応答を生成する。
        $response = RouteErrorResponse::methodNotAllowed();

        // 期待：ステータス、Content-Type、本文を確認する。
        $this->assertSame(405, $response['status']);
        $this->assertSame(self::CONTENT_TYPE, $response['headers']['Content-Type']);
        $this->assertSame(
            ['message' => '許可されていないメソッドです。'],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * UT-ROUTING-019：DB 接続失敗の応答は経路の文言を返す。
     * 対応：F-09、P-05、2.3、B-6、R-007
     *
     * 前提条件：経路は `/api/session/logout`、`POST`、`session`、500 の本文「ログアウトできませんでした。時間をおいて再度お試しください。」とする。
     * 操作手順：RouteErrorResponse::databaseFailed にその経路を渡して呼ぶ。
     * 期待される結果：
     *   - ステータスは 500 である。
     *   - 本文の message は「ログアウトできませんでした。時間をおいて再度お試しください。」である。
     *   - 本文のキーは message だけである（例外の型、メッセージ、スタックトレースを含まない）。
     */
    public function testUT219_DB接続失敗の応答は経路の文言を返す(): void
    {
        $route = new Route('/api/session/logout', 'POST', 'session', 'ログアウトできませんでした。時間をおいて再度お試しください。');

        // 手順：経路を渡して DB 接続失敗の応答を生成する。
        $response = RouteErrorResponse::databaseFailed($route);

        // 期待：経路に定められた文言だけが返る。
        $this->assertSame(500, $response['status']);
        $this->assertSame(
            ['message' => 'ログアウトできませんでした。時間をおいて再度お試しください。'],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * UT-ROUTING-020：DB 接続失敗の応答は経路ごとの文言を返す。
     * 対応：F-09、P-05、2.3
     *
     * 前提条件：経路は `/api/reports`、`GET`、`report-register`、500 の本文「一覧を表示できませんでした。時間をおいて再度お試しください。」とする。
     * 操作手順：RouteErrorResponse::databaseFailed にその経路を渡して呼ぶ。
     * 期待される結果：
     *   - ステータスは 500 である。
     *   - 本文の message は「一覧を表示できませんでした。時間をおいて再度お試しください。」である。
     */
    public function testUT220_DB接続失敗の応答は経路ごとの文言を返す(): void
    {
        $route = new Route('/api/reports', 'GET', 'report-register', '一覧を表示できませんでした。時間をおいて再度お試しください。');

        $response = RouteErrorResponse::databaseFailed($route);

        $this->assertSame(500, $response['status']);
        $this->assertSame(
            ['message' => '一覧を表示できませんでした。時間をおいて再度お試しください。'],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * UT-ROUTING-021：捕捉されなかった例外の応答。
     * 対応：F-09、P-04、B-5、R-007
     *
     * 前提条件：なし。
     * 操作手順：RouteErrorResponse::unhandledFailure() を呼ぶ。
     * 期待される結果：
     *   - ステータスは 500 である。
     *   - 本文は {"message": "処理を完了できませんでした。時間をおいて再度お試しください。"} のみである。
     */
    public function testUT221_捕捉されなかった例外の応答を返す(): void
    {
        // 手順：捕捉されなかった例外の応答を生成する。
        $response = RouteErrorResponse::unhandledFailure();

        // 期待：500 と B-5 の本文が返る。
        $this->assertSame(500, $response['status']);
        $this->assertSame(
            ['message' => '処理を完了できませんでした。時間をおいて再度お試しください。'],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );
    }
}
