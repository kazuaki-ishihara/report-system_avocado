<?php

declare(strict_types=1);

use App\Logging\Logger;
use PHPUnit\Framework\TestCase;

/**
 * Loggerの単体テスト
 *
 * 一時ファイルを使用してログ出力を検証する。
 */
final class LoggerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir()
            . '/avocado-logger-'
            . bin2hex(random_bytes(8));

        mkdir($this->tempDir, 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if (is_dir($this->tempDir)) {
            rmdir($this->tempDir);
        }
    }

    /**
     * UT-LOG-001
     *
     * INFO・WARNING・ERRORのログが出力されること。
     */
    public function testUT_LOG_001_OutputsAllLogLevels(): void
    {
        $logPath = $this->tempDir . '/test.log';
        $logger = new Logger($logPath, 'INFO');

        self::assertTrue($logger->info('INFO message'));
        self::assertTrue($logger->warning('WARNING message'));
        self::assertTrue($logger->error('ERROR message'));

        $contents = file_get_contents($logPath);

        self::assertStringContainsString('INFO', $contents);
        self::assertStringContainsString('INFO message', $contents);
        self::assertStringContainsString('WARNING', $contents);
        self::assertStringContainsString('WARNING message', $contents);
        self::assertStringContainsString('ERROR', $contents);
        self::assertStringContainsString('ERROR message', $contents);
    }

    /**
     * UT-LOG-002
     *
     * 設定されたログレベルに応じて出力が制御されること。
     */
    public function testUT_LOG_002_FiltersByLogLevel(): void
    {
        $testCases = [
            'INFO' => [
                'info' => true,
                'warning' => true,
                'error' => true,
            ],
            'WARNING' => [
                'info' => false,
                'warning' => true,
                'error' => true,
            ],
            'ERROR' => [
                'info' => false,
                'warning' => false,
                'error' => true,
            ],
        ];

        foreach ($testCases as $level => $expected) {
            $logPath = $this->tempDir . '/test.log';

            file_put_contents($logPath, '');

            $logger = new Logger($logPath, $level);

            self::assertTrue($logger->info('INFO message'));
            self::assertTrue($logger->warning('WARNING message'));
            self::assertTrue($logger->error('ERROR message'));

            $contents = file_get_contents($logPath);

            foreach ($expected as $method => $shouldOutput) {
                $message = strtoupper($method) . ' message';

                if ($shouldOutput) {
                    self::assertStringContainsString(
                        $message,
                        $contents,
                    );
                } else {
                    self::assertStringNotContainsString(
                        $message,
                        $contents,
                    );
                }
            }
        }
    }

    /**
     * UT-LOG-003
     *
     * 例外情報がログに記録されること。
     */
    public function testUT_LOG_003_OutputsExceptionDetails(): void
    {
        $logPath = $this->tempDir . '/test.log';
        $logger = new Logger($logPath, 'INFO');

        try {
            throw new RuntimeException('テスト例外');
        } catch (RuntimeException $exception) {
            self::assertTrue(
                $logger->error('エラーが発生しました', $exception),
            );
        }

        $contents = file_get_contents($logPath);

        self::assertStringContainsString(
            RuntimeException::class,
            $contents,
        );
        self::assertStringContainsString('テスト例外', $contents);
        self::assertStringContainsString(
            $exception->getFile(),
            $contents,
        );
        self::assertStringContainsString(
            $exception->getTraceAsString(),
            $contents,
        );
    }

    /**
     * UT-LOG-004
     *
     * 既存ログを保持して新しいログが追記されること。
     */
    public function testUT_LOG_004_AppendsToExistingLog(): void
    {
        $logPath = $this->tempDir . '/test.log';

        file_put_contents($logPath, '既存ログ' . PHP_EOL);

        $logger = new Logger($logPath, 'INFO');

        self::assertTrue($logger->info('追加ログ'));

        $contents = file_get_contents($logPath);

        self::assertStringContainsString('既存ログ', $contents);
        self::assertStringContainsString('追加ログ', $contents);

        self::assertLessThan(
            strpos($contents, '追加ログ'),
            strpos($contents, '既存ログ'),
        );
    }

    /**
     * UT-LOG-005
     *
     * ログ出力に失敗した場合にfalseを返し、
     * 例外を呼び出し元へ伝播させないこと。
     */
    public function testUT_LOG_005_ReturnsFalseWhenOutputFails(): void
    {
        $logPath = $this->tempDir . '/missing/test.log';

        $logger = new Logger($logPath, 'INFO');

        $result = $logger->info('出力失敗テスト');

        self::assertFalse($result);
    }

    /**
     * UT-LOG-006
     *
     * 不正なログレベルが指定された場合に例外が送出されること。
     */
    public function testUT_LOG_006_ThrowsExceptionForInvalidLogLevel(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Logger(
            $this->tempDir . '/test.log',
            'DEBUG',
        );
    }
}
