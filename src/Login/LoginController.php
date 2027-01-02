<?php

declare(strict_types=1);

namespace App\Login;

use App\Session\SessionCookie;
use App\Session\SessionService;
use App\Support\JsonResponse;
use Throwable;

/**
 * ログイン機能の API の処理を行う（FB-01）。
 *
 * - ログインする（L-01）：セッションの確認、トークンの照合、入力の検証を行い、
 *   認証とセッションの作成は LoginService（FB-02）に任せる。
 * - ログイン画面を準備する（L-02）：ログイン中なら 200、未ログインならログイン用トークンを発行する。
 *
 * 要求の読み取りは行わない。本文と Cookie の値、ヘッダの値は呼び出し元（F-01 を経由した public/api/index.php）が渡す。
 * 応答は F-09 の配列で返し、送信は F-01 が行う。
 *
 * 例外の内容は利用者に見せない。ログに記録し、利用者には汎用メッセージを返す（T-L05）。
 */
final class LoginController
{
    /** 利用者 ID またはパスワードが空のときに利用者へ返すメッセージ（L-01 手順 3） */
    private const MSG_EMPTY = '利用者 ID とパスワードを入力してください。';

    /** 認証の失敗、形式の誤り、トークンの不一致のときに利用者へ返すメッセージ（共通） */
    private const MSG_AUTH_FAILED = '利用者 ID またはパスワードが正しくありません。しばらくしてから、もう一度お試しください。';

    /** ログイン中に再度ログインしようとしたときに利用者へ返すメッセージ（L-01 手順 1） */
    private const MSG_ALREADY_LOGGED_IN = 'すでにログインしています。ログアウトしてから、再度ログインしてください。';

    /** パスワードが 72 バイトを超えたときに利用者へ返すメッセージ（仮案 T-L06） */
    private const MSG_TOO_LONG = 'パスワードの長さが上限を超えています。';

    /** 予期しない例外のときに利用者へ返すメッセージ（T-L05） */
    private const MSG_SERVER_ERROR = 'ログインできませんでした。時間をおいて再度お試しください。';

    /**
     * @param LoginService $service 認証、失敗回数、セッションの作成（FB-02）
     * @param LoginInputValidator $validator 入力の検証（FB-03）
     * @param LoginTokenCookie $loginCookie ログイン用トークンの発行、照合、失効（FB-07）
     * @param SessionService $sessions セッションの確認（session）
     * @param SessionCookie $sessionCookie セッション Cookie の設定（session、F-01）
     */
    public function __construct(
        private readonly LoginService $service,
        private readonly LoginInputValidator $validator,
        private readonly LoginTokenCookie $loginCookie,
        private readonly SessionService $sessions,
        private readonly SessionCookie $sessionCookie,
    ) {
    }

    /**
     * ログインの要求を処理する（POST /api/login、L-01）。
     *
     * 手順は次のとおり。
     *   1. ログイン中なら 409 を返す。
     *   2. トークンが一致しなければ 403 を返す（K-101）。
     *   3. 入力の形式が誤りなら 400 を返す。失敗回数は数えない。
     *   4. LoginService でログインする。成功ならセッション Cookie を設定し、200 を返す。失敗なら 401 を返す。
     *   5. 例外が出たら 500 を返す（T-L05）。
     *
     * @param array<string, mixed> $body 要求の本文（loginId、password）
     * @param ?string $sessionCookie セッション Cookie の値（無い場合は null）
     * @param ?string $loginCookie ログイン用トークンの Cookie の値（無い場合は null）
     * @param ?string $headerToken ヘッダ X-CSRF-Token の値（無い場合は null）
     *
     * @return array{status: int, headers: array<string, string>, body: string} 応答
     */
    public function login(array $body, ?string $sessionCookie, ?string $loginCookie, ?string $headerToken): array
    {
        try {
            // 1. ログイン中なら 409 を返す（L-01 手順 1）。
            if ($this->sessions->current($sessionCookie) !== null) {
                return JsonResponse::render(409, ['message' => self::MSG_ALREADY_LOGGED_IN]);
            }

            // 2. トークンが一致しなければ 403 を返す（L-01 手順 2、K-101）。
            if (!$this->loginCookie->matches($loginCookie, $headerToken)) {
                return JsonResponse::render(403, ['message' => self::MSG_AUTH_FAILED]);
            }

            // 3. 入力の形式を確認する（L-01 手順 3）。失敗回数は数えない。
            $error = $this->validator->validate($body);
            if ($error === 'empty') {
                return JsonResponse::render(400, ['message' => self::MSG_EMPTY]);
            }
            if ($error === 'password_too_long') {
                return JsonResponse::render(400, ['message' => self::MSG_TOO_LONG]);
            }
            if ($error === 'format') {
                return JsonResponse::render(400, ['message' => self::MSG_AUTH_FAILED]);
            }

            // 4. ログインする（L-01 手順 4〜8、FB-02 に委譲）。
            $loginId = (string) $body['loginId'];
            $password = (string) $body['password'];
            $result = $this->service->login($loginId, $password, $sessionCookie);

            // 失敗（ロック中を含む）なら 401 を返す。
            if ($result['status'] !== 'success') {
                return JsonResponse::render(401, ['message' => self::MSG_AUTH_FAILED]);
            }

            // 成功なら、セッション Cookie を設定し、ログイン用トークンを失効させる。
            $this->sessionCookie->setValue($result['cookieValue']);
            $this->loginCookie->expire();

            // 利用者 ID と CSRF トークンを返す（T-L02）。
            return JsonResponse::render(200, [
                'userId' => $result['userId'],
                'csrfToken' => $result['csrfToken'],
            ]);
        } catch (Throwable $e) {
            // 例外の内容は利用者に見せない。ログに残し、汎用メッセージを返す（T-L05）。
            error_log('[LoginController::login] ' . $e::class . ': ' . $e->getMessage());

            return JsonResponse::render(500, ['message' => self::MSG_SERVER_ERROR]);
        }
    }

    /**
     * ログイン画面の準備の要求を処理する（GET /api/login/prepare、L-02）。
     *
     * ログイン中なら 200 で loggedIn を true にして返す。
     * 未ログインなら、ログイン用トークンを毎回新しく発行し、Cookie に設定して本文にも含めて返す（T-L04）。
     * ログイン用トークンの Cookie の値は使わない。
     *
     * @param ?string $sessionCookie セッション Cookie の値（無い場合は null）
     *
     * @return array{status: int, headers: array<string, string>, body: string} 応答
     */
    public function prepare(?string $sessionCookie): array
    {
        try {
            // 1. ログイン中なら、トークンを発行せずに loggedIn を true で返す（L-02 手順 1）。
            if ($this->sessions->current($sessionCookie) !== null) {
                return JsonResponse::render(200, ['loggedIn' => true]);
            }

            // 2. 未ログインなら、新しいトークンを発行して返す（L-02 手順 2〜3）。
            $token = $this->loginCookie->issue();

            return JsonResponse::render(200, ['loggedIn' => false, 'loginToken' => $token]);
        } catch (Throwable $e) {
            // 例外の内容は利用者に見せない。ログに残し、汎用メッセージを返す（仮案）。
            error_log('[LoginController::prepare] ' . $e::class . ': ' . $e->getMessage());

            return JsonResponse::render(500, ['message' => self::MSG_SERVER_ERROR]);
        }
    }
}
