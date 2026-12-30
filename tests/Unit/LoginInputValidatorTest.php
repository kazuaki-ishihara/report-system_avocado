<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Login\LoginInputValidator;
use PHPUnit\Framework\TestCase;

/**
 * ログイン機能の入力検証（FB-03 LoginInputValidator）の単体テスト。
 *
 * 設計：docs/features/login/test-design-unit.md（UT-LOGIN-001〜UT-LOGIN-005）
 * 方式：DB と Cookie は使わない。入力の配列を渡して戻り値を確認する。
 * 本文のキー名（loginId、password）は仮案（設計書に未記載）。
 */
final class LoginInputValidatorTest extends TestCase
{
    /** UT-LOGIN-001、002 で使う有効なパスワード（12 文字）。 */
    private const VALID_PASSWORD = 'abcdefghijkl';

    /**
     * UT-LOGIN-001：入力の検証（空）。
     *
     * 対応：V-L01、V-L02、L-01 手順 3（空の場合は 400）、R-001
     * 前提条件：なし。
     * 操作手順：次の 4 通りで validate を呼ぶ。
     *   1. ("", "abcdefghijkl")（利用者 ID が空）
     *   2. ("user01", "")（パスワードが空）
     *   3. (null, "abcdefghijkl")（利用者 ID が文字列でない）
     *   4. ("user01", 項目なし)（パスワードの項目がない）
     * 期待される結果：4 つとも empty を返す。
     */
    public function testUT001_入力の検証で空ならemptyを返す(): void
    {
        // 検証対象の LoginInputValidator を生成する（DB や Cookie は使わない）。
        $validator = new LoginInputValidator();

        // 手順 1：利用者 ID が空文字の場合、empty を返すことを確認する。
        $this->assertSame('empty', $validator->validate(['loginId' => '', 'password' => self::VALID_PASSWORD]));
        // 手順 2：パスワードが空文字の場合、empty を返すことを確認する。
        $this->assertSame('empty', $validator->validate(['loginId' => 'user01', 'password' => '']));
        // 手順 3：利用者 ID が null（文字列でない）の場合、empty を返すことを確認する。
        $this->assertSame('empty', $validator->validate(['loginId' => null, 'password' => self::VALID_PASSWORD]));
        // 手順 4：パスワードの項目がない場合、empty を返すことを確認する。
        $this->assertSame('empty', $validator->validate(['loginId' => 'user01']));
    }

    /**
     * UT-LOGIN-002：入力の検証（利用者 ID の形式）。
     *
     * 対応：K-06、V-L01、R-001
     * 前提条件：パスワードは有効な値（"abcdefghijkl"）とする。
     * 操作手順：次の利用者 ID で validate を呼ぶ。
     *   1. "Abc123"（英大文字と小文字、数字）
     *   2. 英数字 64 文字
     *   3. 英数字 1 文字（"a"）
     *   4. "abc-def"（記号を含む）
     *   5. 英数字 65 文字
     *   6. "日本語"（英数字以外）
     *   7. "ＡＢＣ"（全角の英字）
     * 期待される結果：1〜3 は null。4〜7 は format。
     */
    public function testUT002_入力の検証で利用者IDの形式を確認する(): void
    {
        // 検証対象の LoginInputValidator を生成する。
        $validator = new LoginInputValidator();

        // 手順 1〜3：許容される形式の利用者 ID（英大小文字・数字、64 文字以下、1 文字以上）は null（問題なし）を返す。
        $this->assertNull($validator->validate(['loginId' => 'Abc123', 'password' => self::VALID_PASSWORD]));
        $this->assertNull($validator->validate(['loginId' => str_repeat('a', 64), 'password' => self::VALID_PASSWORD]));
        $this->assertNull($validator->validate(['loginId' => 'a', 'password' => self::VALID_PASSWORD]));

        // 手順 4：記号を含む利用者 ID は format を返すことを確認する。
        $this->assertSame('format', $validator->validate(['loginId' => 'abc-def', 'password' => self::VALID_PASSWORD]));
        // 手順 5：65 文字の利用者 ID は format を返すことを確認する（上限超過）。
        $this->assertSame('format', $validator->validate(['loginId' => str_repeat('a', 65), 'password' => self::VALID_PASSWORD]));
        // 手順 6：英数字以外（日本語）の利用者 ID は format を返すことを確認する。
        $this->assertSame('format', $validator->validate(['loginId' => '日本語', 'password' => self::VALID_PASSWORD]));
        // 手順 7：全角の英字の利用者 ID は format を返すことを確認する。
        $this->assertSame('format', $validator->validate(['loginId' => 'ＡＢＣ', 'password' => self::VALID_PASSWORD]));
    }

