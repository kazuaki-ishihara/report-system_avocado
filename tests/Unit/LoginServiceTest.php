<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Login\LoginAttemptRepository;
use App\Login\LoginService;
use App\Login\PasswordVerifier;
use App\Login\UserRepository;
use App\Session\SessionAlreadyActiveException;
use App\Session\SessionService;
use App\Support\JstClock;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * ログイン機能のログインの処理（FB-02 LoginService）の単体テスト。
 *
 * 設計：docs/features/login/test-design-unit.md（UT-LOGIN-012〜UT-LOGIN-019）
 * 方式：DB と Cookie は使わない。PDO、UserRepository、LoginAttemptRepository、
 *       PasswordVerifier、SessionService は差し替える。時刻は固定の JstClock を使う。
 *
 * 注記：仮案。LoginService の依存は、設計書（FB-02）のコンストラクタ引数の順に合わせた。
 */
final class LoginServiceTest extends TestCase
{
    /**
     * UT-LOGIN-012：停止中の利用者は、パスワードを照合しない。
     *
     * 対応：R-010、L-01 手順 4、K-102（案 B）、B-4
     * 前提条件：
     *   - LoginAttemptRepository::find が failed_count = 5、locked_until = 2026-12-24 09:10:00 の行を返す。
     * 操作手順：login("user01", "correct-password-12", null) を呼ぶ。
     * 期待される結果：
     *   - 戻り値は ['status' => 'failed']。
     *   - PasswordVerifier::verify、UserRepository::findByLoginId は呼ばれない。
     *   - LoginAttemptRepository::save と reset は呼ばれない。
     */
    public function testUT012_停止中の利用者はパスワードを照合しない(): void
    {
        // 前提条件：LoginAttemptRepository が停止中の行（failed_count = 5、停止期限あり）を返す。
        // 各依存の期待（呼ばれない）は、呼び出しの禁止として設定する。
        $users = $this->createMock(UserRepository::class);
        $users->expects($this->never())->method('findByLoginId');

        $attempts = $this->createMock(LoginAttemptRepository::class);
        $attempts->method('find')->with('user01')->willReturn([
            'failed_count' => 5,
            'locked_until' => '2026-12-24 09:10:00',
        ]);
        $attempts->expects($this->never())->method('save');
        $attempts->expects($this->never())->method('reset');

        $verifier = $this->createMock(PasswordVerifier::class);
        $verifier->expects($this->never())->method('verify');

        $sessions = $this->createMock(SessionService::class);
        $sessions->expects($this->never())->method('create');

        // PDO は、トランザクションを開始・確定・取り消ししないことを受ける（0, 0, 0）。
        $service = $this->service($this->pdo(0, 0, 0), $users, $attempts, $verifier, $sessions);

        // 手順：停止中の利用者として、正しいパスワードで login を呼ぶ。
        // 期待される結果：照合せず、['status' => 'failed'] を返す。
        $this->assertSame(['status' => 'failed'], $service->login('user01', 'correct-password-12', null));
    }

    /**
     * UT-LOGIN-013：停止期限を過ぎた後の失敗は、回数を 0 から数え直す。
     *
     * 対応：R-010、B-6、K-09、L-01 手順 7
     * 前提条件：
     *   - find が failed_count = 4、locked_until = 2026-12-24 09:00:00（現在より前）の行を返す。
     *   - UserRepository が id = 2 の利用者を返し、verify は false を返す。
     *   - PDO は beginTransaction と commit を 1 回ずつ受ける。
     * 操作手順：login("user01", "wrong-password-123", null) を呼ぶ。
     * 期待される結果：
     *   - 戻り値は ['status' => 'failed']。
     *   - save が ("user01", 1, null) で 1 回呼ばれる（0 から数えて 1 回目の失敗。停止は設定しない）。
     *   - beginTransaction と commit が 1 回ずつ呼ばれる。
     */
    public function testUT013_停止期限を過ぎた後の失敗は回数を0から数え直す(): void
    {
        // 前提条件：停止期限（09:00:00）は現在時刻（09:05:03）より前。
        // 停止期限が切れているので、回数は 0 から数え直される。
        $attempts = $this->createMock(LoginAttemptRepository::class);
        $attempts->method('find')->with('user01')->willReturn([
            'failed_count' => 4,
            'locked_until' => '2026-12-24 09:00:00',
        ]);
        // 期待される結果：save は回数 1、停止なし（null）で 1 回だけ呼ばれる。reset は呼ばれない。
        $attempts->expects($this->once())->method('save')->with('user01', 1, null);
        $attempts->expects($this->never())->method('reset');

        // 手順：利用者 id = 2、照合は不一致（false）。PDO は開始 1 回、確定 1 回、取り消し 0 回。
        $service = $this->service(
            $this->pdo(1, 1, 0),
            $this->userWithId(2),
            $attempts,
            $this->verifierReturning(false),
            $this->createMock(SessionService::class)
        );

        // 手順：不一致のパスワードで login を呼ぶ。期待される結果：['status' => 'failed'] を返す。
        $this->assertSame(['status' => 'failed'], $service->login('user01', 'wrong-password-123', null));
    }

