<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * 結合テスト（機能内）：経路の入口（public/api/index.php、RouteResolver、RouteTable、RequestPath、RouteErrorResponse）
 * 設計：テスト設計（結合・機能内）IT-IN-201〜IT-IN-204、IT-IN-207
 *
 * 方式：
 * - 組み込みサーバー（php -S）で public/ を起動し、HTTP で要求を送る。
 * - 環境変数 REPORT_DB_PATH には、開けないパス（存在しないディレクトリ配下）を指定する。
 *   404 と 405 は DB を使わないため、DB に接続していれば error_log に記録が残る。
 * - 接続の有無は、サーバーの error_log（stderr の出力先）に DB のパスが含まれるかで判断する。
 * - 振り分け先（report-register、session）の製品コードは使わない。
 * - テストの後、起動したサーバーのプロセスだけを停止する。
 *
 * 製品コード（src/Routing/ と public/api/index.php の変更）は、この工程ではまだ存在しない。
 * そのため、このテストは失敗する（期待どおりの失敗）。
 */
final class RoutingEntryTest extends TestCase
{
    private const DB_ENV_NAME = 'REPORT_DB_PATH';

    private const MSG_NOT_FOUND = '見つかりません。';
    private const MSG_METHOD_NOT_ALLOWED = '許可されていないメソッドです。';
    private const CONTENT_TYPE_JSON = 'application/json; charset=UTF-8';

    /** @var resource|null 組み込みサーバーのプロセス（proc_open の戻り値） */
    private $server = null;

    /** 組み込みサーバーの接続先ポート（startServer() で設定し、send() で使う） */
    private int $port = 0;

    /** 組み込みサーバーに渡した DB のパス（ログに含まれるかで接続の有無を判断する） */
    private string $dbPath = '';

    /** サーバーの error_log（stderr）の出力先 */
    private string $logPath = '';

    /**
     * 各テストの後始末。起動したサーバーだけを止め、ログを消す。
     */
    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        $this->server = null;

