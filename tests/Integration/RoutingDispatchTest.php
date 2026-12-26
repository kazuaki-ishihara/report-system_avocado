<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Connection;
use App\Routing\Route;
use App\Routing\RouteDispatcher;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * 結合テスト（機能内）：振り分け（RouteDispatcher）と DB 接続（Connection）の組み合わせ
 * 設計：テスト設計（結合・機能内）IT-IN-205、IT-IN-206
 *
 * 方式：
 * - 振り分けは、実際の SQLite（schema.sql から作る一時ファイル）の PDO を渡して呼ぶ。
 * - error_log の出力先は一時ファイルへ切り替え、テストの後に元へ戻す。
 * - 応答の本文に、例外の内容や内部の情報が含まれないことを確認する（R-007）。
 *
 * 製品コード（src/Routing/）はこの工程ではまだ存在しない。そのため、このテストは失敗する（期待どおりの失敗）。
 */
final class RoutingDispatchTest extends TestCase
{
    private const SCHEMA_PATH = __DIR__ . '/../../database/schema.sql';

    private const MSG_INTERNAL_ERROR = '処理を完了できませんでした。時間をおいて再度お試しください。';

    /** @var list<string> テストの後に削除する一時ファイル */
    private array $tempFiles = [];

    private string $logPath = '';

    private string $previousErrorLog = '';

    /**
     * テストの前準備。error_log の出力先を一時ファイルへ切り替える。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->logPath = $this->newTempPath('routing-dispatch-log-');
        $this->previousErrorLog = (string) ini_get('error_log');
        ini_set('error_log', $this->logPath);
    }

    /**
     * テストの後処理。error_log の出力先を元に戻し、一時ファイルを削除する。
     */
    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousErrorLog);

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    /**
     * IT-IN-205：振り分け先が例外を投げても、応答は 500 になり、例外の内容は応答に含まれない。
     * 対応：B-5、P-04（手順 4）、R-007、5.（500）
     * 前提条件：
     *   - 振り分け先 report-register は、`secret-detail-205` を含む例外を投げる。
     *   - PDO は schema.sql から作った一時 DB に接続する。
     *   - error_log の出力先は一時ファイルである。
     * 操作手順：RouteDispatcher::dispatch を、一致する経路（POST /api/reports）と要求で呼ぶ。
     * 期待される結果：
     *   - 例外は呼び出し側へ伝わらない。
     *   - ステータスは 500 である。
     *   - 本文は {"message": "処理を完了できませんでした。時間をおいて再度お試しください。"} である。
     *   - 本文に `secret-detail-205` を含まない。
     *   - error_log に `secret-detail-205` を含む記録がちょうど 1 件ある。
     */
    public function testITIN205_HandlerExceptionBecomes500AndIsLoggedOnce(): void
    {
        $route = new Route('/api/reports', 'POST', 'report-register', '登録できませんでした。時間をおいて再度お試しください。');
        $handler = static function (): array {
            throw new \RuntimeException('secret-detail-205');
        };
        $dispatcher = new RouteDispatcher(['report-register' => $handler]);
        $pdo = $this->openTempDatabase();

        // 手順：例外を投げる振り分け先へ、実際の PDO を渡して振り分けを実行する。
        $response = $dispatcher->dispatch($route, $pdo, ['method' => 'POST', 'body' => [], 'query' => []]);

        // 期待：500、B-5 の本文、応答に例外の内容を含まない、ログに 1 件だけ記録される。
        $this->assertSame(500, $response['status']);
        $this->assertSame(
            ['message' => self::MSG_INTERNAL_ERROR],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertStringNotContainsString('secret-detail-205', $response['body']);

        $log = (string) file_get_contents($this->logPath);
        $this->assertSame(1, substr_count($log, 'secret-detail-205'), 'ログに例外の記録がちょうど 1 件あること');
    }

    /**
     * IT-IN-206：振り分け先が一覧に無い経路は、500 になり、ログに 1 件記録される。
     * 対応：B-5、T-05、F-08、5.（500）
     * 前提条件：
     *   - 振り分け先の一覧は空である。
     *   - 経路は GET /api/session（機能の名前 session）である。
     *   - PDO は schema.sql から作った一時 DB に接続する。
     *   - error_log の出力先は一時ファイルである。
     * 操作手順：RouteDispatcher::dispatch を、経路と要求で呼ぶ。
     * 期待される結果：
     *   - ステータスは 500 である。
     *   - 本文は {"message": "処理を完了できませんでした。時間をおいて再度お試しください。"} である。
     *   - error_log に、経路のパス `/api/session` を含む記録がちょうど 1 件ある。
     *   - 本文に `/api/session` と `session` を含まない。
     */
    public function testITIN206_MissingHandlerBecomes500AndIsLoggedOnce(): void
    {
        $route = new Route('/api/session', 'GET', 'session', 'ログイン状態を確認できませんでした。時間をおいて再度お試しください。');
        $dispatcher = new RouteDispatcher([]);
        $pdo = $this->openTempDatabase();

        // 手順：振り分け先の無い経路で振り分けを実行する。
        $response = $dispatcher->dispatch($route, $pdo, ['method' => 'GET', 'body' => [], 'query' => []]);

        // 期待：500、B-5 の本文、ログに 1 件だけ記録され、本文には経路の情報を含まない。
        $this->assertSame(500, $response['status']);
        $this->assertSame(
            ['message' => self::MSG_INTERNAL_ERROR],
            json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertStringNotContainsString('/api/session', $response['body']);
        $this->assertStringNotContainsString('session', $response['body']);

        $log = (string) file_get_contents($this->logPath);
        $this->assertSame(1, substr_count($log, '/api/session'), 'ログに経路の記録がちょうど 1 件あること');
    }

    // ------------------------------------------------------------------
    // 補助
    // ------------------------------------------------------------------

    /**
     * schema.sql から一時 DB を作り、PDO を返す（Connection::open を使う）。
     */
    private function openTempDatabase(): PDO
    {
        return Connection::open($this->newTempPath('routing-dispatch-db-'), self::SCHEMA_PATH);
    }

    /**
     * 一時ファイルのパスを作り、テストの後に削除する対象へ登録する。
     */
    private function newTempPath(string $prefix): string
    {
        $path = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(6));
        $this->tempFiles[] = $path;

        return $path;
    }
}
