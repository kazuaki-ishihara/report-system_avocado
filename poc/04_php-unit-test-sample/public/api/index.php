<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

// API の入口（設計書 F-01 の学習用サンプル）。
// Web サーバーはすべてのリクエストをこのファイルに渡す（public/api/ 以下が公開されている）。
// 例: GET  /api/index.php/reports?page=1
//     POST /api/index.php/reports  （JSON の本文）
// 「/reports」の部分は PATH_INFO として取り出され、経路の判定に使われる。

// 自動読み込みの登録: クラス名が分からないとき、この関数が呼ばれてファイルを読み込む
// PSR-4 風の規則: App\Foo は src/Foo.php に対応する
spl_autoload_register(function (string $class): void {
    // App\ で始まらないクラス（PHP 本体のクラスなど）は関与しない
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    // 「App\」の後ろの部分（例: ReportService）を使い、src/ReportService.php のパスを作る
    // dirname(__DIR__, 2) は public/api から 2 つ上（プロジェクトのルート）
    $file = dirname(__DIR__, 2) . '/src/' . substr($class, 4) . '.php';
    // ファイルがあれば読み込む（無ければ何もしない）
    if (is_file($file)) {
        require $file;
    }
});

// 以下で使うクラスを短い名前で書けるようにする（use 文）
use App\Database;
use App\ReportController;
use App\ReportRepository;

// プロジェクトのルートのパス（database/ や src/ を探すため）
$root = dirname(__DIR__, 2);
// データベースに接続する（無ければ作り、テーブルも無ければ作る）
$pdo = Database::connect($root . '/database/reports.sqlite', $root . '/database/schema.sql');

// 部品を組み立てる: 保存先（Repository）を作り、それを使う Controller を作る
$controller = new ReportController(new ReportRepository($pdo));

// リクエストの情報を取り出す
// PATH_INFO: 「/reports」などの経路（無ければ "/"）
$path = $_SERVER['PATH_INFO'] ?? '/';
// ?page= の値（無ければ null）。isset で存在と null でないかを確かめる
$page = isset($_GET['page']) ? (string) $_GET['page'] : null;
// POST の本文（JSON）を読む。php://input は生のリクエスト本文を指す
$body = (string) file_get_contents('php://input');

// 取り出した情報を Controller に渡し、処理と応答を任せる
$controller->handle($_SERVER['REQUEST_METHOD'], $path, $body, $page);