        if ($this->logPath !== '' && is_file($this->logPath)) {
            @unlink($this->logPath);
        }
        $this->logPath = '';
    }

    /**
     * IT-IN-201：未定義のパスは 404 で、DB に接続しない。
     * 種別：回帰テスト。現在の入口（public/api/index.php）がすでに満たすため、先に失敗することはない。
     * 対応：R-003、R-006、P-02（手順 2）、R-007、5.（404）
     * 前提条件：REPORT_DB_PATH に、開けないパス（存在しないディレクトリ配下）を指定する。
     * 操作手順：GET /api/unknown を送る。
     * 期待される結果：
     * - ステータスは 404 である。
     * - Content-Type は application/json; charset=UTF-8 である。
     * - 本文は {"message": "見つかりません。"} である。
     * - error_log に、DB のパスを含む接続の失敗の記録がない。
     */
    public function testITIN201_UnknownPathReturns404WithoutDatabase(): void
    {
        $this->startServer($this->unopenableDbPath());

        [$status, $body, $headers] = $this->send('GET', '/api/unknown');

        $this->assertSame(404, $status);
        $this->assertSame(self::CONTENT_TYPE_JSON, $this->contentType($headers));
        $this->assertSame(['message' => self::MSG_NOT_FOUND], json_decode($body, true, 512, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($this->dbPath, $this->serverLog());
    }

    /**
     * IT-IN-202：パスは一致するがメソッドが違う場合は 405 で、DB に接続しない。
     * 対応：R-004、R-006、P-02（手順 3）、R-007、5.（405）
     * 前提条件：IT-IN-201 と同じく、開けないパスを REPORT_DB_PATH に指定する。
     * 操作手順：POST /api/session を送る（経路の一覧には GET /api/session がある）。
     * 期待される結果：
     * - ステータスは 405 である。
     * - Content-Type は application/json; charset=UTF-8 である。
     * - 本文は {"message": "許可されていないメソッドです。"} である。
     * - error_log に、DB のパスを含む接続の失敗の記録がない。
     */
    public function testITIN202_WrongMethodReturns405WithoutDatabase(): void
    {
        $this->startServer($this->unopenableDbPath());

        [$status, $body, $headers] = $this->send('POST', '/api/session');

        $this->assertSame(405, $status);
        $this->assertSame(self::CONTENT_TYPE_JSON, $this->contentType($headers));
        $this->assertSame(['message' => self::MSG_METHOD_NOT_ALLOWED], json_decode($body, true, 512, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($this->dbPath, $this->serverLog());
    }

    /**
     * IT-IN-203：末尾スラッシュと大文字小文字は区別する（B-1）。
     * 種別：回帰テスト。現在の入口が完全一致で判定するため、先に失敗することはない。
     *       経路の一覧（RouteTable）を入れた後も、この期待結果を保つことを確認する。
     * 対応：B-1、P-02（手順 1〜2）、R-002、R-003
     * 前提条件：IT-IN-201 と同じく、開けないパスを REPORT_DB_PATH に指定する。
     * 操作手順：次の 2 件を順に送る。
     *   1. GET /api/session/
     *   2. GET /api/Session
     * 期待される結果：
     * - どちらも 404 を返し、本文は {"message": "見つかりません。"} である。
     * - どちらも error_log に、DB のパスを含む接続の失敗の記録がない。
     */
    public function testITIN203_TrailingSlashAndCaseAreNotMatched(): void
    {
        $this->startServer($this->unopenableDbPath());

        foreach (['/api/session/', '/api/Session'] as $path) {
            [$status, $body] = $this->send('GET', $path);

            $this->assertSame(404, $status, $path . ' は経路の一覧に無いため 404 である');
            $this->assertSame(['message' => self::MSG_NOT_FOUND], json_decode($body, true, 512, JSON_THROW_ON_ERROR));
        }
        $this->assertStringNotContainsString($this->dbPath, $this->serverLog());
    }

    /**
     * IT-IN-204：クエリ文字列は経路の判定に使わない。
     * 対応：P-01（手順 1）、R-002、3.7（F-07）
     * 前提条件：IT-IN-201 と同じく、開けないパスを REPORT_DB_PATH に指定する。
     * 操作手順：次の 2 件を順に送る。
     *   1. GET /api/unknown?x=1
     *   2. POST /api/session?x=1
     * 期待される結果：
     * - 1 は 404 を返す（クエリ文字列を除いたパス /api/unknown で判定する）。
     * - 2 は 405 を返す（クエリ文字列を除いたパス /api/session で判定し、メソッドが一致しないため）。
     * - どちらも error_log に、DB のパスを含む接続の失敗の記録がない。
     */
    public function testITIN204_QueryStringIsIgnoredForRouting(): void
    {
        $this->startServer($this->unopenableDbPath());

        [$unknownStatus] = $this->send('GET', '/api/unknown?x=1');
        [$methodStatus] = $this->send('POST', '/api/session?x=1');

        $this->assertSame(404, $unknownStatus);
        $this->assertSame(405, $methodStatus);
        $this->assertStringNotContainsString($this->dbPath, $this->serverLog());
    }

    /**
     * IT-IN-207：同じ要求を繰り返しても、応答は変わらない。
     * 対応：R-002、R-003、R-004、P-02
     * 前提条件：IT-IN-201 と同じく、開けないパスを REPORT_DB_PATH に指定する（404 と 405 は DB を使わないため）。
     * 操作手順：GET /api/unknown と POST /api/session を、それぞれ 2 回ずつ送る。
     * 期待される結果：
     * - 同じ要求の 2 回の応答は、ステータスと本文が一致する。
     * - 前の要求の応答が、後の要求の応答に影響しない（GET の 404 の後に POST の 405 が正しく返る）。
     */
    public function testITIN207_SameRequestGivesSameResponse(): void
    {
        $this->startServer($this->unopenableDbPath());

        [$firstNotFound] = $this->send('GET', '/api/unknown');
        [$firstMethod] = $this->send('POST', '/api/session');
        [$secondNotFound] = $this->send('GET', '/api/unknown');
        [$secondMethod] = $this->send('POST', '/api/session');

        $this->assertSame([404, 405, 404, 405], [$firstNotFound, $firstMethod, $secondNotFound, $secondMethod]);
        $this->assertSame(
            $this->send('GET', '/api/unknown')[1],
            $this->send('GET', '/api/unknown')[1],
        );
        $this->assertSame(
            $this->send('POST', '/api/session')[1],
            $this->send('POST', '/api/session')[1],
        );
    }

    // ------------------------------------------------------------------
    // 補助
    // ------------------------------------------------------------------

    /** 開けないパス（存在しないディレクトリ配下の DB ファイル）を返す。 */
    private function unopenableDbPath(): string
    {
        return sys_get_temp_dir() . '/no-such-dir-' . bin2hex(random_bytes(6)) . '/reports.sqlite';
    }

    /** サーバーの error_log（stderr）の内容を返す。 */
    private function serverLog(): string
    {
        if (!is_file($this->logPath)) {
            return '';
        }

        return (string) file_get_contents($this->logPath);
    }

    /** 応答ヘッダの一覧から Content-Type の値を返す。 */
    private function contentType(array $headers): string
    {
        foreach ($headers as $line) {
            if (stripos($line, 'Content-Type:') === 0) {
                return trim(substr($line, strlen('Content-Type:')));
            }
        }

        return '';
    }

    /**
     * 組み込みサーバーを起動し、接続できるまで待つ。
     * REPORT_DB_PATH には $dbPath を渡す。error_log（stderr）は一時ファイルへ出力する。
     */
    private function startServer(string $dbPath): void
    {
        $this->dbPath = $dbPath;
        $this->logPath = sys_get_temp_dir() . '/routing-entry-' . bin2hex(random_bytes(6)) . '.log';
        $port = $this->freePort();
        // このファイル（tests/Integration）から2つ上がプロジェクト直下
        $root = dirname(__DIR__, 2);

        $env = getenv();
        $env[self::DB_ENV_NAME] = $dbPath;

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root . '/public'],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', $this->logPath, 'w'],
            ],
            $pipes,
            $root,
            $env
        );
        $this->assertIsResource($this->server, '組み込みサーバーを起動できない');

        $this->port = $port;
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50000);
        }
        $this->fail('組み込みサーバーが応答しない（public/ や製品コードが未作成の可能性）');
    }

    /** 空いているポート番号を1つ返す（127.0.0.1 の port 0 で割り当てさせる）。 */
    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->assertIsString($name);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /**
     * HTTP で要求を送り、[ステータス, 本文, 応答ヘッダの一覧] を返す。
     * 4xx や 5xx も例外にせず結果として返す。接続自体に失敗した場合は、テストを失敗にする。
     *
     * @return array{0: int, 1: string, 2: list<string>}
     */
    private function send(string $method, string $path): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => "Accept: application/json\r\n",
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents('http://127.0.0.1:' . $this->port . $path, false, $context);
        $this->assertIsString($body, $method . ' ' . $path . ' の接続に失敗した');

        /** @var list<string> $responseHeaders */
        $responseHeaders = $http_response_header;
        $statusLine = $responseHeaders[0] ?? '';
        preg_match('/\s(\d{3})\s/', $statusLine, $matches);
        $this->assertArrayHasKey(1, $matches, '応答のステータス行を読めない: ' . $statusLine);

        return [(int) $matches[1], $body, array_slice($responseHeaders, 1)];
    }
}
