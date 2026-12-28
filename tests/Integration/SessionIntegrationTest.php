<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Connection;
use App\Session\SessionAlreadyActiveException;
use App\Session\SessionController;
use App\Session\SessionCookie;
use App\Session\SessionRepository;
use App\Session\SessionService;
use App\Session\SessionToken;
use App\Support\JsonResponse;
use App\Support\JstClock;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * 結合テスト：セッション（SessionService、SessionRepository、SessionCookie、SessionController、Connection、JsonResponse）
 * 設計：テスト設計（結合）IT-IN-SESSION-001 〜 IT-IN-SESSION-017（機能内結合テスト設計 版 5）
 *
 * 方式：
 * - DB は、テストごとに作る一時ファイル（SQLite）を使う。Connection::open で schema.sql から作る。
 * - IT-IN-SESSION-001〜IT-IN-SESSION-005 は、PHP のクラスを直接呼ぶ。
 * - IT-IN-SESSION-006〜IT-IN-SESSION-017 は、SessionController の state と logout を直接呼ぶ（HTTP は使わない、組み込みサーバーは起動しない）。
 *   応答は F-09 の戻り値（status、headers、body）で確認する。
 * - Cookie の送信は、SessionCookie の送信処理（$sender）に記録する関数を渡して確認する。
 *   IT-IN-SESSION-004 は SessionCookie::setValue、IT-IN-SESSION-009 と IT-IN-SESSION-014 は logout 内の expire の呼び出しを確認する。
 * - 最終操作日時を過去へずらす操作は、テストの前提として PDO で直接行う。
 * - 例外時のエラー出力（error_log）は、テスト用の一時ファイルへ向ける（IT-IN-SESSION-017）。
 *
 * 注意：IT-IN-SESSION-007 は「ちょうど60分」を秒まで合わせるため、秒の境界をまたぐと結果が変わる可能性がある。
 */
final class SessionIntegrationTest extends TestCase
{
    private const COOKIE_NAME = 'avocado_session';
    private const SESSION_MINUTES = 60;

    private const MSG_UNAUTHENTICATED = 'ログインしてください。';
    private const MSG_CSRF_MISMATCH = '操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。';

    /** 製品コードの schema.sql（プロジェクト直下の database/ 配下） */
    private const SCHEMA_PATH = __DIR__ . '/../../database/schema.sql';

    /** @var list<string> テスト後に削除する一時ファイル */
    private array $tempFiles = [];

    /** 一時的に変更した error_log の設定（テスト後に元へ戻す） */
    private ?string $previousErrorLog = null;

