<?php

declare(strict_types=1);

use App\Controllers\ReportController;
use App\Http\JsonResponse;
use App\Logging\LoggerInterface;
use App\Services\ReportServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * ReportControllerの単体テスト
 *
 * ReportServiceInterfaceとLoggerInterfaceはモック化する。
 * JsonResponseにはテスト用のHTTP出力処理を注入する。
 */
final class ReportControllerTest extends TestCase
{
    /**
     * UT-CTRL-001
     *
     * レポート登録成功時にHTTP 201を返すこと。
     */
    public function testUT_CTRL_001_CreatesReportSuccessfully(): void
    {
        $requestBody = json_encode([
            'name' => 'テストユーザー',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ], JSON_THROW_ON_ERROR);

        $input = json_decode($requestBody, true);

        $savedReport = [
            'id' => 1,
            'name' => 'テストユーザー',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ];

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('create')
            ->with($input)
            ->willReturn([
                'success' => true,
                'data' => $savedReport,
            ]);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())
            ->method('error');

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->executeController(
            $controller,
            $requestBody,
        );

        self::assertSame(201, $statusCode);
        self::assertSame(
            ['report' => $savedReport],
            json_decode($output, true),
        );
    }

    /**
     * UT-CTRL-002
     *
     * 入力エラー時にHTTP 422を返すこと。
     */
    public function testUT_CTRL_002_ReturnsValidationError(): void
    {
        $requestBody = json_encode([
            'name' => '',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ], JSON_THROW_ON_ERROR);

        $input = json_decode($requestBody, true);

        $errors = [
            'name' => '必須項目を入力してください。',
        ];

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('create')
            ->with($input)
            ->willReturn([
                'success' => false,
                'errors' => $errors,
            ]);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())
            ->method('error');

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->executeController(
            $controller,
            $requestBody,
        );

        self::assertSame(422, $statusCode);
        self::assertSame([
            'error' => [
                'code' => 'validation_failed',
                'message' => '入力内容に誤りがあります。',
                'fields' => $errors,
            ],
        ], json_decode($output, true));
    }

    /**
     * UT-CTRL-003
     *
     * PDOException発生時にHTTP 503を返し、
     * 例外の詳細をレスポンスに含めずログを記録すること。
     */
    public function testUT_CTRL_003_ReturnsStorageUnavailable(): void
    {
        $requestBody = '{"name":"テストユーザー"}';

        $exception = new PDOException('データベース内部エラー');

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('create')
            ->willThrowException($exception);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::once())
            ->method('error')
            ->willReturnCallback(
                static function (
                    string $message,
                    ?Throwable $loggedException,
                ) use ($exception): bool {
                    self::assertNotSame('', $message);
                    self::assertSame($exception, $loggedException);

                    return true;
                },
            );

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->executeController(
            $controller,
            $requestBody,
        );

        self::assertSame(503, $statusCode);
        self::assertSame([
            'error' => [
                'code' => 'storage_unavailable',
                'message' => '保存に失敗しました。時間をおいて再度お試しください。',
            ],
        ], json_decode($output, true));

        self::assertStringNotContainsString(
            'データベース内部エラー',
            $output,
        );
    }

    /**
     * UT-CTRL-004
     *
     * その他の予期しない例外発生時にHTTP 500を返し、
     * 例外の詳細をレスポンスに含めずログを記録すること。
     */
    public function testUT_CTRL_004_ReturnsInternalError(): void
    {
        $requestBody = '{"name":"テストユーザー"}';

        $exception = new RuntimeException('内部処理エラー');

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('create')
            ->willThrowException($exception);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::once())
            ->method('error')
            ->willReturnCallback(
                static function (
                    string $message,
                    ?Throwable $loggedException,
                ) use ($exception): bool {
                    self::assertNotSame('', $message);
                    self::assertSame($exception, $loggedException);

                    return true;
                },
            );

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->executeController(
            $controller,
            $requestBody,
        );

        self::assertSame(500, $statusCode);
        self::assertSame([
            'error' => [
                'code' => 'internal_error',
                'message' => 'システムエラーが発生しました。',
            ],
        ], json_decode($output, true));

        self::assertStringNotContainsString(
            '内部処理エラー',
            $output,
        );
    }

    /**
     * UT-CTRL-005
     *
     * JSON構文が不正な場合にHTTP 400を返し、
     * ReportServiceを呼び出さないこと。
     */
    public function testUT_CTRL_005_RejectsInvalidJson(): void
    {
        $requestBody = '{"name":';

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::never())
            ->method('create');

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())
            ->method('error');

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->executeController(
            $controller,
            $requestBody,
        );

        self::assertSame(400, $statusCode);
        self::assertSame([
            'error' => [
                'code' => 'invalid_json',
                'message' => 'リクエストのJSON形式が正しくありません。',
            ],
        ], json_decode($output, true));
    }

    /**
     * UT-CTRL-006
     *
     * JSONオブジェクト以外の場合にHTTP 400を返し、
     * ReportServiceを呼び出さないこと。
     */
    public function testUT_CTRL_006_RejectsNonObjectJson(): void
    {
        $requestBodies = [
            '[]',
            '"文字列"',
            '123',
            'true',
            'null',
        ];

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::never())
            ->method('create');

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())
            ->method('error');

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        foreach ($requestBodies as $requestBody) {
            $output = $this->executeController(
                $controller,
                $requestBody,
            );

            self::assertSame(400, $statusCode);

            self::assertSame([
                'error' => [
                    'code' => 'invalid_request',
                    'message' => 'リクエストの形式が正しくありません。',
                ],
            ], json_decode($output, true));
        }
    }

    /**
     * UT-CTRL-007
     *
     * レポート一覧取得成功時にHTTP 200を返し、
     * 取得結果をreportsに格納すること。
     */
    public function testUT_CTRL_007_ReturnsReportList(): void
    {
        $reports = [
            [
                'id' => 2,
                'name' => 'テストユーザー2',
                'project_name' => 'テスト案件2',
                'work_status' => 'テスト作業2',
                'issues' => '',
            ],
            [
                'id' => 1,
                'name' => 'テストユーザー',
                'project_name' => 'テスト案件',
                'work_status' => 'テスト作業',
                'issues' => '',
            ],
        ];

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('findAll')
            ->willReturn($reports);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())
            ->method('error');

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->captureOutput(
            static fn() => $controller->index(),
        );

        self::assertSame(200, $statusCode);
        self::assertSame(
            ['reports' => $reports],
            json_decode($output, true),
        );
    }

    /**
     * UT-CTRL-008
     *
     * レポート一覧が0件の場合にHTTP 200を返し、
     * reportsに空配列を格納すること。
     */
    public function testUT_CTRL_008_ReturnsEmptyReportList(): void
    {
        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('findAll')
            ->willReturn([]);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())
            ->method('error');

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->captureOutput(
            static fn() => $controller->index(),
        );

        self::assertSame(200, $statusCode);
        self::assertSame(
            ['reports' => []],
            json_decode($output, true),
        );
    }

    /**
     * UT-CTRL-009
     *
     * レポート詳細取得成功時にHTTP 200を返し、
     * 取得結果をreportに格納すること。
     */
    public function testUT_CTRL_009_ReturnsReportDetail(): void
    {
        $report = [
            'id' => 1,
            'name' => 'テストユーザー',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ];

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('findById')
            ->with(1)
            ->willReturn($report);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())
            ->method('error');

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->captureOutput(
            static fn() => $controller->show(1),
        );

        self::assertSame(200, $statusCode);
        self::assertSame(
            ['report' => $report],
            json_decode($output, true),
        );
    }

    /**
     * UT-CTRL-010
     *
     * 詳細取得対象が存在しない場合にHTTP 404を返すこと。
     */
    public function testUT_CTRL_010_ReturnsNotFoundForMissingReport(): void
    {
        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('findById')
            ->with(999)
            ->willReturn(null);

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::never())
            ->method('error');

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->captureOutput(
            static fn() => $controller->show(999),
        );

        self::assertSame(404, $statusCode);
        self::assertSame([
            'error' => [
                'code' => 'not_found',
                'message' => '指定されたレポートは存在しません。',
            ],
        ], json_decode($output, true));
    }

    /**
     * UT-CTRL-011
     *
     * 予期しない例外発生時にログ出力が失敗した場合、
     * HTTP 500の内部エラー情報を維持し、
     * トップレベルにlog_write_failedの警告を追加すること。
     * 追加のログ出力は行わないこと。
     */
    public function testUT_CTRL_011_AddsWarningWhenLogWriteFails(): void
    {
        $requestBody = '{"name":"テストユーザー"}';

        $service = $this->createMock(ReportServiceInterface::class);

        $service->expects(self::once())
            ->method('create')
            ->willThrowException(new RuntimeException('内部処理エラー'));

        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::once())
            ->method('error')
            ->willReturn(false);

        $controller = $this->createController(
            $service,
            $logger,
            $statusCode,
            $headers,
        );

        $output = $this->executeController(
            $controller,
            $requestBody,
        );

        self::assertSame(500, $statusCode);
        self::assertSame([
            'error' => [
                'code' => 'internal_error',
                'message' => 'システムエラーが発生しました。',
            ],
            'warning' => [
                'code' => 'log_write_failed',
                'message' => 'WARNING：システムログを正常に記録できませんでした。管理者にお問い合わせください。',
            ],
        ], json_decode($output, true));
    }

    /**
     * テスト対象のReportControllerを生成する。
     *
     * @param-out array<int, string> $headers
     */
    private function createController(
        ReportServiceInterface $service,
        LoggerInterface $logger,
        ?int &$statusCode,
        &$headers,
    ): ReportController {
        $statusCode = null;
        $headers = [];

        $response = new JsonResponse(
            static function (string $header) use (&$headers): void {
                $headers[] = $header;
            },
            static function (int $code) use (&$statusCode): void {
                $statusCode = $code;
            },
        );

        return new ReportController(
            $service,
            $response,
            $logger,
        );
    }

    /**
     * 任意のControllerの処理を実行し、JSON出力を取得する。
     */
    private function captureOutput(callable $action): string
    {
        ob_start();

        try {
            $action();

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * ControllerのJSON出力を取得する。
     */
    private function executeController(
        ReportController $controller,
        string $requestBody,
    ): string {
        ob_start();

        try {
            $controller->create($requestBody);

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
