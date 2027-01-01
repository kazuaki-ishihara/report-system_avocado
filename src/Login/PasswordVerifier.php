<?php

declare(strict_types=1);

namespace App\Login;

/**
 * パスワードをハッシュ値と照合する（FB-06）。
 *
 * - 利用者が存在しない場合も、利用者が存在する場合と同じように照合を行う（K-04）。
 *   そのために、ダミーのハッシュ値（DUMMY_HASH）と照合し、結果は必ず不一致として扱う。
 * - DUMMY_HASH は固定の値で、利用者のパスワードとは関係がない。
 *
 * 依存先：なし（PHP 標準関数の password_verify のみを使う）。
 */
class PasswordVerifier
{
    /**
     * 利用者が存在しない場合に照合するための、ダミーのハッシュ値（bcrypt）。
     * 実際のパスワードとは関係がない値を、password_hash で1度作成して固定した。
     */
    public const DUMMY_HASH = '$2y$12$shsIuh4PmDn8nHtYlWokxeIuiWleC3CY7LWaqUYRd0AJ/sKiZ3dua';

    /**
     * パスワードをハッシュ値と照合する。
     *
     * - $hash が null のときは、DUMMY_HASH と照合し、結果に関係なく false を返す。
     * - $hash があるときは、password_verify の結果を返す。
     */
    public function verify(?string $hash, string $password): bool
    {
        if ($hash === null) {
            // 利用者が存在しない場合も、同じ時間がかかるように照合だけ行う。結果は使わない。
            $ignored = password_verify($password, self::DUMMY_HASH);
            unset($ignored);

            return false;
        }

        return password_verify($password, $hash);
    }
}
