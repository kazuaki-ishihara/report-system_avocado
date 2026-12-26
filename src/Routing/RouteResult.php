<?php

declare(strict_types=1);

namespace App\Routing;

/**
 * 経路の照合結果（F-06）。
 *
 * 結果の種類（outcome）と、一致した経路（route）の組を持つ。
 * 一致しなかった場合は route が null になる。
 * 生成は notFound()、methodNotAllowed()、matched() の 3 つの静的メソッドだけで行う。
 */
final class RouteResult
{
    /**
     * 外から直接生成させない。静的メソッドを使うこと。
     */
    private function __construct(
        /** 照合結果の種類。 */
        private readonly RouteOutcome $outcome,
        /** 一致した経路。一致しなかった場合は null。 */
        private readonly ?Route $route,
    ) {
    }

    /** パスに一致する経路がなかったことを表す結果を作る。 */
    public static function notFound(): self
    {
        return new self(RouteOutcome::NotFound, null);
    }

    /** パスは一致したがメソッドが一致しなかったことを表す結果を作る。 */
    public static function methodNotAllowed(): self
    {
        return new self(RouteOutcome::MethodNotAllowed, null);
    }

    /** 経路が一致したことを表す結果を作る。 */
    public static function matched(Route $route): self
    {
        return new self(RouteOutcome::Matched, $route);
    }

    /** 照合結果の種類を返す。 */
    public function outcome(): RouteOutcome
    {
        return $this->outcome;
    }

    /** 一致した経路を返す。一致しなかった場合は null。 */
    public function route(): ?Route
    {
        return $this->route;
    }
}
