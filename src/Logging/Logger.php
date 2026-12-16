<?php

declare(strict_types=1);

namespace App\Logging;

use InvalidArgumentException;
use Throwable;

/**
 * ログ出力を管理するクラス
 */
final class Logger implements LoggerInterface
{
    /**
     * ログレベルの優先順位
     */
    private const LOG_LEVELS = [
        'INFO' => 1,
        'WARNING' => 2,
        'ERROR' => 3,
    ];

    /**
     * コンストラクタ
     *
     * @param string $logPath ログファイルの保存先
     * @param string $logLevel ログ出力レベル
     *
     * @throws InvalidArgumentException 不正なログレベルが指定された場合
     */
    public function __construct(
        private string $logPath,
        private string $logLevel,
    ) {
        if (!isset(self::LOG_LEVELS[$logLevel])) {
            throw new InvalidArgumentException(
                'ログレベルの設定値が不正です。',
            );
        }
    }

    /**
     * 情報ログを出力する
     */
    public function info(string $message): bool
    {
        return $this->writeLog('INFO', $message);
    }

    /**
     * 警告ログを出力する
     */
    public function warning(string $message): bool
    {
        return $this->writeLog('WARNING', $message);
    }

    /**
     * エラーログを出力する
     */
    public function error(
        string $message,
        ?Throwable $exception = null,
    ): bool {
        return $this->writeLog('ERROR', $message, $exception);
    }

    /**
     * ログをファイルに出力する
     */
    private function writeLog(
        string $level,
        string $message,
        ?Throwable $exception = null,
    ): bool {
        // 設定されたログレベルより優先順位が低い場合は出力しない。
        // 出力対象外は正常な処理として扱う。
        if (
            self::LOG_LEVELS[$level]
            < self::LOG_LEVELS[$this->logLevel]
        ) {
            return true;
        }

        // ログの基本情報を生成する。
        $logEntry = sprintf(
            "%s [%s] %s",
            date('Y-m-d H:i:s'),
            $level,
            $message,
        );

        // 例外情報が指定されている場合は詳細情報を追加する。
        if ($exception !== null) {
            $logEntry .= PHP_EOL . sprintf(
                "例外クラス: %s\n例外メッセージ: %s\n発生箇所: %s:%d\nスタックトレース:\n%s",
                get_class($exception),
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine(),
                $exception->getTraceAsString(),
            );
        }

        $logEntry .= PHP_EOL;

        // ログファイルに追記する。
        // 書き込み時の警告は抑制し、戻り値で成否を判定する。
        $written = @file_put_contents(
            $this->logPath,
            $logEntry,
            FILE_APPEND | LOCK_EX,
        );

        // 全バイトを書き込めた場合のみ成功とする。
        return $written !== false
            && $written === strlen($logEntry);
    }
}
