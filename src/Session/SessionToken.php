<?php

declare(strict_types=1);

namespace App\Session;

/**
 * セッション識別子と CSRF トークンの生成、ハッシュ値の計算、CSRF トークンの照合（F-02）。
 *
 * 依存先：なし。
 */
final class SessionToken
{
    /** 乱数のバイト数。16 進数にすると 64 文字になる。 */
    private const RANDOM_BYTES = 32;

    /**
     * セッション識別子を生成する（S-03）。
     * Cookie に渡すためだけに使い、保存しない（P-02 の注記）。
     */
    public function newSessionId(): string
    {
        return $this->randomHex();
    }

    /**
     * CSRF トークンを生成する（S-04）。
     */
    public function newCsrfToken(): string
    {
        return $this->randomHex();
    }

    /**
     * セッション識別子の SHA-256 のハッシュ値を 16 進数（64 文字）で返す（S-03、A-1）。
     */
    public function hash(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /**
     * 送られた CSRF トークンが保存された値と一致するかを判定する（P-03 手順 2）。
     *
     * null の場合と長さが異なる場合は false を返す。
     * 長さが同じ場合は定数時間の比較で判定する。
     *
     * @param ?string $given 送られた値（無い場合は null）
     * @param string $expected 保存された値
     */
    public function matches(?string $given, string $expected): bool
    {
        if ($given === null || strlen($given) !== strlen($expected)) {
            return false;
        }

        return hash_equals($expected, $given);
    }

    /**
     * 暗号学的に安全な乱数を 16 進数（小文字、64 文字）にする。
     */
    private function randomHex(): string
    {
        return bin2hex(random_bytes(self::RANDOM_BYTES));
    }
}
