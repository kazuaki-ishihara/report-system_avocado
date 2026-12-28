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
- 検証済み：PHP 8.5.4（CLI）、Composer 2.9.5、PHPUnit 11.5.58 の環境で、`composer test:unit`（105 件、OK）と `composer test:integration`（42 件、OK）を実行した（2026-12-28、ブランチ feature/session-test-review）。
- 標準手順：テストは、人がローカル PC で実行する（未確定事項 T-03 回答済み）。
- 未検証：PHP 8.3 での `composer test:unit`、`composer test:integration`、`composer test:all`、`composer analyse`、`composer format:check` の実行結果は未記録。`composer test:all`、`composer analyse`、`composer format:check` は PHP 8.5.4 でも未実行。

## 2. テストの種類と配置

テストの種類は `docs/features/<機能>/test-design.md` の指定に従う。

| 種類 | 置き場所 | テスト番号 | 状態 |
|---|---|---|---|
| 単体テスト | `tests/Unit/` | UT-<機能識別子>-xxx | 定義済み |
| 機能内結合テスト（PHP） | `tests/Integration/` | 新規は IT-IN-xxx。既存の IT-xxx は IT-IN-xxx に振り直してよい（振り直す場合は設計文書、テストコード、本書を同じ変更で直す） | 定義済み |
| 機能内結合テスト（Playwright） | `tests/Feature/` | 新規は IT-IN-xxx。既存の FT-xxx は変更しない。人がローカル PC で実行し、CI では実行しない | 定義済み |
| 機能間結合テスト | 未定（T-09） | IT-CR-xxx | 未定（T-09） |

- 機能間結合テストは、テスト対象の 2 機能を組み合わせた `feature/*` ブランチで実施する（`.claude/rules/workflow.md`「テストの実施ブランチ」）。

実行コマンドと実行手順は `docs/test-procedure.md` に定める。

- 単体テストは、データベースに接続しない。
- 機能内結合テスト（PHP）は、SQLite（PDO）を使う想定である。PHP の `pdo_sqlite` 拡張が必要になる。
- 機能内結合テスト（Playwright）のテスト用 DB（仮案）：テスト用 DB は `database/feature-test.sqlite` とし、テスト開始時と各テストの前に、`database/schema.sql` から作り直す（行は入れない）。テストの前提（空の DB がある状態）は共通処理で用意し、テストケースの中でスキーマを作らない。テストの中で DB に行を入れる場合は、テスト項目の前提条件に従って投入する。
- セッション機能の Cookie の属性（Path、HttpOnly、Secure、SameSite、有効期限なし）は、単体テスト（UT-SESSION-003、UT-SESSION-005）と結合テスト（IT-IN-SESSION-004）で Set-Cookie ヘッダにより確認する。ブラウザへの保存と、ログイン状態の確認は機能内結合テスト（Playwright）で行う（セッション機能の G-02 案A）。

## 3. 依存ライブラリの管理

