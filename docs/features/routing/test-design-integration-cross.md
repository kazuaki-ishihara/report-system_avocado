# テスト設計（結合・機能間）：経路（ルーティング）

本書は、経路が振り分け先の機能（report-register、session）と組み合わさって動くことを確認する機能間の結合テスト IT-CR-301〜IT-CR-311 を記載する。区分の定義は仮案である。機能内の結合テストは [test-design-integration-internal.md](test-design-integration-internal.md)、単体テストは [test-design-unit.md](test-design-unit.md) に記載する。

- 機能間の結合テスト（本書）：振り分け先の機能の製品コード（ReportController、SessionController など）を経路と組み合わせて確認するもの。
- 機能内の結合テスト（test-design-integration-internal.md）：経路の部品（F-01〜F-09）だけで確認するもの。

## 共通の前提

- 種類：結合テスト
- DB：テスト用の SQLite（`database/schema.sql` から作り直したもの）を使う（docs/test-environment.md に従う）。DB を開けないことを確認する場合は、存在しないディレクトリ配下のパスを `REPORT_DB_PATH` に指定する。
- HTTP：入口 `public/api/index.php` を HTTP で呼ぶ。ステータス、`Content-Type`、本文、`Set-Cookie` を確認する。
- 接続の有無：`error_log` の記録で判断する。
- 製品コード：振り分け先の機能の製品コードを使う。経路の部品は実物を使う。
- 利用者として操作する確認（ブラウザからの呼び出し）は機能テストで行う。

---

## IT-CR-301 報告の一覧の要求は report-register に振り分けられる（一覧が空）

- 対応する設計：R-001、R-002、P-02、P-03、P-04、G-1（body と query の組み立て）
- 種類：結合
- 前提条件：テスト用の空の DB（テーブルのみ作成済み）を `REPORT_DB_PATH` に指定する。
- 操作手順：`GET /api/reports` を送る。
- 期待される結果：
  - ステータスは 200 である。
  - `Content-Type` は `application/json; charset=UTF-8` である。
  - 本文は items が空、page が 1、totalPages が 0、totalCount が 0 である（report-register の IT-006 と同じ内容）。

## IT-CR-302 報告の登録の要求は report-register に振り分けられる

- 対応する設計：R-001、R-002、P-04、G-1（POST の body の組み立て）
- 種類：結合
- 前提条件：テスト用の空の DB を `REPORT_DB_PATH` に指定する。
- 操作手順：`POST /api/reports` に、4 項目の正しい値を JSON で送る。
- 期待される結果：
  - ステータスは 201 である。
  - 本文は `{"id": 1}` である。
  - テーブルに 1 件追加される。

## IT-CR-303 クエリ文字列は振り分け先に渡される

- 対応する設計：P-01（手順 1）、G-1（GET の query の組み立て）、P-04
- 種類：結合
- 前提条件：IT-CR-301 と同じく、空の DB を指定する。
- 操作手順：`GET /api/reports?page=2` を送る。
- 期待される結果：
  - 経路は `/api/reports`（GET）として判定され、report-register に振り分けられる（404 や 405 にならない）。
  - ステータスは 200 である。
  - 本文は一覧の JSON の形式である（page の値の扱いは report-register の IT で確認する）。

## IT-CR-304 DB に接続できない場合、一覧の要求は経路ごとの文言の 500 になる

- 対応する設計：P-05、R-006、R-007、K-10、B-6 は対象外（一覧は report-register の設計）
- 種類：結合
- 前提条件：`REPORT_DB_PATH` に、開けないパス（存在しないディレクトリ配下）を指定する。
- 操作手順：`GET /api/reports` を送る。
- 期待される結果：
  - ステータスは 500 である。
  - `Content-Type` は `application/json; charset=UTF-8` である。
  - 本文は `{"message": "一覧を表示できませんでした。時間をおいて再度お試しください。"}` である。
  - `error_log` に接続の失敗の記録が 1 件残る。

## IT-CR-305 DB に接続できない場合、登録の要求は経路ごとの文言の 500 になる

- 対応する設計：P-05、R-007、K-10
- 種類：結合
- 前提条件：IT-CR-304 と同じく、開けないパスを指定する。
- 操作手順：`POST /api/reports` に、4 項目の正しい値を JSON で送る。
- 期待される結果：
  - ステータスは 500 である。
  - 本文は `{"message": "登録できませんでした。時間をおいて再度お試しください。"}` である。
  - `error_log` に接続の失敗の記録が 1 件残る。

## IT-CR-306 DB に接続できない場合、ログイン状態の確認は経路ごとの文言の 500 になる

- 対応する設計：P-05、R-007、B-6
- 種類：結合
- 前提条件：IT-CR-304 と同じく、開けないパスを指定する。
- 操作手順：`GET /api/session` を送る（Cookie は付けない）。
- 期待される結果：
  - ステータスは 500 である。
  - 本文は `{"message": "ログイン状態を確認できませんでした。時間をおいて再度お試しください。"}` である。
  - `error_log` に接続の失敗の記録が 1 件残る。

  注記：Cookie なしの要求でも、経路が決まった後に DB に接続するため（P-03）、接続の失敗は 500 になる。

