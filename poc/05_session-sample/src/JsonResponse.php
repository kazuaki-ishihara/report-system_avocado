<?php

declare(strict_types=1);

namespace App;

/**
 * JSON で応答を返す（学習用）。
 */
final class JsonResponse
{
    /**
     * @param array<string, mixed> $data
     */
    public static function send(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
