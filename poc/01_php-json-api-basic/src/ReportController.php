<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

namespace App;

use JsonException;
use Throwable;

/**
 * API の経路を振り分け、応答を組み立てる（設計書 F-02 の学習用サンプル）。
 *
 *   GET  /reports?page=N  一覧
 *   POST /reports         登録（JSON の本文）
 *
 * 役割: HTTP の入口（メソッド・経路・本文）を読み、ReportService に仕事を頼み、
 *       結果を HTTP の応答（ステータスコードと JSON）にして返す。
 */
final class ReportController
{
    /**
     * @param ReportRepository $repo 保存と取得を担当するオブジェクト
     */
    public function __construct(private ReportRepository $repo)
    {
    }

    /**
     * 1回のリクエストを処理する。
     *
     * @param string      $method HTTP メソッド（GET, POST など）
     * @param string      $path   経路（例: /reports）
     * @param string      $body   リクエストの本文（POST の JSON 文字列）
     * @param string|null $page   ?page= の値（無ければ null）
     */
    public function handle(string $method, string $path, string $body, ?string $page): void
    {
        try {
            // 対象の経路は /reports だけ。それ以外は 404
            if ($path !== '/reports') {
                JsonResponse::send(404, ['message' => '指定された経路は存在しません。']);
                return;
            }

            // メソッドで処理を振り分ける（GET は一覧、POST は登録、それ以外は 405）
            match ($method) {
                'GET'   => $this->list($page),
                'POST'  => $this->create($body),
                default => JsonResponse::send(405, ['message' => 'このメソッドは利用できません。']),
            };
        } catch (Throwable $e) {
            // 想定外の例外（DB の障害など）を捕まえる。
            // 詳細はサーバーのログに残し、利用者には一般的なメッセージだけを返す。
            // （例外の内容をそのまま見せると、内部の情報が漏れるため）
            error_log((string) $e);
            JsonResponse::send(500, ['message' => '一時的な問題が発生しました。時間をおいて再度お試しください。']);
        }
    }

    /**
     * 一覧の応答（GET）。
     * 結果（items, page, total_pages, total_count）をそのまま 200 の JSON で返す。
     *
     * @param string|null $page ?page= の値
     */
    private function list(?string $page): void
    {
        JsonResponse::send(200, ReportService::listPage($this->repo, $page));
    }

    /**
     * 登録の応答（POST）。
     * 処理の流れ: JSON を読む → 配列か確認 → 登録 → 誤りなら 422、成功なら 201
     *
     * @param string $body リクエストの本文（JSON 文字列）
     */
    private function create(string $body): void {
        // JSON を連想配列に変換する（true: 連想配列で受け取る）
        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // JSON として読めなければ 400（要求の形式が不正）
            JsonResponse::send(400, ['message' => '要求の形式が正しくありません。']);
            return;
        }
        // JSON でも、オブジェクト（連想配列）でなければ 400（例: 数字だけ、文字列だけ）
        if (!is_array($data)) {
            JsonResponse::send(400, ['message' => '要求の形式が正しくありません。']);
            return;
        }

        // 登録を依頼する（検証と保存は ReportService の中で行われる）
        $result = ReportService::register($this->repo, $data);

        // 検証の誤りがあれば 422（処理できない内容）と誤りの一覧を返す
        if ($result['errors'] !== []) {
            JsonResponse::send(422, ['errors' => $result['errors']]);
            return;
        }
        // 保存できたら 201（作成された）と採番された id を返す
        JsonResponse::send(201, ['id' => $result['id']]);
    }
}
