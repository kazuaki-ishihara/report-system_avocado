<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Login\LoginController;
use App\Login\LoginInputValidator;
use App\Login\LoginService;
use App\Login\LoginTokenCookie;
use App\Session\SessionAlreadyActiveException;
use App\Session\SessionCookie;
use App\Session\SessionService;
use PHPUnit\Framework\TestCase;

/**
 * ログイン機能の API の制御（FB-01 LoginController）の単体テスト。
 *
 * 設計：docs/features/login/test-design-unit.md（UT-LOGIN-006、UT-LOGIN-020〜UT-LOGIN-024）
 * 方式：DB と Cookie は使わない。LoginService、LoginInputValidator、LoginTokenCookie、
 *       SessionService は差し替える。応答は LoginController の戻り値（JsonResponse::render 形式）で確認する。
 *
 * 注記（仮案）：
 *   - リクエスト本文のキー名は loginId と password とする（設計書に未記載）。
 *   - 応答本文のキー名は message とする（既存の SessionController の慣行に合わせた推定）。
 */
final class LoginControllerTest extends TestCase
{
    private const MSG_EMPTY = '利用者 ID とパスワードを入力してください。';
    private const MSG_AUTH_FAILED = '利用者 ID またはパスワードが正しくありません。しばらくしてから、もう一度お試しください。';
    private const MSG_ALREADY_LOGGED_IN = 'すでにログインしています。ログアウトしてから、再度ログインしてください。';
    private const MSG_TOO_LONG = 'パスワードの長さが上限を超えています。';
    private const MSG_SERVER_ERROR = 'ログインできませんでした。時間をおいて再度お試しください。';

    /**
     * UT-LOGIN-006：入力の形式の失敗は 400 を返し、LoginService を呼ばない。
     *
     * 対応：L-01 手順 3、5. 応答、V-L01、V-L02、T-L06、Q-008
     * 前提条件：
     *   - トークン照合は成功する（matches は true）。セッションは無い（current は null）。
     * 操作手順：次の 4 通りを順に login() で呼ぶ。
     *   1. {"loginId": "", "password": 「あ」×25} → 空（empty）
     *   2. {"loginId": "user-01", "password": "abcdefghijkl"} → 形式違反（format）
     *   3. {"loginId": "user01", "password": "abcdefghijk"}（11 文字） → 形式違反（format）
     *   4. {"loginId": "user01", "password": 「あ」×25}（75 バイト） → 72 バイト超過（password_too_long）
     * 期待される結果：
     *   - 1 は 400、本文 {"message": "利用者 ID とパスワードを入力してください。"}。
     *   - 2 と 3 は 400、共通認証失敗の文言（利用者の存在を知らせない）。
     *   - 4 は 400、{"message": "パスワードの長さが上限を超えています。"}。
     *   - 2〜4 では LoginService::login を呼ばない。
     */
    public function testUT006_入力の形式の失敗は400を返しLoginServiceを呼ばない(): void
    {
        // 操作手順 1〜4 の本文と、期待する応答文言の組を用意する。
        // 1 は空、2 と 3 は形式違反、4 は 72 バイト超過の入力。
        $cases = [
            [['loginId' => '', 'password' => str_repeat('あ', 25)], self::MSG_EMPTY],
            [['loginId' => 'user-01', 'password' => 'abcdefghijkl'], self::MSG_AUTH_FAILED],
            [['loginId' => 'user01', 'password' => 'abcdefghijk'], self::MSG_AUTH_FAILED],
            [['loginId' => 'user01', 'password' => str_repeat('あ', 25)], self::MSG_TOO_LONG],
        ];

        foreach ($cases as [$body, $message]) {
            // 1 ケースごとに LoginService の double を作り、login が呼ばれないことを求める。
            $service = $this->createMock(LoginService::class);
            $service->expects($this->never())->method('login');

            // 実際の LoginInputValidator を使い、入力の形式の検証を通す。
            // セッション無し、トークン一致の状態にして、形式の検証まで処理が進むようにする。
            $controller = $this->controller(
                service: $service,
                validator: new LoginInputValidator(),
                loginCookie: $this->loginCookieMatching(true),
                sessions: $this->sessionsReturning(null),
            );

            // 認証前の入力チェックでエラーになる本文を渡す（Cookie は null、ヘッダは 'abc'）。
            $result = $controller->login($body, null, 'abc', 'abc');

            // 状態コード 400 と、ケースごとの文言を確認する。
            $this->assertSame(400, $result['status']);
            $this->assertSame(['message' => $message], $this->decode($result));
        }
    }

