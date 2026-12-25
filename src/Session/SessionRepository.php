<?php

declare(strict_types=1);

namespace App\Session;

use PDO;

/**
 * sessions テーブルへのアクセスを行う（F-03）。
 *
 * - 接続は F-08（Connection::open）で作成した PDO を、コンストラクタで受け取る。
 * - SQL は値をバインドして実行する。文字列の連結は使わない。
 * - 1件の追加・更新・削除は、それぞれ1つの SQL 文で行う。トランザクションは使わない。
 * - 日時は、呼び出し側が F-07 で作成した保存用の文字列（日本時間）として渡す。
 *
 * 依存先：F-08（PDO）。
 */
final class SessionRepository
{
    /**
     * @param PDO $pdo F-08（Connection::open）で作成済みの接続。このクラスは接続を作らない。
     */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * sessions に1件追加する（P-02 手順 5）。
     * created_at と last_operated_at に同じ日時を設定する。
     */
    public function insert(string $sessionHash, int $userId, string $csrfToken, string $now): void
    {
        // 値はすべてプレースホルダでバインドする（SQL インジェクション対策）。
        $statement = $this->pdo->prepare(
            'INSERT INTO sessions (session_hash, user_id, csrf_token, created_at, last_operated_at)
             VALUES (:session_hash, :user_id, :csrf_token, :created_at, :last_operated_at)'
        );
        $statement->execute([
            ':session_hash' => $sessionHash,
            ':user_id' => $userId,
            ':csrf_token' => $csrfToken,
            ':created_at' => $now,
            ':last_operated_at' => $now,
        ]);
    }

    /**
     * session_hash が一致する1件を返す（P-01 手順 2）。
     *
     * @return array{user_id: int, csrf_token: string, last_operated_at: string}|null 無ければ null。
     */
    public function find(string $sessionHash): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT user_id, csrf_token, last_operated_at
             FROM sessions
             WHERE session_hash = :session_hash'
        );
        $statement->execute([':session_hash' => $sessionHash]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        // 該当行が無いときは fetch が false を返すため、null に変換する。
        if ($row === false) {
            return null;
        }

        // 戻り値の型（int、string）を、宣言どおりに明示的にそろえる。
        return [
            'user_id' => (int) $row['user_id'],
            'csrf_token' => (string) $row['csrf_token'],
            'last_operated_at' => (string) $row['last_operated_at'],
        ];
    }

    /**
     * session_hash が一致する1件の last_operated_at を現在の日時にする（P-01 手順 5）。
     */
    public function touch(string $sessionHash, string $now): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE sessions
             SET last_operated_at = :now
             WHERE session_hash = :session_hash'
        );
        $statement->execute([
            ':now' => $now,
            ':session_hash' => $sessionHash,
        ]);
    }

    /**
     * session_hash が一致する1件を削除する（P-01 手順 4、P-04 手順 3）。
     * 条件は session_hash のみとし、他のセッションに影響しない（R-004）。
     */
    public function delete(string $sessionHash): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM sessions
             WHERE session_hash = :session_hash'
        );
        $statement->execute([':session_hash' => $sessionHash]);
    }
}
