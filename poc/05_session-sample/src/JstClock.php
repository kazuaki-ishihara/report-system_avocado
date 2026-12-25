<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeZone;

/**
 * 日本時間（JST）の現在時刻を扱う（学習用）。
 *
 * 時刻は DB に 'YYYY-MM-DD HH:mm:ss' の文字列で保存する（A-7）。
 * 時刻の基準をひとつにまとめておくと、期限計算がずれにくい。
 */
final class JstClock
{
    private DateTimeZone $zone;

    public function __construct()
    {
        $this->zone = new DateTimeZone('Asia/Tokyo');
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', $this->zone);
    }

    public function format(DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d H:i:s');
    }

    public function parse(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, $this->zone);
    }
}
