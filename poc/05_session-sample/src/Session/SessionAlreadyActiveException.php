<?php

declare(strict_types=1);

namespace App\Session;

use RuntimeException;

/**
 * 有効なセッションがあるブラウザで、もう一度ログインしようとしたときに投げる（R-006）。
 * Controller が 409 に変換する。
 */
final class SessionAlreadyActiveException extends RuntimeException
{
}
