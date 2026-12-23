<?php

// strict_types: 関数の引数の型を厳密にチェックする（例: int を渡すべき所に文字列を渡すとエラー）
declare(strict_types=1);

// このファイルのクラスは App 名前空間に属する（public/api/index.php の自動読み込みと対応）
namespace App;

use PDO;

/**
 * SQLite への PDO 接続を作る（設計書 F-08 の学習用サンプル）。
 *
 * 処理の流れ
 *  1. SQLite のデータベースファイルに接続する（無ければ自動で作られる）
 *  2. エラーを例外として投げる設定にする
 *  3. スキーマ（テーブル定義）を実行し、テーブルが無ければ作る
 *  4. 接続オブジェクトを返す
 */
final class Database
{
    /**
     * @param string $dbPath     SQLite のファイルパス（例: database/reports.sqlite）
     * @param string $schemaPath テーブル定義の SQL ファイルのパス
     * @return PDO 接続済みのオブジェクト
     */
    public static function connect(string $dbPath, string $schemaPath): PDO
    {
        // DSN "sqlite:パス" で SQLite に接続する
        $pdo = new PDO('sqlite:' . $dbPath);
        // 例外でエラーを知らせる（失敗を見落とさないため）
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // 結果を「列名 => 値」の連想配列で受け取る（添字の数字は付かない）
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // テーブルが無ければ作る（CREATE TABLE IF NOT EXISTS なので何度実行しても安全）
        // file_get_contents はファイルの中身を文字列で返す。exec は複数の SQL を実行する。
        $pdo->exec((string) file_get_contents($schemaPath));

        return $pdo;
    }
}
