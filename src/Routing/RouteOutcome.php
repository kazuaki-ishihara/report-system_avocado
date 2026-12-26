<?php

declare(strict_types=1);

namespace App\Routing;

/**
 * 経路の照合結果の種類（F-05）。
 *
 * 呼び出し側は、この値で次の処理を決める。
 * - NotFound：404 を返す。DB には接続しない。
 * - MethodNotAllowed：405 を返す。DB には接続しない。
 * - Matched：経路が見つかったので、DB に接続して機能を呼び出す。
 */
enum RouteOutcome: string
{
    /** パスに一致する経路がない。 */
    case NotFound = 'not_found';

    /** パスは一致するが、メソッドが一致しない。 */
    case MethodNotAllowed = 'method_not_allowed';

    /** パスとメソッドが一致する。 */
    case Matched = 'matched';
}
