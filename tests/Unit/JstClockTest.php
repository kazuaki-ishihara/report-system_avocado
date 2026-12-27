<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\JstClock;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：日時（F-07）
 * 設計：テスト設計 3.1
 */
final class JstClockTest extends TestCase
{
    /**
     * UT-REPORT_REGISTER-010：保存された登録日時の文字列を、表示用の文字列に変換する。
     * 対応：3.1 登録日時の表示、K-05、F-07
     *
     * 前提条件：保存された登録日時の文字列「2026-12-17 09:05:03」。
     * 操作手順：表示用の文字列に変換する。
     * 期待される結果：「2026年12月17日 09:05」となる。
     */
    public function testUT010_保存形式の日時を表示形式に変換する(): void
    {
        $clock = new JstClock();

        $this->assertSame('2026年12月17日 09:05', $clock->toDisplay('2026-12-17 09:05:03'));
    }

    /**
     * UT-REPORT_REGISTER-011：現在時刻を日本時間で保存用の文字列にする（時刻は外から指定できる）。
     * 対応：R-005、K-05、F-07
     *
     * 前提条件：現在時刻をUTCの2026-12-17 00:00:00に固定する。
     * 操作手順：保存用の登録日時を取得する。
     * 期待される結果：「2026-12-17 09:00:00」となる（日本時間）。
     */
    public function testUT011_現在時刻を日本時間の保存形式で返す(): void
    {
        $fixed = new DateTimeImmutable('2026-12-17 00:00:00', new DateTimeZone('UTC'));
        $clock = new JstClock(static fn (): DateTimeImmutable => $fixed);

        $this->assertSame('2026-12-17 09:00:00', $clock->now());
    }

    /**
     * UT-SESSION-015：日時の形式（日本時間の固定時刻をそのまま保存形式で返す）。
     * 対応：A-7、T-05、F-07
     *
     * 前提条件：現在時刻を日本時間の2026-12-24 09:05:03に固定する。
     * 操作手順：保存用の登録日時を取得する。
     * 期待される結果：「2026-12-24 09:05:03」となる（変換されず、分と秒もゼロ埋めされる）。
     */
    public function testUT115_日本時間の固定時刻を保存形式でそのまま返す(): void
    {
        $fixed = new DateTimeImmutable('2026-12-24 09:05:03', new DateTimeZone('Asia/Tokyo'));
        $clock = new JstClock(static fn (): DateTimeImmutable => $fixed);

        $this->assertSame('2026-12-24 09:05:03', $clock->now());
    }
}
