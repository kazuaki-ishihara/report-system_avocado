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
     * @return bool ログ出力の成否
     */
    public function info(string $message): bool;

    /**
     * 警告ログを出力する
     *
     * @param string $message ログメッセージ
     * @return bool ログ出力の成否
     */
    public function warning(string $message): bool;

    /**
     * エラーログを出力する
     *
     * @param string         $message   ログメッセージ
     * @param Throwable|null $exception 発生した例外（省略可能）
     * @return bool ログ出力の成否
     */
    public function error(
        string $message,
        ?Throwable $exception = null,
    ): bool;
}
