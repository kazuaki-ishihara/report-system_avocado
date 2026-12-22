<?php

declare(strict_types=1);

// API の入口（F-01）。
// 要求の経路と HTTP メソッドを見て、F-02 の処理を呼び、応答（F-09）を送信する。
// 対応する経路：POST /api/reports（登録）、GET /api/reports?page=（一覧）（G-01）。
// 対応しない経路は 404、メソッドは 405 を JSON で返す（G-08）。

use App\Database\Connection;
use App\Report\ReportController;
use App\Report\ReportRepository;
use App\Report\ReportService;
use App\Report\ReportValidator;
use App\Support\JsonResponse;
use App\Support\JstClock;

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';

// 保存先の DB ファイルと、テーブル定義（仮案）。
// 環境変数 REPORT_DB_PATH があればそれを使う（結合テストで DB を差し替えるため。仮案）。
// getenv は、変数が無いとき false を返すので、文字列かつ空でないことを確認してから使う。
$envDatabasePath = getenv('REPORT_DB_PATH');
$databasePath = is_string($envDatabasePath) && $envDatabasePath !== ''
    ? $envDatabasePath
    : $projectRoot . '/database/reports.sqlite';
$schemaPath = $projectRoot . '/database/schema.sql';

// 応答を送信する。F-09 が作った status、headers、body をそのまま使う。
$sendResponse = static function (array $response): void {
    http_response_code($response['status']);
    foreach ($response['headers'] as $name => $value) {
        header($name . ': ' . $value);
    }
    echo $response['body'];
};

// 経路（パス）と HTTP メソッドを取り出す。
// REQUEST_URI にはクエリ文字列（?page=2 など）が含まれるため、parse_url でパス部分だけを取り出す。
// 取り出せない場合は '/' とみなし、後続の判定で 404 になる。
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// 経路が /api/reports 以外なら 404 を返して終了する。
// exit は、以降の処理（DB 接続など）を行わないために書く。
if ($path !== '/api/reports') {
    $sendResponse(JsonResponse::render(404, ['message' => '見つかりません。']));
    exit;
}

// POST と GET 以外のメソッドは 405 を返して終了する。
if ($method !== 'POST' && $method !== 'GET') {
    $sendResponse(JsonResponse::render(405, ['message' => '許可されていないメソッドです。']));
    exit;
}

// DB に接続する（テーブルが無ければ schema.sql で作成する。F-08）。
// 失敗したときの利用者向けメッセージは、要求の種類で変える（K-10）。
// 例外の内容は利用者に見せず、error_log にだけ残す（G-08）。
try {
    $pdo = Connection::open($databasePath, $schemaPath);
} catch (Throwable $e) {
    error_log('[index.php] ' . $e::class . ': ' . $e->getMessage());
    $message = $method === 'POST'
        ? '登録できませんでした。時間をおいて再度お試しください。'
        : '一覧を表示できませんでした。時間をおいて再度お試しください。';
    $sendResponse(JsonResponse::render(500, ['message' => $message]));
    exit;
}

// 依存するオブジェクトを組み立てる（手動の依存性の注入）。
// 下の層（Repository）から順に作り、上の層（Controller）へ渡す。
$clock = new JstClock();
$repository = new ReportRepository($pdo);
$service = new ReportService($repository, new ReportValidator(), $clock);
$controller = new ReportController($service, $repository, $clock);

if ($method === 'POST') {
    // 要求の本文は JSON として読む。
    // 読めない、または配列でない場合は空の配列とし、入力の誤り（422）として扱う。
    // php://input は、POST の本文を読むための入力ストリーム。
    $decoded = json_decode((string) file_get_contents('php://input'), true);
    $body = is_array($decoded) ? $decoded : [];

    $sendResponse($controller->post($body));
    exit;
}

// GET：ページ番号は ?page= から取る（省略可）。
// 文字列でない場合（配列で送られた場合など）は null として F-02 に渡す。ページの扱いは F-02 に従う。
$page = $_GET['page'] ?? null;
$sendResponse($controller->list(is_string($page) ? $page : null));
