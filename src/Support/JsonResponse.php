<?php

declare(strict_types=1);

namespace App\Support;

/**
 * JSON 応答の組み立て（F-09）。
 *
 * 出力（echo やヘッダの送信）は行わず、ステータスコード、ヘッダ、本文を配列で返す。
 * 送信は public/api/index.php（F-01）が行う。
 */
final class JsonResponse
{
    private const CONTENT_TYPE = 'application/json; charset=UTF-8';

    /**
     * JSON 応答を組み立てる。
     *
     * @param int $status ステータスコード
     * @param array<string, mixed>|object $body 応答の配列、または空のオブジェクト（{} を返すとき）
     * @return array{status: int, headers: array<string, string>, body: string}
     * @throws \JsonException 本文を JSON にできない場合
     */
    public static function render(int $status, array|object $body): array
    {
        return [
            'status' => $status,
            'headers' => ['Content-Type' => self::CONTENT_TYPE],
            'body' => json_encode(
                $body,
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ),
        ];
    }
}
