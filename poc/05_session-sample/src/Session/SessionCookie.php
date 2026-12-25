<?php

declare(strict_types=1);

namespace App\Session;

/**
 * セッションID を入れる Cookie を読み書きする（学習用）。
 *
 * 属性は basic-design.md の Cookie 属性表に従う。
 * - HttpOnly : JavaScript から読めない（XSS 対策）
 * - Secure   : HTTPS のときだけ送る（Q-101 の回答）
 * - SameSite=Lax : 他サイトからの POST では送られない（CSRF 対策の補助、R-003 仮案）
 * - 有効期限なし : ブラウザを閉じたら消える。期限は DB 側の 60 分で管理する
 */
final class SessionCookie
{
    public const NAME = 'avocado_session';

    /**
     * @param array<string, mixed> $cookies $_COOKIE を渡す
     */
    public function read(array $cookies): ?string
    {
        $value = $cookies[self::NAME] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function write(string $value): void
    {
        setcookie(self::NAME, $value, $this->options());
    }

    /**
     * 有効期限を過去にして、ブラウザの Cookie を消す。
     */
    public function expire(): void
    {
        setcookie(self::NAME, '', $this->options(expires: 1));
    }

    /**
     * @return array<string, mixed>
     */
    private function options(int $expires = 0): array
    {
        return [
            'expires' => $expires,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }
}
