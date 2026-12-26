<?php

declare(strict_types=1);

namespace App\Routing;

use PDO;
use Throwable;

/**
 * 経路の機能名に対応するハンドラへ処理を渡す（F-08）。
 *
 * ハンドラは「機能名 => callable」の連想配列で受け取る。
 * callable は (PDO $pdo, Route $route, array $request) を受け取り、応答の配列を返す。
 * 処理中の例外は外へ出さず、詳細はログにだけ残す（B-5）。
 * 応答本文には例外の文言を含めない。
 */
final class RouteDispatcher
{
    /**
     * @param array<string, callable(PDO, Route, array<string, mixed>): array<string, mixed>> $handlers 機能名 => ハンドラ
     */
    public function __construct(private readonly array $handlers)
    {
    }

    /**
     * 経路の機能名に対応するハンドラを呼び出し、その戻り値をそのまま返す。
     *
     * ハンドラがない場合や例外が起きた場合は、ログを残して unhandledFailure（500）を返す。
     *
     * @param array<string, mixed> $request 要求（method、body、query）
     *
     * @return array<string, mixed> 応答（status、headers、body）
     */
    public function dispatch(Route $route, PDO $pdo, array $request): array
    {
        // ハンドラがない場合は、設定の漏れとして扱う（T-05）。
        $handler = $this->handlers[$route->feature()] ?? null;
        if ($handler === null) {
            error_log(sprintf('[routing] ハンドラがありません。path=%s feature=%s', $route->path(), $route->feature()));

            return RouteErrorResponse::unhandledFailure();
        }

        // Throwable で受けるのは、Exception と Error（型の誤りなど）の両方を 500 にするため。
        try {
            return $handler($pdo, $route, $request);
        } catch (Throwable $e) {
            // 例外の文言はログにだけ出す。利用者には返さない。
            error_log(sprintf(
                '[routing] ハンドラで例外が発生しました。path=%s feature=%s message=%s',
                $route->path(),
                $route->feature(),
                $e->getMessage(),
            ));

            return RouteErrorResponse::unhandledFailure();
        }
    }
}
