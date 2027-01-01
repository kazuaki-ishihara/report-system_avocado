<?php

declare(strict_types=1);

namespace App\Login;

use PDO;

/**
 * users テーブル（利用者）の読み取りを行う（FB-04）。
 *
 * - 接続は F-08 で作成した PDO を、コンストラクタで受け取る。
 * - SQL は値をバインドして実行する。文字列の連結は使わない。
 * - 本機能では読み取りだけを行う。利用者の登録は、利用者管理の機能（G-08）で扱う。
 * - 利用者 ID の大文字と小文字は、列の照合順序（COLLATE BINARY）で区別する（K-06）。
 *
 * 依存先：F-08（PDO）。
 */
class UserRepository
{
    /**
     * @param PDO $pdo F-08 で作成済みの接続。このクラスは接続を作らない。
     */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * ログイン ID が一致する利用者を1件返す。
     *
     * @return array{id: int, password_hash: string}|null 無ければ null。
     */
    public function findByLoginId(string $loginId): ?array
    {
        // 値はプレースホルダでバインドする（SQL インジェクション対策）。
        $statement = $this->pdo->prepare(
            'SELECT id, password_hash
             FROM users
             WHERE login_id = :login_id'
        );
        $statement->execute([':login_id' => $loginId]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'password_hash' => (string) $row['password_hash'],
        ];
    }
}
