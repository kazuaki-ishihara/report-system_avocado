<?php

declare(strict_types=1);

// API の入口（F-01）。
// 要求のパスとメソッドから経路を決め（F-04、F-05）、DB に接続してから振り分け先の機能を呼び（F-08）、応答（F-09）を送信する。
// 対応する経路は RouteTable::registered() の一覧に従う（G-01）。
// 対応しない経路は 404、メソッドは 405 を JSON で返す（G-08）。

use App\Database\Connection;
use App\Report\ReportController;
use App\Report\ReportRepository;
use App\Report\ReportService;
use App\Report\ReportValidator;
use App\Routing\Route;
use App\Routing\RouteDispatcher;
use App\Routing\RouteErrorResponse;
use App\Routing\RouteOutcome;
use App\Routing\RequestPath;
use App\Routing\RouteResolver;
use App\Routing\RouteTable;
use App\Session\SessionController;
use App\Session\SessionCookie;
use App\Session\SessionRepository;
use App\Session\SessionService;
use App\Session\SessionToken;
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

// 経路（パス）と HTTP メソッドを取り出す（P-01）。
// REQUEST_URI にはクエリ文字列（?page=2 など）が含まれるため、パス部分だけを取り出す。
$path = RequestPath::fromUri($_SERVER['REQUEST_URI'] ?? '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// 経路を判定する（P-02）。
$result = (new RouteResolver())->resolve(RouteTable::registered(), $path, $method);

// 経路が無い、またはメソッドが対応しない場合は、DB に接続せず 404、405 を返して終了する（R-006）。
if ($result->outcome() === RouteOutcome::NotFound) {
    $sendResponse(RouteErrorResponse::notFound());
    exit;
}
if ($result->outcome() === RouteOutcome::MethodNotAllowed) {
    $sendResponse(RouteErrorResponse::methodNotAllowed());
    exit;
}

$route = $result->route();
if (!$route instanceof Route) {
    // 経路が決まったのに経路の情報が無いのは、想定外のため 500 とする（B-5）。
    error_log('[index.php] 経路が決まりましたが、経路の情報がありません。');
    $sendResponse(RouteErrorResponse::unhandledFailure());
    exit;
}

// DB に 1 回だけ接続する（P-03）。
// 失敗したときは、内容を error_log に残し、経路ごとの文言で 500 を返す（P-05）。
try {
    $pdo = Connection::open($databasePath, $schemaPath);
} catch (Throwable $e) {
    error_log('[index.php] DB 接続に失敗しました: ' . $databasePath . ' ' . $e::class . ': ' . $e->getMessage());
    $sendResponse(RouteErrorResponse::databaseFailed($route));
    exit;
}

$clock = new JstClock();

// 振り分け先の機能ごとの呼び出し関数（T-03、T-04）。
// 各呼び出し関数は、DB 接続と要求（$request）を受け取り、機能の部品を組み立てて応答を返す。
$handlers = [
    'report-register' => static function (PDO $pdo, Route $route, array $request) use ($clock): array {
        $repository = new ReportRepository($pdo);
        $service = new ReportService($repository, new ReportValidator(), $clock);
        $controller = new ReportController($service, $repository, $clock);

        if ($request['method'] === 'POST') {
            return $controller->post($request['body']);
        }

        // GET：ページ番号は ?page= から取る（省略可）。文字列でない場合は null として扱う。
        $page = $request['query']['page'] ?? null;
        return $controller->list(is_string($page) ? $page : null);
    },
    'session' => static function (PDO $pdo, Route $route, array $request) use ($clock): array {
        $service = new SessionService(new SessionRepository($pdo), new SessionToken(), $clock);
        $cookie = new SessionCookie();
        $controller = new SessionController($service, $cookie, new JsonResponse());
        $cookieValue = $cookie->readValue($request['cookies']);

        if ($route->path() === '/api/session/logout') {
            return $controller->logout($cookieValue, $request['csrf']);
        }
        return $controller->state($cookieValue);
    },
];

// 要求の内容を作る（G-1）。
// body は POST のときだけ、query は GET のときだけ使う。cookies と csrf は全経路で渡す。
$decoded = $method === 'POST'
    ? json_decode((string) file_get_contents('php://input'), true)
    : null;

$request = [
    'method' => $method,
    'body' => is_array($decoded) ? $decoded : [],
    'query' => $method === 'GET' ? $_GET : [],
    'cookies' => $_COOKIE,
    'csrf' => is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : null,
];

// 振り分けて応答を送信する（P-04）。
$sendResponse((new RouteDispatcher($handlers))->dispatch($route, $pdo, $request));
