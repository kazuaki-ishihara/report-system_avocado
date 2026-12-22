<?php

declare(strict_types=1);

namespace App\Report;

use App\Support\JstClock;

/**
 * レポートの処理を実行する（F-05）。
 *
 * 登録（P-01）は register メソッドで行う（インスタンスメソッド）。
 * 一覧のページ計算（P-02 の手順 1、3、4）は静的メソッドで行う。
 */
final class ReportService
{
    /** 一覧の1ページの件数 */
    public const PER_PAGE = 20;

    /**
     * @param ReportRepository $repository レポートの保存と取得（F-06）
     * @param ReportValidator $validator 入力値の検証（F-04）
     * @param JstClock $clock 日本時間の現在日時（F-07）
     */
    public function __construct(
        private readonly ReportRepository $repository,
        private readonly ReportValidator $validator,
        private readonly JstClock $clock,
    ) {
    }

    /**
     * レポートを登録する（P-01）。
     *
     * 誤りがあれば保存せず、項目ごとの誤りを返す。誤りがなければ保存し、識別子を返す。
     * 保存に失敗した場合は、例外をそのまま投げる（利用者への案内は F-02 で行う）。
     *
     * @return array{errors: array<string, string>, id: ?int}
     *         errors：項目ごとの誤りメッセージ（件数0のとき成功）。id：保存した識別子（誤りのときは null）。
     */
    public function register(ReportInput $input): array
    {
        $errors = $this->validator->validate([
            'name' => $input->name,
            'projectName' => $input->projectName,
            'workStatus' => $input->workStatus,
            'issue' => $input->issue,
        ]);

        if ($errors !== []) {
            return ['errors' => $errors, 'id' => null];
        }

        $registeredAt = $this->clock->now();

        $id = $this->repository->insert(
            $input->name,
            $input->projectName,
            $input->workStatus,
            $input->issue,
            $registeredAt,
        );

        return ['errors' => [], 'id' => $id];
    }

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
