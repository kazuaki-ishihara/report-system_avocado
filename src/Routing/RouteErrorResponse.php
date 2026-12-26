<?php

declare(strict_types=1);

namespace App\Routing;

use App\Support\JsonResponse;

/**
 * 経路まわりのエラー応答を作る（F-09）。
 *
 * 各応答の本文は JSON の {"message": "..."} の形。
 * 応答は JsonResponse::render で組み立て、Content-Type は application/json; charset=UTF-8 になる。
 * 戻り値は index.php が送信する形（status、headers、body）の配列。
 */
final class RouteErrorResponse
{
    /**
     * 経路が見つからなかったときの応答（404）。
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public static function notFound(): array
    {
        return JsonResponse::render(404, ['message' => '見つかりません。']);
    }

    /**
     * パスは一致したがメソッドが許可されていないときの応答（405）。
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public static function methodNotAllowed(): array
    {
        return JsonResponse::render(405, ['message' => '許可されていないメソッドです。']);
    }

    /**
     * DB 接続や処理が失敗したときの応答（500）。
     * 文言は経路ごとに決まっていて、Route が持つ文言を使う。
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public static function databaseFailed(Route $route): array
    {
        return JsonResponse::render(500, ['message' => $route->databaseFailureMessage()]);
    }

    /**
     * 機能が見つからない、または例外が起きたときの応答（500）。
     * 内部の詳細は含めず、一般的な文言だけを返す（B-5）。
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public static function unhandledFailure(): array
    {
        return JsonResponse::render(500, ['message' => '処理を完了できませんでした。時間をおいて再度お試しください。']);
    }
}
