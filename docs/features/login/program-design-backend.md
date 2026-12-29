# プログラム設計：ログイン（バックエンド）

本書は、プログラム設計（[program-design.md](program-design.md)）のうち、バックエンド（PHP の JSON API）の節（3.1〜3.9）を記載する。フロントエンドの節は [program-design-frontend.md](program-design-frontend.md) に記載する。

詳細設計（[detailed-design.md](detailed-design.md)）の処理（L-xx）、データ（3.x）、仮案（K-xx）と対応付けて記載する。セッションの作成、確認、ログアウトは [session/program-design.md](../session/program-design.md) の処理を呼び出す。

製品コードの1ファイルを1つの節に対応させる。節番号は program-design.md と同じにする。

## 3. 各ファイルの仕様（バックエンド）

### 3.1 FB-01 `src/Login/LoginController.php`（API の処理）

| 項目 | 内容 |
|---|---|
| 目的 | ログイン（L-01）とログイン画面の準備（L-02）の処理を行い、応答を組み立てる。 |
| 依存先 | FB-02、FB-03、FB-07、session の SessionService、session の SessionCookie、session の SessionAlreadyActiveException |
| 入力 | 要求の本文（利用者 ID、パスワード）、セッション Cookie の値、ログイン用トークンの Cookie の値、ヘッダー X-CSRF-Token の値（F-09 の入口で取り出す） |
| 出力 | 状態コード、ヘッダー（Set-Cookie を含む）、本文（JSON）の配列。F-09 で応答にする。 |

#### 処理

| 処理 | 入力 | 処理内容 | 出力（JSON） |
|---|---|---|---|
| ログインする（L-01） | 本文、セッション Cookie、ログイン用トークン（Cookie）、X-CSRF-Token | 下記「ログインの手順」に従う。 | 200、400、401、403、409、500 |
| ログイン画面を準備する（L-02） | セッション Cookie、ログイン用トークン（Cookie） | ログイン中なら 200 を返す。未ログインなら、ログイン用トークンを作り直して Cookie に設定し、応答にも含める（T-L04）。 | 200 `{"loggedIn": true}` または 200 `{"loggedIn": false, "loginToken": "..."}` |

#### メソッド

- `__construct(LoginService $service, LoginInputValidator $validator, LoginTokenCookie $loginCookie, SessionService $sessions, SessionCookie $sessionCookie)`
- `login(array $body, ?string $sessionCookie, ?string $loginCookie, ?string $headerToken): array`（L-01）
  1. `SessionService::current($sessionCookie)` を呼ぶ。セッションが有効なら 409 `{"message": "すでにログインしています。ログアウトしてから、再度ログインしてください。"}` を返す（L-01 手順 1）。
  2. `LoginTokenCookie::matches($loginCookie, $headerToken)` が偽なら 403 を返す（手順 2、K-101）。応答の文言は詳細設計 5. に従う。
  3. `LoginInputValidator::validate($body)` を呼ぶ。
     - 空の項目があれば 400 `{"message": "利用者 ID とパスワードを入力してください。"}`。
     - 形式の誤り（V-L01、V-L02 の文字数）なら 401 の共通メッセージを返す。失敗回数は数えない（手順 3）。
     - パスワードが 72 バイトを超えれば 400 `{"message": "パスワードの長さが上限を超えています。"}` を返す（仮案 T-L06）。
  4. `LoginService::login($loginId, $password, $sessionCookie)` を呼ぶ（手順 4〜8）。
     - 結果が成功なら、`SessionCookie::setValue` でセッション Cookie を設定し、`LoginTokenCookie::expire()` でログイン用トークンを削除する。200 `{"userId": n, "csrfToken": "..."}` を返す（T-L02）。
     - 結果が失敗（ロック中を含む）なら 401 の共通メッセージを返す。
  5. 例外が出たら、内容を `error_log` に記録し、500 `{"message": "ログインできませんでした。時間をおいて再度お試しください。"}` を返す（T-L05）。
- `prepare(?string $sessionCookie): array`（L-02）
  1. `SessionService::current($sessionCookie)` が有効なら 200 `{"loggedIn": true}` を返す。
  2. 無効なら `LoginTokenCookie::issue()` で新しいトークンを作り、Cookie に設定して返す。200 `{"loggedIn": false, "loginToken": "..."}`。
  - `$loginCookie` は、この処理では使わない（画面を開くたびにトークンを作り直すため。仮案 T-L04）。

