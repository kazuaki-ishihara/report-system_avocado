# テスト環境

本書は、リポジトリ全体で共通のテスト環境を定める。
人がローカル PC でテストを実行する手順は `docs/test-procedure.md` に定める。
機能ごとのテスト項目は `docs/features/<機能>/test-design.md` に従う。

## 1. 対象と前提

| 項目 | 内容 |
|---|---|
| 本番環境 | PHP 8.3 と PDO SQLite（CLAUDE.md 4. 技術構成） |
| 実行環境（推奨） | PHP 8.3 以上（PDO SQLite を含む） |
| Composer | 2.x |
| テストフレームワーク | PHPUnit 11.5 系（`composer.json` の `require-dev`） |

現時点の確認状況：
- 検証済み：PHP 8.5.4（CLI）、Composer 2.9.5、PHPUnit 11.5.58 の環境で単体テストを実行した。
- 標準手順：テストは、人がローカル PC で実行する（未確定事項 T-03 回答済み）。
- 未検証：ローカル PC の PHP 8.3 での `composer test:unit`、`composer test:integration`、`composer test:all`、`composer analyse`、`composer format:check` の実行結果は未記録。

## 2. テストの種類と配置

テストの種類は `docs/features/<機能>/test-design.md` の指定に従う。

| 種類 | 置き場所 | 実行方法 | 状態 |
|---|---|---|---|
| 単体テスト | `tests/Unit/` | `composer test:unit`（`composer.json` の `scripts.test:unit`） | 定義済み |
| 結合テスト | `tests/Integration/` | `composer test:integration`（`composer.json` の `scripts.test:integration`） | 定義済み |
| 単体と結合の両方 | `tests/Unit/`、`tests/Integration/` | `composer test:all`（`composer.json` の `scripts.test:all`） | 定義済み |
| 機能テスト | test-design の FT-xxx に従い、Playwright のコードで書く。人がローカル PC で実行する | `npm run test:feature`（人が手元で実行、CI では実行しない） | 手順は `docs/test-procedure.md` 7. と test-design による |

- 単体テストは、データベースに接続しない。
- 結合テストは、SQLite（PDO）を使う想定である。PHP の `pdo_sqlite` 拡張が必要になる。
- 旧コマンド名 `composer test` は残さない（`scripts.test` は定義しない）。
- `composer test:all` は、`tests/Unit/` と `tests/Integration/` を続けて実行する。
- 機能テストのテスト用 DB（仮案）：テスト用 DB は `database/feature-test.sqlite` とし、テスト開始時と各テストの前に、`database/schema.sql` から作り直す（行は入れない）。テストの前提（空の DB がある状態）は共通処理で用意し、テストケースの中でスキーマを作らない。テストの中で DB に行を入れる場合は、テスト項目の前提条件に従って投入する。

## 3. 依存ライブラリの管理

- 依存ライブラリは `composer.json` に定め、`composer install` で `vendor/` に取得する。
- `vendor/` は Git の管理対象外とする（`.gitignore`）。
- `composer.lock` はリポジトリに含める（未確定事項 T-05 回答済み）。
- オートロードは PSR-4 で設定する。名前空間は `App\`（`src/`）と `Tests\`（`tests/`）とし、詳細は `docs/features/report-register/program-design.md` 2.1 に定める（未確定事項 T-04 回答済み）。

## 4. 静的解析・フォーマット確認

- 静的解析は PHPStan（level 5、設定は `phpstan.neon`）を使う。実行コマンドは `composer analyse`。
- フォーマット確認は PHP_CodeSniffer（PSR-12、設定は `phpcs.xml`）を使う。実行コマンドは `composer format:check`、自動修正は `composer format:fix`（`phpcbf`）。
- テストコード（`tests/`）には、テスト名（設計 ID を含む）と長い DataProvider の説明のため、メソッド名の camelCase 規則と行長の規則を適用しない。
- 完了前の確認として、製品コードのコミット前に `composer analyse` と `composer format:check` の両方を通す。
- 手順は `docs/test-procedure.md` に定める。

## 5. 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| T-01 | 【回答済み】静的解析とフォーマット確認のコマンドを定める。回答：PHPStan（level 5）と PHP_CodeSniffer（PSR-12）を使い、製品コードのコミット前に必ず通す。反映先：本書 4.、`composer.json` の scripts（`analyse`、`format:check`、`format:fix`）、`phpstan.neon`、`phpcs.xml` | 依頼者 |
| T-03 | 【回答済み】PHP 8.3 での実行確認を、実施者の標準手順とするか。回答：テストは人がローカル PC で実行することを標準手順とする。反映先：本書 1.（実行環境と確認状況） | 依頼者 |
| T-04 | 【回答済み】オートロード（`autoload` / `autoload-dev`）の設定。`src/` と `tests/` の名前空間。回答：名前空間は設計書に明記して定める。製品コードは `App\`（`src/`）、テストコードは `Tests\`（`tests/`）とする。反映先：`docs/features/report-register/program-design.md` 2.1、本書 3.（composer.json への設定は製品コードの工程で行う） | 依頼者 |
| T-05 | 【回答済み】`composer.lock` をリポジトリに含めるか（仮案：含める）。回答：含める。反映先：本書 3. | 依頼者 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-18 | 初版作成（テスト手順を `docs/test-procedure.md` に分離） | kazuaki-ishihara |
| 2 | 2026-12-20 | 単体・結合・両方の実行コマンドを `test:unit`、`test:integration`、`test:all` に分割（旧 `composer test` は残さない）。§2 に実行方法を反映 | kazuaki-ishihara |
| 3 | 2026-12-22 | 機能テストを Playwright のコードで書き、人がローカル PC で `npm run test:feature` を実行する方針に変更（CI では実行しない）。機能テストの行を更新 | kazuaki-ishihara |
| 4 | 2026-12-22 | 結合テストの行から「予定」「テストコードは未作成」を削除（`tests/Integration/` に 18 件のテストが存在し、通過を確認済み） | kazuaki-ishihara |
| 5 | 2026-12-23 | 機能テスト用 DB の準備を仮案として追加（§2。`database/schema.sql` から各テストの前に作り直す。テストケースの中でスキーマを作らない） | kazuaki-ishihara |
