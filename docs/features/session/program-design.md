# プログラム設計：セッション

詳細設計（[detailed-design.md](detailed-design.md)）の処理（P-01〜P-05）、データ（3.1 の sessions）、応答（5.）、仮案（S-01〜S-09）と対応付けて記載する。
製品コードの1ファイルを1つの節に対応させる。

本機能は利用者の画面を持たない（詳細設計の冒頭）。そのため、フロントエンドのファイルは本書に含めない。ログイン画面と、ログイン処理そのものは login 機能で定める。

本機能は PHP 8.3 のバックエンド（JSON API）のみで構成する（CLAUDE.md の技術構成、基本設計 6.）。

「未確定事項」は、詳細設計までに記載がなく、AI が仮の案を置いたものである。回答を得たものは「【回答済み】」と付けて、表に残す。

## 1. 対応する設計

| 詳細設計の項目 | 本書での記載 |
|---|---|
| 2. Cookie（名前、属性、有効期限、無効化） | 3.1 `src/Session/SessionCookie.php` |
| 3.1 セッションの項目（sessions） | 3.6 `database/schema.sql`、3.3 `src/Session/SessionRepository.php` |
| 3.2 保存先（PDO、同じ DB ファイル、テーブルを分ける） | 3.3 `src/Session/SessionRepository.php`、3.7 `src/Database/Connection.php`（既存の利用） |
| 4. 処理 P-01（有効なセッションを確認する） | 3.4 `src/Session/SessionService.php`（current） |
| 4. 処理 P-02（セッションを作成する） | 3.4 `src/Session/SessionService.php`（create）、3.2 `src/Session/SessionToken.php`、3.5 `src/Session/SessionAlreadyActiveException.php` |
| 4. 処理 P-03（CSRF トークンを照合する） | 3.4 `src/Session/SessionService.php`（verifyCsrf）、3.2 `src/Session/SessionToken.php`（matches） |
| 4. 処理 P-04（ログアウトする） | 3.4 `src/Session/SessionService.php`（logout）、3.1 `src/Session/SessionCookie.php`（expire） |
| 4. 処理 P-05（ログイン状態と CSRF トークンを返す） | 3.8 `src/Session/SessionController.php`（state） |
| 5. 応答（401、403、409） | 3.8 `src/Session/SessionController.php`（401、403）、3.5 `src/Session/SessionAlreadyActiveException.php`（409 は login 機能の Controller が変換） |
| 6. 仮案 S-01、S-03、S-04 | 3.1、3.2 |
| 6. 仮案 S-08、S-09 | 3.8 |

## 2. ファイル構成

| 番号 | ファイル（予定） | 区分 | 責務 |
|---|---|---|---|
| F-01 | `src/Session/SessionCookie.php` | バックエンド | Cookie の名前、値の読み取り、設定と失効（属性を含む）。 |
| F-02 | `src/Session/SessionToken.php` | バックエンド | 乱数によるセッション識別子と CSRF トークンの生成、ハッシュ値の計算、CSRF トークンの照合（定数時間の比較）。 |
| F-03 | `src/Session/SessionRepository.php` | バックエンド | sessions テーブルへの追加、検索、最終操作日時の更新、削除。 |
| F-04 | `src/Session/SessionService.php` | バックエンド | セッションの確認（P-01）、作成（P-02）、CSRF 照合（P-03）、ログアウト（P-04）。 |
| F-05 | `src/Session/SessionAlreadyActiveException.php` | バックエンド | ログイン中にログインしようとしたことを表す例外（P-02 手順 1、409）。 |
| F-06 | `src/Session/SessionController.php` | バックエンド | ログイン状態の取得（P-05）とログアウトの要求の受付。要求の読み取りと、JSON 応答の組み立て。 |
| F-07 | `src/Support/JstClock.php` | バックエンド（既存） | 日本時間の現在日時の取得と、保存用の文字列の生成。report-register の F-07 を利用する。 |
| F-08 | `src/Database/Connection.php` | バックエンド（既存） | SQLite への PDO 接続の作成。report-register の F-08 を利用する。 |
| F-09 | `src/Support/JsonResponse.php` | バックエンド（既存） | JSON 応答の出力。report-register の F-09 を利用する。 |
| F-10 | `database/schema.sql` | データ（追記） | sessions テーブルの作成定義を追加する（report-register の F-10 に追記する）。 |

### 2.1 名前空間