    /**
     * UT-LOGIN-020：ログイン中は、ログインを拒否する。
     *
     * 対応：R-006、R-007、L-01 手順 1、S-08、FB-01
     * 前提条件：
     *   - SessionService::current が ['userId' => 3, 'csrfToken' => 'c1'] を返す（有効なセッション）。
     * 操作手順：login(有効な本文, "<セッション Cookie>", "<トークン>", "<トークン>") を呼ぶ。
     * 期待される結果：
     *   - 409、本文 {"message": "すでにログインしています。ログアウトしてから、再度ログインしてください。"}。
     *   - LoginTokenCookie::matches、LoginInputValidator::validate、LoginService::login は呼ばれない。
     */
    public function testUT020_ログイン中の再ログインは409を返す(): void
    {
        // ログイン中は、トークン照合・入力検証・ログイン処理のいずれにも進まないことを求める。
        $loginCookie = $this->createMock(LoginTokenCookie::class);
        $loginCookie->expects($this->never())->method('matches');

        $validator = $this->createMock(LoginInputValidator::class);
        $validator->expects($this->never())->method('validate');

        $service = $this->createMock(LoginService::class);
        $service->expects($this->never())->method('login');

        // 有効なセッション（userId = 3）が存在する状態の LoginController を作る。
        $controller = $this->controller(
            service: $service,
            validator: $validator,
            loginCookie: $loginCookie,
            sessions: $this->sessionsReturning(['userId' => 3, 'csrfToken' => 'c1']),
        );

        // 有効な本文と、セッション Cookie・トークンを渡してログインを試みる。
        $result = $controller->login($this->validBody(), '<セッション Cookie>', '<トークン>', '<トークン>');

        // 409 と、ログイン中であることを示す文言を確認する。
        $this->assertSame(409, $result['status']);
        $this->assertSame(['message' => self::MSG_ALREADY_LOGGED_IN], $this->decode($result));
    }

    /**
     * UT-LOGIN-021：トークンが一致しない場合は、ログインを拒否する。
     *
     * 対応：R-002、R-003、K-101、L-01 手順 2、Q-008、FB-01
     * 前提条件：
     *   - セッションは無い（current は null）。
     *   - LoginTokenCookie::matches は、引数が一致する場合のみ true を返す。
     * 操作手順：
     *   1. login(有効な本文, null, "abc", "abd") を呼ぶ（値が不一致）。
     *   2. login(有効な本文, null, "abc", null) を呼ぶ（ヘッダが無い）。
     * 期待される結果：
     *   - 1 と 2 のどちらも 403、本文は共通認証失敗の文言。
     *   - LoginInputValidator::validate、LoginService::login は呼ばれない。
     */
    public function testUT021_トークンが一致しない場合は403を返す(): void
    {
        // 照合の double。両方が非 null で、かつ値が一致する場合だけ true を返す。
        $loginCookie = $this->createMock(LoginTokenCookie::class);
        $loginCookie->method('matches')->willReturnCallback(
            static fn (?string $cookie, ?string $header): bool => $cookie !== null && $header !== null && $cookie === $header
        );

        // 入力検証とログイン処理は、トークンの照合で拒否されるため呼ばれないことを求める。
        $validator = $this->createMock(LoginInputValidator::class);
        $validator->expects($this->never())->method('validate');

        $service = $this->createMock(LoginService::class);
        $service->expects($this->never())->method('login');

        // 未ログインの状態（セッション無し）の LoginController を作る。
        $controller = $this->controller(
            service: $service,
            validator: $validator,
            loginCookie: $loginCookie,
            sessions: $this->sessionsReturning(null),
        );

        // 操作 1：Cookie は null、ヘッダは 'abd'（値が不一致）。
        $mismatch = $controller->login($this->validBody(), null, 'abc', 'abd');
        // 操作 2：ヘッダが null（ヘッダ無し）。
        $missing = $controller->login($this->validBody(), null, 'abc', null);

        // 1 と 2 のどちらも 403 と共通の認証失敗文言になることを確認する。
        $this->assertSame(403, $mismatch['status']);
        $this->assertSame(['message' => self::MSG_AUTH_FAILED], $this->decode($mismatch));
        $this->assertSame(403, $missing['status']);
        $this->assertSame(['message' => self::MSG_AUTH_FAILED], $this->decode($missing));
    }

