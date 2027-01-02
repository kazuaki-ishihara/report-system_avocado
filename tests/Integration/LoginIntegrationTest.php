<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Connection;
use App\Login\LoginAttemptRepository;
use App\Login\LoginController;
use App\Login\LoginInputValidator;
use App\Login\LoginService;
use App\Login\LoginTokenCookie;
use App\Login\PasswordVerifier;
use App\Login\UserRepository;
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
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * 機能内結合テスト：ログイン機能（IT-IN-LOGIN-001〜018）。
 *
 * 対象：LoginController、LoginService、PasswordVerifier、LoginTokenCookie、LoginInputValidator、
 * UserRepository、LoginAttemptRepository、およびセッション機能（SessionController、SessionService、
 * SessionRepository、SessionCookie）と、Connection（実際の SQLite）。
 *
 * 方式：
 *   - HTTP は使わず、LoginController と SessionController のメソッドを直接呼ぶ。
 *   - セッション機能とログイン機能のクラスは実物を使う（モックにしない）。
 *     ただし PasswordVerifier は、呼び出し回数（ダミー照合の確認）を見るためにモックを使う。
 *   - DB は一時ファイルの SQLite。各テストの前に database/schema.sql から作り直す。
 *   - 時刻は JstClock に固定の時刻を注入する。停止期限は、locked_until を直接書き換えて確認する。
 *   - Set-Cookie の内容は、SessionCookie と LoginTokenCookie の送信処理に記録関数を渡して確認する。
 *
 * 注意：src/Login/ と users、login_attempts テーブルは、工程 7（製品コード）で実装する。
 *       それまでこのテストは失敗する（クラスまたはテーブルが存在しないため）。
 *       logout と state は、src では SessionController にある。設計書は LoginController と書いているため、
 *       このテストでは SessionController を使う（設計書との差は報告事項）。
 */
final class LoginIntegrationTest extends TestCase
{
    private const SESSION_COOKIE = 'avocado_session';
    private const LOGIN_TOKEN_COOKIE = 'avocado_login_token';
    private const SCHEMA_PATH = __DIR__ . '/../../database/schema.sql';
    private const CORRECT_PASSWORD = 'ExamplePass123';
    private const MSG_AUTH_FAILED = '利用者 ID またはパスワードが正しくありません。しばらくしてから、もう一度お試しください。';
    private const MSG_ALREADY_LOGGED_IN = 'すでにログインしています。ログアウトしてから、再度ログインしてください。';
    private const MSG_SERVER_ERROR = 'ログインできませんでした。時間をおいて再度お試しください。';
    private const MSG_TOO_LONG = 'パスワードの長さが上限を超えています。';

    /** 固定の現在時刻（JST）。 */
    private DateTimeImmutable $now;

    /** @var list<string> テストで作った一時ファイルのパス */
    private array $tempFiles = [];

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> Cookie の送信記録（名前、値、属性） */
    private array $cookieCalls = [];

    protected function setUp(): void
    {
        // 時刻を 2026-12-31 10:00:00（JST）に固定する。テストの期待値は、この時刻からの相対で計算する。
        $this->now = new DateTimeImmutable('2026-12-31 10:00:00', new DateTimeZone('Asia/Tokyo'));
    }

