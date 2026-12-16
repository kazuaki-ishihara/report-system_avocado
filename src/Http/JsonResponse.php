<?php

declare(strict_types=1);

namespace App\Http;

use Closure;

/**
 * JSON形式のHTTPレスポンスを生成するクラス。
 *
 * HTTPステータスコードとContent-Typeを設定し、
 * 指定されたデータをJSON形式で出力する。
 */
final class JsonResponse
{
    /**
     * HTTPヘッダーを送信する処理。
     *
     * 単体テストでは実際のHTTPヘッダー送信を避けるため、
     * コンストラクタから差し替え可能にする。
     */
    private Closure $headerSender;

    /**
     * HTTPステータスコードを設定する処理。
     *
     * 単体テストでは実際のHTTPステータス変更を避けるため、
     * コンストラクタから差し替え可能にする。
     */
    private Closure $statusCodeSender;

    /**
     * HTTPレスポンスの送信処理を初期化する。
     *
     * 引数が省略された場合はPHP標準のHTTPレスポンス関数を使用する。
     * 単体テストでは引数にテスト用の処理を指定できる。
     *
     * @param Closure|null $headerSender HTTPヘッダー送信処理
     * @param Closure|null $statusCodeSender HTTPステータス設定処理
     */
    public function __construct(
        ?Closure $headerSender = null,
        ?Closure $statusCodeSender = null,
    ) {
        $this->headerSender = $headerSender
            ?? static function (string $header): void {
                header($header);
            };

        $this->statusCodeSender = $statusCodeSender
            ?? static function (int $code): void {
                http_response_code($code);
            };
    }

    /**
     * JSON形式のHTTPレスポンスを送信する。
     *
     * 日本語をUnicodeエスケープせずに出力する。
     * JSONへの変換に失敗した場合は例外を発生させる。
     *
     * @param array $data JSON形式で出力するデータ
     * @param int $statusCode HTTPステータスコード
     */
    public function send(array $data, int $statusCode = 200): void
    {
        // JSON変換を先に行い、変換に失敗した場合は例外を発生させる。
        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        // HTTPステータスコードを設定する。
        ($this->statusCodeSender)($statusCode);

        // JSONレスポンスであることと文字コードを通知する。
        ($this->headerSender)(
            'Content-Type: application/json; charset=utf-8'
        );

        // JSON形式のレスポンスを出力する。
        echo $json;
    }
}
