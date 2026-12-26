<?php

declare(strict_types=1);

namespace App\Routing;

/**
 * パスとメソッドから経路を照合する（F-04）。
 *
 * 判定の順序は次のとおり。
 * 1. パスに一致する経路がなければ NotFound。
 * 2. パスは一致するが、メソッドが一致する経路がなければ MethodNotAllowed。
 * 3. 両方一致すれば Matched。
 *
 * 比較はすべて完全一致（大文字と小文字を区別）。
 */
final class RouteResolver
{
    /**
     * パスとメソッドから経路を決める。
     *
     * @param RouteTable $table 照合する経路の一覧
     * @param string     $path  要求のパス（RequestPath::fromUri で取り出したもの）
     * @param string     $method 要求の HTTP メソッド（例：GET、POST）
     */
    public function resolve(RouteTable $table, string $path, string $method): RouteResult
    {
        // 手順 1：パスに一致する経路を探す。
        $candidates = $table->findByPath($path);
        if ($candidates === []) {
            return RouteResult::notFound();
        }

        // 手順 2、3：パスが一致する経路のうち、メソッドも一致するものを返す。
        foreach ($candidates as $route) {
            if ($route->method() === $method) {
                return RouteResult::matched($route);
            }
        }

        return RouteResult::methodNotAllowed();
    }
}
