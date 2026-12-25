<?php

declare(strict_types=1);

namespace App\Session;

use RuntimeException;

/**
 * ログイン中に再度ログインしようとしたことを表す例外（F-05）。
 *
 * F-04 の create が投げ、F-06 が 409 の応答に変換する。
 * 例外の内容（メッセージ）は利用者に見せない（詳細設計 5.、S-08）。
 *
 * 依存先：なし。
 */
final class SessionAlreadyActiveException extends RuntimeException
{
}
