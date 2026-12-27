<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Session\SessionToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：セッションのトークン（F-02）
 * 設計：テスト設計 docs/features/session/test-design-unit.md（UT-SESSION-001、UT-SESSION-002、UT-SESSION-004、UT-SESSION-006）
 * 種類：単体テスト（DB と Cookie は使わない）
 */
final class SessionTokenTest extends TestCase
{
    /**
     * UT-SESSION-001：トークン ID の生成。
     * 対応：F-02、R-001、A-1
     *
     * 前提条件：なし。
     * 操作手順：SessionToken::newSessionId() を 2 回呼ぶ。
     * 期待される結果：各値は 64 文字の 16 進数字（小文字）である。2 つの値は異なる。
     */
    public function testUT101_トークンIDは64文字の16進数で毎回異なる(): void
    {
        $token = new SessionToken();

        $first = $token->newSessionId();
        $second = $token->newSessionId();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $second);
        $this->assertNotSame($first, $second);
    }

    /**
     * UT-SESSION-002：ハッシュの計算。
     * 対応：F-02、A-1、3.2
     *
     * 前提条件：なし。
     * 操作手順：
     *   1. hash("abc") を呼ぶ。
     *   2. hash("abc") をもう一度呼ぶ。
     *   3. hash("abd") を呼ぶ。
     * 期待される結果：
     *   - 戻り値は SHA-256 の 16 進数 64 文字で、"abc" の SHA-256（ba7816bf…）と一致する。
     *   - 1 と 2 は一致する。
     *   - 3 は 1 と一致しない。
     */
    public function testUT102_ハッシュはSHA256の16進数で決定的に計算される(): void
    {
        $token = new SessionToken();

        $first = $token->hash('abc');
        $second = $token->hash('abc');
        $third = $token->hash('abd');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $this->assertSame(hash('sha256', 'abc'), $first);
        $this->assertStringStartsWith('ba7816bf', $first);
        $this->assertSame($first, $second);
        $this->assertNotSame($first, $third);
    }

    /**
     * UT-SESSION-004：CSRF トークンの生成。
     * 対応：F-02、A-2、K-01
     *
     * 前提条件：なし。
     * 操作手順：SessionToken::newCsrfToken() を 2 回呼ぶ。
     * 期待される結果：各値は 64 文字の 16 進数字（小文字）である。2 つの値は異なる。
     */
    public function testUT104_CSRFトークンは64文字の16進数で毎回異なる(): void
    {
        $token = new SessionToken();

        $first = $token->newCsrfToken();
        $second = $token->newCsrfToken();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $second);
        $this->assertNotSame($first, $second);
    }

    /**
     * UT-SESSION-006：照合（定数時間比較、null と空文字と長さ違いを不一致とする）。
     * 対応：F-02、S-05、K-01
     *
     * 前提条件：なし。
     * 操作手順：matches(given, "abc") を次の given で呼ぶ：
     *   "abc"（一致）、"abd"（同じ長さで不一致）、"ab"（短い）、null、""（空）。
     * 期待される結果："abc" だけ true。それ以外は false。
     */
    #[DataProvider('matchCases')]
    public function testUT106_照合は一致するときだけtrueになる(?string $given, bool $expected): void
    {
        $token = new SessionToken();

        $this->assertSame($expected, $token->matches($given, 'abc'));
    }

    /**
     * @return iterable<string, array{0: ?string, 1: bool}>
     */
    public static function matchCases(): iterable
    {
        yield '一致' => ['abc', true];
        yield '同じ長さで不一致' => ['abd', false];
        yield '短い' => ['ab', false];
        yield 'null' => [null, false];
        yield '空文字' => ['', false];
    }
}