    /**
     * UT-LOGIN-022：ログイン画面の準備（ログイン中）。
     *
     * 対応：L-02 手順 1、T-L04、Q-102、FB-01
     * 前提条件：
     *   - SessionService::current が有効なセッションを返す。
     * 操作手順：prepare("<セッション Cookie>") を呼ぶ。
     * 期待される結果：
     *   - 200、本文 {"loggedIn": true}。
     *   - LoginTokenCookie::issue は呼ばれない（トークンを発行しない）。
     */
    public function testUT022_ログイン中はprepareがloggedInをtrueで返す(): void
    {
        $loginCookie = $this->createMock(LoginTokenCookie::class);
        // ログイン中はトークンを発行しないことを求める。
        $loginCookie->expects($this->never())->method('issue');

        // 有効なセッションがある状態の LoginController を作る。
        $controller = $this->controller(
            service: $this->createMock(LoginService::class),
            validator: new LoginInputValidator(),
            loginCookie: $loginCookie,
            sessions: $this->sessionsReturning(['userId' => 3, 'csrfToken' => 'c1']),
        );

        // 画面の準備（prepare）を、セッション Cookie を渡して呼ぶ。
        $result = $controller->prepare('<セッション Cookie>');

        // 200 と、loggedIn が true（トークンを含まない）であることを確認する。
        $this->assertSame(200, $result['status']);
        $this->assertSame(['loggedIn' => true], $this->decode($result));
    }

    /**
     * UT-LOGIN-023：ログイン画面の準備（未ログイン）で、トークンを発行する。
     *
     * 対応：L-02 手順 2〜3、K-101、B-9、T-L04、FB-01、FB-07
     * 前提条件：
     *   - SessionService::current は null を返す（未ログイン）。
     *   - LoginTokenCookie::issue は 1 回目に "t1"、2 回目に "t2" を返す。
     * 操作手順：prepare(null) を 2 回呼ぶ。
     * 期待される結果：
     *   - 1 回目は 200、本文 {"loggedIn": false, "loginToken": "t1"}。
     *   - 2 回目は 200、本文 {"loggedIn": false, "loginToken": "t2"}（毎回新しく発行する）。
     *   - issue は 2 回呼ばれる。
     *   - 戻り値のトークンは、issue の戻り値と一致する。
     */
    public function testUT023_未ログインのprepareはトークンを発行し本文で返す(): void
    {
        $loginCookie = $this->createMock(LoginTokenCookie::class);
        // issue は 2 回呼ばれ、1 回目は "t1"、2 回目は "t2" を返すように設定する。
        $loginCookie->expects($this->exactly(2))
            ->method('issue')
            ->willReturnOnConsecutiveCalls('t1', 't2');

        // 未ログイン（セッション無し）の LoginController を作る。
        $controller = $this->controller(
            service: $this->createMock(LoginService::class),
            validator: new LoginInputValidator(),
            loginCookie: $loginCookie,
            sessions: $this->sessionsReturning(null),
        );

        // 画面を 2 回開く想定で、prepare を 2 回続けて呼ぶ。
        $first = $controller->prepare(null);
        $second = $controller->prepare(null);

        // 1 回目：200 と、トークン "t1" を含む本文を確認する。
        $this->assertSame(200, $first['status']);
        $this->assertSame(['loggedIn' => false, 'loginToken' => 't1'], $this->decode($first));
        // 2 回目：200 と、新しく発行されたトークン "t2" を含む本文を確認する。
        $this->assertSame(200, $second['status']);
        $this->assertSame(['loggedIn' => false, 'loginToken' => 't2'], $this->decode($second));
    }

