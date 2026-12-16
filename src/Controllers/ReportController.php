<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\JsonResponse;
use App\Logging\LoggerInterface;
use App\Services\ReportServiceInterface;
use PDOException;
use Throwable;
use JsonException;

/**
 * レポート作成に関するHTTPリクエストを処理するコントローラー。
 *
 * リクエストの形式を確認し、ReportServiceに処理を委譲する。
 * サービスの処理結果や例外に応じて、HTTPレスポンスを返す。
 */
final class ReportController
{
    public function __construct(
        private ReportServiceInterface $service,
        private JsonResponse $response,
        private LoggerInterface $logger
    ) {
    }

    /**
     * レポート作成リクエストを処理する。
     *
     * @param string $requestBody HTTPリクエストボディ
     */
    public function create(string $requestBody): void
    {
        // JSONの構文が正しいか確認する。
        // オブジェクトとしてデコードすることで、JSON配列などと区別できる。
        try {
            $decoded = json_decode(
                $requestBody,
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            // JSONとして解析できない場合は、リクエスト形式のエラーを返す。
            $this->response->send([
                'error' => [
                    'code' => 'invalid_json',
                    'message' => 'リクエストのJSON形式が正しくありません。',
                ],
            ], 400);

            return;
        }

        // JSONとして正しくても、トップレベルがオブジェクトでなければ受け付けない。
        if (!is_object($decoded)) {
            $this->response->send([
                'error' => [
                    'code' => 'invalid_request',
                    'message' => 'リクエストの形式が正しくありません。',
                ],
            ], 400);

            return;
        }

        // JSONオブジェクトであることを確認した後、
        // サービスで扱える連想配列に変換する。
        // 先にオブジェクトとして解析するのは、JSON配列との区別を保つため。
        $input = json_decode(
            $requestBody,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        // レポート作成処理はサービスに委譲する。
        // ここではサービスの例外だけを捕捉し、HTTPレスポンスの生成とは分離する。
        try {
            $result = $this->service->create($input);
        } catch (PDOException $exception) {
            // DB関連の例外は保存処理の失敗として扱う。
            // 詳細はログに記録し、レスポンスには内部情報を含めない。
            $this->logger->error(
                'レポートの保存に失敗しました。',
                $exception
            );

            $this->response->send([
                'error' => [
                    'code' => 'storage_unavailable',
                    'message' => '保存に失敗しました。時間をおいて再度お試しください。',
                ],
            ], 503);

            return;
        } catch (Throwable $exception) {
            // 想定外の例外は内部エラーとして扱う。
            // 例外の詳細はログに記録し、利用者には一般的なエラーを返す。
            $this->logger->error(
                '予期しないエラーが発生しました。',
                $exception
            );

            $this->response->send([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'システムエラーが発生しました。',
                ],
            ], 500);

            return;
        }

        // サービスの処理結果に応じてHTTPレスポンスを返す。
        if ($result['success'] === true) {
            // レポートの作成に成功した場合は201を返す。
            $this->response->send([
                'report' => $result['data'],
            ], 201);

            return;
        }

        // 入力値の検証に失敗した場合は422を返す。
        $this->response->send([
            'error' => [
                'code' => 'validation_failed',
                'message' => '入力内容に誤りがあります。',
                'fields' => $result['errors'],
            ],
        ], 422);
    }

    /**
     * レポート一覧を取得して返す。
     */
    public function index(): void
    {
        try {
            $reports = $this->service->findAll();
        } catch (PDOException $exception) {
            $this->logger->error(
                'レポート一覧の取得に失敗しました。',
                $exception
            );

            $this->response->send([
                'error' => [
                    'code' => 'storage_unavailable',
                    'message' => '取得に失敗しました。時間をおいて再度お試しください。',
                ],
            ], 503);

            return;
        } catch (Throwable $exception) {
            $this->logger->error(
                '予期しないエラーが発生しました。',
                $exception
            );

            $this->response->send([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'システムエラーが発生しました。',
                ],
            ], 500);

            return;
        }

        $this->response->send([
            'reports' => $reports,
        ], 200);
    }

    /**
     * 指定IDのレポート詳細を取得して返す。
     *
     * @param int $id レポートID
     */
    public function show(int $id): void
    {
        try {
            $report = $this->service->findById($id);
        } catch (PDOException $exception) {
            $this->logger->error(
                'レポート詳細の取得に失敗しました。',
                $exception
            );

            $this->response->send([
                'error' => [
                    'code' => 'storage_unavailable',
                    'message' => '取得に失敗しました。時間をおいて再度お試しください。',
                ],
            ], 503);

            return;
        } catch (Throwable $exception) {
            $this->logger->error(
                '予期しないエラーが発生しました。',
                $exception
            );

            $this->response->send([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'システムエラーが発生しました。',
                ],
            ], 500);

            return;
        }

        // 対象のレポートが存在しない場合は404を返す。
        if ($report === null) {
            $this->response->send([
                'error' => [
                    'code' => 'not_found',
                    'message' => '指定されたレポートは存在しません。',
                ],
            ], 404);

            return;
        }

        $this->response->send([
            'report' => $report,
        ], 200);
    }
}
