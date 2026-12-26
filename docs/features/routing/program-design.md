# プログラム設計：経路（ルーティング）

詳細設計（[detailed-design.md](detailed-design.md)）の処理（P-01〜P-05）、経路の一覧（2.）、応答の形式（4.）、エラー時の振る舞い（5.）、仮案（B-1〜B-6）と対応付けて記載する。
製品コードの1ファイルを1つの節に対応させる。

本機能はバックエンド（PHP 8.3 の JSON API）のみで構成する。利用者の画面は持たない（詳細設計の冒頭）。
既存の DB 接続（`src/Database/Connection.php`）と JSON 応答（`src/Support/JsonResponse.php`）は、report-register の製品コードを利用する。本機能では変更しない。

## 1. 対応する設計

| 詳細設計の項目 | 本書での記載 |
|---|---|
| 2.1 経路の項目（パス、メソッド、振り分け先の機能、500 の本文） | 3.2 `src/Routing/Route.php` |
| 2.3 登録済みの経路 | 3.3 `src/Routing/RouteTable.php` |
| 3.1 P-01（パスを取り出す） | 3.7 `src/Routing/RequestPath.php` |
| 3.2 P-02（経路を判定する） | 3.4 `src/Routing/RouteResolver.php`、3.5 `src/Routing/RouteOutcome.php`、3.6 `src/Routing/RouteResult.php` |
| 3.3 P-03（DB に接続する） | 3.1 `public/api/index.php`（呼び出し）、3.10 `src/Database/Connection.php`（既存の利用） |
| 3.4 P-04（振り分けて応答する） | 3.8 `src/Routing/RouteDispatcher.php` |
| 3.5 P-05（DB 接続の失敗時の応答） | 3.1 `public/api/index.php`（記録と応答）、3.9 `src/Routing/RouteErrorResponse.php`（databaseFailed） |
| 4. 応答の形式 | 3.11 `src/Support/JsonResponse.php`（既存の利用）、3.9 `src/Routing/RouteErrorResponse.php` |
| 5. エラー時の振る舞い（404、405） | 3.9 `src/Routing/RouteErrorResponse.php`（notFound、methodNotAllowed）、3.4 `src/Routing/RouteResolver.php` |
| 5. エラー時の振る舞い（捕捉されなかった例外、B-5） | 3.8 `src/Routing/RouteDispatcher.php`、3.9 `src/Routing/RouteErrorResponse.php`（unhandledFailure） |
| 6. データ（参照のみ） | 3.4 `src/Routing/RouteResolver.php`、3.7 `src/Routing/RequestPath.php`（DB は読み書きしない） |
| 7. 仮案 B-1、B-2 | 3.3、3.4 |
| 7. 仮案 B-3 | 3.9 |
| 7. 仮案 B-4 | 3.1（明示的な切断を行わない） |
| 7. 仮案 B-5 | 3.8、3.9 |
| 7. 仮案 B-6 | 3.3（500 の本文の値） |

## 2. ファイル構成

| 番号 | ファイル（予定） | 区分 | 責務 |
|---|---|---|---|
| F-01 | `public/api/index.php` | バックエンド（変更） | 単一の入口。P-01〜P-05 の順に各部品を呼び、応答を送信する。各機能の部品を組み立てて F-08 に渡す。 |
| F-02 | `src/Routing/Route.php` | バックエンド | 経路 1 件（パス、メソッド、振り分け先の機能、500 の本文）を表す。項目の制約を検証する。 |
| F-03 | `src/Routing/RouteTable.php` | バックエンド | 登録済みの経路の一覧（2.3）を保持し、パスで検索する。 |
| F-04 | `src/Routing/RouteResolver.php` | バックエンド | 経路の判定（P-02）。パスとメソッドから判定結果（F-06）を返す。 |
| F-05 | `src/Routing/RouteOutcome.php` | バックエンド | 判定結果の種類（経路が無い、メソッドが対応しない、経路が決まった）を表す列挙。 |
| F-06 | `src/Routing/RouteResult.php` | バックエンド | 判定結果（種類と、決まった場合の経路）を表す。 |
| F-07 | `src/Routing/RequestPath.php` | バックエンド | 要求の URL からパスを取り出す（P-01）。 |
| F-08 | `src/Routing/RouteDispatcher.php` | バックエンド | 経路の振り分け先の機能を呼び出し、応答を受け取る（P-04）。捕捉されなかった例外を 500 にする（B-5）。 |
| F-09 | `src/Routing/RouteErrorResponse.php` | バックエンド | 404、405、DB 接続失敗、捕捉されなかった例外の応答を組み立てる（3.、5.）。 |
| F-10 | `src/Database/Connection.php` | バックエンド（既存） | SQLite への PDO 接続の作成。report-register の F-08 を利用する。 |
| F-11 | `src/Support/JsonResponse.php` | バックエンド（既存） | JSON 応答の組み立て。report-register の F-09 を利用する。 |

