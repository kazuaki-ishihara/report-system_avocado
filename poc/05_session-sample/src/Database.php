<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * SQLite への接続を作る（学習用）。
 *
 * - 初回接続時に schema.sql を実行してテーブルを作る。
 * - 学習用の初期ユーザー（demo / password）を 1 件だけ登録する。
 */
final class Database
{
    public static function connect(string $dbPath, string $schemaPath): PDO
    {
        $pdo = new PDO('sqlite:' . $dbPath, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $pdo->exec((string) file_get_contents($schemaPath));

        // 学習用の初期ユーザー。既にいれば何もしない。
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO users (login_id, password_hash) VALUES (?, ?)');
        $stmt->execute(['demo', password_hash('password', PASSWORD_DEFAULT)]);

        return $pdo;
    }
}
