<?php

declare(strict_types=1);

namespace App\Report;

use App\Support\JsonResponse;
use App\Support\JstClock;
use Throwable;

/**
 * API の処理を行う（F-02）。
 *
 * 要求の本文やページ番号を受け取り、F-05 や F-06 を呼び出して、
 * JSON の応答（F-09）を組み立てて返す。
 * 送信は行わない。送信は F-01 が行う。
 *
 * 例外の内容は利用者に見せない。ログに記録し、利用者には
 * 詳細設計 K-10 の汎用メッセージを返す。
 */
final class ReportController
{
    /** 登録に失敗したときに利用者へ返すメッセージ（K-10） */
    private const MSG_SAVE_FAILED = '登録できませんでした。時間をおいて再度お試しください。';

    /** 一覧の読み込みに失敗したときに利用者へ返すメッセージ（K-10） */
    private const MSG_LIST_FAILED = '一覧を表示できませんでした。時間をおいて再度お試しください。';

    /**
     * @param ReportService $service 登録と、一覧のページ計算（F-05）
     * @param ReportRepository $repository 一覧の件数と内容の取得（F-06）
     * @param JstClock $clock 保存された日時を表示用の文字列にする（F-07）
     */
    public function __construct(
        private readonly ReportService $service,
        private readonly ReportRepository $repository,
        private readonly JstClock $clock,
    ) {
    }

    /**
     * 登録の要求を処理する（POST /api/reports）。
     *
     * 入力誤りは 422、保存できたら 201、保存に失敗したら 500 を返す。
     * 入力誤りのときは保存しない。
     *
     * @param array<mixed> $body 要求の本文を配列にしたもの（JSON として読めなければ空の配列）
     *
     * @return array{status: int, headers: array<string, string>, body: string} 応答
     */
    public function post(array $body): array
    {
        try {
            // 本文の値を整える（前後の空白を除く）。値が文字列でなければ空文字にする（F-03）。
            $input = ReportInput::fromArray($body);

            // 入力の検査を行い、問題がなければ保存する（F-05）。
            // 入力誤りのときは保存されず、errors に項目ごとのメッセージが入る。
            // 保存に失敗したときは、ここで例外が投げられる。
            $result = $this->service->register($input);
        } catch (Throwable $e) {
            // 例外の内容は利用者に見せない。原因を調べられるように、サーバのログに残す。
            // 利用者には、詳細設計 K-10 の汎用メッセージだけを返す。
            error_log('[ReportController::post] ' . $e::class . ': ' . $e->getMessage());

            return JsonResponse::render(500, ['message' => self::MSG_SAVE_FAILED]);
        }

        // try の外で判定する。入力誤りは例外ではなく、通常の結果として扱う。
        if ($result['errors'] !== []) {
            return JsonResponse::render(422, ['errors' => $result['errors']]);
        }

        // 保存できた場合は、作成されたレポートの id を返す。
        return JsonResponse::render(201, ['id' => $result['id']]);
    }

    /**
     * 一覧の要求を処理する（GET /api/reports?page=）。
     *
     * 成功なら 200 で、項目、ページ、総ページ数、総件数を返す。
     * 読み込みに失敗したら 500 を返す。
     *
     * @param string|null $page 要求のページ番号（省略可）
     *
     * @return array{status: int, headers: array<string, string>, body: string} 応答
     */
    public function list(?string $page): array
    {
        try {
            // 1. 要求のページ番号を整数にする。数字でない・1未満のときは 1 とみなす（F-05）。
            $requested = ReportService::parsePage($page);

            // 2. 全体の件数を数える（F-06）。
            $totalCount = $this->repository->countAll();

            // 3. 件数から総ページ数を求める。件数が 0 のときは 0 ページ（F-05）。
            $totalPages = ReportService::totalPages($totalCount);

            // 4. 要求のページが範囲外なら、最後のページに補正する（件数 0 のときは 1）（F-05）。
            $resolved = ReportService::resolvePage($requested, $totalPages);

            // 5. 補正後のページの行を取得する。1ページあたり PER_PAGE 件（F-06）。
            $rows = $this->repository->findPage($resolved, ReportService::PER_PAGE);
        } catch (Throwable $e) {
            // 例外の内容は利用者に見せない。ログに残し、K-10 の汎用メッセージを返す。
            error_log('[ReportController::list] ' . $e::class . ': ' . $e->getMessage());

            return JsonResponse::render(500, ['message' => self::MSG_LIST_FAILED]);
        }

        // DB の行（snake_case）を、API の項目（camelCase）に変換する。
        // 注意：この変換は try の外にあるため、ここで例外が出ても捕まえず、F-01 まで伝わる。
        // 保存済みの日時が想定外の形式だった場合などが該当する（レビューで扱いを決める点）。
        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->toItem($row);
        }

        return JsonResponse::render(200, [
            'items' => $items,
            'page' => $resolved,
            'totalPages' => $totalPages,
            'totalCount' => $totalCount,
        ]);
    }

    /**
     * DB の 1 行を、API の項目の形に変換する。
     *
     * 日時は F-07 で表示用の文字列にする（詳細設計 3.1）。
     *
     * @param array<string, mixed> $row F-06 が返した 1 行（列名は snake_case）
     *
     * @return array<string, mixed> API の 1 項目
     */
    private function toItem(array $row): array
    {
        // 行の列名（snake_case）を、API の項目名（camelCase）へ対応づける。
        // id は int、それ以外は string にそろえる。
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'projectName' => (string) $row['project_name'],
            'workStatus' => (string) $row['work_status'],
            'issue' => (string) $row['issue'],
            'registeredAt' => $this->clock->toDisplay((string) $row['registered_at']),
        ];
    }
}