## IT-CR-307 DB に接続できない場合、ログアウトは経路ごとの文言の 500 になる

- 対応する設計：P-05、R-007、B-6
- 種類：結合
- 前提条件：IT-CR-304 と同じく、開けないパスを指定する。
- 操作手順：`POST /api/session/logout` を送る（Cookie は付けない）。
- 期待される結果：
  - ステータスは 500 である。
  - 本文は `{"message": "ログアウトできませんでした。時間をおいて再度お試しください。"}` である。
  - `error_log` に接続の失敗の記録が 1 件残る。

## IT-CR-308 DB 接続の失敗時の 500 は、内部情報を本文に含まない

- 対応する設計：R-007、P-05、5.（500 の本文）
- 種類：結合
- 前提条件：IT-CR-304 と同じく、開けないパスを指定する。
- 操作手順：次の 4 件を順に送り、それぞれの本文を確認する。
  1. `GET /api/reports`
  2. `POST /api/reports`
  3. `GET /api/session`
  4. `POST /api/session/logout`
- 期待される結果：
  - 4 件とも、ステータスは 500 である。
  - 本文に、`REPORT_DB_PATH` の値（パス）、SQL 文、例外の文言を含まない。
  - 本文の message は、IT-CR-304〜IT-CR-307 の文言のいずれかと一致する。

## IT-CR-309 未ログインでログイン状態を確認すると 401 になる

- 対応する設計：R-001、R-002、P-05、S-08、S-09
- 種類：結合
- 前提条件：テスト用の空の DB（sessions テーブルを含む）を `REPORT_DB_PATH` に指定する。Cookie `avocado_session` は付けない。
- 操作手順：`GET /api/session` を送る。
- 期待される結果：
  - ステータスは 401 である。
  - `Content-Type` は `application/json; charset=UTF-8` である。
  - 本文は `{"message": "ログインしてください。"}` である。
  - csrf_token や user_id を含まない。

## IT-CR-310 ログイン中の状態を確認すると、利用者 ID と CSRF トークンを返す

- 対応する設計：R-001、R-002、P-05、S-09、K-04
- 種類：結合
- 前提条件：テスト用の DB に、有効な sessions の 1 件（利用者 ID、csrf_token、最終操作日時は現在時刻）を登録する。Cookie `avocado_session` に、その値（セッション ID）を付ける。
- 操作手順：`GET /api/session` を送る。
- 期待される結果：
  - ステータスは 200 である。
  - 本文は利用者 ID（user_id）と csrf_token の JSON である。
  - 本文の csrf_token は、sessions に登録した csrf_token と一致する。

## IT-CR-311 ログアウトの要求（Cookie なし）は Cookie を失効させる

- 対応する設計：R-001、R-002、P-04（手順 1、4）、2.（無効化）
- 種類：結合
- 前提条件：テスト用の空の DB を `REPORT_DB_PATH` に指定する。Cookie `avocado_session` は付けない。
- 操作手順：`POST /api/session/logout` を送る。
- 期待される結果：
  - 応答に、`avocado_session` を失効させる `Set-Cookie`（空の値、過去の有効期限）が含まれる。
  - 成功時のステータスと本文は、session の詳細設計で定めていない（未確定事項 2 を参照）。本テストでは、ステータスを確認せず、500 でないことと `Set-Cookie` の内容を確認する。

---

## テストケースとテストクラス・メソッドの対応（仮案）

| テストケース | テストクラス（tests/Integration/） | テストメソッド |
|---|---|---|
| IT-CR-301 | RoutingReportTest | testITCR301_ListRoutesToReportRegister |
| IT-CR-302 | RoutingReportTest | testITCR302_RegisterRoutesToReportRegister |
| IT-CR-303 | RoutingReportTest | testITCR303_QueryStringIsPassedToHandler |
| IT-CR-304 | RoutingFailureTest | testITCR304_ListDatabaseFailureReturnsRouteMessage |
| IT-CR-305 | RoutingFailureTest | testITCR305_RegisterDatabaseFailureReturnsRouteMessage |
| IT-CR-306 | RoutingFailureTest | testITCR306_SessionStatusDatabaseFailureReturnsRouteMessage |
| IT-CR-307 | RoutingFailureTest | testITCR307_LogoutDatabaseFailureReturnsRouteMessage |
| IT-CR-308 | RoutingFailureTest | testITCR308_DatabaseFailureBodyHasNoInternalInfo |
| IT-CR-309 | RoutingSessionTest | testITCR309_StatusWithoutLoginReturns401 |
| IT-CR-310 | RoutingSessionTest | testITCR310_StatusWithLoginReturnsUserIdAndCsrfToken |
| IT-CR-311 | RoutingSessionTest | testITCR311_LogoutWithoutCookieExpiresCookie |

