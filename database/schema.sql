-- 全テーブルの定義（reports：D-01、sessions：F-10）
-- 根拠：docs/database-design.md 4.1、4.2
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

-- 利用者を保存する（4.3）。
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    login_id TEXT NOT NULL UNIQUE COLLATE BINARY,
    password_hash TEXT NOT NULL
);

-- ログイン試行を保存する（4.4）。users への外部キーは付けない。
CREATE TABLE IF NOT EXISTS login_attempts (
    login_id TEXT PRIMARY KEY NOT NULL COLLATE BINARY,
    failed_count INTEGER NOT NULL DEFAULT 0 CHECK (failed_count >= 0),
    locked_until TEXT
);

-- ログインセッションを保存する（F-10）。
-- 列の定義は docs/database-design.md 4.2 が正。ここでは同じ内容を SQL にしている。
CREATE TABLE IF NOT EXISTS sessions (
    -- セッション ID の SHA-256 ハッシュ（16進数64文字）。Cookie の値そのものは保存しない（A-1）。
    session_hash TEXT PRIMARY KEY NOT NULL,
    -- ログインしている利用者の ID（users.id を参照。G-01）。
    user_id INTEGER NOT NULL REFERENCES users(id),
    -- 画面の CSRF 対策用トークン。
    csrf_token TEXT NOT NULL,
    -- セッションを作成した日時（保存用の文字列、日本時間）。
    created_at TEXT NOT NULL,
    -- 最後に操作した日時。期限判定に使う。
    last_operated_at TEXT NOT NULL
);