#### ログインの手順（L-01 の対応）

| 手順 | 処理 | 対応する詳細設計 |
|---|---|---|
| 1 | セッションの確認（ログイン中なら 409） | L-01 手順 1 |
| 2 | トークンの比較（不一致、欠落なら 403） | L-01 手順 2、K-101 |
| 3 | 入力の形式の確認（空は 400、形式の誤りは 401） | L-01 手順 3、V-L01、V-L02 |
| 4〜8 | 認証、失敗回数、ロック、セッションの作成（FB-02 に委譲） | L-01 手順 4〜8 |

- 手順 3 の検証は、フロントエンド（FF-02）と同じ規則を用いる。ただし、検証の結果は本処理が正とする（詳細設計 2.1）。
- 本体の JSON が読めない場合、F-01 は空の配列を渡す（結果として 400 になる）。

### 3.2 FB-02 `src/Login/LoginService.php`（処理の実行）

#### 定数

- `MAX_FAILURES = 5`（K-03、仮案 T-L08）
- `LOCK_MINUTES = 15`（K-03、仮案 T-L08）

#### 依存先

FB-03 の利用は FB-01 に任せる。本クラスは、FB-04、FB-05、FB-06、session の SessionService、F-07、F-08（PDO）に依存する。

#### メソッド

- `__construct(PDO $pdo, UserRepository $users, LoginAttemptRepository $attempts, PasswordVerifier $verifier, SessionService $sessions, JstClock $clock)`
- `login(string $loginId, string $password, ?string $sessionCookie): array`
  - 戻り値は `['status' => 'success', 'userId' => int, 'csrfToken' => string, 'cookieValue' => string]`（`cookieValue` はセッション Cookie の値） または `['status' => 'failed']`。
  - 手順は次のとおり。

| 手順 | 処理 | 詳細設計 |
|---|---|---|
| 1 | `attempts->find($loginId)` で、ログイン試行の行を取る（行がなければ null）。 | L-01 手順 4、B-3 |
| 2 | 行があり、`locked_until` が現在時刻より後なら、パスワードを確認せずに `failed` を返す（ロック中）。失敗回数は増やさない。 | L-01 手順 4、K-02、K-102（案 B） |
| 3 | `users->findByLoginId($loginId)` で利用者を取る（大文字と小文字を区別する）。 | L-01 手順 5 |
| 4 | `verifier->verify(利用者のハッシュ値またはnull, $password)` を呼ぶ。利用者が存在しない場合も、ダミーのハッシュで確認する。 | L-01 手順 6、K-04 |
| 5 | 成功（利用者が存在し、確認も成功）なら、成功の処理（手順 8）へ進む。 | L-01 手順 8 |
| 6 | 失敗なら、失敗の処理（手順 7）へ進む。 | L-01 手順 7 |

- 成功の処理（トランザクション内）
  1. 行があれば `attempts->reset($loginId)` で失敗回数を 0、ロック解除日時を NULL にする（行は作らない）。
  2. `sessions->create($userId, $sessionCookie)` でセッションを作る（session の SessionService）。戻り値のセッション Cookie の値と CSRF トークンを返す。
  3. コミットし、`status` を `success` にして返す。
  - T-L09（session 設計 3.3、3.4 で確認済み）：トランザクションは本クラスの PDO で開始する。`SessionService::create` は独自のトランザクションを開始しない。
  - `sessions->create` が例外を投げた場合（F-05 の `SessionAlreadyActiveException` を含む）は、ロールバックしてから例外を呼び出し元（FB-01）へ渡す。
- 失敗の処理（トランザクション内）
  1. 行があり、ロック解除日時を過ぎていれば、失敗回数を 0 から数え直す（`reset` を呼び、以降の計数の基準を 0 にする。B-6、K-09）。
  2. 利用者が存在しない場合は、ここで終了する（行を作らず、数えない。B-3）。
  3. 利用者が存在する場合は、失敗回数を 1 増やす。新しい失敗回数が `MAX_FAILURES` 以上なら、ロック解除日時を `JstClock` の現在時刻に `LOCK_MINUTES` を加えた値にする（K-03）。それ以外は NULL にする。
  4. `attempts->save($loginId, 失敗回数, ロック解除日時)` で保存する（行がなければ作る）。
  5. コミットし、`status` を `failed` にして返す。
