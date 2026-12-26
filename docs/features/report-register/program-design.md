# プログラム設計：レポート登録

詳細設計（[detailed-design.md](detailed-design.md)、[detailed-design-data.md](detailed-design-data.md)）の画面（SC-xx）、処理（P-xx）、データ（D-xx）と対応付けて記載する。
製品コードの1ファイルを1つの節に対応させる。

フロントエンド（HTML、CSS、JavaScript）と、バックエンド（PHP の JSON API）に分けて構成する（CLAUDE.md の技術構成、基本設計 6.）。

「未確定事項」は、詳細設計までに記載がなく、AI が仮の案を置いたものである。回答を得たものは「【回答済み】」と付けて、表に残す。

本書の節3（各ファイルの仕様）は、バックエンドとフロントエンドに分けて、次の2文書に記載する。

- バックエンド（3.1〜3.10）：[program-design-backend.md](program-design-backend.md)
- フロントエンド（3.11〜3.16）：[program-design-frontend.md](program-design-frontend.md)

## 1. 対応する設計

| 詳細設計の項目 | 本書での記載 |
|---|---|
| 2. 画面 SC-01（登録画面） | 3.11 `public/index.html`、3.13 `public/css/style.css`、3.15 `public/js/register.js`、3.14 `public/js/api.js`（フロントエンド、[program-design-frontend.md](program-design-frontend.md)） |
| 3. 画面 SC-02（一覧画面） | 3.12 `public/reports.html`、3.13 `public/css/style.css`、3.16 `public/js/list.js`、3.14 `public/js/api.js`（フロントエンド、[program-design-frontend.md](program-design-frontend.md)） |
| 4. 処理 P-01（レポートを登録する） | 3.1 `public/api/index.php`、3.2 `src/Report/ReportController.php`、3.3 `src/Report/ReportService.php`、3.4 `src/Report/ReportValidator.php`（バックエンド、[program-design-backend.md](program-design-backend.md)） |
| 4. 処理 P-02（一覧を表示する） | 3.1 `public/api/index.php`、3.2 `src/Report/ReportController.php`、3.3 `src/Report/ReportService.php`、3.5 `src/Report/ReportRepository.php`（バックエンド、[program-design-backend.md](program-design-backend.md)） |
| 5. データ D-01（レポート） | 3.6 `database/schema.sql`、3.5 `src/Report/ReportRepository.php`（バックエンド、[program-design-backend.md](program-design-backend.md)） |

## 2. ファイル構成

| 番号 | ファイル（予定） | 区分 | 責務 |
|---|---|---|---|
| F-01 | `public/api/index.php` | バックエンド | API の入口。経路の振り分けは routing 設計に従う。 |
| F-02 | `src/Report/ReportController.php` | バックエンド | API の処理。要求の読み取りと、JSON 応答の組み立て。 |
| F-03 | `src/Report/ReportInput.php` | バックエンド | 登録の要求から4項目を取り出し、前後の空白を除く。 |
| F-04 | `src/Report/ReportValidator.php` | バックエンド | 入力値の検証（V-01〜V-03）。 |
| F-05 | `src/Report/ReportService.php` | バックエンド | P-01 の手順の実行、P-02 のページ計算。 |
| F-06 | `src/Report/ReportRepository.php` | バックエンド | D-01 の追加、件数の取得、ページ単位の取得。 |
| F-07 | `src/Support/JstClock.php` | バックエンド | 日本時間の現在日時の取得と、保存用・表示用の文字列の生成。 |
| F-08 | `src/Database/Connection.php` | バックエンド | SQLite への PDO 接続の作成。 |
| F-09 | `src/Support/JsonResponse.php` | バックエンド | JSON 応答の出力（ステータスコード、Content-Type、文字コード）。 |
| F-10 | `database/schema.sql` | データ | D-01 テーブルの作成定義。 |
| F-11 | `public/index.html` | フロントエンド | SC-01 の画面（登録画面）。 |
| F-12 | `public/reports.html` | フロントエンド | SC-02 の画面（一覧画面）。 |
| F-13 | `public/css/style.css` | フロントエンド | 両画面の見た目。 |
| F-14 | `public/js/api.js` | フロントエンド | API への通信（fetch）を1か所にまとめる。 |
| F-15 | `public/js/register.js` | フロントエンド | SC-01 の入力、誤りの表示、登録の操作。 |
| F-16 | `public/js/list.js` | フロントエンド | SC-02 の一覧の表示、ページ移動、0件・読み込み失敗の表示。 |

### 2.1 名前空間

