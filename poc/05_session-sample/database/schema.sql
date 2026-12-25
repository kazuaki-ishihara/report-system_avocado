-- セッション学習用 POC のスキーマ
-- 設計: docs/features/session/program-design.md の F-10 に準拠（学習用に users を追加）

-- ユーザ（学習用。ログインIDとパスワードのハッシュだけを持つ）
CREATE TABLE IF NOT EXISTS users (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    login_id      TEXT    NOT NULL UNIQUE,
    password_hash TEXT    NOT NULL
);

-- セッション
-- session_hash : セッションID（64文字の16進）を SHA-256 で変換したもの。生のIDは保存しない（A-1）
-- csrf_token   : ログイン時に発行する CSRF トークン（A-2）
-- created_at / last_operated_at : 'YYYY-MM-DD HH:mm:ss'（JST）。最終操作時刻から 60 分で期限切れ（A-4, A-7）
CREATE TABLE IF NOT EXISTS sessions (
    session_hash      TEXT    PRIMARY KEY,
    user_id           INTEGER NOT NULL,
    csrf_token        TEXT    NOT NULL,
    created_at        TEXT    NOT NULL,
    last_operated_at  TEXT    NOT NULL
);