    /**
     * UT-LOGIN-014：5 回目の失敗で 15 分停止する。
     *
     * 対応：R-010、K-03、T-L08、L-01 手順 7、FB-02
     * 前提条件：
     *   - find が failed_count = 4、locked_until = null の行を返す。
     *   - UserRepository が id = 2 の利用者を返し、verify は false を返す。
     *   - JstClock の現在時刻は 2026-12-24 09:05:03（JST）。
     * 操作手順：login("user01", "wrong-password-123", null) を呼ぶ。
     * 期待される結果：
     *   - 戻り値は ['status' => 'failed']。
     *   - save が ("user01", 5, "2026-12-24 09:20:03") で 1 回呼ばれる（現在時刻の 15 分後）。
     */
    public function testUT014_5回目の失敗で15分停止する(): void
    {
        // 前提条件：現在の失敗回数は 4（次の失敗で 5 回目）、停止期限は未設定。
        $attempts = $this->createMock(LoginAttemptRepository::class);
        $attempts->method('find')->with('user01')->willReturn([
            'failed_count' => 4,
            'locked_until' => null,
        ]);
        // 期待される結果：save は回数 5、停止期限 2026-12-24 09:20:03（現在 09:05:03 の 15 分後）で 1 回呼ばれる。
        $attempts->expects($this->once())->method('save')->with('user01', 5, '2026-12-24 09:20:03');

        // 手順：利用者 id = 2、照合は不一致（false）。PDO は開始 1 回、確定 1 回、取り消し 0 回。
        $service = $this->service(
            $this->pdo(1, 1, 0),
            $this->userWithId(2),
            $attempts,
            $this->verifierReturning(false),
            $this->createMock(SessionService::class)
        );

        // 手順：不一致のパスワードで login を呼ぶ。期待される結果：['status' => 'failed'] を返す。
        $this->assertSame(['status' => 'failed'], $service->login('user01', 'wrong-password-123', null));
    }

    /**
     * UT-LOGIN-015：4 回目までの失敗では停止しない。
     *
     * 対応：R-010、K-03、T-L08、FB-02
     * 前提条件：
     *   - find が failed_count = 3、locked_until = null の行を返す。
     *   - UserRepository が id = 2 の利用者を返し、verify は false を返す。
     * 操作手順：login("user01", "wrong-password-123", null) を呼ぶ。
     * 期待される結果：
     *   - save が ("user01", 4, null) で 1 回呼ばれる。locked_until は設定されない。
     *   - LoginService::MAX_FAILURES は 5、LOCK_MINUTES は 15 である（T-L08）。
     */
    public function testUT015_4回目までの失敗では停止しない(): void
    {
        // 前提条件：現在の失敗回数は 3、停止期限は未設定。
        $attempts = $this->createMock(LoginAttemptRepository::class);
        $attempts->method('find')->with('user01')->willReturn([
            'failed_count' => 3,
            'locked_until' => null,
        ]);
        // 期待される結果：save は回数 4、停止期限なし（null）で 1 回呼ばれる。
        $attempts->expects($this->once())->method('save')->with('user01', 4, null);

        // 手順：利用者 id = 2、照合は不一致（false）。PDO は開始 1 回、確定 1 回、取り消し 0 回。
        $service = $this->service(
            $this->pdo(1, 1, 0),
            $this->userWithId(2),
            $attempts,
            $this->verifierReturning(false),
            $this->createMock(SessionService::class)
        );

        // 手順：不一致のパスワードで login を呼ぶ。期待される結果：['status' => 'failed'] を返す。
        $this->assertSame(['status' => 'failed'], $service->login('user01', 'wrong-password-123', null));
        // 期待される結果：定数 MAX_FAILURES は 5、LOCK_MINUTES は 15 である（T-L08）。
        $this->assertSame(5, LoginService::MAX_FAILURES);
        $this->assertSame(15, LoginService::LOCK_MINUTES);
    }

