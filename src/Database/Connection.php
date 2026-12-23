<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

/**
 * SQLite への PDO 接続を作成する（F-08）。
 *
 * - DB ファイルは PDO（SQLite）の既定の動作で、存在しなければ作成される。
 * - 接続後に database/schema.sql を実行し、テーブルが存在しなければ作成する（G-06）。
 * - ロック競合時の待機は 5000 ミリ秒とする（G-05、仮案）。
 */
final class Connection
{
    // ロック競合時に SQLite が待機する時間（ミリ秒）。G-05 の仮案。
    private const BUSY_TIMEOUT_MS = 5000;

    /**
     * SQLite の DB に接続し、テーブルが無ければ作成した PDO を返す。
     *
     * @param string $databasePath DB ファイルのパス。ファイルが無ければ PDO が作成する。
     *                             親フォルダは作成しない（無い場合は接続に失敗する）。
     * @param string $schemaPath   テーブル定義 SQL（database/schema.sql）のパス。
     *
     * @return PDO 接続済みの PDO。エラーは例外として投げられる。
     *
     * @throws RuntimeException スキーマファイルを読み込めない場合。
     * @throws \PDOException    DB への接続、または schema.sql の実行に失敗した場合。
     */
    public static function open(string $databasePath, string $schemaPath): PDO
    {
        // DB ファイルの作成を含めて接続する。SQLite の DSN を使い、
        // 失敗時は例外を投げる（ERRMODE_EXCEPTION）。
        // 取得結果は連想配列にする（FETCH_ASSOC）。
        $pdo = new PDO('sqlite:' . $databasePath, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        // PDO には busy_timeout の専用オプションが無いため、PRAGMA で設定する。
        // 他の接続が書き込み中の場合、この時間までは待機してから失敗する。
        $pdo->exec('PRAGMA busy_timeout = ' . self::BUSY_TIMEOUT_MS);

        // テーブル定義を読み込む。CREATE TABLE IF NOT EXISTS のため、
        // 既にテーブルがあっても何もしない（G-06）。
        $schema = file_get_contents($schemaPath);
        if ($schema === false) {
            throw new RuntimeException('スキーマファイルを読み込めません。');
        }
        $pdo->exec($schema);

        return $pdo;
    }
}
