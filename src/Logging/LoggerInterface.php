<?php

declare(strict_types=1);

namespace App\Logging;

use Throwable;

/**
 * ログ出力機能のインターフェース
 */
interface LoggerInterface
{
    /**
     * 情報ログを出力する
     *
     * @param string $message ログメッセージ
     */
    public function info(string $message): void;

    /**
     * 警告ログを出力する
     *
     * @param string $message ログメッセージ
     */
    public function warning(string $message): void;

    /**
     * エラーログを出力する
     *
     * @param string         $message   ログメッセージ
     * @param Throwable|null $exception 発生した例外（省略可能）
     */
    public function error(
        string $message,
        ?Throwable $exception = null
    ): void;
}