- 製品コード（`src/`）は `App\` を基点とし、ディレクトリ構成と対応させる（例：`src/Report/ReportService.php` → `App\Report\ReportService`）。
- テストコード（`tests/`）は `Tests\` を基点とし、ディレクトリ構成と対応させる（例：`tests/Unit/ReportValidatorTest.php` → `Tests\Unit\ReportValidatorTest`）。
- `composer.json` の `autoload`（`App\` → `src/`）と `autoload-dev`（`Tests\` → `tests/`）で、PSR-4 の方式により読み込みを設定する（`docs/test-environment.md` 3.）。
- 名前空間の名前は、この節で定める。

## 3. 各ファイルの仕様

各ファイルの仕様は、[program-design-backend.md](program-design-backend.md)（バックエンド、3.1〜3.10）と [program-design-frontend.md](program-design-frontend.md)（フロントエンド、3.11〜3.16）に記載する。

## 4. 依存関係

```
F-01 → F-02 → F-03, F-05, F-07, F-09
F-05 → F-04, F-06, F-07
F-06 → F-08 → (SQLite)
F-11 → F-13, F-15
F-12 → F-13, F-16
F-15, F-16 → F-14 → (HTTP で F-01 を呼ぶ)
```

- 画面（F-11、F-12 と F-15、F-16）は、データベースや PHP を直接扱わない。
- SQLite へのアクセスは F-06 と F-08 に限る（CLAUDE.md の技術構成）。
- 画面は、API（F-01）を通じてのみデータを扱う（F-14）。

## 5. 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| G-01 | 【回答済み】仮案のとおりとする。API の経路（登録・一覧）は routing 設計の経路表（detailed-design 2.3）に従う。画面は `public/index.html`（SC-01）と `public/reports.html`（SC-02）とする（F-01、F-02、F-11、F-12、F-14 に反映）。 | 依頼者 |
| G-02 | 【回答済み】仮案のとおりとする。SC-01 は登録成功後、ブラウザの sessionStorage に「レポートを登録しました。」を一度だけ保持して SC-02 に移動し、SC-02 が表示して消す（F-15、F-16 に反映）。 | 依頼者 |
| G-03 | 【回答済み】仮案のとおりとする。1項目に複数の誤りがある場合は V-01 を優先し、1項目1メッセージとする（F-04 に反映）。 | 依頼者 |
| G-04 | 【回答済み】登録日時が同じ場合は id の降順で並び替える。詳細設計 K-06 を改訂し（3.1、P-02 に反映）、本書 3.5 の ORDER BY に反映した。詳細設計 `detailed-design-data.md` 3. の記載（id の降順）とは一致しているため、変更していない。（F-06 に影響） | 依頼者 |
| G-05 | 【回答済み】仮案のとおりとする。ロック競合時の再試行回数と待機時間の具体的な値は未定のため、実装前に決めて本書に反映する（F-06、F-08 に反映）。値（仮案）：待機時間 5000 ミリ秒（SQLite の busy_timeout）、アプリ側の再試行 0 回。5 秒待っても解消しない場合は例外とし、F-02 が保存失敗（500）を返す（F-06、F-08 に反映）。 | 依頼者 |
| G-06 | 【回答済み】仮案のとおりとする。初回の接続時に、テーブルが存在しなければ作成する（F-08、F-10 に反映）。 | 依頼者 |
| G-07 | 【回答済み】仮案のとおりとする。前後の空白の除去では全角スペースも対象に含める（V-01 の空白の定義と合わせる）（F-03、F-04 に反映）。 | 依頼者 |
| G-08 | 【回答済み】仮案のとおりとする。登録成功は 201 で `{"id": 識別子}`、入力誤りは 422 で `{"errors": {項目名: メッセージ}}`、保存失敗は 500 で `{"message": 汎用メッセージ}`。一覧成功は 200 で `{"items": [...], "page", "totalPages", "totalCount"}`、読み込み失敗は 500。入力の項目名は name、projectName、workStatus、issue、一覧の日時の項目名は registeredAt（表示用の文字列）。対応しない経路と HTTP メソッドの応答は routing 設計（B-2、B-3）に従う（F-01、F-02、F-03、F-11、F-14、F-15、F-16 に反映）。 | 依頼者 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-17 | 初版作成 | kazuaki-ishihara |
| 2 | 2026-12-18 | 2.1 名前空間を追加（T-04 の解決：App\ は src/、Tests\ は tests/） | kazuaki-ishihara |
| 3 | 2026-12-18 | 3.3 F-05 にメソッド名（parsePage、totalPages、resolvePage、仮案）と仕様の節を追加 | kazuaki-ishihara |
| 4 | 2026-12-18 | 3.8 F-07 にメソッド名（__construct、now、toDisplay、仮案）と仕様の節を追加 | kazuaki-ishihara |
| 5 | 2026-12-18 | 3.10 F-09 にメソッド名（render、仮案）と仕様の節を追加 | kazuaki-ishihara |
| 6 | 2026-12-22 | G-05 の値を仮案として反映（3.5 F-06、3.7 F-08：待機 5000 ミリ秒、アプリ側の再試行 0 回） | kazuaki-ishihara |
| 7 | 2026-12-22 | 3.7 F-08 に DB ファイルの作成（PDO の既定の動作、仮案）とテーブルの作成（schema.sql の実行、G-06）の扱いを追記 | kazuaki-ishihara |
| 8 | 2026-12-22 | 3.3 F-05 に登録メソッド（register、コンストラクタ、戻り値の形、例外、仮案）と注記を追記。P-01 の手順 4 を戻り値に合わせて修正 | kazuaki-ishihara |
| 9 | 2026-12-22 | 3.2 F-02 にコンストラクタ、`post`、`list` のメソッド仕様を追加（仮案） | kazuaki-ishihara |
| 10 | 2026-12-22 | 3.1 F-01 に保存先（環境変数 REPORT_DB_PATH、既定は database/reports.sqlite、仮案）、DB 接続の失敗時の応答（仮案）、404 と 405 の文言（仮案）を追記 | kazuaki-ishihara |
| 11 | 2026-12-22 | 節3（3.1〜3.10）をプログラム設計（バックエンド）に、3.11〜3.16 をプログラム設計（フロントエンド）に分割して移動（内容は変更なし）。3.14 F-14 に API 通信の仕様を仮案として追記。節1 の参照先を更新 | kazuaki-ishihara |
| 12 | 2026-12-26 | ルーティングの重複を削除し routing 設計に一元化。F-01 の振り分けの記載、G-01 と G-08 の経路・404/405 の記載を routing 設計への参照に変更（回答の内容は変更なし） | kazuaki-ishihara |