    /**
     * UT-LOGIN-024：予期しない例外は、500 と共通の文言で返す。
     *
     * 対応：T-L05、L-01 手順 8 の失敗、FB-01
     * 前提条件：
     *   - セッションは無い。トークン照合は成功し、入力は正常。
     *   - LoginService::login は RuntimeException("db down") を投げる。
     *   - 記録先：error_log の出力先を一時ファイルに向け、テスト後に元へ戻す（RoutingDispatchTest と同じ方法）。
     *     LoginController のコンストラクタには記録先の引数を設けないため、この方法で確認する。
     * 操作手順：login(有効な本文, null, "abc", "abc") を呼ぶ。
     * 期待される結果：
     *   - 500、本文 {"message": "ログインできませんでした。時間をおいて再度お試しください。"}。
     *   - 本文に "db down" を含まない。
     *   - 記録ファイルに "db down" を含む記録が 1 件ある。
     */
    public function testUT024_想定外の例外は500を返し詳細は利用者に返さず記録する(): void
    {
        $service = $this->createMock(LoginService::class);
        // ログイン処理が RuntimeException("db down") を投げる状態にする（想定外の例外の再現）。
        $service->method('login')->willThrowException(new \RuntimeException('db down'));

        // 入力・トークン照合は成功し、セッション無しの状態の LoginController を作る。
        $controller = $this->controller(
            service: $service,
            validator: new LoginInputValidator(),
            loginCookie: $this->loginCookieMatching(true),
            sessions: $this->sessionsReturning(null),
        );

        // 記録の出力先（error_log）を一時ファイルに向けて、記録された内容を後で確認できるようにする。
        $logFile = tempnam(sys_get_temp_dir(), 'login-error-log-');
        $this->assertNotFalse($logFile);
        // 元の error_log の設定を退避してから、一時ファイルへ向け直す。
        $previous = ini_get('error_log');
        ini_set('error_log', $logFile);

        try {
            // 有効な本文で login を呼ぶ。例外が出ても、finally で必ず設定を元に戻す。
            $result = $controller->login($this->validBody(), null, 'abc', 'abc');
        } finally {
            // error_log の設定を元に戻す（取得できなかった場合は空文字に戻す）。
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        // 一時ファイルの内容を読み、後始末として削除する。
        $logged = (string) file_get_contents($logFile);
        unlink($logFile);

        // 500 と共通の文言を確認する。
        $this->assertSame(500, $result['status']);
        $this->assertSame(['message' => self::MSG_SERVER_ERROR], $this->decode($result));
        // 例外の内容（"db down"）が利用者向けの本文に含まれないことを確認する。
        $this->assertStringNotContainsString('db down', $result['body']);
        // 例外の内容が記録に 1 回だけ含まれることを確認する。
        $this->assertSame(1, substr_count($logged, 'db down'));
    }

    /**
     * 正常な入力の本文。
     *
     * @return array<string, string>
     */
    private function validBody(): array
    {
        return ['loginId' => 'user01', 'password' => 'correct-password-12'];
    }

    /**
     * LoginController を、差し替えた依存で作る。
     */
    private function controller(
        LoginService $service,
        LoginInputValidator $validator,
        LoginTokenCookie $loginCookie,
        SessionService $sessions,
    ): LoginController {
        return new LoginController(
            $service,
            $validator,
            $loginCookie,
            $sessions,
            $this->createMock(SessionCookie::class),
        );
    }

    /**
     * トークン照合の結果を指定した LoginTokenCookie の double。
     */
    private function loginCookieMatching(bool $result): LoginTokenCookie
    {
        $loginCookie = $this->createMock(LoginTokenCookie::class);
        $loginCookie->method('matches')->willReturn($result);

        return $loginCookie;
    }

    /**
     * SessionService::current が指定の値を返す double。
     *
     * @param array{userId: int, csrfToken: string}|null $current
     */
    private function sessionsReturning(?array $current): SessionService
    {
        $sessions = $this->createMock(SessionService::class);
        $sessions->method('current')->willReturn($current);

        return $sessions;
    }

    /**
     * JsonResponse::render の結果の本文を連想配列にする。
     *
     * @param array{status: int, headers: array<string, string>, body: string} $result
     * @return array<string, mixed>
     */
    private function decode(array $result): array
    {
        return json_decode($result['body'], true, 512, JSON_THROW_ON_ERROR);
    }
}