- 依存ライブラリは `composer.json` に定め、`composer install` で `vendor/` に取得する。
- `vendor/` は Git の管理対象外とする（`.gitignore`）。
- `composer.lock` はリポジトリに含める（未確定事項 T-05 回答済み）。
- オートロードは PSR-4 で設定する。名前空間は `App\`（`src/`）と `Tests\`（`tests/`）とし、詳細は `docs/features/report-register/program-design.md` 2.1 に定める（未確定事項 T-04 回答済み）。

## 4. 静的解析・フォーマット確認

- 静的解析は PHPStan（level 5、設定は `phpstan.neon`）を使う。
- フォーマット確認は PHP_CodeSniffer（PSR-12、設定は `phpcs.xml`）を使う。
- テストコード（`tests/`）には、テスト名（設計 ID を含む）と長い DataProvider の説明のため、メソッド名の camelCase 規則と行長の規則を適用しない。
- 完了前の確認として、製品コードのコミット前に静的解析とフォーマット確認の両方を通す。
- 実行手順は `docs/test-procedure.md` に定める。

## 5. 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| T-01 | 【回答済み】静的解析とフォーマット確認のコマンドを定める。回答：PHPStan（level 5）と PHP_CodeSniffer（PSR-12）を使い、製品コードのコミット前に必ず通す。反映先：本書 4.、`composer.json` の scripts（`analyse`、`format:check`、`format:fix`）、`phpstan.neon`、`phpcs.xml` | 依頼者 |
| T-03 | 【回答済み】PHP 8.3 での実行確認を、実施者の標準手順とするか。回答：テストは人がローカル PC で実行することを標準手順とする。反映先：本書 1.（実行環境と確認状況） | 依頼者 |
| T-04 | 【回答済み】オートロード（`autoload` / `autoload-dev`）の設定。`src/` と `tests/` の名前空間。回答：名前空間は設計書に明記して定める。製品コードは `App\`（`src/`）、テストコードは `Tests\`（`tests/`）とする。反映先：`docs/features/report-register/program-design.md` 2.1、本書 3.（composer.json への設定は製品コードの工程で行う） | 依頼者 |
| T-05 | 【回答済み】`composer.lock` をリポジトリに含めるか（仮案：含める）。回答：含める。反映先：本書 3. | 依頼者 |
| T-08 | 機能テストで、Secure 属性の付いた Cookie が HTTP（`http://127.0.0.1:8080`）で保存されるか、未確認である。保存されない場合、機能テストの実施環境（HTTPS にするか）、または Secure 属性の確認方法を決める必要がある。決め方は、セッションの利用者の操作（ログイン状態の維持）に影響するため、依頼者が決める。反映先：`docs/features/session/test-design-feature.md` 冒頭、本書 2.、`docs/test-procedure.md` 7.2 | 依頼者 |
| T-09 | 機能間結合テストの配置（置き場所）と実行コマンド。保留とし、機能内結合テストを実施する時に改めて検討する。 | 依頼者 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-18 | 初版作成（テスト手順を `docs/test-procedure.md` に分離） | kazuaki-ishihara |
| 2 | 2026-12-20 | 単体・結合・両方の実行コマンドを `test:unit`、`test:integration`、`test:all` に分割（旧 `composer test` は残さない）。§2 に実行方法を反映 | kazuaki-ishihara |
| 3 | 2026-12-22 | 機能テストを Playwright のコードで書き、人がローカル PC で `npm run test:feature` を実行する方針に変更（CI では実行しない）。機能テストの行を更新 | kazuaki-ishihara |
| 4 | 2026-12-22 | 結合テストの行から「予定」「テストコードは未作成」を削除（`tests/Integration/` に 18 件のテストが存在し、通過を確認済み） | kazuaki-ishihara |
| 5 | 2026-12-23 | 機能テスト用 DB の準備を仮案として追加（§2。`database/schema.sql` から各テストの前に作り直す。テストケースの中でスキーマを作らない） | kazuaki-ishihara |
| 6 | 2026-12-23 | 実行コマンドの重複を削除（§2 の実行方法の列、§2 の `composer test:all` の説明、§4 のコマンド名）。実行コマンドと手順は `docs/test-procedure.md` に定める | kazuaki-ishihara |
| 7 | 2026-12-24 | §2 にセッション機能の Cookie 属性の確認方法（G-02 案A）を追加。§5 に T-08（Secure 付き Cookie の HTTP での保存、未確認）を追加 | kazuaki-ishihara |
| 8 | 2026-12-26 | テストの種類を単体、機能内結合、機能間結合に変更。§2 の表を更新（テスト番号の列を追加。新規は IT-IN-xxx、IT-CR-xxx。既存の FT-xxx と IT-xxx は変更しない）。§2 に機能間結合テストの実施ブランチを追加。§5 に T-09 を追加 | kazuaki-ishihara |
| 9 | 2026-12-28 | 既存の IT-xxx を IT-IN-xxx に振り直すことを認める（§2 の PHP の行）。`.claude/rules/test-design.md` の番号規定を同じ内容に改訂。振り直しは設計文書、テストコード、本書を同じ変更で行う。版 8 の「既存の IT-xxx は変更しない」を改訂 | kazuaki-ishihara |
| 10 | 2026-12-28 | §1 の確認状況を更新。PHP 8.5.4 で `composer test:unit`（105 件、OK）と `composer test:integration`（42 件、OK）の成功を記録し、未検証の項目を整理 | kazuaki-ishihara |
