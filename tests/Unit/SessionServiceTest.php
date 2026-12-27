<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Session\SessionAlreadyActiveException;
use App\Session\SessionRepository;
use App\Session\SessionService;
use App\Session\SessionToken;
use App\Support\JstClock;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * セッション機能の処理（F-04 SessionService）の単体テスト。
 *
 * 設計：docs/features/session/test-design-unit.md（UT-SESSION-007〜UT-SESSION-014、UT-SESSION-016、UT-SESSION-017）
 * 方式：SessionRepository は差し替え（テストダブル）で置き換える。DB には接続しない。
 *       SessionToken は実物を使う（乱数とハッシュの計算のみで、DB を使わないため）。
 *       時刻は固定した JstClock を使う。現在時刻は 2026-12-24 10:00:00（JST）とする。
 */
final class SessionServiceTest extends TestCase
{
    private const NOW = '2026-12-24 10:00:00';
    private const COOKIE = 'cookie-value-for-test';

    /**
     * UT-SESSION-007：ログイン中に再度ログインしようとすると拒否する。
     * 対応：P-02（手順 1）、R-006、F-04、F-05
     *
     * 前提条件：Cookie に有効なセッション ID があり、find が last_operated_at が現在時刻の 1 分前の行を返す。
     * 操作手順：create(2, 既存の Cookie 値) を呼ぶ。
     * 期待される結果：SessionAlreadyActiveException が投げられる。insert と delete は呼ばれない。既存の行は変更されない（touch も呼ばれない）。
     */
    public function testUT107_ログイン中の再ログインを拒否する(): void
    {
        $repository = $this->createMock(SessionRepository::class);
        $repository->method('find')->willReturn($this->validRow('2026-12-24 09:59:00'));
        $repository->expects($this->never())->method('insert');
        $repository->expects($this->never())->method('delete');
        $repository->expects($this->never())->method('touch');

        $this->expectException(SessionAlreadyActiveException::class);

        $this->service($repository)->create(2, self::COOKIE);
    }

