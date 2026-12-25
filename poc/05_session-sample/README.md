# POC 05: セッション（学習用サンプル）

セッション技術仕様（`docs/features/session/`）の流れを、小さな PHP プログラムで動かして理解するための学習用サンプルです。

> 注意：このサンプルは学習用です。製品コード（`src/Session/` とは別物）ではないため、承認フローや TDD の対象ではありません。

## 目的

- ログイン時にセッションを作り、Cookie でブラウザと結び付ける流れを確認する。
- 最終操作時刻から 60 分で期限切れになる仕組み（スライド式）を確認する。
- CSRF トークンをログイン時に発行し、更新系リクエストで照合する流れを確認する。
- 「1 つのブラウザには 1 つのセッション」「ログアウトはそのブラウザだけ」というルールを確認する。

## 起動方法

```bash
cd poc/05_session-sample
php -S localhost:8080 -t public
```

初回アクセス時に `database/session-sample.sqlite` が作られ、学習用ユーザ `demo` / パスワード `password` が登録されます。

## API

| メソッド | パス | 説明 | 成功 | 失敗 |
|---|---|---|---|---|
| POST | `/api/index.php/login` | ログインして Cookie を発行する | 200（`csrf_token` を返す） | 401（ID・パスワード誤り）、409（すでにログイン中） |
| GET | `/api/index.php/me` | ログイン状態を返す。期限を延長する | 200 | 401 |
| POST | `/api/index.php/logout` | このブラウザのセッションを消す。`X-CSRF-Token` ヘッダが必要 | 200 | 401、403（CSRF 不一致） |

## 構成（設計との対応）

| ファイル | 役割 | 設計 ID |
|---|---|---|
| `public/api/index.php` | 入口。ルーティングと依存の組み立て | - |
| `src/Session/SessionCookie.php` | Cookie の読み書き（属性：HttpOnly、Secure、SameSite=Lax） | F-01 |
| `src/Session/SessionToken.php` | 乱数の発行、SHA-256 ハッシュ、定数時間比較 | F-02 |
| `src/Session/SessionRepository.php` | `sessions` テーブルへの SQL | F-03 |
| `src/Session/SessionService.php` | 期限判定、セッション作成、CSRF 照合、ログアウト | F-04 |
| `src/Session/SessionAlreadyActiveException.php` | 二重ログインの例外 | F-05 |
| `src/Session/SessionController.php` | API の受付と応答 | F-06 |
| `src/JstClock.php` | JST の時刻 | F-07 |
| `src/Database.php` | SQLite 接続とスキーマ作成 | F-08 |
| `src/JsonResponse.php` | JSON 応答 | F-09 |
| `src/UserRepository.php` | 学習用ユーザの検索（セッションの仕様外の補助） | - |
| `database/schema.sql` | `sessions` と `users` のテーブル | F-10 |

## 動作確認（curl）

Cookie の `Secure` 属性のため、HTTP の `localhost` では curl の Cookie jar が使えません。ここでは `Set-Cookie` の値を読み取って、手で `Cookie` ヘッダに付けます。

```bash
BASE=http://localhost:8080/api/index.php

# 1. ログイン（Set-Cookie と csrf_token を確認）
curl -si -X POST "$BASE/login" -H 'Content-Type: application/json' \
  -d '{"login_id":"demo","password":"password"}'

# 2. Set-Cookie の avocado_session=... の値を SID に入れて /me を呼ぶ
SID=ここに値を入れる
curl -s "$BASE/me" -H "Cookie: avocado_session=$SID"

# 3. もう一度ログインすると 409 になる
curl -s -X POST "$BASE/login" -H "Cookie: avocado_session=$SID" -H 'Content-Type: application/json' \
  -d '{"login_id":"demo","password":"password"}'

# 4. CSRF トークンが違うと 403
curl -s -X POST "$BASE/logout" -H "Cookie: avocado_session=$SID" -H 'X-CSRF-Token: wrong'

# 5. 正しい CSRF トークンでログアウト（csrf_token は手順 1 or /me の値）
CSRF=ここに値を入れる
curl -s -X POST "$BASE/logout" -H "Cookie: avocado_session=$SID" -H "X-CSRF-Token: $CSRF"

# 6. ログアウト後は 401
curl -s "$BASE/me" -H "Cookie: avocado_session=$SID"
```

期限切れの確認は、`database/session-sample.sqlite` の `sessions.last_operated_at` を 61 分以上前の時刻に書き換えてから `/me` を呼ぶと、401 になります。

## 読むと理解が深まるポイント

1. **セッション ID は保存しない**：DB には `SHA-256(セッションID)` だけを置きます（`SessionToken::hash`）。
2. **期限は「最終操作時刻」で判定**：`SessionService::current()` が `last_operated_at` を見て、操作のたびに延長します。
3. **ちょうど 60 分は有効、61 分で期限切れ**：比較は `>` で行います。
4. **CSRF トークンはセッションに紐づく**：ログイン時に作り、更新系では `hash_equals` で照合します。
5. **ログイン中の二重ログインは 409**：Cookie のセッションが有効かどうかで判断します。
6. **ログアウトは 1 ブラウザ分だけ**：`sessions` から、その Cookie のハッシュの行だけを削除します。

## 本番設計との違い

| 項目 | このサンプル | 本番設計 |
|---|---|---|
| Cookie の送信 | `setcookie` を直接呼ぶ | 送信処理をコンストラクタで差し替え可能にする（T-07 仮案、テスト用） |
| 認証 | 学習用に `users` テーブルを 1 件だけ用意 | 既存の利用者管理を使う（既存 API の認証は範囲外、Q-007） |
| 期限切れの掃除 | 参照時に該当行だけ削除 | 同じ（A-6） |
| 同時実行 | 考慮しない | SQLite のロック競合の扱いは製品コードのルールに従う |
| テスト | なし | 単体・結合テストは `tests/` 側で実施（製品コードとは別管理） |