    /**
     * UT-LOGIN-016：成功時は失敗の記録を戻し、セッションを作る。
     *
     * 対応：R-001、R-002、R-010、L-01 手順 8、T-L02、T-L03、FB-02
     * 前提条件：
     *   - find が failed_count = 3、locked_until = null の行を返す。
     *   - UserRepository が id = 2 の利用者を返し、verify は true を返す。
     *   - SessionService::create(2, null) は 64 文字の cookieValue と csrfToken を返す。
     * 操作手順：login("user01", "correct-password-12", null) を呼ぶ。
     * 期待される結果：
     *   - 戻り値は ['status' => 'success', 'userId' => 2, 'csrfToken' => ..., 'cookieValue' => ...]。
     *     値は create の戻り値と同じ。
     *   - reset("user01") が 1 回呼ばれる。save は呼ばれない。
     *   - create が (2, null) で 1 回呼ばれる。
     *   - beginTransaction と commit が 1 回ずつ呼ばれ、rollBack は呼ばれない。
     */
    public function testUT016_成功時は失敗の記録を戻しセッションを作る(): void
    {
        // 前提条件：SessionService::create の戻り値として、64 文字の Cookie 値と CSRF トークンを用意する。
        $cookieValue = str_repeat('a', 64);
        $csrfToken = str_repeat('b', 64);

        // 前提条件：現在の失敗回数は 3、停止期限は未設定。
        $attempts = $this->createMock(LoginAttemptRepository::class);
        $attempts->method('find')->with('user01')->willReturn([
            'failed_count' => 3,
            'locked_until' => null,
        ]);
        // 期待される結果：成功時は失敗の記録を戻す（reset が 1 回）。save は呼ばれない。
        $attempts->expects($this->once())->method('reset')->with('user01');
        $attempts->expects($this->never())->method('save');

        // 期待される結果：セッションは利用者 id = 2、Cookie 名の指定なし（null）で 1 回作られる。
        $sessions = $this->createMock(SessionService::class);
        $sessions->expects($this->once())
            ->method('create')
            ->with(2, null)
            ->willReturn(['cookieValue' => $cookieValue, 'csrfToken' => $csrfToken]);

        // 手順：利用者 id = 2、照合は一致（true）。PDO は開始 1 回、確定 1 回、取り消し 0 回。
        $service = $this->service(
            $this->pdo(1, 1, 0),
            $this->userWithId(2),
            $attempts,
            $this->verifierReturning(true),
            $sessions
        );

        // 手順：正しいパスワードで login を呼ぶ。
        // 期待される結果：status は success、userId は 2、csrfToken と cookieValue は create の戻り値と同じ。
        $this->assertSame(
            [
                'status' => 'success',
                'userId' => 2,
                'csrfToken' => $csrfToken,
                'cookieValue' => $cookieValue,
            ],
            $service->login('user01', 'correct-password-12', null)
        );
    }

