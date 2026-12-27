<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Routing\Route;
use App\Routing\RouteDispatcher;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：振り分け（F-08）
 * 設計：テスト設計 単体（UT-ROUTING-014〜UT-ROUTING-016）
 *
 * PDO は問い合わせを行わないテストダブル、振り分け先は呼び出された引数を記録するテストダブルで置き換える。
 */
final class RouteDispatcherTest extends TestCase
{
    private string $logPath = '';

    private string $previousErrorLog = '';

    /**
     * テストの前準備。error_log の出力先を一時ファイルへ切り替え、
     * 500 応答のログ記録を検査できるようにする。切り替え前の値は $previousErrorLog に保存する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $tmp = tempnam(sys_get_temp_dir(), 'route-log-');
        $this->assertNotFalse($tmp);
        $this->logPath = $tmp;
        $this->previousErrorLog = (string) ini_get('error_log');
        ini_set('error_log', $this->logPath);
    }

    /**
     * テストの後処理。error_log の出力先を元に戻し、一時ファイルを削除する。
     */
    protected function tearDown(): void
    {
        // 元の出力先へ戻し、他のテストへ影響させない。
        ini_set('error_log', $this->previousErrorLog);
        if ($this->logPath !== '' && file_exists($this->logPath)) {
            unlink($this->logPath);
        }

        parent::tearDown();
    }

    /**
     * UT-ROUTING-014：一致した経路の振り分け先の結果を返す。
     * 対応：F-08、P-04（手順 3〜4）、T-03
     *
     * 前提条件：
     *   - 振り分け先 report-register は、引数を記録し、本文 {"message": "ok"}、ステータス 200 を返すテストダブルとする。
     *   - PDO は問い合わせを行わないテストダブルとする。
     *   - 経路は `/api/reports`、`POST`、`report-register` とする。
     * 操作手順：RouteDispatcher::dispatch を、経路、PDO、要求（method `POST`、body `{"title": "t"}`、query 空）で呼ぶ。
     * 期待される結果：
     *   - 振り分け先が 1 回呼ばれ、引数は PDO、経路、要求の内容である。
     *   - 戻り値は振り分け先が返した配列と同じである。
     *   - PDO への問い合わせは行われていない。
     */
    public function testUT214_一致した経路の振り分け先の結果を返す(): void
    {
        $route = new Route('/api/reports', 'POST', 'report-register', '登録できませんでした。');
        $request = ['method' => 'POST', 'body' => ['title' => 't'], 'query' => []];

        // テストダブル：PDO は問い合わせ系のメソッドが呼ばれないことを確認する（呼ばれたら失敗）。
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method('query');
        $pdo->expects($this->never())->method('prepare');
        $pdo->expects($this->never())->method('exec');

        // テストダブル：振り分け先は呼び出された引数を $calls に記録し、固定の応答を返す。
        $calls = [];
        $handlerResponse = [
            'status' => 200,
            'headers' => ['Content-Type' => 'application/json; charset=UTF-8'],
            'body' => '{"message": "ok"}',
        ];
        $handler = function (PDO $receivedPdo, Route $receivedRoute, array $receivedRequest) use (&$calls, $handlerResponse): array {
            $calls[] = [$receivedPdo, $receivedRoute, $receivedRequest];

            return $handlerResponse;
        };

        $dispatcher = new RouteDispatcher(['report-register' => $handler]);

        // 手順：一致した経路で振り分けを実行する。
        $result = $dispatcher->dispatch($route, $pdo, $request);

        // 期待：振り分け先が 1 回だけ呼ばれ、引数と戻り値が期待どおりである。
        $this->assertCount(1, $calls);
        $this->assertSame($pdo, $calls[0][0]);
        $this->assertSame($route, $calls[0][1]);
        $this->assertSame($request, $calls[0][2]);
        $this->assertSame($handlerResponse, $result);
    }

    /**
     * UT-ROUTING-015：振り分け先が無い経路は 500 を返し、ログに残す。
     * 対応：F-08、T-05、B-5
     *
     * 前提条件：
     *   - 振り分け先の一覧は空とする。
     *   - 経路は session の Route とする。
     *   - error_log の出力先はテスト用の一時ファイルとする（tearDown で元に戻す）。
     * 操作手順：RouteDispatcher::dispatch を呼ぶ。
     * 期待される結果：
     *   - ステータスは 500 である。
     *   - 本文は {"message": "処理を完了できませんでした。時間をおいて再度お試しください。"} である。
     *   - 一時ファイルに、経路のパスと機能の名前を含む記録がある。
     *   - 応答の本文に、経路のパスや機能の名前を含まない。
     */
    public function testUT215_振り分け先が無い場合は500を返しログに残す(): void
    {
        $route = new Route('/api/session', 'GET', 'session', 'ログイン状態を確認できませんでした。時間をおいて再度お試しください。');

        $dispatcher = new RouteDispatcher([]);

        // 手順：振り分け先の無い経路で振り分けを実行する。
        $response = $dispatcher->dispatch($route, $this->createMock(PDO::class), ['method' => 'GET', 'body' => [], 'query' => []]);

        // 期待：500 と B-5 の本文が返り、ログには経路の情報が残る。応答本文には経路の情報を含まない。
        $this->assertSame(500, $response['status']);
        $this->assertSame(
            ['message' => '処理を完了できませんでした。時間をおいて再度お試しください。'],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );

        $log = (string) file_get_contents($this->logPath);
        $this->assertStringContainsString('/api/session', $log);
        $this->assertStringContainsString('session', $log);

        $this->assertStringNotContainsString('/api/session', $response['body']);
        $this->assertStringNotContainsString('session', $response['body']);
    }

    /**
     * UT-ROUTING-016：振り分け先の例外を捕捉し、応答に含めない。
     * 対応：F-08、P-04、B-5、R-007
     *
     * 前提条件：
     *   - 振り分け先 report-register は、例外（メッセージ `secret-detail`）を投げるテストダブルとする。
     *   - error_log の出力先はテスト用の一時ファイルとする（tearDown で元に戻す）。
     * 操作手順：RouteDispatcher::dispatch を呼ぶ。
     * 期待される結果：
     *   - 例外は呼び出し側へ伝わらない。
     *   - ステータスは 500、本文は B-5 の文言である。
     *   - 応答の本文に `secret-detail` を含まない。
     *   - 一時ファイルに、例外のメッセージを含む記録がある。
     */
    public function testUT216_振り分け先の例外を捕捉し応答に含めない(): void
    {
        $route = new Route('/api/reports', 'POST', 'report-register', '登録できませんでした。時間をおいて再度お試しください。');

        // テストダブル：振り分け先は必ず例外を投げる。
        $handler = static function (): array {
            throw new \RuntimeException('secret-detail');
        };

        $dispatcher = new RouteDispatcher(['report-register' => $handler]);

        // 手順：例外を投げる振り分け先へ振り分けを実行する（例外が外へ出なければ成功）。
        $response = $dispatcher->dispatch($route, $this->createMock(PDO::class), ['method' => 'POST', 'body' => [], 'query' => []]);

        // 期待：500 と B-5 の本文が返り、応答本文に例外のメッセージを含まない。ログには残る。
        $this->assertSame(500, $response['status']);
        $this->assertSame(
            ['message' => '処理を完了できませんでした。時間をおいて再度お試しください。'],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertStringNotContainsString('secret-detail', $response['body']);

        $log = (string) file_get_contents($this->logPath);
        $this->assertStringContainsString('secret-detail', $log);
    }
}
