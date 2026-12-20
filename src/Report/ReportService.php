<?php

declare(strict_types=1);

namespace App\Report;

/**
 * レポートの処理を実行する（F-05）。
 *
 * 現時点では、一覧のページ計算（P-02 の手順 1、3、4）の静的メソッドだけを実装する。
 * 登録（P-01）と一覧（P-02）の入口となるメソッドは、対応するテストを作る時点で追加する。
 */
final class ReportService
{
    /** 一覧の1ページの件数 */
    public const PER_PAGE = 20;

    /**
     * ページ番号を整数として解釈する（P-02 手順 1、K-08）。
     *
     * 省略、数値でない、1未満の場合は 1 を返す。
     */
    public static function parsePage(?string $raw): int
    {
        if ($raw === null) {
            return 1;
        }

        $page = filter_var($raw, FILTER_VALIDATE_INT);

        if (!is_int($page) || $page < 1) {
            return 1;
        }

        return $page;
    }

    /**
     * 総件数から総ページ数を求める（P-02 手順 3）。
     *
     * 総件数が 0 なら 0、それ以外は「総件数÷1ページの件数」の切り上げを返す。
     */
    public static function totalPages(int $totalCount): int
    {
        if ($totalCount === 0) {
            return 0;
        }

        return intdiv($totalCount + self::PER_PAGE - 1, self::PER_PAGE);
    }

    /**
     * 表示するページ番号を決める（P-02 手順 4、K-08）。
     *
     * 総ページ数が 0 なら 1 を返す。要求ページが総ページ数を超える場合は総ページ数を返す。
     * それ以外は要求ページを返す。
     */
    public static function resolvePage(int $requestedPage, int $totalPages): int
    {
        if ($totalPages === 0) {
            return 1;
        }

        return min($requestedPage, $totalPages);
    }
}
