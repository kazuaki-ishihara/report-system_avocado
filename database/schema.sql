-- レポート登録のテーブル定義（D-01 reports）
-- 根拠：docs/features/report-register/detailed-design-data.md 2.
-- 初回の接続時に、テーブルが存在しなければ作成する（未確定事項 G-06）。

CREATE TABLE IF NOT EXISTS reports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL
        CHECK (length(name) BETWEEN 1 AND 100 AND instr(name, char(10)) = 0 AND instr(name, char(13)) = 0),
    project_name TEXT NOT NULL
        CHECK (length(project_name) BETWEEN 1 AND 100 AND instr(project_name, char(10)) = 0 AND instr(project_name, char(13)) = 0),
    work_status TEXT NOT NULL
        CHECK (length(work_status) BETWEEN 1 AND 500),
    issue TEXT NOT NULL
        CHECK (length(issue) BETWEEN 1 AND 500),
    registered_at TEXT NOT NULL
        CHECK (registered_at GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9] [0-9][0-9]:[0-9][0-9]:[0-9][0-9]')
);