    /**
     * UT-SESSION-008：ログインでセッションを作成する（Cookie がない場合）。
     * 対応：P-02（手順 2〜6）、A-1、F-04、F-03
     *
     * 前提条件：Cookie がない。SessionRepository の insert は記録のみ行う。
     * 操作手順：create(2, null) を呼ぶ。
     * 期待される結果：
     *   - 戻り値の cookieValue は 64 文字、csrfToken は 64 文字である。
     *   - insert は 1 回呼ばれ、session_hash に cookieValue の SHA-256 が渡される。cookieValue そのものは渡されない。
     *   - insert の user_id は 2、csrf_token は戻り値の csrfToken と一致する。
     *   - created_at と last_operated_at は同じ値で、"YYYY-MM-DD HH:mm:ss" 形式である。
     */
    public function testUT108_ログインでセッションを作成する(): void
    {
        $inserted = [];
        $repository = $this->createMock(SessionRepository::class);
        $repository->expects($this->never())->method('find');
        $repository->expects($this->once())
            ->method('insert')
            ->willReturnCallback(function (...$args) use (&$inserted): void {
                $inserted = $args;
            });

        $result = $this->service($repository)->create(2, null);

        $this->assertSame(64, strlen($result['cookieValue']));
        $this->assertSame(64, strlen($result['csrfToken']));

        $this->assertSame((new SessionToken())->hash($result['cookieValue']), $inserted[0]);
        $this->assertNotSame($result['cookieValue'], $inserted[0]);
        $this->assertSame(2, $inserted[1]);
        $this->assertSame($result['csrfToken'], $inserted[2]);

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $inserted[3]);
        $this->assertSame(self::NOW, $inserted[3]);
    }

    /**
     * UT-SESSION-009：CSRF 照合（一致）。
     * 対応：P-03、R-002、F-04
     *
     * 前提条件：$session は csrfToken が "c1" の有効なセッションを表す。
     * 操作手順：verifyCsrf($session, "c1") を呼ぶ。
     * 期待される結果：true。
     */
    public function testUT109_CSRF照合が一致すると真を返す(): void
    {
        $session = ['userId' => 2, 'csrfToken' => 'c1'];

        $this->assertTrue($this->service($this->createMock(SessionRepository::class))->verifyCsrf($session, 'c1'));
    }

    /**
     * UT-SESSION-010：CSRF 照合（不一致・欠落）。
     * 対応：P-03、K-01、S-07、F-04
     *
     * 前提条件：$session は csrfToken が "c1" の有効なセッションを表す。
     * 操作手順：次の 3 つの入力で verifyCsrf を呼ぶ。
     *   1. "c2"（不一致）
     *   2. null（ヘッダなし）
     *   3. "c10"（長さが異なる）
     * 期待される結果：3 つとも false。repository の touch、delete は呼ばれない。
     */
    public function testUT110_CSRF照合が不一致または欠落の場合は偽を返す(): void
    {
        $session = ['userId' => 2, 'csrfToken' => 'c1'];

        $repository = $this->createMock(SessionRepository::class);
        $repository->expects($this->never())->method('touch');
        $repository->expects($this->never())->method('delete');
        $service = $this->service($repository);

        $this->assertFalse($service->verifyCsrf($session, 'c2'));
        $this->assertFalse($service->verifyCsrf($session, null));
        $this->assertFalse($service->verifyCsrf($session, 'c10'));
    }

    /**
     * UT-SESSION-011：期限の境界（ちょうど 60 分は有効）。
     * 対応：P-01（手順 3）、R-007、Q-006、S-05、F-04
     *
     * 前提条件：現在時刻は固定値 T（2026-12-24 10:00:00）。find が last_operated_at = T − 60 分の行を返す。
     * 操作手順：current(有効な Cookie 値) を呼ぶ。
     * 期待される結果：戻り値は null ではない。delete は呼ばれない。
     */
    public function testUT111_期限ちょうど60分は有効と判定する(): void
    {
        $repository = $this->createMock(SessionRepository::class);
        $repository->method('find')->willReturn($this->validRow('2026-12-24 09:00:00'));
        $repository->expects($this->never())->method('delete');

        $this->assertNotNull($this->service($repository)->current(self::COOKIE));
    }

    /**
     * UT-SESSION-012：期限切れ（60 分を超える）。
     * 対応：P-01（手順 3）、A-6、S-06、F-04
     *
     * 前提条件：現在時刻は固定値 T。find が last_operated_at = T − 60 分 1 秒の行を返す。
     * 操作手順：current(Cookie 値) を呼ぶ。
     * 期待される結果：戻り値は null。delete がハッシュ値を指定して 1 回呼ばれる。
     */
    public function testUT112_期限切れのセッションは無効として削除する(): void
    {
        $token = new SessionToken();

        $repository = $this->createMock(SessionRepository::class);
        $repository->method('find')->willReturn($this->validRow('2026-12-24 08:59:59'));
        $repository->expects($this->once())
            ->method('delete')
            ->with($token->hash(self::COOKIE));

        $this->assertNull($this->service($repository)->current(self::COOKIE));
    }

    /**
     * UT-SESSION-013：有効な確認で最終操作日時を更新する。
     * 対応：P-01（手順 4、5）、A-4、F-04
     *
     * 前提条件：現在時刻は固定値 T。find が last_operated_at = T − 10 分の行を返す。
     * 操作手順：current(Cookie 値) を呼ぶ。
     * 期待される結果：touch が 1 回呼ばれ、日時の引数は T（"YYYY-MM-DD HH:mm:ss"）である。
     */
    public function testUT113_有効な確認で最終操作日時を更新する(): void
    {
        $token = new SessionToken();

        $repository = $this->createMock(SessionRepository::class);
        $repository->method('find')->willReturn($this->validRow('2026-12-24 09:50:00'));
        $repository->expects($this->once())
            ->method('touch')
            ->with($token->hash(self::COOKIE), self::NOW);

        $this->service($repository)->current(self::COOKIE);
    }

    /**
     * UT-SESSION-014：確認の戻り値。
     * 対応：P-01（手順 6）、T-04、F-04
     *
     * 前提条件：find が user_id = 2、csrf_token = "c1"、有効な最終操作日時の行を返す。
     * 操作手順：current(Cookie 値) を呼ぶ。
     * 期待される結果：戻り値は userId = 2、csrfToken = "c1" を持つ。
     */
    public function testUT114_確認の戻り値は利用者IDとCSRFトークンを含む(): void
    {
        $repository = $this->createMock(SessionRepository::class);
        $repository->method('find')->willReturn($this->validRow('2026-12-24 09:50:00', 2, 'c1'));

        $this->assertSame(
            ['userId' => 2, 'csrfToken' => 'c1'],
            $this->service($repository)->current(self::COOKIE)
        );
    }

    /**
     * UT-SESSION-016：ログアウト（Cookie なし、または有効なセッション）。
     * 対応：P-04、F-04、F-06
     *
     * 前提条件：
     *   - ケース 1：Cookie がない。
     *   - ケース 2：有効なセッションがあり、csrf_token は "c1" である。
     * 操作手順：
     *   1. logout(null, null) を呼ぶ。
     *   2. logout(有効な Cookie 値, "c1") を呼ぶ。
     * 期待される結果：
     *   - 1 は true を返し、delete は呼ばれない。
     *   - 2 は true を返し、delete がハッシュ値を指定して 1 回呼ばれる。他のセッションには触れない。
     */
    public function testUT116_Cookieがないかまたは有効なセッションのログアウトは成功する(): void
    {
        $token = new SessionToken();

        // ケース 1：Cookie がない。
        $repository = $this->createMock(SessionRepository::class);
        $repository->expects($this->never())->method('delete');
        $this->assertTrue($this->service($repository)->logout(null, null));

        // ケース 2：有効なセッションで、CSRF トークンが一致する。
        $repository = $this->createMock(SessionRepository::class);
        $repository->method('find')->willReturn($this->validRow('2026-12-24 09:50:00', 2, 'c1'));
        $repository->expects($this->once())
            ->method('delete')
            ->with($token->hash(self::COOKIE));
        $this->assertTrue($this->service($repository)->logout(self::COOKIE, 'c1'));
    }

    /**
     * UT-SESSION-017：ログアウト（CSRF 不一致）。
     * 対応：P-04（K-02）、S-07、F-04
     *
     * 前提条件：有効なセッションがあり、csrf_token は "c1" である。
     * 操作手順：logout(有効な Cookie 値, "c2") を呼ぶ。
     * 期待される結果：false を返す。delete は呼ばれない。Cookie の失効も行わない（呼び出し側は 403 を返す）。
     */
    public function testUT117_CSRF不一致のログアウトは拒否し削除しない(): void
    {
        $repository = $this->createMock(SessionRepository::class);
        $repository->method('find')->willReturn($this->validRow('2026-12-24 09:50:00', 2, 'c1'));
        $repository->expects($this->never())->method('delete');

        $this->assertFalse($this->service($repository)->logout(self::COOKIE, 'c2'));
    }

    /**
     * 固定時刻の JstClock を使う SessionService を作る。
     */
    private function service(SessionRepository $repository): SessionService
    {
        $fixed = new DateTimeImmutable(self::NOW, new DateTimeZone('Asia/Tokyo'));

        return new SessionService(
            $repository,
            new SessionToken(),
            new JstClock(static fn (): DateTimeImmutable => $fixed)
        );
    }

    /**
     * find が返す有効な行（user_id、csrf_token、last_operated_at）を作る。
     *
     * @return array{user_id: int, csrf_token: string, last_operated_at: string}
     */
    private function validRow(string $lastOperatedAt, int $userId = 2, string $csrfToken = 'c1'): array
    {
        return [
            'user_id' => $userId,
            'csrf_token' => $csrfToken,
            'last_operated_at' => $lastOperatedAt,
        ];
    }
}
