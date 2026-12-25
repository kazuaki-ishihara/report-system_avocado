<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * ユーザの検索（学習用）。
 */
final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{id: int, login_id: string, password_hash: string}|null
     */
    public function findByLoginId(string $loginId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, login_id, password_hash FROM users WHERE login_id = ?');
        $stmt->execute([$loginId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array{id: int, login_id: string, password_hash: string}|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, login_id, password_hash FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}
