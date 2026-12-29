# プログラム設計：ログイン

本書は、ログイン機能のプログラム設計の全体（対応表、ファイル構成、依存関係、未確定事項、仮案、変更履歴）を記載する。

- バックエンド（PHP の JSON API）の節（3.1〜3.9）は [program-design-backend.md](program-design-backend.md) に記載する。
- フロントエンド（HTML、CSS、JavaScript）の節（3.10〜3.15）は [program-design-frontend.md](program-design-frontend.md) に記載する。

詳細設計（[detailed-design.md](detailed-design.md)）の処理（L-xx）、画面（2.x）、データ（3.x）、仮案（K-xx）と対応付けて記載する。セッションの作成、確認、ログアウトの処理は [session/program-design.md](../session/program-design.md) に従い、本機能はその呼び出しだけを記載する。

製品コードの1ファイルを1つの節に対応させる。節番号は本書の 3. の番号と一致させる。

## 1. 対応する設計

| 詳細設計の項目 | 本書の項目 |
|---|---|
| 2.1 ログイン画面（SC-03） | 3.10（FF-01）、3.11（FF-02）、3.14（FF-05） |
| 2.2 仮のトップ画面（SC-04） | 3.12（FF-03）、3.13（FF-04）、3.14（FF-05） |
| 3.1 利用者（users） | 3.8（FB-08） |
| 3.2 ログイン試行（login_attempts） | 3.8（FB-08）、3.5（FB-05） |
| 3.3 パスワードの規則（禁止パスワード一覧 K-08） | 未実装（アカウント管理機能で使用する。本機能では扱わない） |
| 3.4 技術構成 | 2.（ファイル構成）、3.6（FB-06） |
| 4. L-01 ログイン | 3.1（FB-01）、3.2（FB-02）、3.3（FB-03）、3.4（FB-04）、3.5（FB-05）、3.6（FB-06）、3.7（FB-07）、3.9（FB-09） |
| 4. L-02 ログイン画面の準備 | 3.1（FB-01）、3.7（FB-07）、3.9（FB-09） |
| 4. L-03 ログアウト | 3.10〜3.13（FF-01〜FF-04）、3.9（FB-09）。処理本体は session の SessionController::logout |
| 4. L-04 ログイン状態の確認 | 3.13（FF-04）。処理本体は session の SessionController::state |
| 5. 応答（409、400、401、403、500、200） | 3.1（FB-01）、3.2（FB-02） |

## 2. ファイル構成

### 2.1 名前空間

- `App\Login\` は `src/Login/` に対応する（composer.json の PSR-4 設定に従う）。
- フロントエンドのファイルは `public/` 配下に置く。

### 2.2 ファイル一覧

| 番号 | ファイル | 区分 | 節 |
|---|---|---|---|
| FB-01 | `src/Login/LoginController.php` | バックエンド | 3.1 |
| FB-02 | `src/Login/LoginService.php` | バックエンド | 3.2 |
| FB-03 | `src/Login/LoginInputValidator.php` | バックエンド | 3.3 |
| FB-04 | `src/Login/UserRepository.php` | バックエンド | 3.4 |
| FB-05 | `src/Login/LoginAttemptRepository.php` | バックエンド | 3.5 |
| FB-06 | `src/Login/PasswordVerifier.php` | バックエンド | 3.6 |
| FB-07 | `src/Login/LoginTokenCookie.php` | バックエンド | 3.7 |
| FB-08 | `database/schema.sql`（users、login_attempts の定義を追記） | データ | 3.8 |
| FB-09 | `public/api/index.php`（ログインの経路を追記） | バックエンド（既存の入口に追記） | 3.9 |
| FF-01 | `public/login.html` | フロントエンド | 3.10 |
| FF-02 | `public/js/login.js` | フロントエンド | 3.11 |
| FF-03 | `public/top.html` | フロントエンド | 3.12 |
| FF-04 | `public/js/top.js` | フロントエンド | 3.13 |
| FF-05 | `public/js/login-api.js` | フロントエンド | 3.14 |
| FF-06 | `public/css/login.css` | フロントエンド | 3.15 |

### 2.3 既存の機能から再利用するファイル（本機能では変更しない）

| ファイル | 内容 | 本機能での使い方 |
|---|---|---|
| session の SessionService（`src/Session/SessionService.php`） | セッションの確認、作成 | `current()`（L-01 手順 1、L-02）、`create()`（L-01 手順 8） |
| session の SessionController（`src/Session/SessionController.php`） | 状態確認、ログアウト | L-04、L-03 の処理本体 |
| session の SessionCookie（`src/Session/SessionCookie.php`） | セッション Cookie の設定 | 成功時の設定、ログアウト時の削除 |
| session の SessionToken（`src/Session/SessionToken.php`） | 乱数の生成、ハッシュ、比較 | ログイン用トークンの生成（`newCsrfToken()`、仮案 T-L03） |
| session の SessionAlreadyActiveException | ログイン中の例外 | 本機能の L-01 では事前確認で 409 を返すため、通常は発生しない。念のため 409 に対応付ける |
| F-07 `src/Support/JstClock.php` | 日本時間の現在日時 | ロック期限の計算と判定、登録の日時 |
| F-08 `src/Database/Connection.php` | PDO の接続 | users、login_attempts の読み書き、トランザクション |
| F-09 `src/Support/JsonResponse.php` | JSON 応答の組み立て | 全応答 |

### 2.4 保存先

- SQLite のファイルは、セッションと同じ DB ファイルを使う（database-design.md 1.）。

## 3. 依存関係

```
FF-01 login.html ─ FF-02 login.js ─ FF-05 login-api.js ─ fetch ─▶ FB-09 public/api/index.php
FF-03 top.html ─ FF-04 top.js ─ FF-05 login-api.js                  │
                                                                    ▼
                                                  FB-01 LoginController
                                                   │        │          │
                                    FB-03 Validator  FB-02 LoginService  FB-07 LoginTokenCookie
                                                   │   │   │   │   └ session SessionService / SessionController
                                 FB-04 UserRepository  │   FB-06 PasswordVerifier
                                  FB-05 LoginAttemptRepository   │
                                                   └──── F-08 Connection（PDO）─ SQLite（users、login_attempts、sessions）
