<?php

declare(strict_types=1);

namespace App\Login;

/**
 * ログインの入力を検証する（FB-03、V-L01、V-L02、K-06、K-07）。
 *
 * 入力は、利用者 ID（loginId）とパスワード（password）を含む配列。
 * 出力は、誤りがなければ null。誤りがあれば次のいずれか。
 *   - empty：利用者 ID またはパスワードが空、または文字列でない。
 *   - password_too_long：パスワードが 72 バイトを超える（仮案 T-L06）。
 *   - format：利用者 ID の形式、またはパスワードの文字数が誤っている。
 *
 * 検証の順序は empty → password_too_long → format とする。
 */
final class LoginInputValidator
{
    /** 利用者 ID の形式（半角英数字、1〜64 文字。大文字と小文字は区別する） */
    private const LOGIN_ID_PATTERN = '/\A[A-Za-z0-9]{1,64}\z/';

    /** パスワードの文字数の下限（UTF-8 の文字数） */
    private const PASSWORD_MIN_LENGTH = 12;

    /** パスワードの文字数の上限（UTF-8 の文字数） */
    private const PASSWORD_MAX_LENGTH = 64;

    /** パスワードのバイト数の上限（仮案 T-L06） */
    private const PASSWORD_MAX_BYTES = 72;

    /**
     * 入力を検証し、誤りの種類を返す。誤りがなければ null を返す。
     *
     * @param array<string, mixed> $body 利用者 ID とパスワードを含む入力
     */
    public function validate(array $body): ?string
    {
        $loginId = $body['loginId'] ?? null;
        $password = $body['password'] ?? null;

        if (!is_string($loginId) || !is_string($password) || $loginId === '' || $password === '') {
            return 'empty';
        }

        if (strlen($password) > self::PASSWORD_MAX_BYTES) {
            return 'password_too_long';
        }

        if (preg_match(self::LOGIN_ID_PATTERN, $loginId) !== 1) {
            return 'format';
        }

        $length = mb_strlen($password, 'UTF-8');
        if ($length < self::PASSWORD_MIN_LENGTH || $length > self::PASSWORD_MAX_LENGTH) {
            return 'format';
        }

        return null;
    }
}