### 2.1 名前空間

- `src/Routing/` の各クラスは `App\Routing\` を基点とする（例：`src/Routing/RouteResolver.php` → `App\Routing\RouteResolver`）。
- 名前空間の方針は report-register の program-design.md 2.1 に従う。
- `public/api/index.php` は名前空間を持たない（入口のスクリプトのため）。

### 2.2 振り分け先の機能の名前

- 振り分け先の機能は、次の文字列で表す（Route の項目、3.2）。
  - `report-register`：報告登録
  - `session`：セッション
- login 機能を追加するときは、その機能の名前を加える（本書の改訂として記載する）。

## 3. 各ファイルの仕様

### 3.1 F-01 `public/api/index.php`（入口）

| 項目 | 内容 |
|---|---|
| 目的 | API への要求を受ける単一の入口。経路の判定から応答の送信までを、詳細設計の順に行う。 |
| 対応する処理 | P-01、P-02、P-03、P-04、P-05（呼び出しと送信） |
| 依存先 | F-07、F-04、F-03、F-10、F-08、F-09、F-11。各機能の Controller（report-register の ReportController、session の SessionController、および各機能の組み立てに必要な部品） |
| 入力 | `$_SERVER`（`REQUEST_URI`、`REQUEST_METHOD`）、`php://input`（POST の本文）、`$_GET`（`page`）、環境変数 `REPORT_DB_PATH` |
| 出力 | HTTP ステータス、応答ヘッダ、本文（JSON） |

処理の順序（手順）：

1. `RequestPath::fromUri` でパスを取り出す（P-01）。メソッドは `$_SERVER['REQUEST_METHOD']` を使う。
2. `RouteResolver::resolve` で判定する（P-02）。
3. 判定結果が「経路が無い」「メソッドが対応しない」の場合は、`RouteErrorResponse` の 404、405 を送信して終了する。DB には接続しない（R-006）。
4. 判定結果が「経路が決まった」の場合は、`Connection::open` で DB に 1 回だけ接続する（P-03）。
5. 接続に失敗した場合は、失敗の内容を `error_log` に残し（応答には含めない）、`RouteErrorResponse::databaseFailed` の 500 を送信して終了する（P-05）。
6. 接続に成功した場合は、機能の部品を組み立て、`RouteDispatcher::dispatch` を呼ぶ（P-04）。`$request` は次のように作る（G-1）。`method` は `$_SERVER['REQUEST_METHOD']` とする。`body` は POST のときだけ `php://input` を JSON として解析した配列とし、解析できない、または配列でない場合は空の配列とする。`query` は GET のときだけ `$_GET` とし、それ以外は空の配列とする。`cookies` は `$_COOKIE` とする。`csrf` は `$_SERVER['HTTP_X_CSRF_TOKEN']` が文字列のときはその値、そうでなければ null とする（セッションの CSRF トークンは、ヘッダ `X-CSRF-Token` で受け取る）。振り分け先の機能は、スーパーグローバル（`$_COOKIE`、`$_SERVER`）を直接読まず、この `$request` を使う。
7. 返された応答（ステータス、ヘッダ、本文）を送信する。送信後は終了する。

- 応答の送信は、F-11 が作った配列（`status`、`headers`、`body`）をそのまま使う。
- 明示的に DB を切断しない（B-4）。
- 判定の条件（パスの比較、メソッドの比較）は、この入口に書かない。F-04 に任せる。
- 機能の部品の組み立ては、`RouteDispatcher` へ渡す呼び出し関数（3.8 の `handlers`）を作るまでに限る（T-02）。

### 3.2 F-02 `src/Routing/Route.php`（経路 1 件）

| 項目 | 内容 |
|---|---|
| 目的 | 経路の 1 件を、詳細設計 2.1 の項目として表す。 |
| 対応する処理 | 2.1 経路の項目、P-02（一致の判定に使う）、P-05（500 の本文） |
| 依存先 | なし |
| 入力 | パス、メソッド、振り分け先の機能の名前、500 の本文（コンストラクタで受け取る） |
| 出力 | 各項目の値（読み取り専用） |

定数・プロパティ・メソッド

