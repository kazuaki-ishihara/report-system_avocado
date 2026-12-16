<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

/**
 * SQLiteデータベースへの接続を管理するクラス
 */
final class Connection
{
    /**
     * データベースファイルのパス
     */
    private string $databasePath;

    /**
     * PDO生成処理を差し替えるためのファクトリー
     *
     * 単体テストでPDOの生成処理を制御するために使用する。
     */
    private mixed $pdoFactory;

    /**
     * 接続情報を保持する。
     *
     * この段階ではパスの検証やPDOの生成は行わない。
     *
     * @param string $databasePath データベースファイルの絶対パス
     * @param callable|null $pdoFactory PDO生成処理（テスト用）
     */
    public function __construct(
        string $databasePath,
        ?callable $pdoFactory = null,
    ) {
        $this->databasePath = $databasePath;
        $this->pdoFactory = $pdoFactory;
    }

    /**
     * データベースに接続する。
     *
     * @return PDO 接続済みのPDOインスタンス
     */
    public function connect(): PDO
    {
        // 接続処理の前にデータベースファイルのパスを検証する。
        $this->validatePath();

        // SQLite用のDSNを生成する。
        $dsn = 'sqlite:' . $this->databasePath;

        // PDOのエラーを例外として扱う。
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ];

        // テスト用ファクトリーが指定されている場合は、そちらでPDOを生成する。
        if ($this->pdoFactory !== null) {
            $pdo = ($this->pdoFactory)(
                $dsn,
                null,
                null,
                $options
            );
        } else {
            // 通常はPDOを直接生成する。
            $pdo = new PDO($dsn, null, null, $options);
        }

        // SQLiteのロック待機時間を500ミリ秒に設定する。
        $pdo->exec('PRAGMA busy_timeout = 500');

        return $pdo;
    }

    /**
     * データベースファイルのパスを検証する。
     *
     * 現段階ではUT-CON-001の対象となる以下の条件を検証する。
     * ・空文字ではないこと
     * ・絶対パスであること
     * ・シンボリックリンクを含まないこと
     *
     * @throws RuntimeException パスが不正な場合
     */
    private function validatePath(): void
    {
        // 空文字または空白文字だけのパスを拒否する。
        if (trim($this->databasePath) === '') {
            throw new RuntimeException(
                'データベースファイルのパスが指定されていません。',
            );
        }

        // Linux環境では、絶対パスは / から始まる。
        if ($this->databasePath[0] !== '/') {
            throw new RuntimeException(
                'データベースファイルには絶対パスを指定してください。',
            );
        }

        // パスの各構成要素についてシンボリックリンクの有無を確認する。
        $currentPath = '';

        foreach (explode('/', $this->databasePath) as $component) {
            if ($component === '') {
                continue;
            }

            $currentPath .= '/' . $component;

            if (is_link($currentPath)) {
                throw new RuntimeException(
                    'シンボリックリンクはデータベースファイルのパスに指定できません。',
                );
            }
        }

        // データベースファイルが存在しない場合は接続を中止する。
        if (!file_exists($this->databasePath)) {
            throw new RuntimeException(
                'データベースファイルが存在しません。',
            );
        }

        // データベースファイルが通常ファイルであることを確認する。
        if (!is_file($this->databasePath)) {
            throw new RuntimeException(
                'データベースファイルには通常ファイルを指定してください。',
            );
        }

        // データベースファイルに読み取り権限があることを確認する。
        if (!is_readable($this->databasePath)) {
            throw new RuntimeException(
                'データベースファイルに読み取り権限がありません。',
            );
        }

        // データベースファイルに書き込み権限があることを確認する。
        if (!is_writable($this->databasePath)) {
            throw new RuntimeException(
                'データベースファイルに書き込み権限がありません。',
            );
        }

        // データベースファイルの親ディレクトリに書き込み権限があることを確認する。
        $parentDirectory = dirname($this->databasePath);

        if (!is_writable($parentDirectory)) {
            throw new RuntimeException(
                'データベースファイルの親ディレクトリに書き込み権限がありません。',
            );
        }

        // データベースファイルのパスを正規化する。
        $realPath = realpath($this->databasePath);

        if ($realPath === false) {
            throw new RuntimeException(
                'データベースファイルのパスを正規化できません。',
            );
        }

        $this->databasePath = $realPath;
    }
}
