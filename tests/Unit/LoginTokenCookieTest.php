<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Login\LoginTokenCookie;
use App\Session\SessionToken;
use PHPUnit\Framework\TestCase;

/**
 * ログイン用トークンの Cookie（FB-07 LoginTokenCookie）の単体テスト。
 *
 * 設計：docs/features/login/test-design-unit.md（UT-LOGIN-009〜UT-LOGIN-011）
 * 方式：Cookie の送信部は記録用の関数で差し替える。SessionToken は実物を使う（DB は使わない）。
 */
final class LoginTokenCookieTest extends TestCase
{
    /**
     * UT-LOGIN-009：トークンの発行と読み取りを確認する。
     *
     * 対応：K-101、T-L03、B-2
     * 前提条件：送信部は呼び出し内容を記録する関数である。
     * 操作手順：issue を呼ぶ。Cookie ヘッダの文字列で readValue を呼ぶ。値の無い Cookie で readValue を呼ぶ。
     * 期待される結果：issue は 64 桁の 16 進数（小文字）を返す。送信部は avocado_login_token と同じ値で 1 回呼ばれる。
     *   readValue は値を返す。対象の Cookie が無い場合は null を返す。
     */
    public function testUT009_トークンの発行と読み取りを確認する(): void
    {
        // 前提条件：送信部は呼び出し内容を記録する関数で差し替える。SessionToken は実物を使う。
        $calls = [];
        $cookie = new LoginTokenCookie(
            function (string $name, string $value, array $options) use (&$calls): void {
                $calls[] = [$name, $value, $options];
            },
            new SessionToken()
        );

        // 手順 1：issue を呼び、発行されたトークンを受け取る。
        $token = $cookie->issue();

        // 期待される結果 1：64 桁の小文字 16 進数であること。
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        // 期待される結果 2：送信部が 1 回だけ呼ばれ、名前と値が発行時の値と一致すること。
        $this->assertCount(1, $calls, '送信処理が 1 回呼ばれること');
        $this->assertSame('avocado_login_token', $calls[0][0], '名前は avocado_login_token であること');
        $this->assertSame($token, $calls[0][1], '送信した値は戻り値と同じであること');

        // 手順 2：Cookie ヘッダの文字列で readValue を呼ぶ。期待される結果：トークン値が返ること。
        $this->assertSame($token, $cookie->readValue('avocado_login_token=' . $token . '; other=x'));
        // 手順 3：値の無い Cookie（null）で readValue を呼ぶ。期待される結果：null が返ること。
        $this->assertNull($cookie->readValue(null));
        // 手順 4：対象の Cookie が無いヘッダで readValue を呼ぶ。期待される結果：null が返ること。
        $this->assertNull($cookie->readValue('other=x'));
    }

    /**
     * UT-LOGIN-010：Cookie の値とヘッダの値の比較を確認する。
     *
     * 対応：K-101、B-2、L-01 手順 2
     * 前提条件：なし。
     * 操作手順：一致する組、不一致の組、null や空文字を含む組で matches を呼ぶ。
     * 期待される結果：一致する組のみ true。それ以外はすべて false。
     */
    public function testUT010_Cookieとヘッダの値を比較する(): void
    {
        // 前提条件：比較だけを行うため、送信部は何もしない関数を渡す。
        $cookie = new LoginTokenCookie(static function (): void {
        }, new SessionToken());

        // 手順 1：一致する組（'abc' と 'abc'）で matches を呼ぶ。期待される結果：true。
        $this->assertTrue($cookie->matches('abc', 'abc'));
        // 手順 2：値が 1 文字違う組（'abd' と 'abc'）で呼ぶ。期待される結果：false。
        $this->assertFalse($cookie->matches('abd', 'abc'));
        // 手順 3：長さの違う組（'ab' と 'abc'）で呼ぶ。期待される結果：false。
        $this->assertFalse($cookie->matches('ab', 'abc'));
        // 手順 4：Cookie の値が null の組で呼ぶ。期待される結果：false。
        $this->assertFalse($cookie->matches(null, 'abc'));
        // 手順 5：ヘッダの値が null の組で呼ぶ。期待される結果：false。
        $this->assertFalse($cookie->matches('abc', null));
        // 手順 6：両方が空文字の組で呼ぶ。期待される結果：false（空同士は一致とみなさない）。
        $this->assertFalse($cookie->matches('', ''));
    }

    /**
     * UT-LOGIN-011：Cookie の属性と削除を確認する。
     *
     * 対応：K-101、T-L03
     * 前提条件：送信部は呼び出し内容を記録する関数である。
     * 操作手順：issue を呼ぶ。expire を呼ぶ。
     * 期待される結果：発行時は Path=/、HttpOnly、Secure、SameSite=Lax で、Expires と Max-Age を指定しない。
     *   expire は値を空にし、有効期限を Unix 時刻 1 にする。
     */
    public function testUT011_Cookieの属性と削除を確認する(): void
    {
        $calls = [];
        $cookie = new LoginTokenCookie(
            function (string $name, string $value, array $options) use (&$calls): void {
                $calls[] = [$name, $value, $options];
            },
            new SessionToken()
        );

        // 手順 1：issue を呼ぶ。送信部に渡された属性（1 回目の呼び出しの 3 番目の引数）を取り出す。
        $cookie->issue();
        $issued = $calls[0][2];

        // 期待される結果 1：Path=/ であること。
        $this->assertSame('/', $issued['path'] ?? null, 'Path=/ であること');
        // 期待される結果 2：HttpOnly と Secure が有効であること。
        $this->assertTrue($issued['httponly'] ?? false, 'HttpOnly であること');
        $this->assertTrue($issued['secure'] ?? false, 'Secure であること');
        // 期待される結果 3：SameSite=Lax であること。
        $this->assertSame('Lax', $issued['samesite'] ?? null, 'SameSite=Lax であること');
        // 期待される結果 4：Expires と Max-Age を指定していないこと（ブラウザのセッション Cookie として扱う）。
        $this->assertArrayNotHasKey('expires', $issued, 'Expires を指定しないこと');
        $this->assertArrayNotHasKey('max-age', $issued, 'Max-Age を指定しないこと');

        // 手順 2：expire を呼ぶ。送信部に渡された 2 回目の呼び出し内容を取り出す。
        $cookie->expire();
        $expired = $calls[1];

        // 期待される結果 5：名前は avocado_login_token であること。
        $this->assertSame('avocado_login_token', $expired[0], '名前は avocado_login_token であること');
        // 期待される結果 6：値は空文字であること。
        $this->assertSame('', $expired[1], '値は空であること');
        // 期待される結果 7：有効期限が Unix 時刻 1（過去日時）であること。
        $this->assertSame(1, $expired[2]['expires'] ?? null, '有効期限は Unix 時刻 1 であること');
    }
}