| 名前 | 種別 | 仕様 |
|---|---|---|
| `GET`、`POST` | 定数 | 対応するメソッドの文字列（`'GET'`、`'POST'`）。 |
| `__construct` | メソッド | 引数：`string $path`、`string $method`、`string $feature`、`string $databaseFailureMessage`。2.1 の制約を満たさない場合は `InvalidArgumentException` を投げる（パスが `/api/` で始まらない、末尾にスラッシュがある、メソッドが GET と POST 以外、振り分け先の機能の名前が 2.2 に無い、500 の本文が空）。 |
| `path()` | メソッド | パスを返す。 |
| `method()` | メソッド | メソッドを返す。 |
| `feature()` | メソッド | 振り分け先の機能の名前を返す。 |
| `databaseFailureMessage()` | メソッド | 500 の本文（DB 接続失敗時の文言）を返す。 |

### 3.3 F-03 `src/Routing/RouteTable.php`（登録済みの経路の一覧）

| 項目 | 内容 |
|---|---|
| 目的 | 詳細設計 2.3 の登録済みの経路を保持し、パスで検索できるようにする。 |
| 対応する処理 | 2.3 登録済みの経路、P-02（手順 1） |
| 依存先 | F-02 `Route` |
| 入力 | 経路の一覧（`list<Route>`）。通常は `registered()` が作る一覧を使う |
| 出力 | 経路の一覧、パスに一致する経路の一覧 |

定数・メソッド

| 名前 | 種別 | 引数 | 戻り値 | 仕様 |
|---|---|---|---|---|
| `registered` | 静的メソッド | なし | `self` | 2.3 の 4 件（`/api/reports` の POST と GET、`/api/session` の GET、`/api/session/logout` の POST）を持つ一覧を返す（T-01）。文言は詳細設計 2.3 の値をそのまま使う。 |
| `__construct` | メソッド | `list<Route> $routes` | — | 同じパスとメソッドの組み合わせが重複する場合は `InvalidArgumentException` を投げる。 |
| `findByPath` | メソッド | `string $path` | `list<Route>` | パスが完全一致する経路を全て返す（大文字と小文字は区別する。末尾のスラッシュは一致とみなさない。B-1）。一致が無ければ空の配列。 |

経路を追加するときの手順（G-3）は次のとおり。
1. 詳細設計 2.1 と 2.2 に、経路と振り分け先の機能を定める。
2. `RouteTable::registered()` の一覧に、`Route` を 1 件追加する（F-02 の制約を満たすこと）。
3. 振り分け先の機能が新しければ、2.2 の機能の名前を加え、F-01 の手順 6 で呼び出し関数を組み立てる（T-04）。
4. 追加に伴い、本書の 1.、5.（仮案）を必要に応じて改訂する。

### 3.4 F-04 `src/Routing/RouteResolver.php`（経路の判定）

| 項目 | 内容 |
|---|---|
| 目的 | パスとメソッドから、経路が無い、メソッドが対応しない、経路が決まった、のいずれかを判定する。 |
| 対応する処理 | P-02（手順 1〜4） |
| 依存先 | F-03 `RouteTable`、F-05 `RouteOutcome`、F-06 `RouteResult` |
| 入力 | 経路の一覧（F-03）、パス（F-07 の出力）、要求のメソッド |
| 出力 | 判定結果（F-06） |

定数・メソッド

| 名前 | 種別 | 引数 | 戻り値 | 仕様 |
|---|---|---|---|---|
| `resolve` | メソッド | `RouteTable $table`、`string $path`、`string $method` | `RouteResult` | 次の順に判定する。（1）`findByPath` で一致する経路を探す。（2）一致が無ければ `RouteResult::notFound()` を返す。（3）一致はあるが、`$method` と一致する経路が無ければ `RouteResult::methodNotAllowed()` を返す。（4）両方が一致すれば `RouteResult::matched($route)` を返す。 |

- メソッドの比較は、要求のメソッドの文字列（`GET`、`POST`）と完全一致で行う。大文字と小文字の変換は行わない。
- 判定の中で DB や外部の資源を使わない（R-006、6.）。

### 3.5 F-05 `src/Routing/RouteOutcome.php`（判定結果の種類）

| 項目 | 内容 |
|---|---|
| 目的 | 判定結果の種類を表す。 |
| 対応する処理 | P-02 の出力、P-04 の判定結果 |
| 依存先 | なし |

| 名前 | 種別 | 値 | 仕様 |
|---|---|---|---|
| `NotFound` | 列挙の値 | `'not_found'` | 経路が無い（404）。 |
| `MethodNotAllowed` | 列挙の値 | `'method_not_allowed'` | パスは一致するが、メソッドが対応しない（405）。 |
| `Matched` | 列挙の値 | `'matched'` | 経路が決まった。 |

