<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Session\SessionCookie;
use PHPUnit\Framework\TestCase;

/**
 * セッション機能の Cookie（F-01 SessionCookie）の単体テスト。
 *
 * 設計：docs/features/session/test-design-unit.md（UT-103）
 * 方式：setValue() が PHP の標準関数で出力したヘッダを headers_list() で取得して確認する（仮案）。
 *       テストの前後で header_remove() により出力済みヘッダを消し、他のテストに影響させない。
 */
final class SessionCookieTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        header_remove();
    }

    protected function tearDown(): void
    {
        header_remove();
        parent::tearDown();
    }

    /**
     * UT-103 Cookie の属性（設定）
     *
     * 前提条件：なし
     * 操作手順：SessionCookie::setValue("v") を呼ぶ。出力された Set-Cookie ヘッダを取得する。
     * 期待される結果：
     *   - 名前は avocado_session、値は v。
     *   - 属性に Path=/、HttpOnly、Secure、SameSite=Lax を含む。
     *   - Expires と Max-Age を含まない。
     */
    public function testUT103_Cookieの属性を設定する(): void
    {
        $cookie = new SessionCookie();

        $cookie->setValue('v');

        $setCookieHeaders = array_values(array_filter(
            headers_list(),
            static fn (string $header): bool => stripos($header, 'Set-Cookie:') === 0
        ));
        $this->assertCount(1, $setCookieHeaders, 'Set-Cookie ヘッダが 1 件出力されること');
        $header = $setCookieHeaders[0];

        // 名前と値
        $this->assertMatchesRegularExpression(
            '/^Set-Cookie: avocado_session=v(;|$)/i',
            $header,
            '名前は avocado_session、値は v であること'
        );

        // 必須の属性
        $this->assertMatchesRegularExpression('/;\s*path=\/(;|$)/i', $header, 'Path=/ を含むこと');
        $this->assertMatchesRegularExpression('/;\s*httponly(;|$)/i', $header, 'HttpOnly を含むこと');
        $this->assertMatchesRegularExpression('/;\s*secure(;|$)/i', $header, 'Secure を含むこと');
        $this->assertMatchesRegularExpression('/;\s*samesite=lax(;|$)/i', $header, 'SameSite=Lax を含むこと');

        // 有効期限は指定しない
        $this->assertDoesNotMatchRegularExpression('/;\s*expires=/i', $header, 'Expires を含まないこと');
        $this->assertDoesNotMatchRegularExpression('/;\s*max-age=/i', $header, 'Max-Age を含まないこと');
    }
}
