# テスト設計（単体）：経路（ルーティング）

本書は、単体テスト UT-ROUTING-001〜UT-ROUTING-021 を記載する。対応する設計は、要件定義（requirements.md）、基本設計（basic-design.md）、詳細設計（detailed-design.md）、プログラム設計（program-design.md）とする。

- 種類：単体テスト
- 配置：`tests/Unit/` 以下。クラス名は docs/project-structure.md に従う。
- DB、Cookie、HTTP 要求は使わない。PDO は、呼び出されるだけで問い合わせを行わないテストダブルで置き換える。振り分け先の呼び出し関数は、呼び出された引数を記録するテストダブルで置き換える。
- 時刻に依存する判定はない。
- 応答の本文は、F-11（JsonResponse）の形式（`status`、`headers`、`body`）で確認する。`body` は JSON として解析して比較する。

## UT-ROUTING-001 経路 1 件の生成と項目の取得

- 対応する設計：F-02、2.1、R-005
- 前提条件：なし
- 操作手順：パス `/api/reports`、メソッド `GET`、振り分け先の機能 `report-register`、500 の本文 `登録できませんでした。` で Route を生成する。各項目の取得メソッドを呼ぶ。
- 期待される結果：
  - `path()` は `/api/reports`、`method()` は `GET`、`feature()` は `report-register`、`databaseFailureMessage()` は指定した本文を返す。

## UT-ROUTING-002 経路のパスの制約

- 対応する設計：F-02、2.1
- 前提条件：なし
- 操作手順：次の 3 通りのパスで Route を生成する。
  1. `reports`（`/api/` で始まらない）
  2. `/reports`（`/api/` で始まらない）
  3. `/api/reports/`（末尾にスラッシュがある）
- 期待される結果：
  - 3 通りとも `InvalidArgumentException` を投げる。

## UT-ROUTING-003 経路の他の項目の制約

- 対応する設計：F-02、2.1、2.2
- 前提条件：なし
- 操作手順：次の 4 通りで Route を生成する。
  1. メソッドを `PUT` にする。
  2. メソッドを `get`（小文字）にする。
  3. 振り分け先の機能を一覧に無い `unknown` にする。
  4. 500 の本文を空の文字列にする。
- 期待される結果：
  - 4 通りとも `InvalidArgumentException` を投げる。

## UT-ROUTING-004 登録済みの経路の内容

- 対応する設計：F-03、2.3、T-01
- 前提条件：なし
- 操作手順：`RouteTable::registered()` を呼ぶ。返された一覧の各経路の項目を取得する。
- 期待される結果：
  - 経路は 4 件である。
  - 次の組み合わせが、詳細設計 2.3 の値と一致する（パス、メソッド、振り分け先の機能、500 の本文の順）。
    - `/api/reports`、`POST`、`report-register`、「登録できませんでした。時間をおいて再度お試しください。」
    - `/api/reports`、`GET`、`report-register`、「一覧を表示できませんでした。時間をおいて再度お試しください。」
    - `/api/session`、`GET`、`session`、「ログイン状態を確認できませんでした。時間をおいて再度お試しください。」
    - `/api/session/logout`、`POST`、`session`、「ログアウトできませんでした。時間をおいて再度お試しください。」

## UT-ROUTING-005 同じパスとメソッドの重複の拒否

- 対応する設計：F-03、2.1（同じパスでもメソッドが異なれば別の経路）
- 前提条件：なし
- 操作手順：
  1. 同じパスとメソッド（`/api/reports`、`GET`）の経路を 2 件含む一覧で RouteTable を生成する。
  2. 同じパスで、メソッドが異なる（`GET` と `POST`）経路を含む一覧で RouteTable を生成する。
- 期待される結果：
  - 1 は `InvalidArgumentException` を投げる。
  - 2 は例外を投げず、生成できる。

## UT-ROUTING-006 パスの完全一致による検索

- 対応する設計：F-03、P-02（手順 1）、B-1
- 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
- 操作手順：`findByPath` に次のパスを渡し、返された経路の一覧を取得する。
  1. `/api/reports`
  2. `/api/reports/`
  3. `/API/reports`
  4. `/api/report`
  5. `/api/session/`
- 期待される結果：
  - 1 は 2 件（GET と POST）を返し、どちらも `/api/reports` である。
  - 2、3、4、5 は空の一覧を返す（末尾のスラッシュ、大文字と小文字の違い、部分一致は一致とみなさない）。