- 日時は F-07 の日本時間の文字列（「YYYY-MM-DD HH:MM:SS」）で扱う。
- トランザクションの中では、パスワードの確認（`password_verify`）を行わない。手順 4 は、トランザクションの開始前に行う。
- 例外は呼び出し元（FB-01）へ伝える。本クラスでは握りつぶさない。

### 3.3 FB-03 `src/Login/LoginInputValidator.php`（入力の検証）

#### 目的

利用者 ID とパスワードの形式を確認する（V-L01、V-L02、K-06、K-07）。

#### メソッド

- `validate(array $body): ?string`
  - 戻り値は、誤りがなければ null。誤りがあれば次のいずれかを返す。
    - `empty`：利用者 ID またはパスワードが空、または文字列でない。
    - `format`：利用者 ID が 1〜64 文字の ASCII 英数字でない、またはパスワードが 12〜64 文字でない。
    - `password_too_long`：パスワードが 72 バイトを超える（仮案 T-L06）。
  - 検証の順序は、`empty`、`password_too_long`、`format` の順とする。
- 利用者 ID の規則（V-L01）：正規表現 `/^[A-Za-z0-9]{1,64}$/` に一致すること。大文字と小文字は区別する（K-06）。
- パスワードの規則（V-L02）：文字数（UTF-8 の文字数）が 12 以上 64 以下であること。文字の種類の制限は設けない（R-009、K-07）。
- 72 バイトの判定は、文字数の判定より先に、バイト数（`strlen`）で行う。

### 3.4 FB-04 `src/Login/UserRepository.php`（利用者の読み取り）

#### 目的

users テーブル（利用者）から、ログイン ID で利用者を取り出す。本機能では読み取りだけを行う（登録は未確定事項 G-08 の利用者管理機能で扱う）。

#### メソッド

- `__construct(PDO $pdo)`（F-08 の接続を受け取る）
- `findByLoginId(string $loginId): ?array`
  - SQL は、プリペアドステートメントで `WHERE login_id = :login_id` を用いる。
  - 戻り値は `['id' => int, 'password_hash' => string]` または null。
  - 一致は、列の照合順序（COLLATE BINARY）により大文字と小文字を区別する（K-06）。

### 3.5 FB-05 `src/Login/LoginAttemptRepository.php`（ログイン試行の読み書き）

#### 目的

login_attempts テーブル（ログイン試行）の読み書きを行う。

#### メソッド

- `__construct(PDO $pdo)`
- `find(string $loginId): ?array`
  - 戻り値は `['failed_count' => int, 'locked_until' => ?string]` または null。
- `save(string $loginId, int $failedCount, ?string $lockedUntil): void`
  - 行がなければ作り、あれば更新する（`INSERT ... ON CONFLICT(login_id) DO UPDATE`）。
  - 利用者が存在する利用者 ID に対してだけ呼ぶ（B-3）。
- `reset(string $loginId): void`
  - 失敗回数を 0、ロック解除日時を NULL にする。行がなければ何もしない（行は作らない）。
- トランザクションは開始しない（FB-02 が開始する）。
- すべての SQL は、プリペアドステートメントで書く。

### 3.6 FB-06 `src/Login/PasswordVerifier.php`（パスワードの確認）

#### 目的

パスワードをハッシュ値と照合する。利用者が存在しない場合も、同じ時間がかかるように確認を行う（K-04）。

#### 定数

- `DUMMY_HASH`：`password_hash` で作成した、ダミー用のハッシュ値（固定の文字列。利用者のパスワードとは関係がない）。

#### メソッド

- `verify(?string $hash, string $password): bool`
  - `$hash` が null のときは、`DUMMY_HASH` と照合し、結果に関係なく false を返す。
  - `$hash` があるときは、`password_verify($password, $hash)` の結果を返す。

### 3.7 FB-07 `src/Login/LoginTokenCookie.php`（ログイン用トークンの Cookie）

#### 目的

ログイン用トークン（K-101）の発行、読み取り、比較、削除を行う。Cookie の設定は、session の SessionCookie と同じ方法（送信部を注入する）で行う。

#### 定数

- `NAME = 'avocado_login_token'`

#### 属性

