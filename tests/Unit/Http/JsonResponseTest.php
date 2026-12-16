<?php

declare(strict_types=1);

use App\Http\JsonResponse;
use PHPUnit\Framework\TestCase;

/**
 * JsonResponseの単体テスト
 *
 * HTTPステータス、JSON形式、Content-Typeを検証する。
 */
final class JsonResponseTest extends TestCase
{
    /**
     * UT-RES-001
     *
     * 正常レスポンスが正しく生成されること。
     */
    public function testUT_RES_001_GeneratesSuccessResponse(): void
    {
        // HTTPステータスとヘッダーを記録する。
        $statusCode = null;
        $headers = [];

        $response = new JsonResponse(
            static function (string $header) use (&$headers): void {
                $headers[] = $header;
            },
            static function (int $code) use (&$statusCode): void {
                $statusCode = $code;
            },
        );

        // JSON出力を取得する。
        ob_start();

        $response->send(
            ['report' => ['id' => 1]],
            200,
        );

        $output = ob_get_clean();

        // HTTPステータスが200であること。
        self::assertSame(200, $statusCode);

        // Content-Typeが正しく設定されること。
        self::assertContains(
            'Content-Type: application/json; charset=utf-8',
            $headers,
        );

        // JSON形式で出力されること。
        self::assertSame(
            ['report' => ['id' => 1]],
            json_decode($output, true),
        );
    }

    /**
     * UT-RES-002
     *
     * エラーレスポンスが正しく生成され、
     * 日本語が文字化けしないこと。
     */
    public function testUT_RES_002_GeneratesErrorResponse(): void
    {
        // HTTPステータスとヘッダーを記録する。
        $statusCode = null;
        $headers = [];

        $response = new JsonResponse(
            static function (string $header) use (&$headers): void {
                $headers[] = $header;
            },
            static function (int $code) use (&$statusCode): void {
                $statusCode = $code;
            },
        );

        $data = [
            'error' => [
                'code' => 'validation_failed',
                'message' => '入力内容に誤りがあります。',
                'fields' => [
                    'name' => '必須項目を入力してください。',
                ],
            ],
        ];

        // JSON出力を取得する。
        ob_start();

        $response->send($data, 422);

        $output = ob_get_clean();

        // HTTPステータスが422であること。
        self::assertSame(422, $statusCode);

        // Content-Typeが正しく設定されること。
        self::assertContains(
            'Content-Type: application/json; charset=utf-8',
            $headers,
        );

        // JSON形式で出力されること。
        $decoded = json_decode($output, true);

        self::assertSame($data, $decoded);

        // 日本語が文字化けせず出力されること。
        self::assertStringContainsString(
            '入力内容に誤りがあります。',
            $output,
        );
    }
}
