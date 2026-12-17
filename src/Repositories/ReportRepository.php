<?php

declare(strict_types=1);

namespace App\Repositories;

use Closure;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/**
 * レポートの保存・取得を担当する。
 */
final class ReportRepository implements ReportRepositoryInterface
{
    /**
     * 最大実行回数（初回1回＋再試行2回）。
     */
    private const MAX_ATTEMPTS = 3;

    /**
     * 再試行前の待機時間（ミリ秒）。
     */
    private const RETRY_WAIT_MILLISECONDS = [
        100,
        200,
    ];

    /**
     * SQLiteのPDO接続。
     */
    private PDO $pdo;

    /**
     * 再試行前の待機処理。
     */
    private Closure $wait;

    /**
     * コンストラクタ。
     *
     * @param PDO $pdo SQLiteのPDO接続
     * @param callable|null $wait 再試行前の待機処理
     */
    public function __construct(
        PDO $pdo,
        ?callable $wait = null,
    ) {
        $this->pdo = $pdo;

        $this->wait = $wait === null
            ? static function (int $milliseconds): void {
                usleep($milliseconds * 1000);
            }
        : Closure::fromCallable($wait);
    }

    /**
     * レポートを保存し、保存後のデータを返す。
     *
     * @param array<string, mixed> $input レポート入力データ
     * @return array<string, mixed> 保存後のレポート
     */
    public function save(array $input): array
    {
        // 登録日時をUTCのISO 8601形式で生成する。
        $now = gmdate('Y-m-d\TH:i:s\Z');

        // レポートをINSERTする。
        $insertStatement = $this->pdo->prepare(
            'INSERT INTO reports (
                name,
                project_name,
                work_status,
                issues,
                created_at,
                updated_at
            ) VALUES (
                :name,
                :project_name,
                :work_status,
                :issues,
                :created_at,
                :updated_at
            )',
        );

        $this->executeWithRetry($insertStatement, [
            ':name' => $input['name'],
            ':project_name' => $input['project_name'],
            ':work_status' => $input['work_status'],
            ':issues' => $input['issues'] ?? '',
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        // INSERTしたレポートのIDを取得する。
        $id = (int) $this->pdo->lastInsertId();

        // 保存したレポートを取得する。
        $selectStatement = $this->pdo->prepare(
            'SELECT
                id,
                name,
                project_name,
                work_status,
                issues,
                created_at,
                updated_at
            FROM reports
            WHERE id = :id',
        );

        $this->executeWithRetry($selectStatement, [
            ':id' => $id,
        ]);

        $report = $selectStatement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($report)) {
            throw new RuntimeException(
                '保存後のレポートを取得できませんでした。',
            );
        }

        return $report;
    }

    /**
     * レポート一覧を作成日時の降順で取得する。
     *
     * @return array<int, array<string, mixed>> レポート一覧
     */
    public function findAll(): array
    {
        // レポート一覧を作成日時の降順で取得する。
        $statement = $this->pdo->prepare(
            'SELECT
                id,
                name,
                project_name,
                work_status,
                issues,
                created_at,
                updated_at
            FROM reports
            ORDER BY created_at DESC',
        );

        $this->executeWithRetry($statement, []);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 指定IDのレポートを取得する。
     *
     * @param int $id レポートID
     * @return array<string, mixed>|null レポート。存在しない場合はnull
     */
    public function findById(int $id): ?array
    {
        // 指定IDのレポートを取得する。
        $statement = $this->pdo->prepare(
            'SELECT
                id,
                name,
                project_name,
                work_status,
                issues,
                created_at,
                updated_at
            FROM reports
            WHERE id = :id',
        );

        $this->executeWithRetry($statement, [
            ':id' => $id,
        ]);

        $report = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($report) ? $report : null;
    }

    /**
     * SQLを実行し、busy／lockedエラーの場合だけ再試行する。
     *
     * @param PDOStatement $statement 実行するSQL文
     * @param array<string, mixed> $params SQLパラメータ
     */
    private function executeWithRetry(
        PDOStatement $statement,
        array $params,
    ): void {
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            try {
                $statement->execute($params);

                return;
            } catch (PDOException $exception) {
                // busy／locked以外のエラーは再送出する。
                if (!$this->isBusyOrLocked($exception)) {
                    throw $exception;
                }

                // 最大実行回数に達した場合は再送出する。
                if ($attempt === self::MAX_ATTEMPTS - 1) {
                    throw $exception;
                }

                // 失敗した文をリセットし、再試行できる状態にする。
                $statement->closeCursor();

                // 規定の時間だけ待機する。
                ($this->wait)(
                    self::RETRY_WAIT_MILLISECONDS[$attempt]
                );
            }
        }
    }

    /**
     * PDOExceptionがSQLiteのbusy／lockedエラーか判定する。
     *
     * 拡張エラーコードの場合も、下位8ビットで判定する。
     *
     * @param PDOException $exception データベース例外
     */
    private function isBusyOrLocked(
        PDOException $exception,
    ): bool {
        $errorCode = $exception->errorInfo[1] ?? null;

        if (!is_numeric($errorCode)) {
            return false;
        }

        $primaryCode = ((int) $errorCode) & 0xFF;

        return in_array($primaryCode, [5, 6], true);
    }
}