### 3.6 F-06 `src/Routing/RouteResult.php`（判定結果）

| 項目 | 内容 |
|---|---|
| 目的 | 判定結果の種類と、決まった場合の経路を 1 つにまとめる。 |
| 対応する処理 | P-02（出力）、P-04（入力） |
| 依存先 | F-02 `Route`、F-05 `RouteOutcome` |
| 入力 | 種類（F-05）、経路（種類が `Matched` の場合のみ） |
| 出力 | 種類、経路（無い場合は null） |

| 名前 | 種別 | 引数 | 戻り値 | 仕様 |
|---|---|---|---|---|
| `outcome()` | メソッド | なし | `RouteOutcome` | 判定結果の種類を返す。 |
| `route()` | メソッド | なし | `?Route` | 決まった経路を返す。種類が `Matched` 以外なら null。 |
| `notFound` | 静的メソッド | なし | `self` | 種類を `NotFound` とする。 |
| `methodNotAllowed` | 静的メソッド | なし | `self` | 種類を `MethodNotAllowed` とする。 |
| `matched` | 静的メソッド | `Route $route` | `self` | 種類を `Matched` とし、経路を持つ。 |

### 3.7 F-07 `src/Routing/RequestPath.php`（パスの取り出し）

| 項目 | 内容 |
|---|---|
| 目的 | 要求の URL から、パスの部分だけを取り出す。 |
| 対応する処理 | P-01（手順 1〜3） |
| 依存先 | なし（PHP の標準関数 `parse_url`） |
| 入力 | 要求の URL（`$_SERVER['REQUEST_URI']`。パスとクエリ文字列を含む） |
| 出力 | パス（文字列） |

| 名前 | 種別 | 引数 | 戻り値 | 仕様 |
|---|---|---|---|---|
| `fromUri` | 静的メソッド | `string $requestUri` | `string` | `parse_url` の `PHP_URL_PATH` を返す。クエリ文字列（`?` 以降）は含めない。取り出せない場合（false、null）は `'/'` を返す（この場合は 404 になる）。パスの大文字と小文字、パーセントエンコードは変換しない（B-1、T-02）。 |

### 3.8 F-08 `src/Routing/RouteDispatcher.php`（振り分け）

| 項目 | 内容 |
|---|---|
| 目的 | 決まった経路の振り分け先の機能を呼び、応答を受け取る。機能の中で捕捉されなかった例外を 500 の応答にする。 |
| 対応する処理 | P-04（手順 3〜4）、P-05 の後段（B-5） |
| 依存先 | F-02 `Route`、F-09 `RouteErrorResponse`、F-11 `JsonResponse`（応答の形式）。振り分け先の呼び出し関数（F-01 が渡す） |
| 入力 | 経路（F-02）、DB 接続（PDO）、要求の内容（配列）、振り分け先の呼び出し関数の一覧 |
| 出力 | 応答（F-11 と同じ形式の配列：`status`、`headers`、`body`） |

定数・メソッド

| 名前 | 種別 | 引数 | 戻り値 | 仕様 |
|---|---|---|---|---|
| `__construct` | メソッド | `array $handlers` | — | キーは振り分け先の機能の名前（2.2）、値は呼び出し関数。呼び出し関数の形式は `callable(PDO $pdo, Route $route, array $request): array` とし、戻り値は F-11 の形式とする（T-03）。 |
| `dispatch` | メソッド | `Route $route`、`PDO $pdo`、`array $request` | `array` | `$request` は `['method' => string, 'body' => array, 'query' => array, 'cookies' => array, 'csrf' => ?string]` とする（POST の本文は `body`、GET のクエリは `query`、他は空の配列。`cookies` と `csrf` は G-1 のとおり）。`$route->feature()` に対応する呼び出し関数を呼び、その戻り値を返す。対応する呼び出し関数が無い場合は、500（`unhandledFailure`）を返す（仮案 T-05）。呼び出し関数が例外を投げた場合は、内容を `error_log` に残し、`RouteErrorResponse::unhandledFailure()` を返す（B-5）。 |

- 呼び出し関数は、利用者に見せる例外の内容を応答に含めない（R-007）。
- 機能が作る応答（成功時や、機能の業務上の応答）は、そのまま返す（詳細設計 5. の注記）。

### 3.9 F-09 `src/Routing/RouteErrorResponse.php`（経路の共通の応答）

