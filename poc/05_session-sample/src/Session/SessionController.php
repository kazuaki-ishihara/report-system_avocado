<?php

declare(strict_types=1);

namespace App\Session;

use App\JsonResponse;
use App\UserRepository;

/**
 * セッション関連の API を受けて応答する（学習用）。
 *
 * ルーティング（public/api/index.php）:
 *   POST /login  : ログイン。有効なセッションがあれば 409
 *   GET  /me     : 今のログイン状態を返す。期限も延長される
 *   POST /logout : ログアウト。X-CSRF-Token ヘッダが必要
 */
final class SessionController
{
    public function __construct(
        private SessionService $sessions,
        private SessionCookie $cookie,
        private UserRepository $users,
    ) {
    }

    /**
     * @param array<string, mixed> $cookies $_COOKIE
     */
    public function login(array $cookies): void
    {
        // 既にこのブラウザで有効なセッションがあれば、ログインさせない（R-006）
        $cookieValue = $this->cookie->read($cookies);
        if ($this->sessions->current($cookieValue) !== null) {
            throw new SessionAlreadyActiveException();
        }

        $body = json_decode((string) file_get_contents('php://input'), true);
        $loginId = is_array($body) && is_string($body['login_id'] ?? null) ? $body['login_id'] : '';
        $password = is_array($body) && is_string($body['password'] ?? null) ? $body['password'] : '';

        $user = $this->users->findByLoginId($loginId);
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            JsonResponse::send(401, ['message' => 'ログインIDまたはパスワードが正しくありません。']);

            return;
        }

        $issued = $this->sessions->create((int) $user['id']);
        $this->cookie->write($issued['cookie']);

        JsonResponse::send(200, [
            'login_id' => $user['login_id'],
            'csrf_token' => $issued['csrf_token'],
        ]);
    }

    /**
     * @param array<string, mixed> $cookies $_COOKIE
     */
    public function me(array $cookies): void
    {
        $session = $this->sessions->current($this->cookie->read($cookies));
        if ($session === null) {
            JsonResponse::send(401, ['message' => 'ログインしてください。']);

            return;
        }

        $user = $this->users->findById($session['user_id']);
        JsonResponse::send(200, [
            'login_id' => $user['login_id'] ?? '',
            'csrf_token' => $session['csrf_token'],
        ]);
    }

    /**
     * @param array<string, mixed> $cookies $_COOKIE
     */
    public function logout(array $cookies, string $sentCsrfToken): void
    {
        $cookieValue = $this->cookie->read($cookies);
        $session = $this->sessions->current($cookieValue);
        if ($session === null) {
            JsonResponse::send(401, ['message' => 'ログインしてください。']);

            return;
        }

        if (!$this->sessions->verifyCsrf($session['csrf_token'], $sentCsrfToken)) {
            JsonResponse::send(403, ['message' => '不正なリクエストです。画面を読み込み直してください。']);

            return;
        }

        $this->sessions->logout($cookieValue);
        $this->cookie->expire();

        JsonResponse::send(200, ['message' => 'ログアウトしました。']);
    }
}