- `src/Session/` の各クラスは `App\Session\` を基点とする（例：`src/Session/SessionService.php` → `App\Session\SessionService`）。
- 名前空間の方針は report-register の program-design.md 2.1 に従う。

## 3. 各ファイルの仕様

### 3.1 F-01 `src/Session/SessionCookie.php`（Cookie の扱い）

| 項目 | 内容 |
|---|---|
| 目的 | Cookie の名前と属性を1か所にまとめ、設定と失効を行う。 |
| 対応する処理 | 詳細設計 2.（Cookie）、P-02 手順 7、P-04 手順 4 |
| 依存先 | 送信処理（コンストラクタで受け取る。既定は PHP の標準関数 `setcookie`。仮案 T-07） |
| 入力 | 要求の Cookie（連想配列）、セッション識別子（設定時） |
| 出力 | 要求から読んだ値（または null）。応答ヘッダへの Cookie の出力 |

定数・メソッド（仮案）

| 名前 | 種別 | 引数 | 戻り値 | 仕様 |
|---|---|---|---|---|
| `NAME` | 定数 | なし | 文字列 | `avocado_session`（S-01） |
| `readValue` | メソッド | `array $cookies` | `?string` | 名前 `NAME` の値を返す。無い場合、または空文字の場合は null を返す。 |
| `setValue` | メソッド | `string $value` | `void` | 値を設定する。属性は `HttpOnly`、`Secure`、`SameSite=Lax`、`Path=/` とし、有効期限は指定しない（2.）。 |
| `expire` | メソッド | なし | `void` | 値を空文字にし、有効期限を過去の日時（Unix 時刻 1）にして送る（ログアウト時の無効化、2.）。 |

コンストラクタ（仮案 T-07）：`__construct(?callable $sender = null)`

- 送信処理 `$sender` の形式は `callable(string $name, string $value, array $options): bool` とする。`$options` のキーは `path`、`secure`、`httponly`、`samesite` とし、有効期限を指定する場合のみ `expires` を含める。
- `$sender` が null の場合は、PHP の標準関数 `setcookie` を使う。
- 単体テストでは、`$sender` に記録用の処理を渡して、名前・値・属性を確認する。応答ヘッダへの実際の出力は結合テスト（IT-IN-SESSION-004）で確認する。

送信処理をコンストラクタで受け取る理由（仮案 T-07）：

- 単体テストで Cookie の名前・値・属性を確認するため。CLI で実行する PHPUnit では、`setcookie` が出力した Set-Cookie を `headers_list()` で取得できない。そのため、送信処理を差し替えられるようにする（test-design-unit 版 4 の UT-SESSION-003、UT-SESSION-005 の確認方法と対応する）。
- 単体テストと結合テストの確認範囲を分けるため。属性の決定は本クラスが行い、単体テストは送信処理に渡される内容を確認する。実際の応答ヘッダは IT-IN-SESSION-004 で確認する。
- 本番の動作を変えないため。既定値を null（`setcookie`）とし、本番のコードは引数を渡さずに従来どおり `setcookie` を使う。
- 依存先の渡し方をそろえるため。F-06 も依存先（SessionService、SessionCookie、JsonResponse）をコンストラクタで受け取る（3.8）。

- 属性の根拠は基本設計 5.4、Q-101（HTTPS を使うため Secure を付ける）に従う。
- 有効期限を指定しないため、期限の判定は F-04 の最終操作日時で行う（2.、S-05）。

### 3.2 F-02 `src/Session/SessionToken.php`（トークンの生成と照合）

| 項目 | 内容 |
|---|---|
| 目的 | セッション識別子と CSRF トークンを生成し、ハッシュ値を求め、CSRF トークンを照合する。 |
| 対応する処理 | P-02 手順 3〜5、P-03 手順 1〜3 |
| 依存先 | なし |

メソッド（仮案）

| メソッド | 引数 | 戻り値 | 仕様 |
|---|---|---|---|
| `newSessionId` | なし | `string` | 暗号学的に安全な乱数の 32 バイトを 16 進数（64 文字）にして返す（S-03）。 |
| `newCsrfToken` | なし | `string` | 同様に、32 バイトの乱数を 16 進数（64 文字）にして返す（S-04）。 |
| `hash` | `string $sessionId` | `string` | セッション識別子の SHA-256 のハッシュ値を 16 進数（64 文字）で返す（S-03、A-1）。 |
| `matches` | `?string $given`（送られた値、無い場合は null）、`string $expected`（保存された値） | `bool` | null の場合は false。長さが異なる場合は false。長さが同じ場合は定数時間の比較で判定する（P-03 手順 2）。 |

- 乱数は PHP の標準の暗号学的乱数関数で取得する。
- `newSessionId` の値は、Cookie に渡すためだけに使い、保存しない（P-02 の注記）。

### 3.3 F-03 `src/Session/SessionRepository.php`（sessions テーブルへのアクセス）

| 処理 | 入力 | 出力 | 内容 |
|---|---|---|---|
| 期限切れの削除 | 基準の日時（現在の日時から 60 分前の文字列） | なし | last_operated_at が基準の日時より前の行を、すべての利用者分まとめて削除する。ちょうど 60 分前の行は残す（S-05）。1つの SQL 文で行う（P-02 手順 2）。 |
| 追加 | session_hash、user_id、csrf_token、現在の日時（保存用の文字列） | なし | sessions に1件追加する。created_at と last_operated_at に同じ日時を設定する（P-02 手順 6）。 |
| 検索 | session_hash | `?array`（user_id、login_id、csrf_token、last_operated_at）または null | session_hash が一致する1件を返す（P-01 手順 2）。login_id は users を user_id で結合して求める（仮案 T-08）。 |
| 最終操作日時の更新 | session_hash、現在の日時 | なし | last_operated_at を現在の日時にする（P-01 手順 5）。 |
| 削除（1件） | session_hash | なし | session_hash が一致する1件を削除する（P-01 手順 4、P-04 手順 3）。 |

- 接続は F-08 から受け取る（コンストラクタ、仮案）。
- SQL は値をバインドして実行する（文字列の連結を使わない）。
- 1件の追加・更新・削除は、それぞれ1つの SQL 文で行う。トランザクションは使わない（report-register の G-05 と同じ接続の方針に従う）。
- 削除は、他のセッションに影響しない条件（session_hash の一致）でのみ行う（R-004）。

### 3.4 F-04 `src/Session/SessionService.php`（セッションの処理）

| 項目 | 内容 |
|---|---|
| 目的 | セッションの確認、作成、CSRF 照合、ログアウトの処理を行う。 |
| 対応する処理 | P-01、P-02、P-03、P-04 |
| 依存先 | F-02、F-03、F-07（現在日時）、F-05（例外） |
| 定数 | 期限（分）は 60（S-05）。 |

コンストラクタ（仮案）：`__construct(SessionRepository $repository, SessionToken $token, JstClock $clock)`

メソッド（仮案）

| メソッド | 引数 | 戻り値 | 対応する処理 | 仕様 |
|---|---|---|---|---|
| `current` | `?string $cookieValue` | `?array`（userId、loginId、csrfToken）または null | P-01 | 下記の手順 1〜6 を行う。有効なら利用者 ID、ログイン ID、CSRF トークンを返す。無効（未ログイン、期限切れを含む）なら null を返す。 |
| `create` | `int $userId`、`?string $cookieValue` | `array`（cookieValue、csrfToken） | P-02 | 下記の手順を行う。ログイン中（current が有効）の場合は F-05 を投げる。 |
| `verifyCsrf` | `?array $session`（current の結果）、`?string $givenToken` | `bool` | P-03 | `$session` が null の場合は false。それ以外は F-02 の `matches` で、保存された csrfToken と照合する。 |
| `logout` | `?string $cookieValue`、`?string $givenToken` | `bool` | P-04 | 下記の手順を行う。true は完了（Cookie を失効させる応答を返す）、false は CSRF 不一致（削除しない）。 |

current の手順（P-01）

1. `$cookieValue` が null なら、null を返す。
2. F-02 の `hash` で session_hash を求め、F-03 の検索を行う。
3. 該当が無ければ null を返す。
4. 現在の日時と last_operated_at の差が 60 分を超えていれば、F-03 の削除を行い、null を返す（S-06）。ちょうど 60 分は有効（S-05）。
5. 有効なら、F-03 の最終操作日時の更新を行う。
6. userId、loginId、csrfToken を返す。

create の手順（P-02）

1. `$cookieValue` を渡して current を呼ぶ。有効なセッションがあれば F-05 を投げる。既存のセッションは変更しない（R-006）。
2. F-03 の期限切れの削除を行う（基準の日時は F-07 の現在日時の 60 分前。G-07 の回答）。
3. F-02 の `newSessionId` でセッション識別子を作る。
4. F-02 の `newCsrfToken` で CSRF トークンを作る。
5. F-02 の `hash` でハッシュ値を求める。
6. F-03 の追加を行う（user_id は `$userId`、created_at と last_operated_at は F-07 の現在日時）。
7. セッション識別子（Cookie の値）と CSRF トークンを返す。Cookie の設定（F-01 の `setValue`）は呼び出し元（F-06、login 機能）が行う。

- 手順 1 で例外を投げた場合、F-03 への追加は行わない。

logout の手順（P-04）

1. `$cookieValue` が null なら、手順 4 へ進む。
2. current を呼ぶ。null（期限切れを含む）なら、手順 4 へ進む。
3. verifyCsrf で照合する。不一致なら、削除せず false を返す（S-07）。一致なら、F-03 の削除を行う（session_hash が一致する1件のみ）。
4. 呼び出し元が F-01 の `expire` で Cookie を失効させる。true を返す。
5. 他のセッションは変更しない（R-004）。

- 手順 3 の不一致の場合、Cookie も失効させない（呼び出し元は false を受けて、403 を返す）。

### 3.5 F-05 `src/Session/SessionAlreadyActiveException.php`（ログイン拒否の例外）

| 項目 | 内容 |
|---|---|
| 目的 | 有効なセッションがあるときのログインを、例外で呼び出し元へ伝える。 |
| 継承 | `RuntimeException`（仮案） |
| 対応する応答 | 409（詳細設計 5.、S-08）。本文の文言は login 機能の Controller が返す。 |

- 例外の内容（メッセージ）は利用者に見せない。login 機能の Controller が詳細設計 5. の文言を返す。
- 409 への変換は login 機能の Controller が行う（案 B）。`SessionAlreadyActiveException` だけを 409 にし、`RuntimeException` 全般は捕まえない。
  - 理由：`PDOException` や `UnexpectedValueException` も `RuntimeException` を継承している。`RuntimeException` を捕まえると、DB 障害などの予期しない例外も 409 になり、利用者に誤った案内が出るため。
  - 予期しない例外は、409 にせず、login 機能の Controller で 500 とし、内容は error_log に記録する（F-06 の 3.8 と同じ方針）。
  - F-06 は `create` を呼ばないため、この変換は持たない（3.8）。

### 3.6 F-10 `database/schema.sql`（sessions テーブルの定義を追記）

| 項目 | 内容 |
|---|---|
| 目的 | sessions テーブル（詳細設計 3.1）を作成する。 |
| 定義の所在 | 列・型・制約は [database-design.md](../../database-design.md) 4.2 を正とする。本節には列を記載しない。 |
| 追記内容 | `database/schema.sql` に `CREATE TABLE IF NOT EXISTS sessions` を追記する。定義の内容は database-design.md 4.2 に従う。 |
| 制約 | user_id の外部キーは、database-design.md 7. の「未確定事項 G-01」を参照。 |
| 作成の仕組み | database-design.md 1.（初期化）に従い、初回の接続時に schema.sql を実行する（F-08）。 |

- 日時の形式は database-design.md 6.（共通の規約）に従う。
- 既存の reports テーブルの定義は変更しない（database-design.md 3.）。

### 3.7 F-08 の利用（既存、report-register の F-08）

- 本機能は F-08 の接続を利用する。接続の方式（busy_timeout、DB ファイルのパス）は report-register の program-design-backend.md 3.7 に従う。
- 本機能のために F-08 を変更しない。

### 3.8 F-06 `src/Session/SessionController.php`（API の処理）

| 処理 | 入力 | 処理内容 | 出力（JSON） |
|---|---|---|---|
| ログイン状態を返す（P-05） | Cookie の値 | F-04 の `current` を呼ぶ。有効なら利用者 ID、ログイン ID、CSRF トークンを返す。無効なら未ログインの応答を返す。CSRF 照合は行わない。 | 200 `{"userId": n, "loginId": "...", "csrfToken": "..."}`、または 401 `{"message": "ログインしてください。"}`（S-08、S-09） |
| ログアウトする（P-04） | Cookie の値、ヘッダ `X-CSRF-Token` の値 | F-04 の `logout` を呼ぶ。true なら F-01 の `expire` で Cookie を失効させる。false なら CSRF 不一致の応答を返す。 | 200（完了）、または 403 `{"message": "操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。"}`（S-08） |

- 本機能の応答は、詳細設計 5. の表に従う。ログイン拒否（409）は、login 機能の Controller が F-04 の `create` を呼ぶ際に発生する。F-05 を 409 `{"message": "すでにログインしています。ログアウトしてから、再度ログインしてください。"}` に変換するのは login 機能の Controller であり、本クラスは変換しない（S-08。案 B）。
- 本クラスは `create` を呼ばず、F-05 も扱わない。ログインの処理（`create`、`setValue`）は login 機能に属する。
- 例外の内容は利用者に返さない。予期しない例外は F-09 の 500 とし、内容は error_log に記録する（仮案）。
- 要求の読み取り：Cookie は要求の Cookie、CSRF トークンは要求ヘッダ `X-CSRF-Token` から読む（K-01）。ヘッダが無い場合は null とする。

#### メソッド（仮案）

- `__construct(SessionService $service, SessionCookie $cookie, JsonResponse $json)`（JsonResponse は F-09 の利用を仮定する）
- `state(?string $cookieValue): array`（P-05。応答の配列を返す）
- `logout(?string $cookieValue, ?string $givenToken): array`（P-04。応答の配列を返す）

- 戻り値は、F-09 `JsonResponse::render` の戻り値（キー `status`、`headers`、`body`）とする（仮案 T-06）。F-06 は出力（echo やヘッダの送信）を行わない。送信は public/api/index.php（F-01）が行う。report-register の ReportController と同じ形式とする。
- 成功時のログアウトの応答の本文は `{}` とする（仮案。「未確定事項」ではない一般的な応答）。ステータスは 200。
- `state` の応答の JSON キーは、`userId`、`loginId`、`csrfToken` とする（camelCase。T-09 の回答を反映）。

## 4. 依存関係

```
F-06 → F-04, F-01, F-09
F-04 → F-02, F-03, F-07, F-05
F-03 → F-08 → (SQLite)
F-01 → (HTTP の Cookie)
login 機能（別文書）→ F-04（create）、F-01（setValue）
```

- SQLite へのアクセスは F-03 と F-08 に限る（CLAUDE.md の技術構成、product-code.md）。
- F-04 は HTTP に直接触れない（Cookie と要求ヘッダは F-06 が扱う）。
- 本機能の API の入口（経路の振り分け）は、report-register の F-01（`public/api/index.php`）に経路を追加して行う（仮案 3.9 を参照）。

### 3.9 F-01（report-register）への経路の追加（仮案）

| 経路 | メソッド | 処理 |
|---|---|---|
| `/api/session` | GET | F-06 の `state`（P-05） |
| `/api/session/logout` | POST | F-06 の `logout`（P-04） |

- 本機能の経路は仮案である。経路の追加は report-register の F-01 の変更となるため、承認を得てから製品コードに反映する。
- 既存のレポート登録（POST `/api/reports`）への CSRF 照合と、ログイン必須化は行わない（要件定義 Q-007 の残作業）。

## 5. 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| G-01 | sessions.user_id に、login 機能の利用者テーブルへの外部キーを付けるか。利用者テーブルは login 機能で作るため、その設計が決まるまで外部キーを定義できない。（F-10 の制約に影響する。）仮案：login 機能の設計時に決め、本書と F-10 を改訂する。 | 依頼者（login 機能の設計と合わせて決める） |
| G-02 | 【回答済み】案A：自動テストでは Set-Cookie の属性（Secure、HttpOnly、SameSite=Lax、Path=/、有効期限の属性なし）を確認する。API の確認は HTTP でもよい。ブラウザでの Cookie の保存とログイン状態の確認は、HTTPS の環境で人が行う。反映先：F-01（3.1 の属性の仕様）。テスト環境の文書（docs/test-environment.md）への反映は、テスト環境の文書の承認時に行う。 | 依頼者 |

### 仮案（依頼者が後から変更を指示できるようにまとめる）

| 番号 | 仮案の内容 | 関係する文書 |
|---|---|---|
| T-01 | 経路は `/api/session`（GET）と `/api/session/logout`（POST）とする（3.9）。 | 3.9、report-register F-01 |
| T-02 | ログアウト成功時の応答は 200、本文は `{}` とする（3.8）。 | 3.8 |
| T-03 | 予期しない例外は 500 とし、内容は error_log に記録する（3.8）。 | 3.8 |
| T-04 | `current` は、P-01 の出力として利用者 ID と CSRF トークンの両方を返す（P-05 で両方を使うため。3.4）。 | 3.4 |
| T-05 | 日本時間の日時は既存の F-07 を使う（新しく作らない）。 | 2.、3.4 |
| T-06 | F-06 の `state` と `logout` は、F-09 の `render` の戻り値（配列）を返す。出力は public/api/index.php（F-01）が行う。 | 3.8 |
| T-07 | F-01 は送信処理をコンストラクタで受け取る（既定は `setcookie`）。単体テストは記録用の送信処理を渡して確認する。CLI の PHPUnit では `headers_list()` で Set-Cookie を確認できないため（3.1）。 | 3.1、test-design-unit UT-SESSION-003、UT-SESSION-005 |
| T-08 | `current` は login_id も返す。login_id は F-03 の検索で users を user_id で結合して取得する（SessionController が別に問い合わせない）。 | 3.4、3.5、3.6、3.8 |
| T-09 | 【回答済み】`state` の応答の JSON キーは camelCase（`userId`、`loginId`、`csrfToken`）とする。回答：JSON の応答は camelCase とし、製品コードの規則（product-code.md の「名前の付け方」）に明記する。反映先：3.8、login 機能の設計（program-design-backend.md、program-design-frontend.md は camelCase のため変更なし）。 | 3.8 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-24 | 初版作成（セッションのプログラム設計。F-01〜F-06 の新規ファイル、F-07〜F-09 の利用、F-10 の追記、仮案 T-01〜T-05、未確定事項 G-01〜G-02） | kazuaki-ishihara |
| 2 | 2026-12-24 | F-06 の state と logout の戻り値を F-09 の render の配列に変更し、出力は public/api/index.php が行うこととする（仮案 T-06 を追加）。UT-118 の確認方法を戻り値に合わせるため | kazuaki-ishihara |
| 3 | 2026-12-24 | F-01 の依存先に送信処理を追加し、コンストラクタ（`?callable $sender`）を仮案 T-07 として追加。UT-103、UT-105 の確認方法を、CLI で Set-Cookie を取得できないため記録用の送信処理に変更するため（test-design-unit 版 4 に合わせる） | kazuaki-ishihara |
| 4 | 2026-12-25 | F-01 のコンストラクタで送信処理を受け取る理由（単体テストの確認方法、確認範囲の分担、本番の動作の維持、依存先の渡し方の統一）を 3.1 に明記する（仮案 T-07 の補足） | kazuaki-ishihara |
| 5 | 2026-12-25 | F-10 の sessions の列の定義を database-design.md 4.2 に一元化し、本書の 3.6 は参照に変更する | kazuaki-ishihara |
| 6 | 2026-12-25 | F-06 は SessionAlreadyActiveException だけを 409 にし、RuntimeException 全般は捕まえないことを 3.5 に明記する（PDOException などが含まれるため） | kazuaki-ishihara |
| 7 | 2026-12-25 | 409 への変換を F-06 から login 機能の Controller に移す（案 B）。3.5 と 3.8 を変更し、冒頭の対応表の 5. の行を更新する | kazuaki-ishihara |
| 8 | 2026-12-27 | 単体テストの番号を機能識別子付きの形式に変更する（UT-103、UT-105 を UT-SESSION-003、UT-SESSION-005）。3.1 と T-07 の参照を更新する | kazuaki-ishihara |
| 9 | 2026-12-28 | 結合テストの番号を IT-IN-SESSION 形式に変更する（IT-104 を IT-IN-SESSION-004）。3.1 と T-07 の参照を更新する | kazuaki-ishihara |
| 10 | 2026-12-29 | G-07 の回答を反映する。F-03 に期限切れの削除を追加し、P-02 の手順 2 に期限切れの削除を追加する（以降の手順を 1 つずつ繰り下げ、3.1、3.2 の参照を更新する） | kazuaki-ishihara |
| 11 | 2027-01-02 | login_id を state の応答に含める（仮案 T-08：current、F-03 の検索で users を結合して取得する。仮案 T-09：JSON キーを snake_case（user_id、login_id、csrf_token）にする）。F-03、F-04、P-05 を更新する | kazuaki-ishihara |
| 12 | 2027-01-02 | T-09 の回答（JSON の応答は camelCase）を反映する。state の応答のキーを userId、loginId、csrfToken にする（3.8、P-05）。T-09 を【回答済み】にする | kazuaki-ishihara |
