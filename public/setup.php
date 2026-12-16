<?php

// 設定ファイルを読み込む
$config = require __DIR__ . '/config_loader.php';

// 実行環境を確認する
if (
    !is_array($config)
    || !isset($config['environment'])
    || !is_string($config['environment'])
    || !in_array($config['environment'], ['local', 'production'], true)
) {
    http_response_code(500);
    exit('実行環境の設定が正しくありません。');
}

// 初期設定用トークンの設定ファイルを読み込む
$setupConfigPath = PRIVATE_ROOT . '/private/setup_config.php';

if (!is_file($setupConfigPath)) {
    http_response_code(500);
    exit('初期設定用の設定ファイルが見つかりません。');
}

$setupConfig = require $setupConfigPath;

// 初期設定用トークンの形式を確認する
if (
    !is_array($setupConfig)
    || !isset($setupConfig['setup_token'])
    || !is_string($setupConfig['setup_token'])
    || $setupConfig['setup_token'] === ''
) {
    http_response_code(500);
    exit('初期設定用の設定が正しくありません。');
}

// セッションを開始する
session_start();

// CSRFトークンを生成する
if (!isset($_SESSION['setup_csrf_token'])) {
    $_SESSION['setup_csrf_token'] = bin2hex(random_bytes(32));
}

// 初期設定の実行結果
$message = '';

// POSTの場合
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $inputToken = $_POST['setup_token'] ?? '';

    // CSRFトークンを検証する
    if (
        !is_string($csrfToken)
        || !hash_equals($_SESSION['setup_csrf_token'], $csrfToken)
    ) {
        http_response_code(400);
        $message = '不正なリクエストです。';
    } elseif (
        !is_string($inputToken)
        || !hash_equals($setupConfig['setup_token'], $inputToken)
    ) {
        http_response_code(403);
        $message = '初期設定用トークンが正しくありません。';
    } else {
        // セッションIDを再生成する
        session_regenerate_id(true);

        try {
            // データベース初期設定処理を実行する
            $result = require PRIVATE_ROOT . '/tools/setup_database.php';

            if (
                is_array($result)
                && ($result['success'] ?? false) === true
            ) {
                // 本番環境の場合は初期設定用ファイルを削除する
                if ($config['environment'] === 'production') {
                    $deleteTargets = [
                        $setupConfigPath,
                        PRIVATE_ROOT . '/tools/setup_database.php',
                        __FILE__,
                    ];

                    $failedFiles = [];

                    foreach ($deleteTargets as $filePath) {
                        if (!is_file($filePath) || !@unlink($filePath)) {
                            $failedFiles[] = $filePath;
                        }
                    }

                    if ($failedFiles !== []) {
                        // 削除に失敗したファイルをエラーログに記録する
                        error_log(
                            '初期設定用ファイルの削除に失敗しました: '
                            . implode(', ', $failedFiles),
                        );

                        http_response_code(500);
                        $message = '初期設定は完了しましたが、初期設定用ファイルの削除に失敗しました。';
                    } else {
                        $message = '初期設定が正常に完了しました。';
                    }
                } else {
                    $message = '初期設定が正常に完了しました。';
                }
            } else {
                http_response_code(500);
                $message = '初期設定に失敗しました。設定内容を確認してください。';
            }
        } catch (Throwable $exception) {
            // 内部エラーの詳細はブラウザーに表示しない
            http_response_code(500);
            $message = '初期設定に失敗しました。設定内容を確認してください。';
        }
    }

    // 使用済みCSRFトークンを更新する
    $_SESSION['setup_csrf_token'] = bin2hex(random_bytes(32));
}

// HTML出力
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>初期設定</title>
</head>
<body>
    <h1>システム初期設定</h1>

    <?php if ($message !== ''): ?>
        <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <form method="post">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['setup_csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
        >

        <label for="setup_token">初期設定用トークン</label>
        <input
            type="password"
            id="setup_token"
            name="setup_token"
            required
            autocomplete="off"
        >

        <button type="submit">初期設定を実行</button>
    </form>
</body>
</html>
