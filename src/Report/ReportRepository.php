<?php

declare(strict_types=1);

namespace App\Report;

use InvalidArgumentException;
use PDO;

/**
 * レポート（D-01 reports）の保存と取得を行う（F-06）。
 *
 * - 接続は F-08 で作成した PDO を受け取る。
 * - SQL は値をバインドして実行する（文字列の連結を使わない）。
 * - 1件の追加は1つの SQL 文で行うため、トランザクションは使わない。
 */
final class ReportRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * レポートを1件追加し、採番された id を返す（P-01 手順 4）。
     *
     * 入力値は検証済みであること（F-04 で検証する）。
     * 保存に失敗した場合は、PDO の例外をそのまま投げる（F-02 が汎用の失敗を返す）。
     *
     * @param string $registeredAt 登録日時（保存形式「YYYY-MM-DD HH:MM:SS」、F-07 で作成）
     *
     * @return int 採番された id
     */
    public function insert(
        string $name,
        string $projectName,
        string $workStatus,
        string $issue,
        string $registeredAt,
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reports (name, project_name, work_status, issue, registered_at)'
            . ' VALUES (:name, :project_name, :work_status, :issue, :registered_at)'
        );
        $stmt->execute([
            ':name' => $name,
            ':project_name' => $projectName,
            ':work_status' => $workStatus,
            ':issue' => $issue,
            ':registered_at' => $registeredAt,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * レポートの総件数を返す（P-02 手順 2）。
     *
     * @return int 総件数（0 以上）
     */
    public function countAll(): int
    {
        $stmt = $this->pdo->query('SELECT COUNT(*) FROM reports');
        if ($stmt === false) {
            throw new \RuntimeException('件数の取得に失敗しました。');
        }

        return (int) $stmt->fetchColumn();
    }

    /**
     * 指定ページのレポートを、新しい順に取得する（P-02 手順 5）。
     *
     * 並び順は登録日時の降順、同じ場合は id の降順（K-06、G-04）。
     * 行は DB の列名（id、name、project_name、work_status、issue、registered_at）の連想配列で返す。
     *
     * @param int $page    ページ番号（1 以上）
     * @param int $perPage 1ページの件数（1 以上。通常は 20）
     *
     * @return list<array<string, mixed>> 該当範囲のレポート（該当がなければ空の配列）
     *
     * @throws InvalidArgumentException ページ番号または件数が 1 未満の場合
     */
    public function findPage(int $page, int $perPage): array
    {
        if ($page < 1 || $perPage < 1) {
            throw new InvalidArgumentException('ページ番号と件数は 1 以上で指定してください。');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, name, project_name, work_status, issue, registered_at'
            . ' FROM reports'
            . ' ORDER BY registered_at DESC, id DESC'
            . ' LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> */
        return $stmt->fetchAll();
    }
}
