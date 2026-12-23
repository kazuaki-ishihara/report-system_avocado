-- レポートテーブル（設計書 D-01 の学習用サンプル）
-- SQL の中の「--」から行末まではコメント（実行されない説明）。
--
-- 役割: レポートを1行ずつ保存する表を作る。
-- IF NOT EXISTS: 既にテーブルがあれば何もしない（何度実行しても安全）。
CREATE TABLE IF NOT EXISTS reports (
    -- 主キー。1行ごとに一意な番号が自動で振られる（AUTOINCREMENT で重複しない）
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    name          TEXT NOT NULL,      -- 氏名（NOT NULL: 空の値は保存させない）
    project       TEXT NOT NULL,      -- 案件名
    site_status   TEXT NOT NULL,      -- 現場作業状況
    problem       TEXT NOT NULL,      -- 問題や困りごと
    registered_at TEXT NOT NULL       -- 登録日時（JST, Y-m-d H:i:s の文字列。例: 2026-12-19 09:00:00）
);