    /**
     * UT-LOGIN-003：入力の検証（パスワードの文字数）。
     *
     * 対応：R-009、K-07、V-L02
     * 前提条件：利用者 ID は有効な値（"user01"）とする。
     * 操作手順：次のパスワードで validate を呼ぶ。
     *   1. 英字 11 文字
     *   2. 英字 12 文字
     *   3. 英字 64 文字
     *   4. 英字 65 文字
     * 期待される結果：1 は format。2 と 3 は null。4 は format。
     */
    public function testUT003_入力の検証でパスワードの文字数を確認する(): void
    {
        // 検証対象の LoginInputValidator を生成する。
        $validator = new LoginInputValidator();

        // 手順 1：11 文字（下限未満）の英字パスワードは format を返すことを確認する。
        $this->assertSame('format', $validator->validate(['loginId' => 'user01', 'password' => str_repeat('a', 11)]));
        // 手順 2：12 文字（下限）の英字パスワードは null（問題なし）を返すことを確認する。
        $this->assertNull($validator->validate(['loginId' => 'user01', 'password' => str_repeat('a', 12)]));
        // 手順 3：64 文字（上限）の英字パスワードは null（問題なし）を返すことを確認する。
        $this->assertNull($validator->validate(['loginId' => 'user01', 'password' => str_repeat('a', 64)]));
        // 手順 4：65 文字（上限超過）の英字パスワードは format を返すことを確認する。
        $this->assertSame('format', $validator->validate(['loginId' => 'user01', 'password' => str_repeat('a', 65)]));
    }

    /**
     * UT-LOGIN-004：入力の検証（パスワードの上限：72 バイト）。
     *
     * 対応：T-L06（仮案）、K-07、L-01 手順 3
     * 前提条件：利用者 ID は有効な値（"user01"）とする。
     * 操作手順：次のパスワードで validate を呼ぶ。
     *   1. 「あ」を 25 文字（UTF-8 で 75 バイト）
     *   2. 「あ」を 24 文字（UTF-8 で 72 バイト）
     * 期待される結果：1 は password_too_long。2 は null（文字数は 12〜64 の範囲内で、72 バイト以内）。
     */
    public function testUT004_入力の検証でパスワードの72バイト上限を確認する(): void
    {
        // 検証対象の LoginInputValidator を生成する。
        $validator = new LoginInputValidator();

        // 手順 1：「あ」25 文字（75 バイト、72 バイト超過）は password_too_long を返すことを確認する。
        $this->assertSame(
            'password_too_long',
            $validator->validate(['loginId' => 'user01', 'password' => str_repeat('あ', 25)])
        );
        // 手順 2：「あ」24 文字（72 バイト、上限ちょうど）は null（問題なし）を返すことを確認する。
        $this->assertNull($validator->validate(['loginId' => 'user01', 'password' => str_repeat('あ', 24)]));
    }

    /**
     * UT-LOGIN-005：入力の検証（パスワードの文字種）。
     *
     * 対応：R-009、K-07
     * 前提条件：利用者 ID は有効な値（"user01"）とする。
     * 操作手順：次の 5 通りで validate を呼ぶ。
     *   1. "abcdefghijkl"（英字だけの 12 文字）
     *   2. "123456789012"（数字だけの 12 文字）
     *   3. "! @#$ %^&*()"（記号と空白を含む 12 文字）
     *   4. "パスワードあいうえおかきく"（日本語を含む 12 文字）
     *   5. "user01user01"（利用者 ID と同じ文字列）
     * 期待される結果：5 つとも null（文字種は制限しない。禁止するパスワードの検査はログイン時に行わない。基本設計 4.4）。
     */
    public function testUT005_入力の検証でパスワードの文字種に制限がないことを確認する(): void
    {
        // 検証対象の LoginInputValidator を生成する。
        $validator = new LoginInputValidator();

        // 手順 1〜5：どの文字種のパスワードも null（問題なし）を返すことを確認する。
        // 文字種の制限はしない。禁止するパスワードの検査はログイン時に行わない（基本設計 4.4）。
        // 手順 1：英字だけ。
        $this->assertNull($validator->validate(['loginId' => 'user01', 'password' => 'abcdefghijkl']));
        // 手順 2：数字だけ。
        $this->assertNull($validator->validate(['loginId' => 'user01', 'password' => '123456789012']));
        // 手順 3：記号と空白を含む。
        $this->assertNull($validator->validate(['loginId' => 'user01', 'password' => '! @#$ %^&*()']));
        // 手順 4：日本語を含む。
        $this->assertNull($validator->validate(['loginId' => 'user01', 'password' => 'パスワードあいうえおかきく']));
        // 手順 5：利用者 ID と同じ文字列。
        $this->assertNull($validator->validate(['loginId' => 'user01', 'password' => 'user01user01']));
    }
}
