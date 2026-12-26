<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\JsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：JSON 応答（F-09）
 * 設計：テスト設計 3.1
 *
 * render() は、ステータスコード、ヘッダ、本文を配列で返す（出力は行わない）。
 */
final class JsonResponseTest extends TestCase
{
    /**
     * UT-REPORT_REGISTER-012：JSON 応答の Content-Type、文字コード、本文、日本語の扱い。
     * 対応：F-09、3.10
     *
     * 前提条件：任意の応答の配列（日本語を含む）と、ステータスコード（200、201、422）。
     * 操作手順：JSON 応答を出力する（render を呼ぶ）。
     * 期待される結果：Content-Type が application/json、文字コードが UTF-8 である。
     *                 本文は JSON として解釈できる。日本語が文字化けしない。
     *
     */
    #[DataProvider('ステータスコードの一覧')]
    public function testUT012_JSON応答のヘッダと本文(int $status): void
    {
        $body = ['message' => '登録できませんでした。時間をおいて再度お試しください。'];

        $response = JsonResponse::render($status, $body);

        $this->assertSame($status, $response['status']);
        $this->assertSame('application/json; charset=UTF-8', $response['headers']['Content-Type']);

        $decoded = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($body, $decoded);
        $this->assertStringContainsString('登録できませんでした', $response['body']);
    }

    /**
     * @return array<int, array{int}>
     */
    public static function ステータスコードの一覧(): array
    {
        return [
            '200' => [200],
            '201' => [201],
            '422' => [422],
        ];
    }
}
