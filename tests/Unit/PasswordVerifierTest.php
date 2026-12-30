<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Login\PasswordVerifier;
use PHPUnit\Framework\TestCase;

/**
 * ログイン機能のパスワード照合（FB-06 PasswordVerifier）の単体テスト。
 *
 * 設計：docs/features/login/test-design-unit.md（UT-LOGIN-007〜UT-LOGIN-008）
 * 方式：DB と Cookie は使わない。実際の password_hash と password_verify を使う。
 */
final class PasswordVerifierTest extends TestCase
{
    /**
     * UT-LOGIN-007：パスワードの照合。
     *
     * 対応：K-02、L-01 手順 6、FB-06
     * 前提条件：password_hash("correct-password-12", PASSWORD_DEFAULT) のハッシュ値がある。
     * 操作手順：verify を次の入力で呼ぶ。
     *   1. (ハッシュ値, "correct-password-12")
     *   2. (ハッシュ値, "wrong-password-123")
     * 期待される結果：1 は true、2 は false。
     */
    public function testUT007_パスワードの照合で正しい場合はtrueを返す(): void
    {
        // 前提条件：正しいパスワードのハッシュ値を、実際の password_hash で作る。
        $verifier = new PasswordVerifier();
        $hash = password_hash('correct-password-12', PASSWORD_DEFAULT);

        // 手順 1：正しいパスワードで照合する。期待される結果：true を返す。
        $this->assertTrue($verifier->verify($hash, 'correct-password-12'));
        // 手順 2：誤ったパスワードで照合する。期待される結果：false を返す。
        $this->assertFalse($verifier->verify($hash, 'wrong-password-123'));
    }

    /**
     * UT-LOGIN-008：利用者が存在しない場合のダミーの照合。
     *
     * 対応：K-04、B-4、L-01 手順 6、FB-06
     * 前提条件：なし。
     * 操作手順：
     *   1. PasswordVerifier::DUMMY_HASH を password_get_info で判定する。
     *   2. verify(null, "abcdefghijkl") を呼ぶ。
     *   3. verify(null, "") を呼ぶ。
     * 期待される結果：1 は bcrypt（$2y$）と判定される。2、3 は false を返す（例外を投げず、照合を行ったうえで不一致とする）。
     */
    public function testUT008_利用者が存在しない場合のダミーの照合で例外なくfalseを返す(): void
    {
        // 手順 1：ダミーのハッシュ値を password_get_info で判定する。
        // 期待される結果：アルゴリズムは bcrypt で、先頭は $2y$ である。
        $info = password_get_info(PasswordVerifier::DUMMY_HASH);
        $this->assertSame('bcrypt', $info['algoName']);
        $this->assertMatchesRegularExpression('/^\$2y\$/', PasswordVerifier::DUMMY_HASH);

        $verifier = new PasswordVerifier();

        // 手順 2：利用者が無い（null）状態で、12 文字のパスワードを照合する。
        // 期待される結果：例外を投げず、false を返す。
        $this->assertFalse($verifier->verify(null, 'abcdefghijkl'));
        // 手順 3：利用者が無い（null）状態で、空のパスワードを照合する。
        // 期待される結果：例外を投げず、false を返す。
        $this->assertFalse($verifier->verify(null, ''));
    }
}