| 項目 | 内容 |
|---|---|
| 目的 | 経路の判定と振り分けで共通に使うエラー応答を、本文の文言とともに組み立てる。 |
| 対応する処理 | P-02（404、405）、P-05（DB 接続失敗）、P-04（捕捉されなかった例外） |
| 依存先 | F-02 `Route`、F-11 `JsonResponse` |
| 入力 | 経路（`databaseFailed` のみ） |
| 出力 | 応答（F-11 と同じ形式の配列） |

| 名前 | 種別 | 引数 | 戻り値 | 仕様 |
|---|---|---|---|---|
| `notFound` | 静的メソッド | なし | `array` | ステータス 404、本文 `{"message": "見つかりません。"}`（B-3）。 |
| `methodNotAllowed` | 静的メソッド | なし | `array` | ステータス 405、本文 `{"message": "許可されていないメソッドです。"}`（B-3）。 |
| `databaseFailed` | 静的メソッド | `Route $route` | `array` | ステータス 500、本文は `$route->databaseFailureMessage()` を `message` とする（2.3、K-10、B-6）。 |
| `unhandledFailure` | 静的メソッド | なし | `array` | ステータス 500、本文 `{"message": "処理を完了できませんでした。時間をおいて再度お試しください。"}`（B-5）。 |

- 本文に、例外の型、メッセージ、スタックトレースを含めない（R-007）。

### 3.10 F-10 `src/Database/Connection.php`（既存の利用）

- 本機能は、`Connection::open($databasePath, $schemaPath)` を P-03 で 1 回呼ぶ。
- 仕様（PDO の設定、テーブルの作成）は report-register の F-08 に従う。本機能では変更しない。
- 例外（`PDOException`、`RuntimeException`）は F-01 の手順 5 で捕捉する。

### 3.11 F-11 `src/Support/JsonResponse.php`（既存の利用）

- 本機能は、`JsonResponse::render($status, $body)` で、404、405、500、振り分け先の応答の形式をそろえる。
- 仕様は report-register の F-09 に従う。本機能では変更しない。

## 4. 処理と部品の対応（呼び出しの順序）

| 処理 | 呼ぶ部品 | 判定・結果 |
|---|---|---|
| P-01 | F-07 `RequestPath::fromUri` | パスを得る |
| P-02 | F-04 `RouteResolver::resolve`（F-03 の一覧を使う） | 判定結果（F-06） |
| 404、405 | F-09 `notFound`、`methodNotAllowed` | 送信して終了 |
| P-03 | F-10 `Connection::open` | 接続、または失敗（P-05） |
| P-05 | F-09 `databaseFailed` | 500 を送信して終了 |
| P-04 | F-08 `RouteDispatcher::dispatch` | 振り分け先の応答、または B-5 の 500 |

## 5. 仮案一覧

依頼者が後から変更を指示できるよう、仮案をここにまとめる。

| 番号 | 仮案の内容 | 関係する詳細設計 |
|---|---|---|
| T-01 | 経路の一覧は、PHP の定義（`RouteTable::registered`）として持つ。DB や設定ファイルには置かない。 | 2.3 |
| T-02 | パスは、パーセントエンコードや大文字と小文字の変換をせずに判定する（`parse_url` の結果をそのまま使う）。 | P-01、B-1 |
| T-03 | 振り分け先の機能は、機能の名前と呼び出し関数の対応で `RouteDispatcher` に渡す。呼び出し関数は DB 接続を受け取り、機能の部品を組み立てて応答を返す。F-01 が組み立てる。 | P-04 |
| T-04 | 入口（F-01）は、経路が決まった後の機能の部品の組み立てを行う。report-register と session の経路を、この方式で配線する。 | P-03、P-04、3.1 |
| T-05 | 振り分け先の呼び出し関数が無い経路（登録漏れ）は、B-5 の 500 の応答とする。記録は `error_log` に残し、応答には含めない。 | P-04、B-5 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-26 | 初版作成（製品コードのファイル構成、各ファイルの目的・責務・入出力・主要メソッド、処理と部品の対応を記載。仮案 T-01〜T-05 を追加。承認前の版の時点で、`$request` の作り方（G-1）、経路の追加手順（G-3）を記載） | kazuaki-ishihara |
| 2 | 2026-12-26 | `$request` に `cookies`（`$_COOKIE`）と `csrf`（ヘッダ `X-CSRF-Token`）を追加（G-1、`dispatch` の仕様）。振り分け先の機能がスーパーグローバルを直接読まないようにするため | kazuaki-ishihara |
| 3 | 2026-12-26 | T-04 を現在の実装に合わせて更新（report-register と session の経路を配線。session の配線を、実装時の確認事項から外す） | kazuaki-ishihara |
