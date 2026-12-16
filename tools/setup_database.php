<?php

declare(strict_types=1);

// データベースファイルのパスを取得する
$databasePath = $config['database_path'] ?? null;

// データベースファイルのパスを検証する
if (
    !is_string($databasePath)
    || $databasePath === ''
    || !str_starts_with($databasePath, DIRECTORY_SEPARATOR)
) {
    return [
        'success' => false,
        'rollback_succeeded' => true,
        'cleanup_succeeded' => true,
    ];
}

// データベースファイルの親ディレクトリを取得する
$databaseDirectory = dirname($databasePath);

// 親ディレクトリの存在と書き込み権限を確認する
if (
    !is_dir($databaseDirectory)
    || !is_writable($databaseDirectory)
) {
    return [
        'success' => false,
        'rollback_succeeded' => true,
        'cleanup_succeeded' => true,
    ];
}

// データベースファイルの新規作成状態
$databaseFileCreated = false;

// SQLiteの一時ファイルのパス
$sidecarPaths = [
    $databasePath . '-journal',
    $databasePath . '-wal',
    $databasePath . '-shm',
];

// 処理開始前の一時ファイルの存在状態を記録する
$sidecarExisted = [];

foreach ($sidecarPaths as $sidecarPath) {
    $sidecarExisted[$sidecarPath] = file_exists($sidecarPath);
}

// PDO接続オブジェクト
$pdo = null;

try {
    // データベースファイルを排他的に新規作成する
    $databaseFile = fopen($databasePath, 'x');

    if ($databaseFile === false) {
        return [
            'success' => false,
            'rollback_succeeded' => true,
            'cleanup_succeeded' => true,
        ];
    }

    $databaseFileCreated = true;

    fclose($databaseFile);

    // SQLiteに接続する
    $pdo = new PDO('sqlite:' . $databasePath);

    // PDOのエラー発生時は例外を送出する
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // テーブルとインデックスの作成をトランザクションで実行する
    $pdo->beginTransaction();

    // reportsテーブルを作成する
    $pdo->exec(
        "CREATE TABLE reports (
            id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            project_name TEXT NOT NULL,
            work_status TEXT NOT NULL,
            issues TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )",
    );

    // created_atのインデックスを作成する
    $pdo->exec(
        "CREATE INDEX idx_reports_created_at
        ON reports (created_at)",
    );

    // トランザクションを確定する
    $pdo->commit();

    // PDO接続を終了する
    $pdo = null;

    return [
        'success' => true,
        'rollback_succeeded' => true,
        'cleanup_succeeded' => true,
    ];
} catch (Throwable $exception) {

    // ロールバックの成功状態
    $rollbackSucceeded = true;

    // トランザクションが開始されている場合はロールバックする
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (Throwable $rollbackException) {
            $rollbackSucceeded = false;
        }
    }

    // PDO接続を終了する
    $pdo = null;

    // 後始末の成功状態
    $cleanupSucceeded = true;

    // 今回の処理で作成されたSQLiteの一時ファイルを削除する
    foreach ($sidecarPaths as $sidecarPath) {
        if (
            !$sidecarExisted[$sidecarPath]
            && file_exists($sidecarPath)
        ) {
            if (!@unlink($sidecarPath)) {
                $cleanupSucceeded = false;
            }
        }
    }

    // 今回の処理で新規作成したデータベースファイルを削除する
    if ($databaseFileCreated && file_exists($databasePath)) {
        if (!@unlink($databasePath)) {
            $cleanupSucceeded = false;
        }
    }

    return [
        'success' => false,
        'rollback_succeeded' => $rollbackSucceeded,
        'cleanup_succeeded' => $cleanupSucceeded,
    ];
}