```

- FB-02 は、FB-03〜FB-07、session の SessionService、F-07、F-08 に依存する。
- SQLite へのアクセスは、FB-04、FB-05、session の SessionRepository（PHP のみ）に限る。フロントエンドは直接アクセスしない。

## 4. 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| G-01 | 【回答済み】画面のファイル名（`login.html`、`top.html`）と API の経路名（`/api/login`、`/api/login/prepare`）の決定。routing 設計、session 設計（T-01）と合わせて決める必要があり、後から変えると複数の箇所を直すため。回答：T-L01 の仮案どおりとする（画面 `login.html`、`top.html`、経路 `POST /api/login`、`GET /api/login/prepare`）。反映先：本書 5. T-L01、バックエンド 3.9、フロントエンド 3.10（login.html）、3.12（top.html）。 | 依頼者（kazuaki-ishihara） |

回答済みの項目（参照のみ）：詳細設計 K-101（ログイン用トークンは Cookie と応答の両方で返し、X-CSRF-Token で比較する。案 A）、K-102（ロック中の利用者は、パスワードの確認を省略する。案 B）。

## 5. 仮案

| 番号 | 内容 |
|---|---|
| T-L01 | 経路は、`POST /api/login`（L-01）、`GET /api/login/prepare`（L-02）とする。L-03、L-04 は session の経路（T-01）を使う。画面は `login.html`、`top.html` とする（G-01 で確定済み）。 |
| T-L02 | ログイン成功（200）の応答は `{"userId": n, "csrfToken": "..."}` とする。session の T-04 と同じ項目名。 |
| T-L03 | ログイン用トークンは、session の `SessionToken::newCsrfToken()`（32 バイトの乱数を 64 桁の 16 進数にしたもの）で作る。 |
| T-L04 | ログイン画面の準備（L-02）の応答は、ログイン中なら 200 `{"loggedIn": true}`、未ログインなら 200 `{"loggedIn": false, "loginToken": "..."}` とする。画面を開くたびに、トークンを作り直して Cookie を上書きする。 |
| T-L05 | 500（予期しない例外）の利用者向け文言は「ログインできませんでした。時間をおいて再度お試しください。」とする。例外の内容は error_log に記録し、利用者には返さない（session の T-03 と同じ）。 |
| T-L06 | 詳細設計 5. の表に、パスワードが 72 バイトを超えた場合の応答（400、「パスワードの長さが上限を超えています。」、K-07）を追記する。詳細設計 5. は現在この応答を含まないため、詳細設計の修正が必要（本書の承認後に別途行う）。 |
| T-L07 | 通信の失敗（画面側で応答を得られない場合）の文言は「通信に失敗しました。時間をおいて再度お試しください。」とする。 |
| T-L08 | ロックの期間（15 分）、失敗の上限（5 回）は、LoginService の定数とする（K-03）。 |
| T-L09 | T-L09（session 設計 3.3、3.4 で確認済み）：ログインの成功と失敗の処理は、LoginService の PDO でトランザクションを開始する。`SessionService::create` は独自にトランザクションを開始しない。`create` が例外を投げた場合は、ロールバックしてから呼び出し元へ渡す。 |
| T-L10 | ログイン用トークンは、画面の変数に保持して `X-CSRF-Token` で送る。Cookie は HttpOnly のため、スクリプトからは読まない。 |
| T-L11 | ログイン後の画面（SC-04）の CSRF トークンは、画面の変数だけに保持する（Cookie や localStorage には保存しない）。 |

## 6. 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-29 | 初版作成（バックエンドとフロントエンドに分けて記載。本書はファイル構成、依存関係、未確定事項、仮案を記載） | kazuaki-ishihara |
| 2 | 2026-12-29 | T-L09 を session 設計 3.3、3.4 で確認済みとし、create が例外を投げた場合のロールバックを追記 | kazuaki-ishihara |
| 3 | 2026-12-30 | 形式違反の状態コードを 400 に統一（program-design-backend.md の 3.1 の手順 3、処理の表を変更） | kazuaki-ishihara |