    /**
     * 各テストの後始末。一時ファイルを消し、error_log の設定を元へ戻す。
     */
    protected function tearDown(): void
    {
        if ($this->previousErrorLog !== null) {
            ini_set('error_log', (string) $this->previousErrorLog);
            $this->previousErrorLog = null;
        }

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @chmod($file, 0644);
                @unlink($file);
            }
        }
        $this->tempFiles = [];
    }

    // ------------------------------------------------------------------
    // テーブル定義・保存（IT-IN-SESSION-001〜IT-IN-SESSION-003）
    // ------------------------------------------------------------------

    /**
     * IT-IN-SESSION-001：schema.sql を2回実行しても失敗せず、sessions の定義が設計どおりになる。
     * 対応：F-10、3.1、K-03、F-08
     * 前提条件：DB ファイルがない（一時パスを作ってから削除しておく）。
     * 操作手順：Connection::open で schema.sql を読んで接続する。同じ DB に、もう一度 Connection::open を実行する。
     * 期待される結果：
     * - 1回目と2回目のどちらも例外にならない（IF NOT EXISTS）。
     * - PRAGMA table_info(sessions) が、session_hash TEXT（主キー）、user_id INTEGER NOT NULL、
     *   csrf_token TEXT NOT NULL、created_at TEXT NOT NULL、last_operated_at TEXT NOT NULL と一致する。
     * - 同じ DB の reports テーブルの定義は変わらない。
     */
    public function testITINSESSION001SchemaCanRunTwiceAndSessionsTableMatchesDesign(): void
    {
        $path = $this->newTempPath();
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $reportsBefore = $this->tableInfo($pdo, 'reports');

        $pdo2 = Connection::open($path, self::SCHEMA_PATH);

        $this->assertSame([
            'session_hash TEXT notnull=1 pk=1',
            'user_id INTEGER notnull=1 pk=0',
            'csrf_token TEXT notnull=1 pk=0',
            'created_at TEXT notnull=1 pk=0',
            'last_operated_at TEXT notnull=1 pk=0',
        ], $this->tableInfo($pdo2, 'sessions'));
        $this->assertSame($reportsBefore, $this->tableInfo($pdo2, 'reports'));
    }

    /**
     * IT-IN-SESSION-002：SessionRepository の insert、find、touch、delete が設計どおりに動く。
     * 対応：F-03、F-10
     * 前提条件：sessions テーブルが空である。
     * 操作手順：insert → find → touch → find → delete → find の順に行う。最後に行数を数える。
     * 期待される結果：
     * - insert 後の find で、user_id、csrf_token、last_operated_at が取得できる。
     * - touch 後の find で、last_operated_at が新しい値に変わっている。
     * - delete 後の find は null を返し、行数は 0 である。
     */
    public function testITINSESSION002RepositoryInsertFindTouchDeleteWork(): void
    {
        $pdo = Connection::open($this->newTempPath(), self::SCHEMA_PATH);
        $repository = new SessionRepository($pdo);
        $hash = hash('sha256', 'it-102-session');
        $csrf = str_repeat('b', 64);
        $created = $this->jstAt('-10 minutes');
        $touched = $this->jstAt('now');

        $repository->insert($hash, 2, $csrf, $created);
        $found = $repository->find($hash);
        $this->assertIsArray($found);
        $this->assertSame(2, $found['user_id']);
        $this->assertSame($csrf, $found['csrf_token']);
        $this->assertSame($created, $found['last_operated_at']);

        $repository->touch($hash, $touched);
        $this->assertSame($touched, $repository->find($hash)['last_operated_at'] ?? null);

        $repository->delete($hash);
        $this->assertNull($repository->find($hash));
        $this->assertSame(0, $this->countSessions($pdo));
    }

    /**
     * IT-IN-SESSION-003：sessions には Cookie の値そのものではなく、そのハッシュ（SHA-256）だけが保存される。
     * 対応：A-1、3.2、F-03
     * 前提条件：sessions テーブルが空である。
     * 操作手順：SessionService::create(2, null) を呼び、戻り値の Cookie 値を得る。sessions の session_hash を直接読む。
     * 期待される結果：
     * - session_hash は、Cookie 値の SHA-256（64 文字の16進数）と一致する。
     * - session_hash は、Cookie 値と一致しない。
     */
    public function testITINSESSION003OnlyHashOfSessionIdIsStored(): void
    {
        $pdo = Connection::open($this->newTempPath(), self::SCHEMA_PATH);

        $result = $this->service($pdo)->create(2, null);
        $cookieValue = $result['cookieValue'];

        $storedHash = $this->fetchValue($pdo, 'SELECT session_hash FROM sessions');
        $this->assertSame(64, strlen((string) $cookieValue));
        $this->assertSame(hash('sha256', (string) $cookieValue), $storedHash);
        $this->assertNotSame($cookieValue, $storedHash);
    }

    // ------------------------------------------------------------------
    // ログイン（IT-IN-SESSION-004、IT-IN-SESSION-005）
    // ------------------------------------------------------------------

    /**
     * IT-IN-SESSION-004：ログイン時に発行される Cookie の属性が設計どおりになる。
     * 対応：2.（Cookie の属性）、Q-101、R-001、R-003、F-01、G-02
     * 前提条件：Cookie がない。sessions は空である。
     * 操作手順：SessionService::create(2, null) を呼ぶ。戻り値の cookieValue を、記録する送信関数を渡した
     *           SessionCookie の setValue に渡す。記録された送信内容を確認する。
     * 期待される結果：
     * - 記録は1件で、名前は avocado_session、値は cookieValue（64 文字）である。
     * - 属性に path=/、httponly、secure、samesite=Lax を含む。expires と max-age を含まない。
     * - sessions に 1 行追加されている。
     */
    public function testITINSESSION004LoginSetsCookieWithDesignedAttributes(): void
    {
        $pdo = Connection::open($this->newTempPath(), self::SCHEMA_PATH);
        $cookieValue = (string) $this->service($pdo)->create(2, null)['cookieValue'];

        $calls = [];
        (new SessionCookie(self::recordingSender($calls)))->setValue($cookieValue);

        $this->assertCount(1, $calls);
        [$name, $value, $options] = $calls[0];
        $this->assertSame(self::COOKIE_NAME, $name);
        $this->assertSame($cookieValue, $value);
        $this->assertSame(64, strlen($value));
        $this->assertSame('/', $options['path'] ?? null);
        $this->assertTrue($options['httponly'] ?? false);
        $this->assertTrue($options['secure'] ?? false);
        $this->assertSame('Lax', $options['samesite'] ?? null);
        $this->assertArrayNotHasKey('expires', $options);
        $this->assertArrayNotHasKey('max-age', $options);
        $this->assertSame(1, $this->countSessions($pdo));
    }

    /**
     * IT-IN-SESSION-005：ログイン中に別のログインを行うと拒否され、既存のセッションは変わらない。
     * 対応：P-02（手順 1）、R-006、5.（409）
     * 前提条件：SessionService::create(2, null) で作成したセッションがあり、その Cookie 値を持つ。
     * 操作手順：SessionService::create(3, 既存の Cookie 値) を呼ぶ。
     * 期待される結果：
     * - SessionAlreadyActiveException が投げられる。409 の本文（「すでにログインしています。…」）は F-06 が作るため、このテストでは確認しない。
     * - sessions は 1 行のままで、user_id は 2 である。
     */
    public function testITINSESSION005LoginWhileActiveIsRejectedAndSessionUnchanged(): void
    {
        $pdo = Connection::open($this->newTempPath(), self::SCHEMA_PATH);
        $service = $this->service($pdo);
        $cookieValue = (string) $service->create(2, null)['cookieValue'];

        $thrown = null;
        try {
            $service->create(3, $cookieValue);
        } catch (SessionAlreadyActiveException $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(SessionAlreadyActiveException::class, $thrown);
        $this->assertSame(1, $this->countSessions($pdo));
        $this->assertSame('2', (string) $this->fetchValue($pdo, 'SELECT user_id FROM sessions'));
    }

    // ------------------------------------------------------------------
    // 状態の確認（IT-IN-SESSION-006〜IT-IN-SESSION-008、IT-IN-SESSION-016）
    // ------------------------------------------------------------------

    /**
     * IT-IN-SESSION-006：状態の確認で、ログイン状態と CSRF トークンを返し、最終操作日時を延長する。
     * 対応：P-05、P-01（手順 4〜6）、T-01、T-04、A-4、R-005、5.（200）
     * 前提条件：ログイン済み（IT-IN-SESSION-004 と同じ方法で作成）。last_operated_at は現在時刻の 10 分前に直接設定する。
     * 操作手順：SessionController::state に Cookie 値を渡して呼ぶ。続けて、同じ Cookie 値でもう一度呼ぶ。
     * 期待される結果：
     * - status は 200 で、body は user_id = 2、csrf_token（64 文字）を含む。
     * - sessions の last_operated_at が現在時刻に更新されている。
     * - 同じ Cookie 値でもう一度呼んでも status は 200 である。
     */
    public function testITINSESSION006StateCheckReturnsUserAndExtendsLastOperated(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->setLastOperated($path, $cookie, $this->jstAt('-10 minutes'));
        $calls = [];
        $controller = $this->controllerAt($path, $calls);

        $before = $this->jstAt('now');
        $result = $controller->state($cookie);
        $after = $this->jstAt('now');

        $this->assertSame(200, $result['status']);
        $json = $this->decode($result['body']);
        $this->assertSame(2, $json['user_id'] ?? null);
        $this->assertSame(64, strlen((string) ($json['csrf_token'] ?? '')));

        $stored = $this->lastOperatedOf($path, $cookie);
        $this->assertGreaterThanOrEqual($before, $stored);
        $this->assertLessThanOrEqual($after, $stored);

        $this->assertSame(200, $controller->state($cookie)['status']);
    }

    /**
     * IT-IN-SESSION-007：最終操作日時からちょうど 60 分経過している場合は、まだ有効である。
     * 対応：P-01（手順 3）、R-007、Q-006、S-05
     * 前提条件：ログイン済み。last_operated_at を現在時刻の 60 分前（秒まで一致）に直接設定する。
     * 操作手順：SessionController::state に Cookie 値を渡して呼ぶ。
     * 期待される結果：status は 200 である。
     */
    public function testITINSESSION007ExactlySixtyMinutesIsStillValid(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->setLastOperated($path, $cookie, $this->jstAt('-' . self::SESSION_MINUTES . ' minutes'));
        $calls = [];

        $result = $this->controllerAt($path, $calls)->state($cookie);

        $this->assertSame(200, $result['status']);
    }

    /**
     * IT-IN-SESSION-008：最終操作日時から 60 分 1 秒を超えていると、期限切れとして扱われる。
     * 対応：P-01（手順 3）、R-007、A-6、S-06、5.（401）
     * 前提条件：ログイン済み。last_operated_at を現在時刻の 60 分 1 秒前に直接設定する。
     * 操作手順：SessionController::state に Cookie 値を渡して呼ぶ。
     * 期待される結果：
     * - status は 401 で、body の message は「ログインしてください。」である。
     * - sessions から該当する行が削除されている。
     */
    public function testITINSESSION008SixtyMinutesOneSecondIsExpired(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->setLastOperated($path, $cookie, $this->jstAt('-' . self::SESSION_MINUTES . ' minutes -1 seconds'));
        $calls = [];

        $result = $this->controllerAt($path, $calls)->state($cookie);

        $this->assertSame(401, $result['status']);
        $this->assertSame(self::MSG_UNAUTHENTICATED, $this->decode($result['body'])['message'] ?? null);
        $this->assertSame(0, $this->countSessionsAt($path));
    }

    /**
     * IT-IN-SESSION-016：Cookie なしで状態を確認すると、401 になる（CSRF の照合は行わない）。
     * 対応：P-05（手順 1）、P-01（手順 1）、5.（401）、K-04
     * 前提条件：sessions は空である。
     * 操作手順：SessionController::state に null（Cookie なし）を渡して呼ぶ。
     * 期待される結果：status は 401 で、body の message は「ログインしてください。」である。
     */
    public function testITINSESSION016StateCheckWithoutCookieReturns401(): void
    {
        $path = $this->createDbFile();
        $calls = [];

        $result = $this->controllerAt($path, $calls)->state(null);

        $this->assertSame(401, $result['status']);
        $this->assertSame(self::MSG_UNAUTHENTICATED, $this->decode($result['body'])['message'] ?? null);
    }

    // ------------------------------------------------------------------
    // ログアウト（IT-IN-SESSION-009〜IT-IN-SESSION-015）
    // ------------------------------------------------------------------

    /**
     * IT-IN-SESSION-009：CSRF トークンが一致するログアウトは、セッションを削除し、Cookie を失効させる。
     * 対応：P-04、P-03、K-02、K-01、T-02
     * 前提条件：ログイン済み。csrf_token を取得している。
     * 操作手順：SessionController::logout に Cookie 値と csrf_token（トークンの値）を渡して呼ぶ。
     * 期待される結果：
     * - status は 200 で、body は {} である。
     * - sessions から該当する行が削除されている。
     * - 記録された送信内容は、名前 avocado_session、値は空、expires が 1（Unix 時刻 1）である。
     */
    public function testITINSESSION009LogoutWithMatchingCsrfDeletesSessionAndExpiresCookie(): void
    {
        $path = $this->newTempPath();
        [$cookie, $csrf] = $this->loggedInCookie($path, 2);
        $calls = [];

        $result = $this->controllerAt($path, $calls)->logout($cookie, $csrf);

        $this->assertSame(200, $result['status']);
        $this->assertSame('{}', $result['body']);
        $this->assertSame(0, $this->countSessionsAt($path));
        $this->assertCount(1, $calls);
        [$name, $value, $options] = $calls[0];
        $this->assertSame(self::COOKIE_NAME, $name);
        $this->assertSame('', $value);
        $this->assertSame(1, $options['expires'] ?? null);
    }

    /**
     * IT-IN-SESSION-010：CSRF トークンが一致しないログアウトは、403 になり、セッションも Cookie も変わらない。
     * 対応：P-03、K-01、S-07、S-08、5.（403）
     * 前提条件：ログイン済み。
     * 操作手順：SessionController::logout に Cookie 値と、誤った csrf_token（64 文字の 0）を渡して呼ぶ。
     * 期待される結果：
     * - status は 403 で、body の message は「操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。」である。
     * - sessions の行は削除されず、last_operated_at も変わらない。
     * - Cookie の失効（送信の記録）は行わない。
     */
    public function testITINSESSION010LogoutWithWrongCsrfReturns403AndKeepsSession(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $lastOperated = $this->jstAt('-5 minutes');
        $this->setLastOperated($path, $cookie, $lastOperated);
        $calls = [];

        $result = $this->controllerAt($path, $calls)->logout($cookie, str_repeat('0', 64));

        $this->assertSame(403, $result['status']);
        $this->assertSame(self::MSG_CSRF_MISMATCH, $this->decode($result['body'])['message'] ?? null);
        $this->assertSame(1, $this->countSessionsAt($path));
        $this->assertSame($lastOperated, $this->lastOperatedOf($path, $cookie));
        $this->assertSame([], $calls, 'CSRF 不一致では Cookie を失効させない');
    }

    /**
     * IT-IN-SESSION-011：csrf_token がないログアウトは、IT-IN-SESSION-010 と同じく 403 になる。
     * 対応：P-03（手順 1）、K-01、5.（403）
     * 前提条件：ログイン済み。
     * 操作手順：SessionController::logout に Cookie 値と null（csrf_token なし）を渡して呼ぶ。
     * 期待される結果：status は 403 で、body の message は CSRF 不一致と同じである。行は残り、Cookie は失効しない。
     */
    public function testITINSESSION011LogoutWithoutCsrfHeaderReturns403(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $calls = [];

        $result = $this->controllerAt($path, $calls)->logout($cookie, null);

        $this->assertSame(403, $result['status']);
        $this->assertSame(self::MSG_CSRF_MISMATCH, $this->decode($result['body'])['message'] ?? null);
        $this->assertSame(1, $this->countSessionsAt($path));
        $this->assertSame([], $calls, 'CSRF 不一致では Cookie を失効させない');
    }

    /**
     * IT-IN-SESSION-012：ログアウトは、そのセッションだけを削除し、同じ利用者の別のセッションは残す。
     * 対応：P-04、R-004、T-02
     * 前提条件：利用者 2 のセッション A と、利用者 2 のセッション B（別の Cookie 値）の 2 つがある。
     * 操作手順：セッション A の Cookie 値と csrf_token で SessionController::logout を呼ぶ。
     *           その後、セッション B の Cookie 値で SessionController::state を呼ぶ。
     * 期待される結果：
     * - 1 つ目の status は 200 である。A の行は削除され、B の行は残っている。
     * - 2 つ目の status は 200 で、B の csrf_token は変わらない。
     */
    public function testITINSESSION012LogoutDeletesOnlyThatSession(): void
    {
        $path = $this->newTempPath();
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $service = $this->service($pdo);
        $cookieA = (string) $service->create(2, null)['cookieValue'];
        $cookieB = (string) $service->create(2, null)['cookieValue'];
        $csrfA = $this->csrfOf($path, $cookieA);
        $csrfB = $this->csrfOf($path, $cookieB);
        $calls = [];
        $controller = $this->controllerAt($path, $calls);

        $logout = $controller->logout($cookieA, $csrfA);
        $this->assertSame(200, $logout['status']);
        $this->assertSame(1, $this->countSessionsAt($path));
        $this->assertSame(hash('sha256', $cookieB), $this->fetchValueAt($path, 'SELECT session_hash FROM sessions'));

        $state = $controller->state($cookieB);
        $this->assertSame(200, $state['status']);
        $this->assertSame($csrfB, $this->decode($state['body'])['csrf_token'] ?? null);
    }

    /**
     * IT-IN-SESSION-013：Cookie がないログアウトは、200 を返し、他のセッションを削除しない。
     * 対応：P-04（手順 1）、R-004
     * 前提条件：sessions に、別の Cookie 値の有効なセッションが 1 行ある。
     * 操作手順：SessionController::logout に null（Cookie なし）と null を渡して呼ぶ。
     * 期待される結果：status は 200 である。sessions の行数は変わらない。
     */
    public function testITINSESSION013LogoutWithoutCookieKeepsOtherSessions(): void
    {
        $path = $this->newTempPath();
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $this->service($pdo)->create(2, null);
        $calls = [];

        $result = $this->controllerAt($path, $calls)->logout(null, null);

        $this->assertSame(200, $result['status']);
        $this->assertSame(1, $this->countSessionsAt($path));
    }

    /**
     * IT-IN-SESSION-014：期限切れの Cookie でのログアウトは、CSRF を照合せず、200 を返して Cookie を失効させる。
     * 対応：P-04（手順 2）
     * 前提条件：ログイン済み。last_operated_at を 60 分 1 秒前に直接設定する。
     * 操作手順：csrf_token を渡さず（null）、期限切れの Cookie 値で SessionController::logout を呼ぶ。
     * 期待される結果：
     * - status は 200 である。
     * - 記録された送信内容は、名前 avocado_session、値は空、expires が 1（Unix 時刻 1）である。
     * - CSRF の照合を行わない（csrf_token なしでも 403 にならない）。
     */
    public function testITINSESSION014LogoutWithExpiredCookieSkipsCsrfAndExpiresCookie(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->setLastOperated($path, $cookie, $this->jstAt('-' . self::SESSION_MINUTES . ' minutes -1 seconds'));
        $calls = [];

        $result = $this->controllerAt($path, $calls)->logout($cookie, null);

        $this->assertSame(200, $result['status']);
        $this->assertCount(1, $calls);
        [$name, $value, $options] = $calls[0];
        $this->assertSame(self::COOKIE_NAME, $name);
        $this->assertSame('', $value);
        $this->assertSame(1, $options['expires'] ?? null);
    }

    /**
     * IT-IN-SESSION-015：ログアウト後に、ログアウト前の Cookie 値を使うと 401 になる。
     * 対応：P-04（手順 2、3）、P-01（手順 2）、R-004
     * 前提条件：IT-IN-SESSION-009 と同じ操作（CSRF 一致のログアウト）を行った後である。
     * 操作手順：ログアウト前の Cookie 値で SessionController::state を呼ぶ。
     * 期待される結果：status は 401 である（行は削除済み）。
     */
    public function testITINSESSION015SameCookieAfterLogoutReturns401(): void
    {
        $path = $this->newTempPath();
        [$cookie, $csrf] = $this->loggedInCookie($path, 2);
        $calls = [];
        $controller = $this->controllerAt($path, $calls);
        $this->assertSame(200, $controller->logout($cookie, $csrf)['status']);

        $result = $controller->state($cookie);

        $this->assertSame(401, $result['status']);
        $this->assertSame(self::MSG_UNAUTHENTICATED, $this->decode($result['body'])['message'] ?? null);
    }

    // ------------------------------------------------------------------
    // 例外（IT-IN-SESSION-017）
    // ------------------------------------------------------------------

    /**
     * IT-IN-SESSION-017：予期しない例外が起きると、500 を返し、詳細は本文に出さず、error_log に記録する。
     * 対応：T-03、3.8
     * 前提条件：ログイン済みの Cookie を作成してから、sessions テーブルを削除する（DB 障害を再現する）。
     *           error_log の出力先は、テスト用の一時ファイルに変更する（テスト後に元へ戻す）。
     * 操作手順：SessionController::state に Cookie 値を渡して呼ぶ。
     * 期待される結果：
     * - status は 500 である。
     * - body に SQL 文、SQLSTATE、スタックトレース（Stack trace）、sessions を含まない。
     * - error_log の出力先ファイルに内容（sessions を参照できない旨）が記録されている。
     */
    public function testITINSESSION017UnexpectedExceptionReturns500WithoutDetailsAndLogsError(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $pdo->exec('DROP TABLE sessions');

        $logPath = $this->newTempPath();
        $this->redirectErrorLog($logPath);
        $calls = [];
        $controller = new SessionController($this->service($pdo), new SessionCookie(self::recordingSender($calls)), new JsonResponse());

        $result = $controller->state($cookie);

        $this->assertSame(500, $result['status']);
        $this->assertStringNotContainsString('SQLSTATE', $result['body']);
        $this->assertStringNotContainsString('sessions', $result['body']);
        $this->assertStringNotContainsString('Stack trace', $result['body']);
        $log = (string) file_get_contents($logPath);
        $this->assertStringContainsString('sessions', $log, 'error_log に内容が記録されていない');
    }

    // ------------------------------------------------------------------
    // 補助メソッド
    // ------------------------------------------------------------------

    /**
     * 存在しない一時ファイルのパスを作る（テスト後に削除する）。
     * tempnam で名前を作ってから削除するため、ファイルはまだ存在しない。
     */
    private function newTempPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'session-it-');
        $this->assertIsString($path);
        // 空のファイルのままにすると、テストごとの DB 初期化の前提が崩れるため削除する
        unlink($path);
        $this->tempFiles[] = $path;

        return $path;
    }

    /**
     * schema.sql から DB ファイルを作り、そのパスを返す（テーブルを作り直した状態）。
     */
    private function createDbFile(): string
    {
        $path = $this->newTempPath();
        Connection::open($path, self::SCHEMA_PATH);

        return $path;
    }

    /**
     * DB を作り、利用者 $userId でログインした状態にする。
     * 返り値は [Cookie 値, csrf_token]。
     *
     * @return array{0: string, 1: string}
     */
    private function loggedInCookie(string $path, int $userId): array
    {
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $cookie = (string) $this->service($pdo)->create($userId, null)['cookieValue'];

        return [$cookie, $this->csrfOf($path, $cookie)];
    }

    /**
     * 指定の DB に対する SessionController を組み立てる。Cookie の送信内容は $calls に記録する。
     *
     * @param list<array{0: string, 1: string, 2: array<string, mixed>}> $calls
     */
    private function controllerAt(string $path, array &$calls): SessionController
    {
        $pdo = Connection::open($path, self::SCHEMA_PATH);

        return new SessionController($this->service($pdo), new SessionCookie(self::recordingSender($calls)), new JsonResponse());
    }

    /**
     * SessionCookie の送信処理として使う関数。呼ばれた内容（名前、値、属性）を $calls に記録する。
     *
     * @param list<array{0: string, 1: string, 2: array<string, mixed>}> $calls
     */
    private static function recordingSender(array &$calls): callable
    {
        return function (string $name, string $value, array $options = []) use (&$calls): bool {
            $calls[] = [$name, $value, $options];

            return true;
        };
    }

    /**
     * error_log の出力先を、指定のファイルへ変える（テスト後に tearDown で元へ戻す）。
     */
    private function redirectErrorLog(string $logPath): void
    {
        $previous = ini_get('error_log');
        $this->previousErrorLog = $previous === false ? '' : $previous;
        ini_set('error_log', $logPath);
    }

    /** SessionService を、テストの DB 接続から組み立てる。 */
    private function service(PDO $pdo): SessionService
    {
        return new SessionService(new SessionRepository($pdo), new SessionToken(), new JstClock());
    }

    /** Cookie 値に対応する csrf_token を、DB から直接読む（ハッシュで検索）。 */
    private function csrfOf(string $path, string $cookie): string
    {
        return (string) $this->fetchValueAt($path, $this->sessionSql('csrf_token'), $cookie);
    }

    /** Cookie 値に対応する last_operated_at を、DB から直接読む。 */
    private function lastOperatedOf(string $path, string $cookie): string
    {
        return (string) $this->fetchValueAt($path, $this->sessionSql('last_operated_at'), $cookie);
    }

    /** Cookie 値に対応するセッションの last_operated_at を、指定の日時に直接書き換える（期限切れの前提を作る）。 */
    private function setLastOperated(string $path, string $cookie, string $jst): void
    {
        $pdo = new PDO('sqlite:' . $path);
        $stmt = $pdo->prepare('UPDATE sessions SET last_operated_at = :at WHERE session_hash = :hash');
        $stmt->execute([':at' => $jst, ':hash' => hash('sha256', $cookie)]);
    }

    /** sessions の行数を、指定の DB から数える。 */
    private function countSessionsAt(string $path): int
    {
        return (int) $this->fetchValueAt($path, 'SELECT COUNT(*) FROM sessions');
    }

    /** SessionRepository 用の接続（テスト側）から sessions の行数を数える。 */
    private function countSessions(PDO $pdo): int
    {
        return (int) $pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn();
    }

    /** SQL を1回実行し、最初の行の最初の列を返す（指定の DB に対して）。 */
    private function fetchValueAt(string $path, string $sql, ?string $cookie = null): mixed
    {
        $pdo = new PDO('sqlite:' . $path);
        if ($cookie !== null) {
            $stmt = $pdo->prepare($sql . ' WHERE session_hash = :hash');
            $stmt->execute([':hash' => hash('sha256', $cookie)]);

            return $stmt->fetchColumn();
        }

        return $pdo->query($sql)->fetchColumn();
    }

    /** SQL を接続 $pdo で1回実行し、最初の行の最初の列を返す。 */
    private function fetchValue(PDO $pdo, string $sql): mixed
    {
        return $pdo->query($sql)->fetchColumn();
    }

    /** sessions から指定の列を読むための SELECT 文（WHERE は呼び出し側で付ける）。 */
    private function sessionSql(string $column): string
    {
        return 'SELECT ' . $column . ' FROM sessions';
    }

    /**
     * PRAGMA table_info の結果を、「名前 型 notnull=N pk=N」の一覧にする。
     *
     * @return list<string>
     */
    private function tableInfo(PDO $pdo, string $table): array
    {
        $list = [];
        foreach ($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $list[] = sprintf('%s %s notnull=%d pk=%d', $row['name'], $row['type'], $row['notnull'], $row['pk']);
        }

        return $list;
    }

    /**
     * 現在の日本時間から、指定の相対時刻を「YYYY-MM-DD HH:MM:SS」で返す（例：'-10 minutes'）。
     */
    private function jstAt(string $modifier): string
    {
        $base = new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo'));
        if ($modifier !== 'now') {
            $base = $base->modify($modifier);
        }

        return $base->format('Y-m-d H:i:s');
    }

    /**
     * JSON の本文を連想配列にする。JSON として読めなければ空の配列。
     *
     * @return array<string, mixed>
     */
    private function decode(string $body): array
    {
        $data = json_decode($body, true);

        return is_array($data) ? $data : [];
    }
}
