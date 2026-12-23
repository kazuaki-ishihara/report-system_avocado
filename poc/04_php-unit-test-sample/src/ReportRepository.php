<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

namespace App;

use PDO;

/**
 * レポートの保存と取得（設計書 F-06 の学習用サンプル）。
 * SQL はすべてプレースホルダでバインドし、文字列連結を使わない。
 * （プレースホルダ: SQL の中に :name のような穴を空け、値は後から別に渡す。
 *   値を SQL に直接混ぜないので、SQL インジェクションを防げる。）
 *
 * 役割: データベースとのやり取りだけを担当する（判断や検証はしない）。
 */
final class ReportRepository
{
    /**
     * @param PDO $pdo Database::connect() で作った接続
     */
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * レポートを1件追加する。
     *
     * @param array<string, string> $report       検証済みの値（name, project, site_status, problem）
     * @param string                $registeredAt 登録日時（"Y-m-d H:i:s"）
     * @return int                                採番された id
     */
    public function insert(array $report, string $registeredAt): int
    {
        // SQL を準備する。:name などはまだ値が入っていない「穴」
        $stmt = $this->pdo->prepare(
            'INSERT INTO reports (name, project, site_status, problem, registered_at)
             VALUES (:name, :project, :site_status, :problem, :registered_at)'
        );
        // 穴に値を入れて実行する（値はそのまま渡され、SQL の文字列とは混ざらない）
        $stmt->execute([
            ':name'          => $report['name'],
            ':project'       => $report['project'],
            ':site_status'   => $report['site_status'],
            ':problem'       => $report['problem'],
            ':registered_at' => $registeredAt,
        ]);

        // 直前に追加された行の id（AUTOINCREMENT で採番された値）を返す
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * レポートの総件数を返す。
     * 値を埋め込む必要がない固定の SQL なので、query() で直接実行している。
     */
    public function count(): int
    {
        // fetchColumn() は1行目の最初の列（ここでは COUNT(*)）を取り出す
        return (int) $this->pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn();
    }

    /**
     * 登録日時の降順（同じ場合は id の降順）で、指定ページの範囲を取得する。
     *
     * 例: $page = 2, $size = 20 なら、先頭から 20 件を飛ばして次の 20 件（21〜40 件目）を取る。
     *
     * @param int $page 表示するページ番号（1 から始まる）
     * @param int $size 1ページの件数
     * @return list<array<string, mixed>> 行の配列（各行は列名 => 値）
     */
    public function fetchPage(int $page, int $size): array
    {
        // LIMIT: 取り出す件数、OFFSET: 最初に飛ばす件数
        $stmt = $this->pdo->prepare(
            'SELECT id, name, project, site_status, problem, registered_at
               FROM reports
              ORDER BY registered_at DESC, id DESC
              LIMIT :limit OFFSET :offset'
        );
        // LIMIT / OFFSET は整数として渡す必要がある（PARAM_INT で型を指定する）
        $stmt->bindValue(':limit', $size, PDO::PARAM_INT);
        // 飛ばす件数 = （ページ番号 - 1）× 1ページの件数（1ページ目は 0 件飛ばす）
        $stmt->bindValue(':offset', ($page - 1) * $size, PDO::PARAM_INT);
        $stmt->execute();

        // 結果の全行を配列で受け取る
        return $stmt->fetchAll();
    }
}
