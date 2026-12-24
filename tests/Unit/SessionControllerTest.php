<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Session\SessionController;
use App\Session\SessionCookie;
use App\Session\SessionService;
use App\Support\JsonResponse;
use PHPUnit\Framework\TestCase;

/**
 * セッション機能の応答処理（F-06 SessionController）の単体テスト。
 *
 * 設計：docs/features/session/test-design-unit.md（UT-118）
 * 方式：SessionService と SessionCookie は差し替え（テストダブル）で置き換える。DB には接続しない。
 *       JsonResponse は実物を使い、戻り値の配列（status、body）を確認する。
 *       F-06 は出力を行わないため、出力の取得は行わない。
 */
final class SessionControllerTest extends TestCase
{
    /**
     * UT-118：状態の確認 API の応答を返す。
     * 対応：P-05、S-09、K-04、5.（応答）、F-06、F-09、T-01、T-06
     *
     * 前提条件：SessionService の current をテストダブルで置き換える。
     * 操作手順：
     *   1. current が null を返す状態で SessionController::state(null) を呼ぶ。
     *   2. current が userId = 2、csrfToken = "c1" を返す状態で state(有効な Cookie 値) を呼ぶ。
     * 期待される結果：
     *   1. 戻り値の配列の status は 401 であり、body は message が「ログインしてください。」の JSON 文字列である。
     *   2. 戻り値の配列の status は 200 であり、body は {"user_id":2,"csrf_token":"c1"} の JSON 文字列である。CSRF 照合は行わない。
     */
    public function testUT118_状態の確認の応答を返す(): void
    {
        $validCookie = 'valid-cookie-value-for-test';

        // 1. 未ログイン（current が null）の場合は 401 を返す。
        $serviceWithoutSession = $this->createMock(SessionService::class);
        $serviceWithoutSession->expects($this->once())
            ->method('current')
            ->with(null)
            ->willReturn(null);
        $serviceWithoutSession->expects($this->never())->method('verifyCsrf');

        $unauthenticated = $this->controller($serviceWithoutSession)->state(null);

        $this->assertSame(401, $unauthenticated['status']);
        $this->assertSame(
            ['message' => 'ログインしてください。'],
            json_decode($unauthenticated['body'], true, 512, JSON_THROW_ON_ERROR)
        );

        // 2. 有効なセッションの場合は 200 と利用者 ID、CSRF トークンを返す。
        $serviceWithSession = $this->createMock(SessionService::class);
        $serviceWithSession->expects($this->once())
            ->method('current')
            ->with($validCookie)
            ->willReturn(['userId' => 2, 'csrfToken' => 'c1']);
        $serviceWithSession->expects($this->never())->method('verifyCsrf');

        $authenticated = $this->controller($serviceWithSession)->state($validCookie);

        $this->assertSame(200, $authenticated['status']);
        $this->assertSame(
            ['user_id' => 2, 'csrf_token' => 'c1'],
            json_decode($authenticated['body'], true, 512, JSON_THROW_ON_ERROR)
        );
    }

    /**
     * SessionController を、テストダブルの SessionService と実物の JsonResponse で作成する。
     */
    private function controller(SessionService $service): SessionController
    {
        $cookie = $this->createMock(SessionCookie::class);

        return new SessionController($service, $cookie, new JsonResponse());
    }
}