    /**
     * UT-LOGIN-017：存在しない利用者 ID は数えず、記録もしない。
     *
     * 対応：R-003、Q-009、R-010、B-3、L-01 手順 7
     * 前提条件：
     *   - UserRepository::findByLoginId("ghost") は null を返す。
     *   - LoginAttemptRepository::find("ghost") は null を返す。
     *   - verify は false を返す。
     * 操作手順：login("ghost", "wrong-password-123", null) を呼ぶ。
     * 期待される結果：
     *   - 戻り値は ['status' => 'failed']。
     *   - save と reset は呼ばれない（行を作らず、回数も数えない）。
     *   - beginTransaction と commit が 1 回ずつ呼ばれる。
     */
    public function testUT017_存在しない利用者IDは数えず記録もしない(): void
    {
        // 前提条件：利用者 ghost は存在しない（UserRepository と LoginAttemptRepository は null を返す）。
        $users = $this->createMock(UserRepository::class);
        $users->method('findByLoginId')->with('ghost')->willReturn(null);

        // 期待される結果：存在しない ID の行は作らず、回数も数えない（save と reset は呼ばれない）。
        $attempts = $this->createMock(LoginAttemptRepository::class);
        $attempts->method('find')->with('ghost')->willReturn(null);
        $attempts->expects($this->never())->method('save');
        $attempts->expects($this->never())->method('reset');

        // 手順：照合は不一致（false）。PDO は開始 1 回、確定 1 回、取り消し 0 回。
        $service = $this->service(
            $this->pdo(1, 1, 0),
            $users,
            $attempts,
            $this->verifierReturning(false),
            $this->createMock(SessionService::class)
        );

        // 手順：存在しない ID で login を呼ぶ。期待される結果：['status' => 'failed'] を返す。
        $this->assertSame(['status' => 'failed'], $service->login('ghost', 'wrong-password-123', null));
    }

    /**
     * UT-LOGIN-018：存在しない利用者 ID も、同じ形の応答と照合の処理を行う。
     *
     * 対応：R-003、B-4、K-04、L-01 手順 6
     * 前提条件：
     *   - 利用者 ghost は存在しない（UserRepository と LoginAttemptRepository は null を返す）。
     *   - PasswordVerifier::verify は、引数を記録する。
     * 操作手順：
     *   1. login("ghost", "wrong-password-123", null) を呼ぶ。
     *   2. 利用者が存在し、パスワードが違う場合として login("user01", "wrong-password-123", null) を呼ぶ
     *      （UserRepository が id = 2 を返し、verify は false を返す）。
     * 期待される結果：
     *   - 1 で verify が (null, "wrong-password-123") で 1 回呼ばれる（ダミーの照合）。
     *   - 1 と 2 の戻り値は、どちらも ['status' => 'failed'] で同じ形である。
     */
    public function testUT018_存在しない利用者IDも同じ形の応答と照合の処理を行う(): void
    {
        // 手順 1 の準備：存在しない利用者 ghost の依存を用意する。
        $ghostAttempts = $this->createMock(LoginAttemptRepository::class);
        $ghostAttempts->method('find')->with('ghost')->willReturn(null);

        $ghostUsers = $this->createMock(UserRepository::class);
        $ghostUsers->method('findByLoginId')->with('ghost')->willReturn(null);

        // 期待される結果：利用者が無くても、ダミーのハッシュ（null）で verify が 1 回呼ばれる。
        $ghostVerifier = $this->createMock(PasswordVerifier::class);
        $ghostVerifier->expects($this->once())
            ->method('verify')
            ->with(null, 'wrong-password-123')
            ->willReturn(false);

        $ghostService = $this->service(
            $this->pdo(1, 1, 0),
            $ghostUsers,
            $ghostAttempts,
            $ghostVerifier,
            $this->createMock(SessionService::class)
        );

        // 手順 2 の準備：利用者 user01（id = 2）が存在し、失敗の記録は無い（find は null）。
        $existingAttempts = $this->createMock(LoginAttemptRepository::class);
        $existingAttempts->method('find')->with('user01')->willReturn(null);

        $existingService = $this->service(
            $this->pdo(1, 1, 0),
            $this->userWithId(2),
            $existingAttempts,
            $this->verifierReturning(false),
            $this->createMock(SessionService::class)
        );

        // 手順 1・2：どちらも不一致のパスワードで login を呼ぶ。
        $ghostResult = $ghostService->login('ghost', 'wrong-password-123', null);
        $existingResult = $existingService->login('user01', 'wrong-password-123', null);

        // 期待される結果：どちらも ['status' => 'failed'] で、形が同じである。
        $this->assertSame(['status' => 'failed'], $ghostResult);
        $this->assertSame($existingResult, $ghostResult);
    }