- Cookie の属性：HttpOnly、Secure、SameSite=Lax、Path=/、有効期限なし（K-101）。

#### メソッド

- `__construct(callable $sender, SessionToken $token)`
  - `$sender` は、Cookie の送信部（テストでは差し替える）。
- `issue(): string`
  - `SessionToken::newCsrfToken()` で 64 桁の 16 進数の値を作り、Cookie に設定して返す（T-L03）。
- `readValue(?string $cookieHeaderValue): ?string`
  - 要求の Cookie から、NAME の値を取り出す。ない場合は null。
- `matches(?string $cookieValue, ?string $headerValue): bool`
  - 両方が空でないこと、かつ、`hash_equals` で一致することを確かめる（K-101）。
- `expire(): void`
  - Cookie を削除する（有効期限を過去にする）。ログイン成功時に呼ぶ。

### 3.8 FB-08 `database/schema.sql`（テーブルの定義：users、login_attempts を追記）

#### 目的

login 機能で使うテーブルの定義を追記する。根拠は database-design.md の 4.3、4.4 である。

#### 追記する定義

| テーブル | 物理名（論理名）と列 | 備考 |
|---|---|---|
| users（利用者） | id（利用者番号、INTEGER、主キー、自動採番）、login_id（ログインID、TEXT、一意、NOT NULL、COLLATE BINARY）、password_hash（パスワードハッシュ値、TEXT、NOT NULL） | `CREATE TABLE IF NOT EXISTS`（database-design.md 3.） |
| login_attempts（ログイン試行） | login_id（ログインID、TEXT、主キー、NOT NULL、COLLATE BINARY）、failed_count（連続失敗回数、INTEGER、NOT NULL、既定値 0）、locked_until（ロック解除日時、TEXT、NULL 可） | 外部キーは付けない（database-design.md 5.） |

- 各テーブルの先頭のコメントに、根拠（login/detailed-design.md 3.1、3.2）を記載する。
- 列の論理名は、コメントの中に記載する（SQL の列名は物理名のみ）。
- sessions テーブルの定義は session 機能の FB 扱いであり、本機能では変更しない。ただし、sessions.user_id の外部キー（users.id）が効くため、DB 接続ごとに `PRAGMA foreign_keys = ON` を設定する（F-08 の仕様。session 設計に従う）。

### 3.9 FB-09 `public/api/index.php`（API の入口。login の経路を追加）

#### 目的

本機能の経路を追加し、FB-01 の処理を呼び出す。経路の振り分けの方針は routing 設計に従う（docs/features/routing/program-design.md）。

#### 追加する経路（仮案 T-L01）

| 経路 | 処理 | 呼び出し先 |
|---|---|---|
| `POST /api/login` | ログイン（L-01） | FB-01 `LoginController::login` |
| `GET /api/login/prepare` | ログイン画面の準備（L-02） | FB-01 `LoginController::prepare` |

- L-03（ログアウト）は session の `POST /api/session/logout`、L-04（状態の確認）は session の `GET /api/session` を使う（session 設計 T-01）。
- 入口で、要求の Cookie（`avocado_session`、`avocado_login_token`）と、ヘッダー `X-CSRF-Token`（PHP では `$_SERVER['HTTP_X_CSRF_TOKEN']`）を取り出し、FB-01 に渡す。
- 応答は F-09 の `JsonResponse` で組み立てる。FB-01 が返した Set-Cookie は、そのまま応答に含める。
- 経路の名前（`/api/login`、`/api/login/prepare`）は未確定事項 G-01 で回答済み（仮案 T-L01 のとおり確定）。
- 登録されていない経路と、対応していない HTTP メソッドの扱いは routing 設計に従う。

## 4. 未確定事項（バックエンド）

未確定事項は [program-design.md](program-design.md) の 4. に記載する（G-01）。

## 5. 仮案（バックエンド）

仮案は [program-design.md](program-design.md) の 5. に記載する（T-L01〜T-L09）。本書で新たに置いた仮案は次のとおり。

| 番号 | 内容 |
|---|---|
| T-L09 | session 設計 3.3、3.4 で確認済み。ログインの成功と失敗の処理では、本機能の PDO でトランザクションを開始する。`SessionService::create` が例外を投げた場合は、ロールバックしてから呼び出し元へ例外を渡す。 |
