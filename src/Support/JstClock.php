<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * 日本時間（Asia/Tokyo）の日時を扱う（F-07）。
 *
 * 保存用の文字列「YYYY-MM-DD HH:MM:SS」と、表示用の文字列「YYYY年MM月DD日 HH:mm」を作る。
 */
final class JstClock
{
    private const SAVE_FORMAT = 'Y-m-d H:i:s';
    private const DISPLAY_FORMAT = 'Y年m月d日 H:i';
    private const TIMEZONE = 'Asia/Tokyo';

    /** @var callable(): DateTimeImmutable */
    private $now;

    /**
     * @param callable(): DateTimeImmutable|null $now 現在時刻を返す関数。省略時は実際の現在時刻を使う。
     */
    public function __construct(?callable $now = null)
    {
        $this->now = $now ?? static fn (): DateTimeImmutable => new DateTimeImmutable('now');
    }

    /**
     * 現在時刻を日本時間の保存用の文字列にする。
     *
     * @return string 「YYYY-MM-DD HH:MM:SS」
     */
    public function now(): string
    {
        $current = ($this->now)()->setTimezone(new DateTimeZone(self::TIMEZONE));

        return $current->format(self::SAVE_FORMAT);
    }

    /**
     * 保存用の文字列を、表示用の文字列に変換する。
     *
     * @param string $saved 「YYYY-MM-DD HH:MM:SS」の文字列
     * @return string 「YYYY年MM月DD日 HH:mm」
     * @throws InvalidArgumentException 形式が「YYYY-MM-DD HH:MM:SS」でない場合
     */
    public function toDisplay(string $saved): string
    {
        $zone = new DateTimeZone(self::TIMEZONE);
        $date = DateTimeImmutable::createFromFormat(self::SAVE_FORMAT, $saved, $zone);

        if ($date === false) {
            throw new InvalidArgumentException('保存形式の日時ではありません: ' . $saved);
        }

        return $date->format(self::DISPLAY_FORMAT);
    }
}