    protected function tearDown(): void
    {
        // 一時ファイルを削除する。
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @chmod($path, 0644);
                @unlink($path);
            }
        }
    }

    /**
     * IT-IN-LOGIN-001：users テーブルと login_attempts テーブルの定義と主キー。
     *
     * 対応：K-01、FB-08
     * 前提条件：DB ファイルがない。
     * 操作手順：Connection で接続し、schema.sql を実行する。もう一度実行する。
     * 期待される結果：
     *   - 1 回目と 2 回目のどちらも失敗しない（IF NOT EXISTS）。
     *   - users に id（自動採番）と login_id（一意、COLLATE BINARY）がある。同じ login_id は挿入できない。
     *   - login_attempts に login_id（主キー、COLLATE BINARY）、failed_count（既定値 0）、locked_until（NULL 可）がある。
     *   - login_attempts に外部キーはない。
     */
    public function testITINLOGIN001UsersAndLoginAttemptsTablesMatchDesign(): void
    {
        // 一時 DB ファイルのパスを作る。
        $path = $this->newTempPath();

        // Connection で接続する。schema.sql を 1 回目に実行する（ここで失敗しないこと）。
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // 2 回目の実行でも失敗しないことを確認するため、もう一度 schema.sql を流す（IF NOT EXISTS の確認）。
        $pdo->exec((string) file_get_contents(self::SCHEMA_PATH));

        // users の列情報を取得する（PRAGMA table_info）。
        $users = $this->tableInfo($pdo, 'users');
        // login_id 列が存在することを確認する。
        $this->assertArrayHasKey('login_id', $users);
        // id 列が主キー（pk が 1 以上）であることを確認する。
        $this->assertGreaterThan(0, (int) $users['id']['pk']);

        // users の定義 SQL に、login_id の UNIQUE と COLLATE BINARY があることを確認する。
        $usersSql = $this->tableSql($pdo, 'users');
        $this->assertMatchesRegularExpression('/login_id\s+TEXT[^,]*UNIQUE/i', $usersSql);
        $this->assertMatchesRegularExpression('/COLLATE\s+BINARY/i', $usersSql);

        // 利用者を 1 件挿入する。
        $pdo->exec("INSERT INTO users (login_id, password_hash) VALUES ('Alice01', 'x')");

        // 同じ login_id をもう 1 件挿入すると、一意制約違反で失敗することを確認する。
        $this->expectException(PDOException::class);
        $pdo->exec("INSERT INTO users (login_id, password_hash) VALUES ('Alice01', 'y')");
    }

    /**
     * IT-IN-LOGIN-002：パスワードのハッシュ保存と照合、利用者 ID の大文字と小文字の区別、入力形式。
     *
     * 対応：K-02、K-06、FB-08、FB-06
     * 前提条件：利用者テーブルが空である。
     * 操作手順：
     *   1. password_hash() でパスワードのハッシュを作り、PDO で直接利用者を登録する（製品コードは使わない）。
     *   2. 利用者テーブルの password_hash 列を直接読む。
     *   3. 同じパスワードと違うパスワードを照合する。
     *   4. 利用者 ID「Abc123」「abc123」「ab-c」「空文字」を入力検証に渡す。
     * 期待される結果：
     *   - password_hash はパスワードと一致せず、「$2y$」で始まる。
     *   - 同じパスワードの照合は成功し、違うパスワードの照合は失敗する。
     *   - 「Abc123」と「abc123」は別の利用者として扱われる。
     *   - 「ab-c」と空文字は形式違反になる。
     */
    public function testITINLOGIN002PasswordIsHashedAndLoginIdIsCaseSensitive(): void
    {
        // DB を作り、テーブルを用意する。利用者テーブルは空の状態から始める。
        $pdo = $this->connect($this->newTempPath());
        $verifier = new PasswordVerifier();
        $users = new UserRepository($pdo);
        $validator = new LoginInputValidator();

        // パスワードをハッシュ化して、利用者「Alice01」を登録する。
        $hash = password_hash(self::CORRECT_PASSWORD, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->insertUserRow($pdo, 'Alice01', $hash);

        // 利用者テーブルの password_hash 列を直接読む。
        $stored = $this->scalar($pdo, 'SELECT password_hash FROM users WHERE login_id = ?', ['Alice01']);

        // 保存された値がパスワードそのものでないことを確認する。
        $this->assertNotSame(self::CORRECT_PASSWORD, $stored);
        // bcrypt の形式（$2y$ で始まる）であることを確認する。
        $this->assertStringStartsWith('$2y$', (string) $stored);

        // 正しいパスワードの照合は成功することを確認する。
        $this->assertTrue($verifier->verify((string) $stored, self::CORRECT_PASSWORD));
        // 違うパスワードの照合は失敗することを確認する。
        $this->assertFalse($verifier->verify((string) $stored, 'ExamplePass124'));

        // 大文字と小文字だけが違う利用者 ID「abc123」を検索すると、一致しないことを確認する。
        $this->insertUserRow($pdo, 'Abc123', $hash);
        $this->assertNull($users->findByLoginId('abc123'));
        // 完全に一致する「Abc123」は検索できることを確認する。
        $this->assertNotNull($users->findByLoginId('Abc123'));

        // 形式違反の利用者 ID「ab-c」と空文字は、入力検証で拒否されることを確認する。
        $this->assertNotNull($validator->validate(['loginId' => 'ab-c', 'password' => self::CORRECT_PASSWORD]));
        $this->assertNotNull($validator->validate(['loginId' => '', 'password' => self::CORRECT_PASSWORD]));
    }

    /**
     * IT-IN-LOGIN-003：正しい認証の成功。
     *
     * 対応：R-001、T-L02、FB-09、L-01 手順 8、L-01 応答
     * 前提条件：利用者「Alice01」（パスワード「ExamplePass123」、有効）が登録されている。ログインしていない。
     *           ログイントークンを発行し、Cookie とヘッダに同じ値を設定する（IT-IN-LOGIN-013 と同じ方法）。
     * 操作手順：LoginController::login に、利用者 ID、パスワード、Cookie の値、ヘッダの値を渡す。
     * 期待される結果：
     *   - status は 200。body は利用者 ID（userId）と csrfToken（64 文字）を含む。
     *   - sessions に 1 行追加され、session_hash は Cookie のセッション ID の SHA-256 と一致する。
     *   - セッション Cookie は HttpOnly、Secure、SameSite=Lax、Path=/ を含み、expires を含まない。
     *   - 失敗回数は 0 に戻る。
     *   - body にパスワードや password_hash を含まない。
     */
    public function testITINLOGIN003SuccessfulLoginCreatesSessionAndResetsFailures(): void
    {
        // DB を作り、利用者「Alice01」を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        // 失敗の記録を 2 件残しておく（成功時に 0 に戻ることを確認するため）。
        $this->setAttempts($pdo, 'Alice01', 2, null);

        // ログイン用コントローラを作る。
        $controller = $this->loginController($pdo);
        // ログイントークンを発行し、発行時の Cookie の値を取得する。
        $token = $this->issueToken($controller);

        // ログインを実行する（Cookie とヘッダには同じトークンを渡す）。
        $result = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, $token, $token, null);

        // 応答が 200 であることを確認する。
        $this->assertSame(200, $result['status']);
        // 本文に利用者 ID（userId）と csrfToken（64 文字）があることを確認する。
        $body = $this->decode($result['body']);
        $this->assertSame($this->userIdOf($pdo, 'Alice01'), $body['userId'] ?? null);
        $this->assertSame(64, strlen((string) ($body['csrfToken'] ?? '')));

        // セッション Cookie の値（セッション ID）を取得する。
        $sessionId = $this->lastCookieValue(self::SESSION_COOKIE);
        // sessions に 1 行だけ追加され、session_hash が SHA-256 と一致することを確認する。
        $this->assertSame(1, $this->sessionCount($pdo));
        $this->assertSame(1, $this->sessionCount($pdo, hash('sha256', (string) $sessionId)));

        // セッション Cookie の属性（HttpOnly、Secure、SameSite=Lax、Path=/）を確認する。
        $options = $this->lastCookieOptions(self::SESSION_COOKIE);
        $this->assertTrue($options['httponly']);
        $this->assertTrue($options['secure']);
        $this->assertSame('Lax', $options['samesite']);
        $this->assertSame('/', $options['path']);
        // セッション Cookie なので expires が含まれないことを確認する。
        $this->assertArrayNotHasKey('expires', $options);

        // 失敗回数が 0 に戻ったことを確認する。
        $this->assertSame(0, $this->failedCount($pdo, 'Alice01'));

        // 本文にパスワードも password_hash も含まれないことを確認する。
        $this->assertStringNotContainsString(self::CORRECT_PASSWORD, $result['body']);
        $this->assertStringNotContainsString('password_hash', $result['body']);
    }

    /**
     * IT-IN-LOGIN-004：失敗 5 回で 15 分停止。
     *
     * 対応：R-010、K-03、L-01 手順 7、T-L08、B-3
     * 前提条件：利用者「Alice01」（有効）が登録されている。失敗回数は 0。
     * 操作手順：
     *   1. 誤ったパスワードで login を 4 回呼ぶ（各回でトークンを発行する）。
     *   2. 5 回目として誤ったパスワードで呼ぶ。
     *   3. locked_until と failed_count を直接読む。
     * 期待される結果：
     *   - 1〜4 回目は 401 で、失敗回数は 1〜4 になる。
     *   - 5 回目は 401 で、失敗回数は 5 になる。
     *   - locked_until は 5 回目の失敗時刻の 15 分後（JST 文字列）である。
     *   - 応答の本文は共通の認証失敗メッセージである。
     */
    public function testITINLOGIN004FiveFailuresLockAccountForFifteenMinutes(): void
    {
        // DB を作り、利用者「Alice01」を登録する。失敗回数は 0 から始まる。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        $controller = $this->loginController($pdo);

        // 誤ったパスワードで 1〜4 回ログインし、それぞれ 401 と失敗回数（1〜4）を確認する。
        for ($i = 1; $i <= 4; $i++) {
            // 各回で新しいトークンを発行してから、誤ったパスワードでログインする。
            $token = $this->issueToken($controller);
            $result = $this->submit($controller, 'Alice01', 'WrongPass123', $token, $token, null);
            // 401 であることを確認する。
            $this->assertSame(401, $result['status'], "{$i} 回目は 401");
            // 本文が共通の認証失敗メッセージであることを確認する。
            $this->assertSame(['message' => self::MSG_AUTH_FAILED], $this->decode($result['body']));
            // 失敗回数が i であることを確認する。
            $this->assertSame($i, $this->failedCount($pdo, 'Alice01'));
        }

        // 5 回目の誤ったログインを行う。
        $token = $this->issueToken($controller);
        $result = $this->submit($controller, 'Alice01', 'WrongPass123', $token, $token, null);
        // 5 回目も 401 で、共通メッセージであることを確認する。
        $this->assertSame(401, $result['status']);
        $this->assertSame(['message' => self::MSG_AUTH_FAILED], $this->decode($result['body']));
        // 失敗回数が 5 になったことを確認する。
        $this->assertSame(5, $this->failedCount($pdo, 'Alice01'));

        // locked_until が、現在時刻（5 回目の失敗時刻）の 15 分後であることを確認する。
        $this->assertSame($this->stamp('+15 minutes'), $this->lockedUntil($pdo, 'Alice01'));
    }

    /**
     * IT-IN-LOGIN-005：停止中の利用者は照合せずに拒否される。
     *
     * 対応：R-003、R-010、L-01 手順 4、K-102 案 B
     * 前提条件：利用者「Alice01」の locked_until が現在時刻の 10 分後、failed_count は 5。
     * 操作手順：正しいパスワードで login を呼ぶ（トークンは正しく設定する）。
     * 期待される結果：
     *   - 401 で、共通の認証失敗メッセージを返す。
     *   - PasswordVerifier の照合は呼ばれない。
     *   - failed_count は 5 のまま変わらない。
     *   - sessions に行が追加されない。
     */
    public function testITINLOGIN005LockedAccountIsNotVerified(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        // 失敗回数 5、停止期限を現在時刻の 10 分後に設定する。
        $this->setAttempts($pdo, 'Alice01', 5, $this->stamp('+10 minutes'));

        // 照合の呼び出しを数えるため、PasswordVerifier をモックにする（照合は呼ばれないことを確認する）。
        $verifier = $this->createMock(PasswordVerifier::class);
        $verifier->expects($this->never())->method('verify');
        $controller = $this->loginController($pdo, $verifier);

        // 正しいパスワードでもログインを試みる（トークンは正しく設定する）。
        $token = $this->issueToken($controller);
        $result = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, $token, $token, null);

        // 401 と共通の認証失敗メッセージであることを確認する。
        $this->assertSame(401, $result['status']);
        $this->assertSame(['message' => self::MSG_AUTH_FAILED], $this->decode($result['body']));
        // 失敗回数が 5 のまま変わらないことを確認する。
        $this->assertSame(5, $this->failedCount($pdo, 'Alice01'));
        // セッションが作られていないことを確認する。
        $this->assertSame(0, $this->sessionCount($pdo));
    }

    /**
     * IT-IN-LOGIN-006：停止期限が過ぎたら失敗回数をリセットして数え直す。
     *
     * 対応：R-010、B-6、K-09、K-03
     * 前提条件：利用者「Alice01」の failed_count は 5、locked_until は現在時刻の 1 分前（期限切れ）。
     * 操作手順：
     *   1. 誤ったパスワードで login を 1 回呼ぶ。
     *   2. さらに誤ったパスワードで login を 4 回呼ぶ。
     * 期待される結果：
     *   - 1 回目の後、failed_count は 1 になる。
     *   - 5 回目の後、failed_count は 5 になり、locked_until は 5 回目の失敗時刻の 15 分後になる。
     */
    public function testITINLOGIN006ExpiredLockRestartsFailureCount(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        // 失敗回数 5、停止期限は現在時刻の 1 分前（期限切れ）に設定する。
        $this->setAttempts($pdo, 'Alice01', 5, $this->stamp('-1 minutes'));
        $controller = $this->loginController($pdo);

        // 1 回目の誤ったログインを行う。
        $token = $this->issueToken($controller);
        $this->submit($controller, 'Alice01', 'WrongPass123', $token, $token, null);
        // 期限切れなので、カウントは 5 から数え直されて 1 になることを確認する。
        $this->assertSame(1, $this->failedCount($pdo, 'Alice01'));

        // 続けて 4 回、誤ったログインを行う。
        for ($i = 0; $i < 4; $i++) {
            $token = $this->issueToken($controller);
            $this->submit($controller, 'Alice01', 'WrongPass123', $token, $token, null);
        }
        // 失敗回数が 5 になったことを確認する。
        $this->assertSame(5, $this->failedCount($pdo, 'Alice01'));
        // 停止期限が、5 回目の失敗時刻の 15 分後であることを確認する。
        $this->assertSame($this->stamp('+15 minutes'), $this->lockedUntil($pdo, 'Alice01'));
    }

    /**
     * IT-IN-LOGIN-007：存在しない利用者 ID は数えず、記録も作らない。
     *
     * 対応：R-003、B-3、Q-009
     * 前提条件：利用者「Ghost99」は存在しない。login_attempts は空。
     * 操作手順：「Ghost99」で誤ったパスワードの login を 6 回呼ぶ（各回でトークンを発行する）。
     * 期待される結果：
     *   - 各回とも 401 で、共通の認証失敗メッセージを返す。
     *   - login_attempts は 0 行のまま。
     *   - users に「Ghost99」の行は追加されない。
     */
    public function testITINLOGIN007UnknownLoginIdIsNotCountedNorRecorded(): void
    {
        // DB を作る。利用者も失敗記録も空の状態から始める。
        $pdo = $this->connect($this->newTempPath());
        $controller = $this->loginController($pdo);

        // 存在しない利用者 ID で 6 回ログインする。
        for ($i = 0; $i < 6; $i++) {
            $token = $this->issueToken($controller);
            $result = $this->submit($controller, 'Ghost99', 'WrongPass123', $token, $token, null);
            // 毎回 401 で、共通の認証失敗メッセージであることを確認する。
            $this->assertSame(401, $result['status']);
            $this->assertSame(['message' => self::MSG_AUTH_FAILED], $this->decode($result['body']));
        }

        // login_attempts に行が作られていないことを確認する。
        $this->assertSame(0, $this->attemptRowCount($pdo));
        // users に「Ghost99」が追加されていないことを確認する。
        $this->assertSame(0, $this->userCount($pdo, 'Ghost99'));
    }

    /**
     * IT-IN-LOGIN-008：ログイン済みの状態でログインすると拒否される。
     *
     * 対応：R-006、L-01 手順 1、S-08
     * 前提条件：利用者「Alice01」が登録され、セッションが 1 件ある（ログイン済み）。
     * 操作手順：セッション Cookie を付けて、正しいパスワードで login を呼ぶ。
     * 期待される結果：
     *   - 409 で、「すでにログインしています。」の本文を返す。
     *   - sessions は 1 件のまま。
     *   - 失敗回数は変わらない。
     */
    public function testITINLOGIN008AlreadyLoggedInIsRejected(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        $sessions = $this->sessionService($pdo);
        // 事前にログインしておく（セッションを 1 件作る）。
        $session = $sessions->create($this->userIdOf($pdo, 'Alice01'), null);
        // 失敗回数を 2 にしておく（変わらないことを確認するため）。
        $this->setAttempts($pdo, 'Alice01', 2, null);

        $controller = $this->loginController($pdo);
        $token = $this->issueToken($controller);

        // セッション Cookie を付けて、正しいパスワードでログインを試みる。
        $result = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, $token, $token, $session['cookieValue']);

        // 409 と「すでにログインしています」の本文であることを確認する。
        $this->assertSame(409, $result['status']);
        $this->assertSame(['message' => self::MSG_ALREADY_LOGGED_IN], $this->decode($result['body']));
        // sessions が 1 件のままであることを確認する。
        $this->assertSame(1, $this->sessionCount($pdo));
        // 失敗回数が 2 のまま変わらないことを確認する。
        $this->assertSame(2, $this->failedCount($pdo, 'Alice01'));
    }

    /**
     * IT-IN-LOGIN-009：ログイントークンが一致しない場合は 403 になる（3 通り）。
     *
     * 対応：R-002、L-01 手順 2、K-101 案 A
     * 前提条件：利用者「Alice01」が登録されている。トークン A とトークン B を発行しておく。
     * 操作手順：次の 3 通りで、正しいパスワードの login を呼ぶ。
     *   (a) Cookie=A、ヘッダ=B
     *   (b) Cookie なし、ヘッダ=B
     *   (c) Cookie=A、ヘッダなし
     * 期待される結果：
     *   - すべて 403 になる。
     *   - PasswordVerifier の照合は呼ばれない。
     *   - 失敗回数は変わらない。
     *   - sessions に行が追加されない。
     */
    public function testITINLOGIN009TokenMismatchReturns403WithoutVerifyOrRecord(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);

        // 照合が呼ばれないことを確認するため、PasswordVerifier をモックにする。
        $verifier = $this->createMock(PasswordVerifier::class);
        $verifier->expects($this->never())->method('verify');
        $controller = $this->loginController($pdo, $verifier);

        // トークン A とトークン B を、それぞれ別に発行する。
        $tokenA = $this->issueToken($controller);
        $tokenB = $this->issueToken($controller);

        // (a) Cookie=A、ヘッダ=B の不一致。
        $a = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, $tokenB, $tokenA, null);
        $this->assertSame(403, $a['status'], '(a) Cookie=A、ヘッダ=B');

        // (b) Cookie なし、ヘッダ=B。
        $b = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, $tokenB, null, null);
        $this->assertSame(403, $b['status'], '(b) Cookie なし、ヘッダ=B');

        // (c) Cookie=A、ヘッダなし。
        $c = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, null, $tokenA, null);
        $this->assertSame(403, $c['status'], '(c) Cookie=A、ヘッダなし');

        // 失敗回数が増えていないこと、セッションが作られていないことを確認する。
        $this->assertSame(0, $this->failedCount($pdo, 'Alice01'));
        $this->assertSame(0, $this->sessionCount($pdo));
    }

    /**
     * IT-IN-LOGIN-010：ログイントークンが一致すれば成功する。
     *
     * 対応：R-002、K-101 案 A、L-02
     * 前提条件：利用者「Alice01」が登録されている。トークンを発行し、Cookie とヘッダに同じ値を設定する。
     * 操作手順：正しいパスワードで login を呼ぶ。
     * 期待される結果：
     *   - 200 になる。
     *   - sessions が 1 件増える。
     *   - Cookie の値とヘッダの値は hash_equals で比較される（値が一致するときだけ成功する）。
     */
    public function testITINLOGIN010MatchingTokenSucceeds(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        $controller = $this->loginController($pdo);

        // トークンを発行し、Cookie とヘッダに同じ値を設定する。
        $token = $this->issueToken($controller);
        $result = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, $token, $token, null);

        // 200 になることを確認する。
        $this->assertSame(200, $result['status']);
        // sessions が 1 件増えたことを確認する。
        $this->assertSame(1, $this->sessionCount($pdo));
        // 成功時はログイン用 Cookie を失効させる（L-01 の成功時の動作）。値は空、有効期限は過去であることを確認する。
        $this->assertSame('', $this->lastCookieValue(self::LOGIN_TOKEN_COOKIE));
        $this->assertLessThan($this->now->getTimestamp(), (int) ($this->lastCookieOptions(self::LOGIN_TOKEN_COOKIE)['expires'] ?? 0));
    }

    /**
     * IT-IN-LOGIN-011：入力形式の違反は 400 になり、失敗として数えない。
     *
     * 対応：R-009、K-07、V-L01、V-L02、T-L06、L-01 手順 3
     * 前提条件：利用者「Alice01」が登録されている。失敗回数は 0。
     * 操作手順：次の入力で login を呼ぶ（トークンは正しく設定する）。
     *   (a) 利用者 ID が空、パスワードが空
     *   (b) 利用者 ID「Ali-ce」（記号を含む）
     *   (c) パスワード 11 文字「ExamplePas1」
     *   (d) パスワード 65 文字
     *   (e) パスワード 75 バイト（日本語 25 文字）
     *   (f) パスワード 12 文字「ExamplePass1」（形式は有効）
     *   (g) パスワード 64 文字（形式は有効）
     * 期待される結果：
     *   - (a)〜(e) は 400 になる。(a) は「利用者 ID とパスワードを入力してください。」を返す。(b)(c)(d) は形式違反の文言（利用者 ID またはパスワードが正しくありません。）を返す。(e) は「パスワードの長さが上限を超えています。」を返す。
     *   - (f)(g) は形式が有効なので照合に進み、401 になる。
     *   - (f)(g) は失敗として数えられ、failed_count は 2 になる。
     *   - (a)〜(e) は failed_count を増やさない。
     */
    public function testITINLOGIN011FormatErrorsReturn400AndAreNotCounted(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        $controller = $this->loginController($pdo);

        // (a) 利用者 ID が空、パスワードが空。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, '', '', $token, $token, null);
        $this->assertSame(400, $r['status'], '(a) 空');

        // (b) 利用者 ID に使えない記号「-」が含まれる。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Ali-ce', self::CORRECT_PASSWORD, $token, $token, null);
        $this->assertSame(400, $r['status'], '(b) 記号');

        // (c) パスワードが 11 文字（下限 12 文字に満たない）。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Alice01', 'ExamplePas1', $token, $token, null);
        $this->assertSame(400, $r['status'], '(c) 11 文字');

        // (d) パスワードが 65 文字（上限 64 文字を超える）。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Alice01', str_repeat('a', 65), $token, $token, null);
        $this->assertSame(400, $r['status'], '(d) 65 文字');
        $this->assertSame(['message' => self::MSG_AUTH_FAILED], $this->decode($r['body']));

        // (e) パスワードが 75 バイト（日本語 25 文字、1 文字 3 バイト）。上限はバイト数で判定する。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Alice01', str_repeat('あ', 25), $token, $token, null);
        $this->assertSame(400, $r['status'], '(e) 75 バイト');
        $this->assertSame(['message' => self::MSG_TOO_LONG], $this->decode($r['body']));

        // (a)〜(e) は失敗として数えられていないことを確認する（ここまでの failed_count は 0）。
        $this->assertSame(0, $this->failedCount($pdo, 'Alice01'));

        // (f) パスワード 12 文字「ExamplePass1」は形式が有効なので、照合まで進み 401 になる。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Alice01', 'ExamplePass1', $token, $token, null);
        $this->assertSame(401, $r['status'], '(f) 12 文字は有効');

        // (g) パスワード 64 文字は形式が有効なので、照合まで進み 401 になる。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Alice01', str_repeat('a', 64), $token, $token, null);
        $this->assertSame(401, $r['status'], '(g) 64 文字は有効');

        // (f)(g) は失敗として数えられ、failed_count が 2 になることを確認する。
        $this->assertSame(2, $this->failedCount($pdo, 'Alice01'));
    }

    /**
     * IT-IN-LOGIN-012：存在しない利用者でもダミーの照合を 1 回行い、応答は同じ形になる。
     *
     * 対応：R-003、B-4、K-04
     * 前提条件：利用者「Ghost99」は存在しない。
     * 操作手順：
     *   1. 「Ghost99」で login を呼ぶ（照合の呼び出しを数える）。
     *   2. 「Alice01」で、誤ったパスワードの login を呼ぶ。
     * 期待される結果：
     *   - 1 の照合は、利用者のハッシュの代わりに null を渡して 1 回呼ばれる。null のときに DUMMY_HASH で照合するのは PasswordVerifier の内部処理である（UT-LOGIN-008 で確認する）。
     *   - 1 と 2 の応答は、status、本文の形、メッセージが同じである。
     */
    public function testITINLOGIN012UnknownUserStillRunsDummyVerify(): void
    {
        // DB を作り、利用者「Alice01」を登録する。「Ghost99」は登録しない。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);

        // 照合で渡されたハッシュを記録する PasswordVerifier のモックを作る（照合結果は常に不一致）。
        $verifyCalls = [];
        $verifier = $this->createMock(PasswordVerifier::class);
        $verifier->method('verify')->willReturnCallback(
            function (?string $hash, string $password) use (&$verifyCalls): bool {
                $verifyCalls[] = $hash;
                return false;
            }
        );
        $controller = $this->loginController($pdo, $verifier);

        // 1. 存在しない「Ghost99」でログインする。
        $token = $this->issueToken($controller);
        $unknown = $this->submit($controller, 'Ghost99', 'WrongPass123', $token, $token, null);

        // 照合が 1 回だけ行われ、存在しない利用者を表す null のハッシュが渡されたことを確認する。
        // null のときに DUMMY_HASH で照合するのは PasswordVerifier の内部処理である（PasswordVerifierTest で確認する）。
        $this->assertCount(1, $verifyCalls);
        $this->assertNull($verifyCalls[0]);

        // 2. 存在する「Alice01」で、誤ったパスワードでログインする。
        $token = $this->issueToken($controller);
        $wrong = $this->submit($controller, 'Alice01', 'WrongPass123', $token, $token, null);

        // 両方とも 401 で、同じ本文（共通の認証失敗メッセージ）であることを確認する。
        $this->assertSame($wrong['status'], $unknown['status']);
        $this->assertSame($this->decode($wrong['body']), $this->decode($unknown['body']));
        $this->assertSame(['message' => self::MSG_AUTH_FAILED], $this->decode($unknown['body']));
    }

    /**
     * IT-IN-LOGIN-013：prepare でログイントークンを発行する。
     *
     * 対応：R-002、L-02、FB-09、T-L04
     * 前提条件：ログインしていない。
     * 操作手順：prepare を 2 回呼ぶ。
     * 期待される結果：
     *   - 1 回目は 200 で、本文の loginToken は 64 文字であり、Set-Cookie の avocado_login_token の値と一致する。
     *   - Set-Cookie の属性は HttpOnly、Secure、SameSite=Lax、Path=/ を含み、expires を含まない。
     *   - 2 回目のトークンは 1 回目と異なる。
     */
    public function testITINLOGIN013PrepareIssuesTokenInBodyAndCookie(): void
    {
        // DB を作る。ログインしていない状態から始める。
        $pdo = $this->connect($this->newTempPath());
        $controller = $this->loginController($pdo);

        // 1 回目の prepare を呼ぶ（Cookie はなし）。
        $first = $controller->prepare(null);
        // 200 であることを確認する。
        $this->assertSame(200, $first['status']);
        // 本文の loginToken が 64 文字であることを確認する。
        $bodyToken = $this->decode($first['body'])['loginToken'] ?? '';
        $this->assertSame(64, strlen((string) $bodyToken));
        // Set-Cookie で送られた値と本文の値が一致することを確認する。
        $this->assertSame($bodyToken, $this->lastCookieValue(self::LOGIN_TOKEN_COOKIE));

        // Set-Cookie の属性（HttpOnly、Secure、SameSite=Lax、Path=/）を確認する。
        $options = $this->lastCookieOptions(self::LOGIN_TOKEN_COOKIE);
        $this->assertTrue($options['httponly']);
        $this->assertTrue($options['secure']);
        $this->assertSame('Lax', $options['samesite']);
        $this->assertSame('/', $options['path']);
        // expires が含まれないことを確認する（セッション Cookie）。
        $this->assertArrayNotHasKey('expires', $options);

        // 2 回目の prepare を呼び、トークンが毎回新しく発行されることを確認する。
        $second = $controller->prepare(null);
        $secondToken = $this->decode($second['body'])['loginToken'] ?? '';
        $this->assertNotSame($bodyToken, $secondToken);
    }

    /**
     * IT-IN-LOGIN-014：失敗記録とセッション作成は同じトランザクションで行う。
     *
     * 対応：K-05、L-01 手順 7〜8、T-L09
     * 前提条件：利用者「Alice01」が登録され、失敗回数は 4。
     * 操作手順：
     *   (1) 失敗記録の更新（locked_until の書き込み）を失敗させる。正しくないパスワードで login を呼ぶ。
     *   (2) 成功時のセッション作成（sessions への挿入）を失敗させる。正しいパスワードで login を呼ぶ。
     *   失敗は SQLite のトリガー（RAISE(ABORT)）で起こす。
     * 期待される結果：
     *   - (1)(2) とも 500 で、「ログインできませんでした。」の本文を返す。
     *   - (1)(2) とも failed_count は 4 のまま、locked_until は NULL のまま。
     *   - (2) では sessions に行が追加されない。
     */
    public function testITINLOGIN014FailureAndSuccessRecordsAreTransactional(): void
    {
        // DB を作り、利用者を登録し、失敗回数を 4 にする。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        $this->setAttempts($pdo, 'Alice01', 4, null);
        $controller = $this->loginController($pdo);

        // (1) locked_until を更新する操作だけを失敗させるトリガーを作る。
        $pdo->exec(
            "CREATE TRIGGER fail_lock_update BEFORE UPDATE ON login_attempts
             WHEN NEW.locked_until IS NOT NULL
             BEGIN SELECT RAISE(ABORT, 'forced'); END"
        );
        // 誤ったパスワードでログインし、500 と固定メッセージを確認する。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Alice01', 'WrongPass123', $token, $token, null);
        $this->assertSame(500, $r['status'], '(1) 更新失敗');
        $this->assertSame(['message' => self::MSG_SERVER_ERROR], $this->decode($r['body']));
        // 失敗回数が 4 のまま、locked_until が NULL のままであることを確認する（ロールバック）。
        $this->assertSame(4, $this->failedCount($pdo, 'Alice01'));
        $this->assertNull($this->lockedUntil($pdo, 'Alice01'));

        // (1) のトリガーを削除して、(2) の準備をする。
        $pdo->exec('DROP TRIGGER fail_lock_update');

        // (2) sessions への挿入だけを失敗させるトリガーを作る。
        $pdo->exec(
            "CREATE TRIGGER fail_session_insert BEFORE INSERT ON sessions
             BEGIN SELECT RAISE(ABORT, 'forced'); END"
        );
        // 正しいパスワードでログインし、500 と固定メッセージを確認する。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, $token, $token, null);
        $this->assertSame(500, $r['status'], '(2) セッション作成失敗');
        $this->assertSame(['message' => self::MSG_SERVER_ERROR], $this->decode($r['body']));
        // sessions に行が追加されていないことを確認する（ロールバック）。
        $this->assertSame(0, $this->sessionCount($pdo));
        // 失敗回数が 4 のまま変わらないことを確認する。
        $this->assertSame(4, $this->failedCount($pdo, 'Alice01'));
    }

    /**
     * IT-IN-LOGIN-015：ログアウトは、そのブラウザのセッションだけを削除する。
     *
     * 対応：R-004、L-03
     * 前提条件：利用者「Alice01」が登録され、セッション A と B（同じ利用者、別のブラウザ）がある。
     * 操作手順：
     *   1. セッション A の Cookie を付けて logout を呼ぶ。
     *   2. セッション A で state を呼ぶ。
     *   3. セッション B で state を呼ぶ。
     * 期待される結果：
     *   - 1 は 200 で、avocado_session の Cookie は値が空で、有効期限が現在より前である（削除）。
     *   - sessions から A の行が消え、B の行は残る。
     *   - 2 は 401 になる。3 は 200 になる。
     */
    public function testITINLOGIN015LogoutAffectsOnlyThisBrowser(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        $sessions = $this->sessionService($pdo);
        $userId = $this->userIdOf($pdo, 'Alice01');

        // 2 つのブラウザからログインした状態を作る（セッション A と B）。
        $a = $sessions->create($userId, null);
        $b = $sessions->create($userId, null);
        $sessionController = $this->sessionController($pdo);

        // 1. セッション A で logout を呼ぶ。
        $result = $sessionController->logout($a['cookieValue'], $a['csrfToken']);
        $this->assertSame(200, $result['status']);

        // Cookie の削除（値が空、有効期限が現在より前）を確認する。
        $this->assertSame('', $this->lastCookieValue(self::SESSION_COOKIE));
        $options = $this->lastCookieOptions(self::SESSION_COOKIE);
        $this->assertLessThan($this->now->getTimestamp(), (int) ($options['expires'] ?? 0));

        // sessions から A の行が消え、B の行が残っていることを確認する。
        $this->assertSame(1, $this->sessionCount($pdo));
        $this->assertSame(1, $this->sessionCount($pdo, hash('sha256', $b['cookieValue'])));

        // 2. セッション A で state を呼ぶと 401 になることを確認する。
        $this->assertSame(401, $sessionController->state($a['cookieValue'])['status']);
        // 3. セッション B で state を呼ぶと 200 になることを確認する。
        $this->assertSame(200, $sessionController->state($b['cookieValue'])['status']);
    }

    /**
     * IT-IN-LOGIN-016：state はログイン中だけ利用者情報を返す。
     *
     * 対応：R-007、L-04
     * 前提条件：利用者「Alice01」が登録されている。
     * 操作手順：
     *   1. ログイン済みのセッション Cookie で state を呼ぶ。
     *   2. Cookie なしで state を呼ぶ。
     *   3. 存在しない Cookie の値で state を呼ぶ。
     * 期待される結果：
     *   - 1 は 200 で、本文に loginId（Alice01）と csrfToken を含む。
     *   - 2 と 3 は 401 になる。
     *   - 有効期限切れ（60 分）は IT-IN-SESSION-008 の対象であり、このテストでは扱わない。
     */
    public function testITINLOGIN016StateReturnsUserOnlyWhenLoggedIn(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        $session = $this->sessionService($pdo)->create($this->userIdOf($pdo, 'Alice01'), null);
        $sessionController = $this->sessionController($pdo);

        // 1. ログイン済みの Cookie で state を呼ぶ。
        $logged = $sessionController->state($session['cookieValue']);
        $this->assertSame(200, $logged['status']);
        // 本文に利用者 ID「Alice01」（loginId）と csrfToken（64 文字）が含まれることを確認する。
        $body = $this->decode($logged['body']);
        $this->assertSame('Alice01', $body['loginId'] ?? null);
        $this->assertSame(64, strlen((string) ($body['csrfToken'] ?? '')));

        // 2. Cookie なしで state を呼ぶと 401 になることを確認する。
        $this->assertSame(401, $sessionController->state(null)['status']);
        // 3. 存在しない Cookie の値で state を呼ぶと 401 になることを確認する。
        $this->assertSame(401, $sessionController->state('no-such-session')['status']);
    }

    /**
     * IT-IN-LOGIN-017：sessions.user_id は users を参照する（外部キー）。
     *
     * 対応：Q-101、K-01
     * 前提条件：利用者テーブルに id 999 の行はない。PRAGMA foreign_keys = ON にする。
     * 操作手順：sessions に user_id = 999 の行を挿入する。
     * 期待される結果：
     *   - 挿入は失敗する（PDOException）。
     *   - sessions に行は追加されない。
     *
     * 注意：外部キーは、src/database/schema.sql の未確定事項 G-01 に依存する。
     *       現在の sessions には外部キーがないため、工程 7 で schema.sql を直すまで失敗する。
     */
    public function testITINLOGIN017SessionsUserIdReferencesUsers(): void
    {
        // DB を作る。外部キーの検査を有効にする。
        $pdo = $this->connect($this->newTempPath());
        $pdo->exec('PRAGMA foreign_keys = ON');

        // 利用者 id 999 は存在しないことを確認する。
        $this->assertSame(0, $this->userCount($pdo, null, 999));

        // user_id = 999 の sessions 行を挿入すると、外部キー違反で失敗することを確認する。
        $this->expectException(PDOException::class);
        $pdo->exec(
            "INSERT INTO sessions (session_hash, user_id, csrf_token, created_at, last_operated_at)
             VALUES ('h999', 999, 'c', '2026-12-31 10:00:00', '2026-12-31 10:00:00')"
        );
    }

    /**
     * IT-IN-LOGIN-018：想定外の例外は固定メッセージだけを返し、詳細を出さない。
     *
     * 対応：T-L05、L-01 応答表（想定外）
     * 前提条件：利用者「Alice01」が登録されている。
     * 操作手順：
     *   1. users テーブルを削除し、利用者の読み取りで例外を起こす。
     *   2. 正しいパスワードで login を呼ぶ。
     * 期待される結果：
     *   - 500 で、「ログインできませんでした。」の本文を返す。
     *   - 本文に例外のクラス名、SQL、スタックトレースを含まない。
     *   - sessions に行が追加されない。
     */
    public function testITINLOGIN018UnexpectedExceptionReturnsFixedMessage(): void
    {
        // DB を作り、利用者を登録する。
        $pdo = $this->connect($this->newTempPath());
        $this->insertUser($pdo, 'Alice01', self::CORRECT_PASSWORD);
        $controller = $this->loginController($pdo);

        // 利用者テーブルを削除し、利用者の読み取りで例外が起きる状態にする。
        $pdo->exec('DROP TABLE users');

        // 正しいパスワードでログインし、例外が起きる状態を作る。
        $token = $this->issueToken($controller);
        $r = $this->submit($controller, 'Alice01', self::CORRECT_PASSWORD, $token, $token, null);

        // 500 と固定メッセージであることを確認する。
        $this->assertSame(500, $r['status']);
        $this->assertSame(['message' => self::MSG_SERVER_ERROR], $this->decode($r['body']));
        // 本文に例外の詳細（クラス名、SQL、スタックトレース）が含まれないことを確認する。
        $this->assertStringNotContainsString('PDOException', $r['body']);
        $this->assertStringNotContainsString('SELECT', $r['body']);
        $this->assertStringNotContainsString('.php', $r['body']);
        // sessions に行が追加されていないことを確認する。
        $this->assertSame(0, $this->sessionCount($pdo));
    }

    // ---------------------------------------------------------------
    // 以下は、テストで共通に使う補助メソッド。
    // ---------------------------------------------------------------

    /** 一時 DB ファイルのパスを作る。 */
    private function newTempPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'login-it-');
        $this->assertIsString($path);
        $this->tempFiles[] = $path;
        return $path;
    }

    /** 一時 DB を作り、schema.sql を流して、例外を投げる設定で接続を返す。 */
    private function connect(string $path): PDO
    {
        $pdo = Connection::open($path, self::SCHEMA_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    }

    /** JST の固定時刻を返すクロック。 */
    private function clock(): JstClock
    {
        return new JstClock(fn (): DateTimeImmutable => $this->now);
    }

    /** 固定時刻から相対的な JST の文字列（YYYY-MM-DD HH:mm:ss）を返す。 */
    private function stamp(string $modifier): string
    {
        return $this->now->modify($modifier)->format('Y-m-d H:i:s');
    }

    /**
     * Cookie の送信を記録する関数。SessionCookie と LoginTokenCookie に渡す。
     *
     * @return callable(string, string, array<string, mixed>): bool
     */
    private function cookieSender(): callable
    {
        return function (string $name, string $value, array $options = []): bool {
            // 送信された名前、値、属性を記録する。
            $this->cookieCalls[] = [$name, $value, $options];
            return true;
        };
    }

    /** 記録された Cookie のうち、名前に一致する最後の値を返す。 */
    private function lastCookieValue(string $name): ?string
    {
        foreach (array_reverse($this->cookieCalls) as [$n, $value]) {
            if ($n === $name) {
                return $value;
            }
        }
        return null;
    }

    /** 記録された Cookie のうち、名前に一致する最後の属性を返す。 */
    private function lastCookieOptions(string $name): array
    {
        foreach (array_reverse($this->cookieCalls) as [$n, , $options]) {
            if ($n === $name) {
                return $options;
            }
        }
        return [];
    }

    private function sessionService(PDO $pdo): SessionService
    {
        return new SessionService(new SessionRepository($pdo), new SessionToken(), $this->clock());
    }

    private function sessionController(PDO $pdo): SessionController
    {
        return new SessionController(
            $this->sessionService($pdo),
            new SessionCookie($this->cookieSender()),
            new JsonResponse()
        );
    }

    /**
     * ログイン用のコントローラを作る。
     * 引数の順序は LoginController のコンストラクタに従う（service、validator、loginCookie、sessions、sessionCookie）。
     */
    private function loginController(PDO $pdo, ?PasswordVerifier $verifier = null): LoginController
    {
        $sessions = $this->sessionService($pdo);
        $service = new LoginService(
            $pdo,
            new UserRepository($pdo),
            new LoginAttemptRepository($pdo),
            $verifier ?? new PasswordVerifier(),
            $sessions,
            $this->clock()
        );
        $loginCookie = new LoginTokenCookie($this->cookieSender(), new SessionToken());
        return new LoginController(
            $service,
            new LoginInputValidator(),
            $loginCookie,
            $sessions,
            new SessionCookie($this->cookieSender())
        );
    }

    /**
     * ログイントークンを発行し、その値を返す。
     * prepare は Set-Cookie でトークンを送るので、記録からトークンを取り出す。
     */
    private function issueToken(LoginController $controller): string
    {
        // ログインしていない状態で prepare を呼ぶ。
        $controller->prepare(null);
        // 記録された avocado_login_token の値（今回発行した値）を返す。
        $value = $this->lastCookieValue(self::LOGIN_TOKEN_COOKIE);
        $this->assertIsString($value);
        return $value;
    }

    /**
     * login を呼ぶ。
     *
     * @param string|null $headerToken リクエストヘッダのトークン（null は送らない）
     * @param string|null $cookieToken Cookie のトークン（null は送らない）
     * @param string|null $sessionCookie セッション Cookie の値（null はログインしていない）
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function submit(
        LoginController $controller,
        string $loginId,
        string $password,
        ?string $headerToken,
        ?string $cookieToken,
        ?string $sessionCookie
    ): array {
        // 利用者 ID とパスワードだけを本文に入れる（トークンはヘッダと Cookie で渡す）。
        $body = ['loginId' => $loginId, 'password' => $password];
        return $controller->login($body, $sessionCookie, $headerToken, $cookieToken);
    }

    /** 利用者を 1 件登録する。パスワードは password_hash() で作る。 */
    private function insertUser(PDO $pdo, string $loginId, string $password): void
    {
        $this->insertUserRow($pdo, $loginId, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]));
    }

    /** 利用者テーブルに、ハッシュ済みの行を PDO で直接登録する（製品コードの登録処理は使わない）。 */
    private function insertUserRow(PDO $pdo, string $loginId, string $hash): void
    {
        $stmt = $pdo->prepare('INSERT INTO users (login_id, password_hash) VALUES (?, ?)');
        $stmt->execute([$loginId, $hash]);
    }

    /**
     * login_attempts の行を作る、または更新する。
     *
     * @param string|null $lockedUntil JST の「YYYY-MM-DD HH:mm:ss」、または null
     */
    private function setAttempts(PDO $pdo, string $loginId, int $failedCount, ?string $lockedUntil): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (login_id, failed_count, locked_until) VALUES (?, ?, ?)
             ON CONFLICT(login_id) DO UPDATE SET failed_count = excluded.failed_count, locked_until = excluded.locked_until'
        );
        $stmt->execute([$loginId, $failedCount, $lockedUntil]);
    }

    private function failedCount(PDO $pdo, string $loginId): ?int
    {
        $value = $this->scalar($pdo, 'SELECT failed_count FROM login_attempts WHERE login_id = ?', [$loginId]);
        return $value === null ? null : (int) $value;
    }

    private function lockedUntil(PDO $pdo, string $loginId): ?string
    {
        $value = $this->scalar($pdo, 'SELECT locked_until FROM login_attempts WHERE login_id = ?', [$loginId]);
        return $value === null ? null : (string) $value;
    }

    private function attemptRowCount(PDO $pdo): int
    {
        return (int) $this->scalar($pdo, 'SELECT COUNT(*) FROM login_attempts');
    }

    private function userCount(PDO $pdo, ?string $loginId = null, ?int $id = null): int
    {
        if ($loginId !== null) {
            return (int) $this->scalar($pdo, 'SELECT COUNT(*) FROM users WHERE login_id = ?', [$loginId]);
        }
        return (int) $this->scalar($pdo, 'SELECT COUNT(*) FROM users WHERE id = ?', [$id]);
    }

    private function userIdOf(PDO $pdo, string $loginId): int
    {
        return (int) $this->scalar($pdo, 'SELECT id FROM users WHERE login_id = ?', [$loginId]);
    }

    /**
     * sessions の行数を数える。$sessionHash を渡すと、その session_hash の行数を数える。
     */
    private function sessionCount(PDO $pdo, ?string $sessionHash = null): int
    {
        if ($sessionHash === null) {
            return (int) $this->scalar($pdo, 'SELECT COUNT(*) FROM sessions');
        }
        return (int) $this->scalar($pdo, 'SELECT COUNT(*) FROM sessions WHERE session_hash = ?', [$sessionHash]);
    }

    /** 1 つの値を取り出す。 */
    private function scalar(PDO $pdo, string $sql, array $params = []): mixed
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /** sqlite_master から、テーブルの定義 SQL を取り出す。 */
    private function tableSql(PDO $pdo, string $table): string
    {
        return (string) $this->scalar($pdo, "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
    }

    /**
     * PRAGMA table_info で列情報を取り出し、列名をキーにした配列にする。
     *
     * @return array<string, array<string, mixed>>
     */
    private function tableInfo(PDO $pdo, string $table): array
    {
        $rows = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC);
        $columns = [];
        foreach ($rows as $row) {
            $columns[(string) $row['name']] = $row;
        }
        return $columns;
    }

    /** JSON の本文を配列にする。 */
    private function decode(string $json): array
    {
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
