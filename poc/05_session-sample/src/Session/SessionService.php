<?php

declare(strict_types=1);

namespace App\Session;

use App\JstClock;

/**
 * セッションの業務ロジック（学習用）。
 *
 * - current()   : 今のセッションが有効か調べ、有効なら最終操作時刻を延長する（A-4）
 * - create()    : ログイン時にセッションを作る
 * - verifyCsrf(): 更新系リクエストの CSRF トークンを確認する
 * - logout()    : このブラウザのセッションだけを消す（Q-002 の回答）
 */
final class SessionService
{
    /** 最終操作から何分で期限切れにするか（S-05、Q-005 の回答） */
    public const TIMEOUT_MINUTES = 60;

    public function __construct(
        private SessionRepository $repository,
        private SessionToken $token,
        private JstClock $clock,
    ) {
    }

    /**
     * 有効なセッションを返す。無ければ null。
     *
     * @return array{user_id: int, csrf_token: string}|null
     */
    public function current(?string $cookieValue): ?array
    {
        if ($cookieValue === null) {
            return null;
        }

        $hash = $this->token->hash($cookieValue);
        $row = $this->repository->findByHash($hash);
        if ($row === null) {
            return null;
        }

        $now = $this->clock->now();
        $lastOperated = $this->clock->parse($row['last_operated_at']);

        // ちょうど 60 分は有効。60 分を超えたら期限切れとして削除する（A-6）
        if ($now > $lastOperated->modify('+' . self::TIMEOUT_MINUTES . ' minutes')) {
            $this->repository->delete($hash);

            return null;
        }

        // 操作があったので最終操作時刻を延長する（スライド式の期限）
        $this->repository->touch($hash, $this->clock->format($now));

        return [
            'user_id' => (int) $row['user_id'],
            'csrf_token' => $row['csrf_token'],
        ];
    }

    /**
     * 新しいセッションを作る。
     *
     * @return array{cookie: string, csrf_token: string} Cookie に入れる値と CSRF トークン
     */
    public function create(int $userId): array
    {
        $sessionId = $this->token->issue();
        $csrfToken = $this->token->issue();

        $this->repository->insert(
            $this->token->hash($sessionId),
            $userId,
            $csrfToken,
            $this->clock->format($this->clock->now()),
        );

        return ['cookie' => $sessionId, 'csrf_token' => $csrfToken];
    }

    public function verifyCsrf(string $expected, string $sent): bool
    {
        return $sent !== '' && $this->token->matches($expected, $sent);
    }

    /**
     * このブラウザのセッションだけを消す。
     */
    public function logout(?string $cookieValue): void
    {
        if ($cookieValue === null) {
            return;
        }

        $this->repository->delete($this->token->hash($cookieValue));
    }
}