## UT-ROUTING-007 経路が無い場合の判定

- 対応する設計：F-04、P-02（手順 2）、R-003
- 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
- 操作手順：`resolve` に、パス `/api/unknown`、メソッド `GET` を渡す。
- 期待される結果：
  - 判定結果の種類は `NotFound` である。
  - 経路は null である。

## UT-ROUTING-008 パスは一致するがメソッドが対応しない場合の判定

- 対応する設計：F-04、P-02（手順 3）、R-004
- 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
- 操作手順：`resolve` に、パス `/api/session`、メソッド `POST` を渡す。
- 期待される結果：
  - 判定結果の種類は `MethodNotAllowed` である。
  - 経路は null である。

## UT-ROUTING-009 経路が決まった場合の判定

- 対応する設計：F-04、P-02（手順 4）、R-002
- 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
- 操作手順：`resolve` に、パス `/api/session/logout`、メソッド `POST` を渡す。
- 期待される結果：
  - 判定結果の種類は `Matched` である。
  - 経路のパスは `/api/session/logout`、メソッドは `POST`、振り分け先の機能は `session` である。

## UT-ROUTING-010 メソッドの比較は大文字と小文字を変換しない

- 対応する設計：F-04（メソッドの比較は完全一致）
- 前提条件：UT-ROUTING-004 と同じ登録済みの経路を使う。
- 操作手順：`resolve` に、パス `/api/reports`、メソッド `get`（小文字）を渡す。
- 期待される結果：
  - 判定結果の種類は `MethodNotAllowed` である（`GET` に変換しない）。

## UT-ROUTING-011 判定結果の種類と経路の取得

- 対応する設計：F-05、F-06、P-02（出力）、P-04（入力）
- 前提条件：なし
- 操作手順：
  1. `RouteResult::notFound()` を呼ぶ。
  2. `RouteResult::methodNotAllowed()` を呼ぶ。
  3. Route（パス `/api/reports`、メソッド `GET`）を渡して `RouteResult::matched()` を呼ぶ。
- 期待される結果：
  - 1 の種類は `NotFound`、経路は null である。
  - 2 の種類は `MethodNotAllowed`、経路は null である。
  - 3 の種類は `Matched`、経路は渡した Route と同じものである。

## UT-ROUTING-012 パスの取り出し（クエリ文字列の除去）

- 対応する設計：F-07、P-01（手順 1）
- 前提条件：なし
- 操作手順：`RequestPath::fromUri` に次の値を渡す。
  1. `/api/reports?page=2`
  2. `/api/reports`
- 期待される結果：
  - 1 は `/api/reports` を返す（`?` 以降を含まない）。
  - 2 は `/api/reports` を返す。

## UT-ROUTING-013 パスの取り出し（変換をしない・取り出せない場合）

- 対応する設計：F-07、P-01、T-02、B-1
- 前提条件：なし
- 操作手順：`RequestPath::fromUri` に次の値を渡す。
  1. `/api/%72eports`（パーセントエンコードを含む）
  2. `/API/reports`（大文字を含む）
  3. `http:///example.com`（`parse_url` が false を返す値。テスト実装時に実際の戻り値を確認する）
- 期待される結果：
  - 1 は `/api/%72eports` をそのまま返す（デコードしない）。
  - 2 は `/API/reports` をそのまま返す（小文字に変換しない）。
  - 3 は `/` を返す。
- 補足：1 と 2 を UT-ROUTING-010 の判定に渡すと、経路が無い（404）になることを、結合テストで確認する。

## UT-ROUTING-014 一致した経路の振り分け

- 対応する設計：F-08、P-04（手順 3〜4）、T-03
- 前提条件：
  - 振り分け先の呼び出し関数 `report-register` を、引数を記録するテストダブルとする。その戻り値は、本文 `{"message": "ok"}`、ステータス 200 の配列とする。
  - PDO は、問い合わせを行わないテストダブルとする。
  - 経路は `/api/reports`、`POST`、`report-register` の Route とする。
- 操作手順：`RouteDispatcher::dispatch` を、経路、PDO、要求の内容（`method` は `POST`、`body` は `{"title": "t"}` の配列、`query` は空の配列）で呼ぶ。
- 期待される結果：
  - 振り分け先の呼び出し関数が 1 回呼ばれ、引数は PDO、経路、要求の内容である。
  - 戻り値は、振り分け先の呼び出し関数が返した配列と同じである。
  - PDO への問い合わせは行われていない（振り分けでは問い合わせを行わない）。

