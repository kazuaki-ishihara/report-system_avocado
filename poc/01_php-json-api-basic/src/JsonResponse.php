<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

namespace App;

/**
 * JSON 応答を出力する（設計書 F-09 の学習用サンプル）。
 *
 * 役割: HTTP のステータスコード、Content-Type ヘッダ、JSON 本文をまとめて出力する。
 * 各 API の処理は、結果をこのクラスに渡すだけで応答が完成する。
 */
final class JsonResponse
{
    /**
     * JSON 応答を送る。
     *
     * @param int                  $status HTTP ステータスコード（例: 200, 201, 422）
     * @param array<string, mixed> $body   JSON にして返す内容（連想配列）
     */
    public static function send(int $status, array $body): void
    {
        // 応答のステータスコードを設定する（ブラウザや JavaScript はこの値で成否を判断する）
        http_response_code($status);
        // 本文が JSON で、文字コードが UTF-8 であることを伝える
        header('Content-Type: application/json; charset=utf-8');
        // 連想配列を JSON 文字列に変換して出力する
        // JSON_UNESCAPED_UNICODE: 日本語を \uXXXX にせず、そのまま出力する
        // JSON_THROW_ON_ERROR: 変換に失敗したら例外を投げる（失敗を見落とさないため）
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
