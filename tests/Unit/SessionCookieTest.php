<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Session\SessionCookie;
use PHPUnit\Framework\TestCase;

/**
 * セッション機能の Cookie（F-01 SessionCookie）の単体テスト。
 *
 * 設計：docs/features/session/test-design-unit.md（UT-SESSION-003、UT-SESSION-005）
 * 方式：SessionCookie に記録用の送信処理（callable）を渡し、送信処理に渡された
 *       名前、値、オプションを確認する（program-design 版 3 の T-07）。
 *       CLI では headers_list() で Set-Cookie を取得できないため、この方式とする。
 *       実際の Set-Cookie の出力は結合テスト IT-IN-SESSION-004 で確認する。
 */
final class SessionCookieTest extends TestCase
{
    /**
     * UT-SESSION-003 Cookie の属性（設定）
     *
     * 前提条件：SessionCookie を、呼び出された引数を記録する送信処理を渡して生成する。
     * 操作手順：SessionCookie::setValue("v") を呼ぶ。記録された送信処理の呼び出し（名前、値、オプション）を取得する。
     * 期待される結果：
     *   - 名前は avocado_session、値は v。
     *   - 属性に Path=/、HttpOnly、Secure、SameSite=Lax を含む。
     *   - Expires と Max-Age を含まない。
     */
    public function testUT103_Cookieの属性を設定する(): void
    {
        $calls = [];
        $cookie = new SessionCookie($this->recordingSender($calls));

        $cookie->setValue('v');

        $this->assertCount(1, $calls, '送信処理が 1 回呼ばれること');
        [$name, $value, $options] = $calls[0];

        // 名前と値
        $this->assertSame('avocado_session', $name, '名前は avocado_session であること');
        $this->assertSame('v', $value, '値は v であること');

        // 必須の属性
        $this->assertSame('/', $options['path'] ?? null, 'Path=/ であること');
        $this->assertTrue($options['httponly'] ?? false, 'HttpOnly であること');
        $this->assertTrue($options['secure'] ?? false, 'Secure であること');
        $this->assertSame('Lax', $options['samesite'] ?? null, 'SameSite=Lax であること');

        // 有効期限は指定しない
        $this->assertArrayNotHasKey('expires', $options, 'Expires を指定しないこと');
        $this->assertArrayNotHasKey('max-age', $options, 'Max-Age を指定しないこと');
    }

    /**
     * UT-SESSION-005 Cookie の失効
     *
     * 前提条件：SessionCookie を、呼び出された引数を記録する送信処理を渡して生成する。
     * 操作手順：SessionCookie::expire() を呼ぶ。記録された送信処理の呼び出し（名前、値、オプション）を取得する。
     * 期待される結果：
     *   - 値は空である。
     *   - 有効期限は Unix 時刻 1（過去）である。
     *   - UT-SESSION-003 と同じ Path、HttpOnly、Secure、SameSite を持つ。
     */
    public function testUT105_Cookieを失効させる(): void
    {
        $calls = [];
        $cookie = new SessionCookie($this->recordingSender($calls));

        $cookie->expire();

        $this->assertCount(1, $calls, '送信処理が 1 回呼ばれること');
        [$name, $value, $options] = $calls[0];

        // 名前と値は空
        $this->assertSame('avocado_session', $name, '名前は avocado_session であること');
        $this->assertSame('', $value, '値は空であること');

        // 有効期限は Unix 時刻 1（1970-01-01 00:00:01 GMT）
        $this->assertSame(1, $options['expires'] ?? null, '有効期限は Unix 時刻 1 であること');

        // UT-SESSION-003 と同じ属性
        $this->assertSame('/', $options['path'] ?? null, 'Path=/ であること');
        $this->assertTrue($options['httponly'] ?? false, 'HttpOnly であること');
        $this->assertTrue($options['secure'] ?? false, 'Secure であること');
        $this->assertSame('Lax', $options['samesite'] ?? null, 'SameSite=Lax であること');
    }

    /**
     * 呼び出し内容（名前、値、オプション）を $calls に追加する送信処理を作る。
     *
     * @param array<int, array{0: string, 1: string, 2: array<string, mixed>}> $calls
     * @return callable(string, string, array<string, mixed>): bool
     */
    private function recordingSender(array &$calls): callable
    {
        return static function (string $name, string $value, array $options) use (&$calls): bool {
            $calls[] = [$name, $value, $options];

            return true;
        };
    }
}