    /**
     * UT-LOGIN-019：セッションの作成に失敗したときは、ロールバックする。
     *
     * 対応：K-05、T-L09、FB-02（成功の処理）
     * 前提条件：
     *   - find が failed_count = 0、locked_until = null の行を返す。
     *   - UserRepository が id = 2 の利用者を返し、verify は true を返す。
     *   - SessionService::create は SessionAlreadyActiveException を投げる。
     *   - PDO は beginTransaction と rollBack を 1 回ずつ、commit は呼ばれないことを受ける。
     * 操作手順：login("user01", "correct-password-12", "existing-session-cookie") を呼ぶ。
     * 期待される結果：
     *   - SessionAlreadyActiveException が呼び出し元へ投げられる（握りつぶさない）。
     *   - rollBack が 1 回呼ばれ、commit は呼ばれない。
     * 注記：基本設計 4.2 と詳細設計 L-01 手順 8 のトランザクションの範囲を確認する。
     *       K-05、T-L09 への対応付けは仮（test-design-unit.md の UT-LOGIN-019 の注記を参照）。
     */
    public function testUT019_セッション作成に失敗したときはロールバックする(): void
    {
        // 前提条件：現在の失敗回数は 0、停止期限は未設定。
        $attempts = $this->createMock(LoginAttemptRepository::class);
        $attempts->method('find')->with('user01')->willReturn([
            'failed_count' => 0,
            'locked_until' => null,
        ]);

        // 前提条件：SessionService::create は SessionAlreadyActiveException を投げる。
        $sessions = $this->createMock(SessionService::class);
        $sessions->method('create')
            ->willThrowException(new SessionAlreadyActiveException());

        // 前提条件：PDO は開始 1 回、取り消し 1 回。確定（commit）は呼ばれない（0）。
        $service = $this->service(
            $this->pdo(1, 0, 1),
            $this->userWithId(2),
            $attempts,
            $this->verifierReturning(true),
            $sessions
        );

        // 期待される結果：例外が握りつぶされず、呼び出し元へ投げられる。
        $this->expectException(SessionAlreadyActiveException::class);
        // 手順：既存のセッション Cookie を付けて、正しいパスワードで login を呼ぶ。
        $service->login('user01', 'correct-password-12', 'existing-session-cookie');
    }

    /**
     * LoginService を、固定の時刻と差し替えた依存で作る。
     */
    private function service(
        PDO $pdo,
        UserRepository $users,
        LoginAttemptRepository $attempts,
        PasswordVerifier $verifier,
        SessionService $sessions
    ): LoginService {
        $clock = new JstClock(
            static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-24 09:05:03', new DateTimeZone('Asia/Tokyo'))
        );

        return new LoginService($pdo, $users, $attempts, $verifier, $sessions, $clock);
    }

    /**
     * beginTransaction、commit、rollBack の呼び出し回数を指定した PDO の double。
     */
    private function pdo(int $begin, int $commit, int $rollBack): PDO
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->exactly($begin))->method('beginTransaction')->willReturn(true);
        $pdo->expects($this->exactly($commit))->method('commit')->willReturn(true);
        $pdo->expects($this->exactly($rollBack))->method('rollBack')->willReturn(true);

        return $pdo;
    }

    /**
     * 利用者 ID の検索が、指定の id の利用者を返す double。
     */
    private function userWithId(int $id): UserRepository
    {
        $users = $this->createMock(UserRepository::class);
        $users->method('findByLoginId')->willReturn([
            'id' => $id,
            'password_hash' => 'hash-value',
        ]);

        return $users;
    }

    /**
     * verify が指定の値を返す double。
     */
    private function verifierReturning(bool $result): PasswordVerifier
    {
        $verifier = $this->createMock(PasswordVerifier::class);
        $verifier->method('verify')->willReturn($result);

        return $verifier;
    }
}