## UT-ROUTING-015 振り分け先の呼び出し関数が無い経路

- 対応する設計：F-08、T-05、B-5
- 前提条件：
  - 呼び出し関数の一覧は空とする。
  - 経路は `session` の Route とする。
  - `error_log` の出力先は、テスト用の一時ファイルに切り替える（テスト後に元に戻す）。
- 操作手順：`RouteDispatcher::dispatch` を呼ぶ。
- 期待される結果：
  - ステータスは 500 である。
  - 本文は `{"message": "処理を完了できませんでした。時間をおいて再度お試しください。"}` である。
  - 一時ファイルに、経路のパスと振り分け先の機能の名前を含む記録がある。
  - 応答の本文に、経路のパスや機能の名前を含まない。

## UT-ROUTING-016 振り分け先の例外の捕捉

- 対応する設計：F-08、P-04、B-5、R-007
- 前提条件：
  - 振り分け先の呼び出し関数を、例外（メッセージ `secret-detail`）を投げるテストダブルとする。
  - `error_log` の出力先は、テスト用の一時ファイルに切り替える（テスト後に元に戻す）。
- 操作手順：`RouteDispatcher::dispatch` を呼ぶ。
- 期待される結果：
  - 例外は呼び出し側へ伝わらない。
  - ステータスは 500、本文は B-5 の文言（UT-ROUTING-021 と同じ）である。
  - 応答の本文に、`secret-detail` を含まない。
  - 一時ファイルに、例外のメッセージを含む記録がある。

## UT-ROUTING-017 エラー応答（404）

- 対応する設計：F-09、P-02（404）、B-3、R-003、R-007
- 前提条件：なし
- 操作手順：`RouteErrorResponse::notFound()` を呼ぶ。
- 期待される結果：
  - ステータスは 404 である。
  - 本文は `{"message": "見つかりません。"}` のみである（キーは `message` だけ）。
  - ヘッダに `Content-Type: application/json; charset=UTF-8` を含む。

## UT-ROUTING-018 エラー応答（405）

- 対応する設計：F-09、P-02（405）、B-3、R-004、R-007
- 前提条件：なし
- 操作手順：`RouteErrorResponse::methodNotAllowed()` を呼ぶ。
- 期待される結果：
  - ステータスは 405 である。
  - 本文は `{"message": "許可されていないメソッドです。"}` のみである。
  - ヘッダに `Content-Type: application/json; charset=UTF-8` を含む。

## UT-ROUTING-019 エラー応答（DB 接続失敗）

- 対応する設計：F-09、P-05、2.3、B-6、R-007
- 前提条件：経路は `/api/session/logout`、`POST`、`session`、500 の本文「ログアウトできませんでした。時間をおいて再度お試しください。」の Route とする。
- 操作手順：`RouteErrorResponse::databaseFailed` に、その経路を渡して呼ぶ。
- 期待される結果：
  - ステータスは 500 である。
  - 本文の `message` は「ログアウトできませんでした。時間をおいて再度お試しください。」である。
  - 本文に、例外の型、メッセージ、スタックトレースを含まない（キーは `message` だけ）。

## UT-ROUTING-020 エラー応答（DB 接続失敗・別の経路）

- 対応する設計：F-09、P-05、2.3
- 前提条件：UT-ROUTING-019 と同じ形式で、経路は `/api/reports`、`GET`、`report-register`、500 の本文「一覧を表示できませんでした。時間をおいて再度お試しください。」の Route とする。
- 操作手順：`RouteErrorResponse::databaseFailed` に、その経路を渡して呼ぶ。
- 期待される結果：
  - ステータスは 500 である。
  - 本文の `message` は「一覧を表示できませんでした。時間をおいて再度お試しください。」である（経路ごとに文言が変わる）。

## UT-ROUTING-021 エラー応答（捕捉されなかった例外）

- 対応する設計：F-09、P-04、B-5、R-007
- 前提条件：なし
- 操作手順：`RouteErrorResponse::unhandledFailure()` を呼ぶ。
- 期待される結果：
  - ステータスは 500 である。
  - 本文は `{"message": "処理を完了できませんでした。時間をおいて再度お試しください。"}` のみである。

## 対応するテストがない設計項目

