<?php

declare(strict_types=1);

namespace App\Routing;

/**
 * 要求の URI からパスを取り出す（F-07）。
 *
 * 例：「/api/reports?page=2」は「/api/reports」になる。
 * パーセントデコードと大文字小文字の変換は行わない（T-02）。
 * そのため、「/api/%72eports」はそのまま返る（経路に一致しない）。
 */
final class RequestPath
{
    /**
     * URI からパスを取り出す。
     *
     * parse_url で取り出せない値（例：「http:///example.com」）は「/」を返す。
     */
    public static function fromUri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        // 取り出せない、または空の場合は「/」にする。
        return is_string($path) && $path !== '' ? $path : '/';
    }
}
