<?php

declare(strict_types=1);

namespace App\Session;

/**
 * セッション用の Cookie の名前、値の読み取り、設定と失効（F-01）。
 *
 * 属性（HttpOnly、Secure、SameSite=Lax、Path=/）はこのクラスに集約する。
 * 有効期限は指定しない（期限の判定は SessionService が最終操作日時で行う）。
 */
final class SessionCookie
{
    public const NAME = 'avocado_session';

    private const PATH = '/';
    private const SAME_SITE = 'Lax';
    private const EXPIRED_TIME = 1;

    /** @var callable(string, string, array<string, bool|int|string>): bool */
    private $sender;

    /**
     * @param ?callable(string, string, array<string, bool|int|string>): bool $sender Cookie の送信処理。
     *     null の場合は setcookie を使う（テストでは送信内容を記録する処理を渡す）
     */
    public function __construct(?callable $sender = null)
    {
        $this->sender = $sender ?? setcookie(...);
    }

    /**
     * 要求の Cookie から、セッション用の値を読む。
     *
     * @param array<string, string> $cookies 要求の Cookie（連想配列）
     * @return ?string 値。無い場合、または空文字の場合は null
     */
    public function readValue(array $cookies): ?string
    {
        $value = $cookies[self::NAME] ?? null;

        if (!is_string($value) || $value === '') {
            return null;
        }

        return $value;
    }

    /**
     * セッション用の Cookie を設定する（有効期限は指定しない）。
     *
     * @param string $value セッション識別子
     */
    public function setValue(string $value): void
    {
        ($this->sender)(self::NAME, $value, $this->options(0));
    }

    /**
     * セッション用の Cookie を失効させる（値を空にし、有効期限を Unix 時刻 1 にする）。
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
