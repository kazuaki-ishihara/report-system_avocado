<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Connection;
use App\Session\SessionAlreadyActiveException;
use App\Session\SessionCookie;
use App\Session\SessionRepository;
use App\Session\SessionService;
use App\Session\SessionToken;
use App\Support\JstClock;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * 結合テスト：セッション（SessionService、SessionRepository、SessionCookie、SessionController、Connection、JsonResponse）
 * 設計：テスト設計（結合）IT-101 〜 IT-117
 *
 * 方式：
 * - DB は、テストごとに作る一時ファイル（SQLite）を使う。Connection::open で schema.sql から作る。
 * - IT-101〜IT-105 は、PHP のクラスを直接呼ぶ。
 * - IT-106〜IT-117 は、組み込みサーバー（php -S）で public/ を起動し、HTTP で要求を送る。
 * - 組み込みサーバーには、環境変数 REPORT_DB_PATH で DB のパスを渡す（仮案。報告登録の結合テストと同じ名前）。
 * - Cookie の属性は、Set-Cookie ヘッダで確認する。
 * - 最終操作日時を過去へずらす操作は、テストの前提として PDO で直接行う。
 * - テストの後、起動したサーバーのプロセスだけを停止する。
 *
 * 製品コード（App\Session の各クラス、public/api/index.php など）は、この工程ではまだ存在しない。
 * そのため、このテストは失敗する（期待どおりの失敗）。
 *
 * 注意：IT-107 は「ちょうど60分」を秒まで合わせるため、秒の境界をまたぐと結果が変わる可能性がある。
 */
final class SessionIntegrationTest extends TestCase
{
    private const DB_ENV_NAME = 'REPORT_DB_PATH';
    private const COOKIE_NAME = 'avocado_session';
    private const SESSION_MINUTES = 60;

    private const MSG_UNAUTHENTICATED = 'ログインしてください。';
    private const MSG_CSRF_MISMATCH = '操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。';
    private const MSG_ALREADY_ACTIVE = 'すでにログインしています。ログアウトしてから、再度ログインしてください。';

    /** 1970-01-01 00:00:01 GMT（Unix 時刻 1）。ログアウト時の Cookie の有効期限 */
    private const EXPIRED_AT_HEADER = 'Thu, 01 Jan 1970 00:00:01 GMT';

    /** @var resource|null 組み込みサーバーのプロセス（proc_open の戻り値） */
    private $server = null;

    /** 組み込みサーバーの接続先ポート（startServer() で設定し、send() で使う） */
    private int $port = 0;

    /** @var string このテストで使う DB ファイルのパス（サーバーに REPORT_DB_PATH として渡す） */
    private string $dbPath = '';

    /** @var list<string> テスト後に削除する一時ファイル */
    private array $tempFiles = [];