| 設計項目 | 理由 | 確認先 |
|---|---|---|
| F-01 `public/api/index.php` | 実行すると応答を送信するため、単体では確認しない。手順 3（404、405 で DB に接続しない）、手順 4〜5（接続と 500）、手順 6〜7（`$request` の作り方と送信）を確認する。 | 結合テスト、機能テスト（設計後に定める） |
| F-05 `RouteOutcome`（列挙） | 値は F-06 の判定結果（UT-ROUTING-011）と F-04 の判定（UT-ROUTING-007〜UT-ROUTING-009）で確認する。列挙の値だけを確認するテストは設けない。 | UT-ROUTING-007〜UT-ROUTING-011 |
| F-10 `Connection`（既存） | 仕様は report-register の F-08 に従い、本機能では変更しない。 | report-register の単体・結合テスト |
| F-11 `JsonResponse`（既存） | 仕様は report-register の F-09 に従い、本機能では変更しない。応答の形式は UT-ROUTING-017〜UT-ROUTING-021 で間接的に確認する。 | report-register の単体テスト |
| P-03 の接続の 1 回だけの呼び出し、接続失敗時の 500（P-05） | DB と入口（F-01）の組み合わせで確認する。単体では DB を使わない。 | 結合テスト（設計後に定める） |
| 404、405 のときに DB に接続しない（R-006） | 入口（F-01）の処理順で確認する。 | 結合テストまたは機能テスト（設計後に定める） |
| 経路の追加手順（G-3） | 手順の文書の定めであり、製品コードの仕様ではない。 | 確認対象外 |

## テストケースとテストクラス・メソッドの対応

（テストクラスとメソッド名は、テスト実装時に確定する。命名は、session の対応表と同じ `testUTnnn_` の形式とする。）

| UT | テストクラス | テストメソッド |
|---|---|---|
| UT-ROUTING-001 | RouteTest | testUT201_経路の項目を取得できる |
| UT-ROUTING-002 | RouteTest | testUT202_パスの制約を満たさない場合は例外を投げる |
| UT-ROUTING-003 | RouteTest | testUT203_メソッド、機能、本文の制約を満たさない場合は例外を投げる |
| UT-ROUTING-004 | RouteTableTest | testUT204_登録済みの経路は2.3の4件である |
| UT-ROUTING-005 | RouteTableTest | testUT205_同じパスとメソッドの重複は拒否する |
| UT-ROUTING-006 | RouteTableTest | testUT206_パスは完全一致でのみ検索する |
| UT-ROUTING-007 | RouteResolverTest | testUT207_経路が無い場合はNotFoundを返す |
| UT-ROUTING-008 | RouteResolverTest | testUT208_メソッドが対応しない場合はMethodNotAllowedを返す |
| UT-ROUTING-009 | RouteResolverTest | testUT209_経路が決まった場合はMatchedを返す |
| UT-ROUTING-010 | RouteResolverTest | testUT210_メソッドは大文字と小文字を変換せず比較する |
| UT-ROUTING-011 | RouteResultTest | testUT211_判定結果の種類と経路を取得できる |
| UT-ROUTING-012 | RequestPathTest | testUT212_クエリ文字列を除いたパスを返す |
| UT-ROUTING-013 | RequestPathTest | testUT213_パスは変換せず取り出せない場合は斜線を返す |
| UT-ROUTING-014 | RouteDispatcherTest | testUT214_一致した経路の振り分け先の結果を返す |
| UT-ROUTING-015 | RouteDispatcherTest | testUT215_振り分け先が無い場合は500を返しログに残す |
| UT-ROUTING-016 | RouteDispatcherTest | testUT216_振り分け先の例外を捕捉し応答に含めない |
| UT-ROUTING-017 | RouteErrorResponseTest | testUT217_404の応答を返す |
| UT-ROUTING-018 | RouteErrorResponseTest | testUT218_405の応答を返す |
| UT-ROUTING-019 | RouteErrorResponseTest | testUT219_DB接続失敗の応答は経路の文言を返す |
| UT-ROUTING-020 | RouteErrorResponseTest | testUT220_DB接続失敗の応答は経路ごとの文言を返す |
| UT-ROUTING-021 | RouteErrorResponseTest | testUT221_捕捉されなかった例外の応答を返す |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-26 | 初版作成（単体テスト UT-201〜UT-221、対応するテストがない設計項目と理由、テストクラス・メソッドの対応を記載） | kazuaki-ishihara |
| 2 | 2026-12-27 | 単体テストの番号を機能識別子付きの形式に変更（UT-ROUTING-001〜UT-ROUTING-021） | kazuaki-ishihara |
