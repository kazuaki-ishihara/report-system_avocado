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
 * 設計：docs/features/session/test-design-unit.md（UT-SESSION-018）
 * 方式：SessionService と SessionCookie は差し替え（テストダブル）で置き換える。DB には接続しない。
 *       JsonResponse は実物を使い、戻り値の配列（status、body）を確認する。
 *       F-06 は出力を行わないため、出力の取得は行わない。
 */
final class SessionControllerTest extends TestCase
{
    /**
     * UT-SESSION-018：状態の確認 API の応答を返す。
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
     * UT-SESSION-019：ログアウトの成功は 200 を返し、Cookie を失効させる。
     * 対応：P-04、S-07、F-06、F-09、T-06、T-07
     *
     * 前提条件：SessionService の logout は true を返す。SessionCookie の expire は呼ばれる想定にする。
     * 操作手順：SessionController::logout(有効な Cookie 値, "c1") を呼ぶ。
     * 期待される結果：
     *   1. 戻り値の配列の status は 200 であり、body は {} の JSON 文字列である（仮案）。
     *   2. SessionCookie の expire が 1 回呼ばれる。
     */
    public function testUT119_ログアウトの成功は200を返しCookieを失効させる(): void
    {
        $validCookie = 'valid-cookie-value-for-test';

        $service = $this->createMock(SessionService::class);
        $service->expects($this->once())
            ->method('logout')
            ->with($validCookie, 'c1')
            ->willReturn(true);

        $cookie = $this->createMock(SessionCookie::class);
        $cookie->expects($this->once())->method('expire');

        $result = (new SessionController($service, $cookie, new JsonResponse()))
            ->logout($validCookie, 'c1');

        $this->assertSame(200, $result['status']);
        $this->assertSame('{}', $result['body']);
    }

    /**
     * UT-SESSION-020：CSRF トークンが一致しないログアウトは 403 を返し、Cookie を失効させない。
     * 対応：P-04（K-02）、S-07、S-08、5.（応答）、F-06、F-09、T-06
     *
     * 前提条件：SessionService の logout は false を返す（CSRF 不一致）。SessionCookie の expire は呼ばれない想定にする。
     * 操作手順：SessionController::logout(有効な Cookie 値, "c2") を呼ぶ。
     * 期待される結果：
     *   1. 戻り値の配列の status は 403 であり、body は message が「操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。」の JSON 文字列である。
     *   2. SessionCookie の expire は呼ばれない。
     */
    public function testUT120_CSRF不一致のログアウトは403を返しCookieを失効させない(): void
    {
        $validCookie = 'valid-cookie-value-for-test';

        $service = $this->createMock(SessionService::class);
        $service->expects($this->once())
            ->method('logout')
            ->with($validCookie, 'c2')
            ->willReturn(false);

        $cookie = $this->createMock(SessionCookie::class);
        $cookie->expects($this->never())->method('expire');

        $result = (new SessionController($service, $cookie, new JsonResponse()))
            ->logout($validCookie, 'c2');

        $this->assertSame(403, $result['status']);
        $this->assertSame(
            ['message' => '操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。'],
            json_decode($result['body'], true, 512, JSON_THROW_ON_ERROR)
        );
    }

    /**
     * UT-SESSION-021：ログアウトで予期しない例外が起きたら 500 を返し、Cookie を失効させない。
     * 対応：P-04、F-06、F-09、T-06
     *
     * 前提条件：SessionService の logout は RuntimeException を投げる。SessionCookie の expire は呼ばれない想定にする。
     * 操作手順：SessionController::logout(有効な Cookie 値, "c1") を呼ぶ。
     * 期待される結果：
     *   1. 例外は呼び出し側へ伝播せず、戻り値の配列の status は 500 である。
     *   2. body は message が「操作を完了できませんでした。時間をおいて再度お試しください。」の JSON 文字列である（仮案）。
     *   3. SessionCookie の expire は呼ばれない。
     */
    public function testUT121_ログアウトで予期しない例外が起きたら500を返す(): void
    {
        $validCookie = 'valid-cookie-value-for-test';

        $service = $this->createMock(SessionService::class);
        $service->expects($this->once())
            ->method('logout')
            ->willThrowException(new \RuntimeException('テスト用の DB 障害'));

        $cookie = $this->createMock(SessionCookie::class);
        $cookie->expects($this->never())->method('expire');

        $result = (new SessionController($service, $cookie, new JsonResponse()))
            ->logout($validCookie, 'c1');

        $this->assertSame(500, $result['status']);
        $this->assertSame(
            ['message' => '操作を完了できませんでした。時間をおいて再度お試しください。'],
            json_decode($result['body'], true, 512, JSON_THROW_ON_ERROR)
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
