<?php

declare(strict_types=1);

namespace App\Session;

/**
 * 乱数の発行、ハッシュ化、比較をまとめる（学習用）。
 *
 * - セッションID・CSRF トークンは random_bytes の 32 バイトを 16 進にした 64 文字（A-1）。
 * - DB に保存するのはセッションIDの SHA-256 ハッシュだけ。
 *   DB が漏えいしても、そのままではセッションを乗っ取れないようにするため。
 * - 比較には hash_equals を使う（タイミング攻撃対策）。
 */
final class SessionToken
{
    public function issue(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function matches(string $expected, string $actual): bool
    {
        return hash_equals($expected, $actual);
    }
}