（テストクラス名は仮案であり、テストコードの工程で確認する。）

## 設計項目と機能間テストの対応

| 設計項目 | 対応するテスト | 備考 |
|---|---|---|
| R-001（単一の入口） | IT-CR-301、IT-CR-302、IT-CR-309、IT-CR-311 | |
| R-002（パスと HTTP メソッドで照合） | IT-CR-301、IT-CR-302、IT-CR-306、IT-CR-307、IT-CR-309〜IT-CR-311 | |
| R-006（経路が決まってから DB に接続する） | IT-CR-304〜IT-CR-307 | 経路が決まった後の接続の失敗で確認する |
| R-007（応答は JSON、内部情報を含めない） | IT-CR-304〜IT-CR-308 | |
| P-01（クエリ文字列の除去） | IT-CR-303 | |
| P-03（経路が決まった後に接続する） | IT-CR-304〜IT-CR-307、IT-CR-310 | 接続の回数は観測しない（機能内と同じく、対象外の扱いは未確定事項 2） |
| P-04（振り分け） | IT-CR-301、IT-CR-302、IT-CR-303、IT-CR-310、IT-CR-311 | |
| P-05（接続の失敗時の経路ごとの 500） | IT-CR-304〜IT-CR-308 | |
| K-10（一覧と登録の文言） | IT-CR-304、IT-CR-305 | |
| B-6（セッションの 500 の文言） | IT-CR-306、IT-CR-307 | |
| S-08（未ログインの 401 の文言） | IT-CR-309 | |
| S-09（状態の確認 API の本文） | IT-CR-309、IT-CR-310 | |
| K-04（csrf_token の受け取り） | IT-CR-310 | |
| G-1（`$request` の組み立て） | IT-CR-302、IT-CR-303 | |
| T-04（振り分け先の配線） | IT-CR-301、IT-CR-306、IT-CR-307、IT-CR-309〜IT-CR-311 | 配線の有無で結果が変わる。実装前は失敗する見込み |

## 機能間テストの対象外の設計項目

| 設計項目 | 理由 | 扱い |
|---|---|---|
| P-02（経路の判定） | 機能内テストで確認済み（IT-IN-201〜IT-IN-204、IT-IN-207）。 | 機能内テストで確認する。 |
| B-4（明示的な切断を行わない） | 切断の有無は外部から観測できない。 | 未確定事項 2 に従い、対象外とする。 |
| R-005（経路は各機能の設計から集めて追加する） | 運用上の手順であり、動作として確認しない。 | 未確定事項 2 に従い、対象外とする。 |
| report-register の業務ロジック（入力検査、ページ送り、保存内容） | report-register の結合テスト（IT-001〜IT-017 など）で確認する。 | 対象外。 |
| session の業務ロジック（ログイン、再ログイン拒否、CSRF 照合、期限切れ） | session の結合テスト（IT-101〜IT-117）で確認する。 | 対象外。 |
| 機能テスト（画面からの呼び出し） | 利用者の操作は機能テストで確認する。 | 対象外（機能テスト工程で扱う）。 |

## 実装との関係（見込み）

- 現時点の `public/api/index.php` は `/api/reports` だけを扱い、session の経路は配線していない（T-04）。そのため、IT-CR-306、IT-CR-307、IT-CR-309〜IT-CR-311 は、製品コードの実装前には失敗する見込みである。
- テストコードの工程で、これらのテストが失敗することを確認してから製品コードを作る（workflow.md の工程 6）。

## 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| 1 | 【回答済み】機能内と機能間を、番号の範囲ではなく ID の接頭辞で区別する。機能内は IT-IN-nnn、機能間は IT-CR-nnn とする。回答：ITの後ろに区分を示す文字列を入れる。反映先：本書の各テストの ID、テストクラス対応表、設計項目対応表、test-design-integration-internal.md の ID | 依頼者 |
| 2 | 【回答済み】P-03、B-4、R-005 を機能間テストの対象外とする。回答：OK。反映先：本書の設計項目対応表（P-03、B-4、R-005 の行）。session の P-04（ログアウト）の成功時のステータスと本文は session の詳細設計に定められていない。回答：OK（IT-CR-311 は、ステータスと本文を確認せず、Set-Cookie の内容だけを確認する仮案のまま）。ステータスと本文を定めるかどうかは session 設計の担当者が決める。反映先：IT-CR-311 と、その注記（本書の session の注記）。 | 依頼者（ログアウトの成功時の応答は session 設計の担当者） |
| 3 | 【回答済み】機能間テストの文書を機能内の文書と分けて承認するか（本書は別ファイルとした）。回答：別々に承認する。反映先：本書と test-design-integration-internal.md は、それぞれ別々に承認し、別々にコミットする。 | 依頼者 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-26 | 初版作成（機能間の結合テスト IT-CR-301〜IT-CR-311。テストクラス名、ログアウトの成功時の扱いは仮案。機能内の結合テストは test-design-integration-internal.md） | kazuaki-ishihara |
