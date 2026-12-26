<?php

declare(strict_types=1);

namespace App\Routing;

use InvalidArgumentException;

/**
 * 経路の一覧（F-03）。
 *
 * 経路は PHP のコードに直接書く（T-01）。
 * パスとメソッドの組は一意でなければならない（同じ組が 2 つあると照合できないため）。
 */
final class RouteTable
{
    /** @var list<Route> 登録順に保持する経路 */
    private readonly array $routes;

    /**
     * 経路の一覧を作る。
     *
     * パスとメソッドの組（例：「GET /api/session」）が重複していたら例外を投げる。
     *
     * @param list<Route> $routes
     *
     * @throws InvalidArgumentException パスとメソッドの組が重複する場合
     */
    public function __construct(array $routes)
    {
        // 「メソッド パス」の文字列をキーにして、重複を検出する。
        $seen = [];
        foreach ($routes as $route) {
            $key = $route->method() . ' ' . $route->path();
            if (isset($seen[$key])) {
                throw new InvalidArgumentException('同じパスとメソッドの経路が重複しています。');
            }
            $seen[$key] = true;
        }

        $this->routes = $routes;
    }

    /**
     * 登録済みの経路一覧を返す（設計書 F-03 の 4 件、この順に登録する）。
     *
     * 同じパス（/api/reports）に GET と POST があるため、パスだけでは一意にならない。
     */
    public static function registered(): self
    {
        return new self([
            new Route('/api/reports', Route::POST, 'report-register', '登録できませんでした。時間をおいて再度お試しください。'),
            new Route('/api/reports', Route::GET, 'report-register', '一覧を表示できませんでした。時間をおいて再度お試しください。'),
            new Route('/api/session', Route::GET, 'session', 'ログイン状態を確認できませんでした。時間をおいて再度お試しください。'),
            new Route('/api/session/logout', Route::POST, 'session', 'ログアウトできませんでした。時間をおいて再度お試しください。'),
        ]);
    }

    /**
     * 全経路を、登録した順に返す。テストで使う。
     *
     * @return list<Route>
     */
    public function all(): array
    {
        return $this->routes;
    }

    /**
     * パスが完全一致する経路を、登録した順に返す。
     *
     * 大文字と小文字を区別し、パーセントデコードもしない（T-02）。
     * 該当がなければ空の配列を返す。
     *
     * @return list<Route>
     */
    public function findByPath(string $path): array
    {
        return array_values(array_filter(
            $this->routes,
            static fn (Route $route): bool => $route->path() === $path,
        ));
    }
}
