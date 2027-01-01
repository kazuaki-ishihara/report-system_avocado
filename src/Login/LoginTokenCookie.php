<?php

declare(strict_types=1);

namespace App\Login;

use App\Session\SessionToken;

/**
 * ログイン用トークンの Cookie の発行、読み取り、比較、削除（FB-07、K-101）。
 *
 * 属性（HttpOnly、Secure、SameSite=Lax、Path=/）はこのクラスに集約する。
 * 有効期限は指定しない（ブラウザのセッション Cookie として扱う）。
 */
class LoginTokenCookie
{
    public const NAME = 'avocado_login_token';

    private const PATH = '/';
    private const SAME_SITE = 'Lax';
    private const EXPIRED_TIME = 1;

    /** @var callable(string, string, array<string, bool|int|string>): bool */
    private $sender;

    private SessionToken $token;

    /**
     * @param callable(string, string, array<string, bool|int|string>): bool $sender Cookie の送信処理（テストでは差し替える）
     * @param SessionToken $token 64 桁の 16 進数の値を生成するために使う
     */
    public function __construct(callable $sender, SessionToken $token)
    {
        $this->sender = $sender;
        $this->token = $token;
    }

    /**
     * ログイン用トークンを生成し、Cookie に設定して返す（T-L03）。
     *
     * @return string 64 桁の小文字の 16 進数
     */
    public function issue(): string
    {
        $value = $this->token->newCsrfToken();

        ($this->sender)(self::NAME, $value, $this->options(0));

        return $value;
    }

    /**
     * Cookie ヘッダの値から、ログイン用トークンの値を読む。
     *
     * @param ?string $cookieHeaderValue 要求の Cookie ヘッダの値（例：avocado_login_token=...; other=x）
     * @return ?string 値。ヘッダが無い場合、対象の Cookie が無い場合、または空文字の場合は null
     */
    public function readValue(?string $cookieHeaderValue): ?string
    {
        if ($cookieHeaderValue === null || $cookieHeaderValue === '') {
            return null;
        }

        foreach (explode(';', $cookieHeaderValue) as $pair) {
            $parts = explode('=', trim($pair), 2);

            if (count($parts) === 2 && $parts[0] === self::NAME) {
                return $parts[1] === '' ? null : $parts[1];
            }
        }

        return null;
    }

    /**
     * Cookie の値とヘッダの値が一致するかを判定する（K-101）。
     *
     * どちらかが null または空文字の場合は false を返す（空同士は一致とみなさない）。
     *
     * @param ?string $cookieValue Cookie から読んだ値
     * @param ?string $headerValue 要求のヘッダから読んだ値
     */
    public function matches(?string $cookieValue, ?string $headerValue): bool
    {
        if ($cookieValue === null || $cookieValue === '' || $headerValue === null || $headerValue === '') {
            return false;
        }

        if (strlen($cookieValue) !== strlen($headerValue)) {
            return false;
        }

        return hash_equals($cookieValue, $headerValue);
    }

    /**
     * ログイン用トークンの Cookie を失効させる（値を空にし、有効期限を Unix 時刻 1 にする）。
     */
    public function expire(): void
    {
        ($this->sender)(self::NAME, '', $this->options(self::EXPIRED_TIME));
    }

    /**
     * Cookie の属性を返す。
     *
     * @param int $expires 有効期限（Unix 時刻）。0 の場合は指定しない
     * @return array<string, bool|int|string>
     */
    private function options(int $expires): array
    {
        $options = [
            'path' => self::PATH,
            'secure' => true,
            'httponly' => true,
            'samesite' => self::SAME_SITE,
        ];

        if ($expires !== 0) {
            $options['expires'] = $expires;
        }

        return $options;
    }
}