    /**
     * 各テストの後始末。起動したサーバーだけを止め、一時ファイルを消す。
     * 直接の Set-Cookie 確認で追加したヘッダも消す。
     */
    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        $this->server = null;

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @chmod($file, 0644);
                @unlink($file);
            }
        }
        $this->tempFiles = [];
        header_remove();
    }

    // ------------------------------------------------------------------
    // テーブル定義・保存（IT-101〜IT-103）
    // ------------------------------------------------------------------

    /**
     * IT-101：schema.sql を2回実行しても失敗せず、sessions の定義が設計どおりになる。
     * 対応：F-10、3.1、K-03、F-08
     * 前提条件：DB ファイルがない（一時パスを作ってから削除しておく）。
     * 操作手順：Connection::open で schema.sql を読んで接続する。同じ DB に、もう一度 Connection::open を実行する。
     * 期待される結果：
     * - 1回目と2回目のどちらも例外にならない（IF NOT EXISTS）。
     * - PRAGMA table_info(sessions) が、session_hash TEXT（主キー）、user_id INTEGER NOT NULL、
     *   csrf_token TEXT NOT NULL、created_at TEXT NOT NULL、last_operated_at TEXT NOT NULL と一致する。
     * - 同じ DB の reports テーブルの定義は変わらない。
     */
    public function testIT101SchemaCanRunTwiceAndSessionsTableMatchesDesign(): void
    {
        $path = $this->newTempPath();
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $reportsBefore = $this->tableInfo($pdo, 'reports');

        $pdo2 = Connection::open($path, self::SCHEMA_PATH);

        $this->assertSame([
            'session_hash TEXT notnull=0 pk=1',
            'user_id INTEGER notnull=1 pk=0',
            'csrf_token TEXT notnull=1 pk=0',
            'created_at TEXT notnull=1 pk=0',
            'last_operated_at TEXT notnull=1 pk=0',
        ], $this->tableInfo($pdo2, 'sessions'));
        $this->assertSame($reportsBefore, $this->tableInfo($pdo2, 'reports'));
    }

    /**
     * IT-102：SessionRepository の insert、find、touch、delete が設計どおりに動く。
     * 対応：F-03、F-10
     * 前提条件：sessions テーブルが空である。
     * 操作手順：insert → find → touch → find → delete → find の順に行う。最後に行数を数える。
     * 期待される結果：
     * - insert 後の find で、user_id、csrf_token、last_operated_at が取得できる。
     * - touch 後の find で、last_operated_at が新しい値に変わっている。
     * - delete 後の find は null を返し、行数は 0 である。
     */
    public function testIT102RepositoryInsertFindTouchDeleteWork(): void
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
     * IT-103：sessions には Cookie の値そのものではなく、そのハッシュ（SHA-256）だけが保存される。
     * 対応：A-1、3.2、F-03
     * 前提条件：sessions テーブルが空である。
     * 操作手順：SessionService::create(2, null) を呼び、戻り値の Cookie 値を得る。sessions の session_hash を直接読む。
     * 期待される結果：
     * - session_hash は、Cookie 値の SHA-256（64 文字の16進数）と一致する。
     * - session_hash は、Cookie 値と一致しない。
     */
    public function testIT103OnlyHashOfSessionIdIsStored(): void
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
    // ログイン（IT-104、IT-105）
    // ------------------------------------------------------------------

    /**
     * IT-104：ログイン時に発行される Cookie の属性が設計どおりになる。
     * 対応：2.（Cookie の属性）、Q-101、R-001、R-003、F-01、G-02
     * 前提条件：Cookie がない。sessions は空である。
     * 操作手順：SessionService::create(2, null) を呼ぶ。戻り値の cookieValue を SessionCookie::setValue に渡し、出力された Set-Cookie ヘッダを取得する。
     * 期待される結果：
     * - 名前は avocado_session、値は cookieValue（64 文字）である。
     * - 属性に Path=/、HttpOnly、Secure、SameSite=Lax を含む。Expires と Max-Age を含まない。
     * - sessions に 1 行追加されている。
     */
    public function testIT104LoginSetsCookieWithDesignedAttributes(): void
    {
        $pdo = Connection::open($this->newTempPath(), self::SCHEMA_PATH);
        $cookieValue = (string) $this->service($pdo)->create(2, null)['cookieValue'];

        (new SessionCookie())->setValue($cookieValue);
        $line = $this->findSetCookie(headers_list());

        $this->assertNotNull($line, 'Set-Cookie ヘッダが出力されていない');
        $this->assertSame(self::COOKIE_NAME . '=' . $cookieValue, $this->cookiePair($line));
        $this->assertSame(64, strlen($cookieValue));
        $this->assertMatchesRegularExpression('/;\s*path=\//i', $line);
        $this->assertMatchesRegularExpression('/;\s*httponly/i', $line);
        $this->assertMatchesRegularExpression('/;\s*secure/i', $line);
        $this->assertMatchesRegularExpression('/;\s*samesite=lax/i', $line);
        $this->assertDoesNotMatchRegularExpression('/;\s*expires=/i', $line);
        $this->assertDoesNotMatchRegularExpression('/;\s*max-age=/i', $line);
        $this->assertSame(1, $this->countSessions($pdo));
    }

    /**
     * IT-105：ログイン中に別のログインを行うと拒否され、既存のセッションは変わらない。
     * 対応：P-02（手順 1）、R-006、5.（409）
     * 前提条件：SessionService::create(2, null) で作成したセッションがあり、その Cookie 値を持つ。
     * 操作手順：SessionService::create(3, 既存の Cookie 値) を呼ぶ。
     * 期待される結果：
     * - SessionAlreadyActiveException が投げられ、メッセージは「すでにログインしています。ログアウトしてから、再度ログインしてください。」である。
     * - sessions は 1 行のままで、user_id は 2 である。
     */
    public function testIT105LoginWhileActiveIsRejectedAndSessionUnchanged(): void
    {
        $pdo = Connection::open($this->newTempPath(), self::SCHEMA_PATH);
        $service = $this->service($pdo);
        $cookieValue = (string) $service->create(2, null)['cookieValue'];

        $this->expectException(SessionAlreadyActiveException::class);
        $this->expectExceptionMessage(self::MSG_ALREADY_ACTIVE);
        try {
            $service->create(3, $cookieValue);
        } finally {
            $this->assertSame(1, $this->countSessions($pdo));
            $this->assertSame('2', (string) $this->fetchValue($pdo, 'SELECT user_id FROM sessions'));
        }
    }

    // ------------------------------------------------------------------
    // 状態の確認（IT-106〜IT-108、IT-116）
    // ------------------------------------------------------------------

    /**
     * IT-106：GET /api/session で、ログイン状態と CSRF トークンを返し、最終操作日時を延長する。
     * 対応：P-05、P-01（手順 4〜6）、T-01、T-04、A-4、R-005、5.（200）
     * 前提条件：ログイン済み（IT-104 と同じ方法で作成）。last_operated_at は現在時刻の 10 分前に直接設定する。
     * 操作手順：GET /api/session を Cookie 付きで送る。続けて、同じ Cookie でもう一度送る。
     * 期待される結果：
     * - 200 を返し、本文は user_id = 2、csrf_token（64 文字）を含む。
     * - sessions の last_operated_at が現在時刻に更新されている。
     * - 同じ Cookie でもう一度送っても 200 を返す。
     */
    public function testIT106StateCheckReturnsUserAndExtendsLastOperated(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->setLastOperated($path, $cookie, $this->jstAt('-10 minutes'));
        $this->startServer($path);

        $before = $this->jstAt('now');
        [$status, $body] = $this->send('GET', '/api/session', $this->cookieHeader($cookie));
        $after = $this->jstAt('now');

        $this->assertSame(200, $status);
        $json = $this->decode($body);
        $this->assertSame(2, $json['user_id'] ?? null);
        $this->assertSame(64, strlen((string) ($json['csrf_token'] ?? '')));

        $stored = $this->lastOperatedOf($path, $cookie);
        $this->assertGreaterThanOrEqual($before, $stored);
        $this->assertLessThanOrEqual($after, $stored);

        [$status2] = $this->send('GET', '/api/session', $this->cookieHeader($cookie));
        $this->assertSame(200, $status2);
    }

    /**
     * IT-107：最終操作日時からちょうど 60 分経過している場合は、まだ有効である。
     * 対応：P-01（手順 3）、R-007、Q-006、S-05
     * 前提条件：ログイン済み。last_operated_at を現在時刻の 60 分前（秒まで一致）に直接設定する。
     * 操作手順：GET /api/session を Cookie 付きで送る。
     * 期待される結果：200 を返す。
     */
    public function testIT107ExactlySixtyMinutesIsStillValid(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->setLastOperated($path, $cookie, $this->jstAt('-' . self::SESSION_MINUTES . ' minutes'));
        $this->startServer($path);

        [$status] = $this->send('GET', '/api/session', $this->cookieHeader($cookie));

        $this->assertSame(200, $status);
    }

    /**
     * IT-108：最終操作日時から 60 分 1 秒を超えていると、期限切れとして扱われる。
     * 対応：P-01（手順 3）、R-007、A-6、S-06、5.（401）
     * 前提条件：ログイン済み。last_operated_at を現在時刻の 60 分 1 秒前に直接設定する。
     * 操作手順：GET /api/session を Cookie 付きで送る。
     * 期待される結果：
     * - 401 を返し、本文の message は「ログインしてください。」である。
     * - sessions から該当する行が削除されている。
     */
    public function testIT108SixtyMinutesOneSecondIsExpired(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->setLastOperated($path, $cookie, $this->jstAt('-' . self::SESSION_MINUTES . ' minutes -1 seconds'));
        $this->startServer($path);

        [$status, $body] = $this->send('GET', '/api/session', $this->cookieHeader($cookie));

        $this->assertSame(401, $status);
        $this->assertSame(self::MSG_UNAUTHENTICATED, $this->decode($body)['message'] ?? null);
        $this->assertSame(0, $this->countSessionsAt($path));
    }

    /**
     * IT-116：Cookie を付けずに GET /api/session を送ると、401 になる（CSRF の照合は行わない）。
     * 対応：P-05（手順 1）、P-01（手順 1）、5.（401）、K-04
     * 前提条件：sessions は空である。
     * 操作手順：Cookie なしで GET /api/session を送る。
     * 期待される結果：401 を返し、本文の message は「ログインしてください。」である。
     */
    public function testIT116StateCheckWithoutCookieReturns401(): void
    {
        $path = $this->createDbFile();
        $this->startServer($path);

        [$status, $body] = $this->send('GET', '/api/session');

        $this->assertSame(401, $status);
        $this->assertSame(self::MSG_UNAUTHENTICATED, $this->decode($body)['message'] ?? null);
    }

    // ------------------------------------------------------------------
    // ログアウト（IT-109〜IT-115）
    // ------------------------------------------------------------------

    /**
     * IT-109：CSRF トークンが一致するログアウトは、セッションを削除し、Cookie を失効させる。
     * 対応：P-04、P-03、K-02、K-01、T-02
     * 前提条件：ログイン済み。csrf_token を取得している。
     * 操作手順：POST /api/session/logout を Cookie 付きで、ヘッダ X-CSRF-Token に csrf_token を付けて送る。
     * 期待される結果：
     * - 200 を返し、本文は {} である。
     * - sessions から該当する行が削除されている。
     * - Set-Cookie で avocado_session の値が空、有効期限が Unix 時刻 1 である。
     */
    public function testIT109LogoutWithMatchingCsrfDeletesSessionAndExpiresCookie(): void
    {
        $path = $this->newTempPath();
        [$cookie, $csrf] = $this->loggedInCookie($path, 2);
        $this->startServer($path);

        [$status, $body, $headers] = $this->send('POST', '/api/session/logout', $this->cookieHeader($cookie) + ['X-CSRF-Token' => $csrf]);

        $this->assertSame(200, $status);
        $this->assertSame([], $this->decode($body));
        $this->assertSame(0, $this->countSessionsAt($path));
        $line = $this->findSetCookie($headers);
        $this->assertNotNull($line, 'Set-Cookie ヘッダが出力されていない');
        $this->assertSame(self::COOKIE_NAME . '=', $this->cookiePair($line));
        $this->assertStringContainsString(self::EXPIRED_AT_HEADER, $line);
    }

    /**
     * IT-110：CSRF トークンが一致しないログアウトは、403 になり、セッションも Cookie も変わらない。
     * 対応：P-03、K-01、S-07、S-08、5.（403）
     * 前提条件：ログイン済み。
     * 操作手順：POST /api/session/logout を Cookie 付きで、X-CSRF-Token に誤った値を付けて送る。
     * 期待される結果：
     * - 403 を返し、本文の message は「操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。」である。
     * - sessions の行は削除されず、last_operated_at も変わらない。
     * - Cookie の失効（Set-Cookie）は行わない。
     */
    public function testIT110LogoutWithWrongCsrfReturns403AndKeepsSession(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $lastOperated = $this->jstAt('-5 minutes');
        $this->setLastOperated($path, $cookie, $lastOperated);
        $this->startServer($path);

        [$status, $body, $headers] = $this->send('POST', '/api/session/logout', $this->cookieHeader($cookie) + ['X-CSRF-Token' => str_repeat('0', 64)]);

        $this->assertSame(403, $status);
        $this->assertSame(self::MSG_CSRF_MISMATCH, $this->decode($body)['message'] ?? null);
        $this->assertSame(1, $this->countSessionsAt($path));
        $this->assertSame($lastOperated, $this->lastOperatedOf($path, $cookie));
        $this->assertNull($this->findSetCookie($headers), 'CSRF 不一致では Cookie を失効させない');
    }

    /**
     * IT-111：X-CSRF-Token ヘッダがないログアウトは、IT-110 と同じく 403 になる。
     * 対応：P-03（手順 1）、K-01、5.（403）
     * 前提条件：ログイン済み。
     * 操作手順：POST /api/session/logout を Cookie 付き、X-CSRF-Token なしで送る。
     * 期待される結果：403 を返し、本文の message は CSRF 不一致と同じである。行は残り、Cookie は失効しない。
     */
    public function testIT111LogoutWithoutCsrfHeaderReturns403(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->startServer($path);

        [$status, $body, $headers] = $this->send('POST', '/api/session/logout', $this->cookieHeader($cookie));

        $this->assertSame(403, $status);
        $this->assertSame(self::MSG_CSRF_MISMATCH, $this->decode($body)['message'] ?? null);
        $this->assertSame(1, $this->countSessionsAt($path));
        $this->assertNull($this->findSetCookie($headers), 'CSRF 不一致では Cookie を失効させない');
    }

    /**
     * IT-112：ログアウトは、そのセッションだけを削除し、同じ利用者の別のセッションは残す。
     * 対応：P-04、R-004、T-02
     * 前提条件：利用者 2 のセッション A と、利用者 2 のセッション B（別の Cookie 値）の 2 つがある。
     * 操作手順：セッション A の Cookie と csrf_token で POST /api/session/logout を送る。その後、セッション B の Cookie で GET /api/session を送る。
     * 期待される結果：
     * - 1 つ目は 200 を返す。A の行は削除され、B の行は残っている。
     * - 2 つ目は 200 を返し、B の csrf_token は変わらない。
     */
    public function testIT112LogoutDeletesOnlyThatSession(): void
    {
        $path = $this->newTempPath();
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $service = $this->service($pdo);
        $cookieA = (string) $service->create(2, null)['cookieValue'];
        $cookieB = (string) $service->create(2, null)['cookieValue'];
        $csrfA = $this->csrfOf($path, $cookieA);
        $csrfB = $this->csrfOf($path, $cookieB);
        $this->startServer($path);

        [$status] = $this->send('POST', '/api/session/logout', $this->cookieHeader($cookieA) + ['X-CSRF-Token' => $csrfA]);
        $this->assertSame(200, $status);
        $this->assertSame(1, $this->countSessionsAt($path));
        $this->assertSame(hash('sha256', $cookieB), $this->fetchValueAt($path, 'SELECT session_hash FROM sessions'));

        [$status2, $body2] = $this->send('GET', '/api/session', $this->cookieHeader($cookieB));
        $this->assertSame(200, $status2);
        $this->assertSame($csrfB, $this->decode($body2)['csrf_token'] ?? null);
    }

    /**
     * IT-113：Cookie がないログアウトは、200 を返し、他のセッションを削除しない。
     * 対応：P-04（手順 1）、R-004
     * 前提条件：sessions に、別の Cookie 値の有効なセッションが 1 行ある。
     * 操作手順：Cookie なしで POST /api/session/logout を送る。
     * 期待される結果：200 を返す。sessions の行数は変わらない。
     */
    public function testIT113LogoutWithoutCookieKeepsOtherSessions(): void
    {
        $path = $this->newTempPath();
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $this->service($pdo)->create(2, null);
        $this->startServer($path);

        [$status] = $this->send('POST', '/api/session/logout');

        $this->assertSame(200, $status);
        $this->assertSame(1, $this->countSessionsAt($path));
    }

    /**
     * IT-114：期限切れの Cookie でのログアウトは、CSRF を照合せず、200 を返して Cookie を失効させる。
     * 対応：P-04（手順 2）
     * 前提条件：ログイン済み。last_operated_at を 60 分 1 秒前に直接設定する。
     * 操作手順：X-CSRF-Token を付けず、期限切れの Cookie で POST /api/session/logout を送る。
     * 期待される結果：
     * - 200 を返す。
     * - Set-Cookie で Cookie が失効する（値が空、有効期限が Unix 時刻 1）。
     * - CSRF の照合を行わない（ヘッダなしでも 403 にならない）。
     */
    public function testIT114LogoutWithExpiredCookieSkipsCsrfAndExpiresCookie(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $this->setLastOperated($path, $cookie, $this->jstAt('-' . self::SESSION_MINUTES . ' minutes -1 seconds'));
        $this->startServer($path);

        [$status, , $headers] = $this->send('POST', '/api/session/logout', $this->cookieHeader($cookie));

        $this->assertSame(200, $status);
        $line = $this->findSetCookie($headers);
        $this->assertNotNull($line, 'Set-Cookie ヘッダが出力されていない');
        $this->assertSame(self::COOKIE_NAME . '=', $this->cookiePair($line));
        $this->assertStringContainsString(self::EXPIRED_AT_HEADER, $line);
    }

    /**
     * IT-115：ログアウト後に、ログアウト前の Cookie を使うと 401 になる。
     * 対応：P-04（手順 2、3）、P-01（手順 2）、R-004
     * 前提条件：IT-109 と同じ操作（CSRF 一致のログアウト）を行った後である。
     * 操作手順：ログアウト前の Cookie で GET /api/session を送る。
     * 期待される結果：401 を返す（行は削除済み）。
     */
    public function testIT115SameCookieAfterLogoutReturns401(): void
    {
        $path = $this->newTempPath();
        [$cookie, $csrf] = $this->loggedInCookie($path, 2);
        $this->startServer($path);
        [$logoutStatus] = $this->send('POST', '/api/session/logout', $this->cookieHeader($cookie) + ['X-CSRF-Token' => $csrf]);
        $this->assertSame(200, $logoutStatus);

        [$status, $body] = $this->send('GET', '/api/session', $this->cookieHeader($cookie));

        $this->assertSame(401, $status);
        $this->assertSame(self::MSG_UNAUTHENTICATED, $this->decode($body)['message'] ?? null);
    }

    // ------------------------------------------------------------------
    // 例外（IT-117）
    // ------------------------------------------------------------------

    /**
     * IT-117：予期しない例外が起きると、500 を返し、詳細は本文に出さず、error_log に記録する。
     * 対応：T-03、3.8
     * 前提条件：ログイン済みの Cookie を作成してから、sessions テーブルを削除する（DB 障害を再現する）。
     * 操作手順：GET /api/session を Cookie 付きで送る。サーバーのエラー出力はテスト用のファイルに残す。
     * 期待される結果：
     * - 500 を返す。
     * - 本文に SQL 文、SQLSTATE、スタックトレースを含まない。
     * - エラー出力（error_log）に内容（sessions を参照できない旨）が記録されている。
     */
    public function testIT117UnexpectedExceptionReturns500WithoutDetailsAndLogsError(): void
    {
        $path = $this->newTempPath();
        [$cookie] = $this->loggedInCookie($path, 2);
        $pdo = new PDO('sqlite:' . $path);
        $pdo->exec('DROP TABLE sessions');
        $logPath = $this->newTempPath();
        $this->startServer($path, $logPath);

        [$status, $body] = $this->send('GET', '/api/session', $this->cookieHeader($cookie));

        $this->assertSame(500, $status);
        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertStringNotContainsString('sessions', $body);
        $this->assertStringNotContainsString('Stack trace', $body);
        $log = (string) file_get_contents($logPath);
        $this->assertStringContainsString('sessions', $log, 'error_log に内容が記録されていない');
    }

    // ------------------------------------------------------------------
    // 補助メソッド
    // ------------------------------------------------------------------

    /** 製品コードの schema.sql（プロジェクト直下の database/ 配下） */
    private const SCHEMA_PATH = __DIR__ . '/../../database/schema.sql';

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
        $this->dbPath = $path;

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

    /** Set-Cookie の行から、「名前=値」の部分を取り出す。 */
    private function cookiePair(string $line): string
    {
        $rest = substr($line, strlen('Set-Cookie: '));

        return explode(';', $rest, 2)[0];
    }

    /**
     * ヘッダ行の一覧から、avocado_session の Set-Cookie 行を探す。見つからなければ null。
     *
     * @param list<string> $lines
     */
    private function findSetCookie(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (stripos($line, 'Set-Cookie: ' . self::COOKIE_NAME . '=') === 0) {
                return $line;
            }
        }

        return null;
    }

    /**
     * Cookie 付きのリクエストヘッダを作る。
     *
     * @return array<string, string>
     */
    private function cookieHeader(string $cookie): array
    {
        return ['Cookie' => self::COOKIE_NAME . '=' . $cookie];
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
     * 組み込みサーバー（php -S）を、public/ を公開する形で起動し、応答できるまで待つ。
     * 環境変数 REPORT_DB_PATH に $dbPath を渡す。$logPath があれば、サーバーのエラー出力をそのファイルに残す。
     */
    private function startServer(string $dbPath, ?string $logPath = null): void
    {
        $this->dbPath = $dbPath;
        $port = $this->freePort();
        // このファイル（tests/Integration）から2つ上がプロジェクト直下
        $root = dirname(__DIR__, 2);

        $env = getenv();
        $env[self::DB_ENV_NAME] = $dbPath;

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root . '/public'],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', $logPath ?? '/dev/null', 'w'],
            ],
            $pipes,
            $root,
            $env
        );
        $this->assertIsResource($this->server, '組み込みサーバーを起動できない');

        $this->port = $port;
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50000);
        }
        $this->fail('組み込みサーバーが応答しない（public/ や製品コードが未作成の可能性）');
    }

    /** 空いているポート番号を1つ返す（127.0.0.1 の port 0 で割り当てさせる）。 */
    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->assertIsString($name);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /**
     * HTTP で要求を送り、[ステータス, 本文, 応答ヘッダの一覧] を返す。
     * 4xx や 5xx も例外にせず結果として返す。接続自体に失敗した場合は、テストを失敗にする。
     *
     * @param array<string, string> $headers 追加する要求ヘッダ（例：Cookie、X-CSRF-Token）
     * @param array<string, mixed>|null $json 本文（JSON で送る）
     * @return array{0: int, 1: string, 2: list<string>}
     */
    private function send(string $method, string $path, array $headers = [], ?array $json = null): array
    {
        $header = "Accept: application/json\r\n";
        foreach ($headers as $name => $value) {
            $header .= $name . ': ' . $value . "\r\n";
        }
        $options = [
            'http' => [
                'method' => $method,
                'header' => $header,
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ];
        if ($json !== null) {
            $options['http']['header'] .= "Content-Type: application/json\r\n";
            $options['http']['content'] = json_encode($json, JSON_UNESCAPED_UNICODE);
        }

        $body = @file_get_contents(
            'http://127.0.0.1:' . $this->port . $path,
            false,
            stream_context_create($options)
        );
        $this->assertIsString($body, $method . ' ' . $path . ' に応答がない');

        // file_get_contents() が設定する $http_response_header から、ステータス行と Set-Cookie を得る
        $responseHeaders = $http_response_header;
        $status = 0;
        foreach ($responseHeaders as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
            }
        }

        return [$status, $body, $responseHeaders];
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
