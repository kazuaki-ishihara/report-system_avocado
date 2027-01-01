<?php

declare(strict_types=1);

namespace App\Login;

use PDO;

/**
 * login_attempts テーブル（ログイン試行）の読み書きを行う（FB-05）。
 *
 * - 接続は F-08 で作成した PDO を、コンストラクタで受け取る。
 * - SQL は値をバインドして実行する。文字列の連結は使わない。
 * - 1件の追加・更新は、1つの SQL 文で行う。トランザクションは開始しない（FB-02 が開始する）。
 * - 日時は、呼び出し側が F-07 で作成した保存用の文字列（日本時間）として渡す。
 *
 * 依存先：F-08（PDO）。
 */
class LoginAttemptRepository
{
    /**
     * @param PDO $pdo F-08 で作成済みの接続。このクラスは接続を作らない。
     */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 利用者 ID に対応する試行記録を1件返す。無ければ null。
     *
     * @return array{failed_count: int, locked_until: string|null}|null
     */
    public function find(string $loginId): ?array
    {
        // 値はプレースホルダでバインドする（SQL インジェクション対策）。
        $statement = $this->pdo->prepare(
            'SELECT failed_count, locked_until
             FROM login_attempts
             WHERE login_id = :login_id'
        );
        $statement->execute([':login_id' => $loginId]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return [
            'failed_count' => (int) $row['failed_count'],
            'locked_until' => $row['locked_until'] === null ? null : (string) $row['locked_until'],
        ];
    }

    /**
     * 試行記録を保存する。行が無ければ追加し、あれば更新する。
     * 存在する利用者の利用者 ID に対してだけ呼ぶ（B-3）。
     */
    public function save(string $loginId, int $failedCount, ?string $lockedUntil): void
    {
        // 値はすべてプレースホルダでバインドする（SQL インジェクション対策）。
        $statement = $this->pdo->prepare(
            'INSERT INTO login_attempts (login_id, failed_count, locked_until)
             VALUES (:login_id, :failed_count, :locked_until)
             ON CONFLICT(login_id) DO UPDATE SET
                 failed_count = excluded.failed_count,
                 locked_until = excluded.locked_until'
        );
        $statement->execute([
            ':login_id' => $loginId,
            ':failed_count' => $failedCount,
            ':locked_until' => $lockedUntil,
        ]);
    }

    /**
     * 失敗回数を 0、ロック解除日時を NULL に戻す。行が無ければ何もしない（行は作らない）。
     */
    public function reset(string $loginId): void
    {
        // 値はプレースホルダでバインドする（SQL インジェクション対策）。
        $statement = $this->pdo->prepare(
            'UPDATE login_attempts
             SET failed_count = 0, locked_until = NULL
             WHERE login_id = :login_id'
        );
        $statement->execute([':login_id' => $loginId]);
    }
}
