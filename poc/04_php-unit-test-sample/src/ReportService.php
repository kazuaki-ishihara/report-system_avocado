<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeZone;

/**
 * 登録（P-01）と一覧（P-02）の手順を実行する（設計書 F-05 の学習用サンプル）。
 *
 * 役割: 「検証 → 保存」「件数 → ページ計算 → 取得」という業務の流れをまとめる。
 * 画面の形や HTTP の詳細は扱わない（それは ReportController の役割）。
 */
final class ReportService
{
    /** 1ページに表示する件数 */
    public const PAGE_SIZE = 20;

    /**
     * ページ番号を整数として解釈する。
     * 省略・数値でない・1 未満のときは 1 とする。
     *
     * 例: "3" → 3、"abc" → 1、"0" → 1、null → 1
     *
     * @param string|null $raw URL の ?page= の値（無ければ null）
     * @return int            1 以上の整数
     */
    public static function parsePage(?string $raw): int
    {
        // 整数として解釈できれば値を、できなければ false を返す
        $n = filter_var($raw, FILTER_VALIDATE_INT);
        // false（数値でない）または 1 未満なら 1 ページ目にする
        return ($n === false || $n < 1) ? 1 : $n;
    }

    /**
     * 総ページ数を求める。
     * 「総件数 ÷ 1ページの件数」を切り上げた値。
     * 切り上げは「件数 + (20 - 1)」を 20 で整数除算して求める。
     *
     * 例: 件数 0 → 0 ページ、件数 1 → 1 ページ、件数 21 → 2 ページ
     *
     * @param int $totalCount 総件数
     * @return int            総ページ数
     */
    public static function totalPages(int $totalCount): int
    {
        // intdiv は小数点以下を切り捨てる整数の割り算
        return intdiv($totalCount + self::PAGE_SIZE - 1, self::PAGE_SIZE);
    }

    /**
     * 実際に表示するページを決める。
     * 要求されたページが存在しない（大きすぎる）場合は、最後のページに寄せる。
     * 総ページ数が 0（レポートが1件も無い）のときは 1 ページ目とする。
     *
     * 例: 総ページ 2 で要求 99 → 2、総ページ 0 で要求 3 → 1
     *
     * @param int $requestedPage 要求されたページ番号
     * @param int $totalPages    総ページ数
     * @return int               表示するページ番号
     */
    public static function resolvePage(int $requestedPage, int $totalPages): int
    {
        // 件数が 0 なら、表示するページは 1 のみ
        if ($totalPages === 0) {
            return 1;
        }
        // 要求と最後のページのうち小さい方を使う（範囲外なら最後のページになる）
        return min($requestedPage, $totalPages);
    }

    /**
     * 登録（P-01）。
     * 誤りがあれば保存せず、誤りの一覧を返す。誤りが無ければ保存して id を返す。
     *
     * 処理の順序: 空白除去 → 検証 → （誤りがなければ）日時を付けて保存
     *
     * @param ReportRepository     $repo 保存先
     * @param array<string, mixed> $raw  利用者が送ってきた値
     * @return array{errors: array<string, string>, id: int|null}
     *         errors: 項目ごとの誤りメッセージ（誤りが無ければ空）
     *         id:     保存できたときの採番 id（保存していなければ null）
     */
    public static function register(ReportRepository $repo, array $raw): array
    {
        // 前後の空白を除く
        $input = ReportValidator::clean($raw);

        // 検証する。誤りがあれば、ここで終わり（保存しない）
        $errors = ReportValidator::validate($input);
        if ($errors !== []) {
            return ['errors' => $errors, 'id' => null];
        }

        // 登録日時を日本時間（Asia/Tokyo）の "2026-12-19 09:00:00" 形式で作る
        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->format('Y-m-d H:i:s');

        // 保存して、採番された id を返す
        return ['errors' => [], 'id' => $repo->insert($input, $now)];
    }

    /**
     * 一覧（P-02）。
     * 総件数から総ページ数を求め、表示するページを決めて、そのページの行を取得する。
     *
     * 処理の順序: 件数 → 総ページ数 → 表示ページ決定 → 行の取得（件数が 0 なら取得しない）
     *
     * @param ReportRepository $repo    取得元
     * @param string|null      $rawPage URL の ?page= の値（無ければ null）
     * @return array{items: list<array<string, mixed>>, page: int, total_pages: int, total_count: int}
     *         items:       表示する行
     *         page:        実際に表示しているページ番号
     *         total_pages: 総ページ数
     *         total_count: 総件数
     */
    public static function listPage(ReportRepository $repo, ?string $rawPage): array
    {
        // 総件数、総ページ数、表示するページ番号の順に決める
        $totalCount = $repo->count();
        $totalPages = self::totalPages($totalCount);
        $page = self::resolvePage(self::parsePage($rawPage), $totalPages);

        // 件数が 0 なら DB に取りに行かず空の配列にする
        $items = $totalCount === 0 ? [] : $repo->fetchPage($page, self::PAGE_SIZE);

        return [
            'items'       => $items,
            'page'        => $page,
            'total_pages' => $totalPages,
            'total_count' => $totalCount,
        ];
    }
}
