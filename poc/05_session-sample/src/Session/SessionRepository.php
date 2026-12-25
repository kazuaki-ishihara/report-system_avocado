<?php

declare(strict_types=1);

namespace App\Session;

use PDO;

/**
 * sessions テーブルへのアクセス（学習用）。
 *
 * SQL はこのクラスだけに書く。SessionService は SQL を知らない。
 */
final class SessionRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function insert(string $sessionHash, int $userId, string $csrfToken, string $now): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO sessions (session_hash, user_id, csrf_token, created_at, last_operated_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$sessionHash, $userId, $csrfToken, $now, $now]);
    }

    /**
     * @return array{session_hash: string, user_id: int, csrf_token: string, created_at: string, last_operated_at: string}|null
     */
    public function findByHash(string $sessionHash): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sessions WHERE session_hash = ?');
        $stmt->execute([$sessionHash]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function touch(string $sessionHash, string $now): void
    {
        $stmt = $this->pdo->prepare('UPDATE sessions SET last_operated_at = ? WHERE session_hash = ?');
        $stmt->execute([$now, $sessionHash]);
    }

    public function delete(string $sessionHash): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM sessions WHERE session_hash = ?');
        $stmt->execute([$sessionHash]);
    }
}
