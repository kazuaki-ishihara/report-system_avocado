# テスト実施手順

本書は、人がローカル PC でテストを実行する手順と、結果の記録方法を定める。
テスト環境（PHP、Composer の版、テストの種類と配置）は `docs/test-environment.md` に定める。
機能ごとのテスト項目は `docs/features/<機能>/test-design.md` に従う。

## 1. 初回セットアップ

前提：リポジトリのルートで実行する。

1. ブランチを取得し、対象の `feature/*` ブランチに切り替える。
   ```
   git switch feature/report-register
   ```
2. PHP の版を確認する。PHP 8.3 以上であることを確認する（環境は `docs/test-environment.md` 1.）。
   ```
   php -v
   ```
3. 依存ライブラリを取得する（初回、または `composer.json` が変わったとき）。
   ```
   composer install
   ```

## 2. 単体テストの実施

1. リポジトリのルートで次を実行する。
   ```
   composer test:unit
   ```
2. 出力の最後の行を確認し、結果を記録する（第5節）。

## 3. 静的解析とフォーマット確認

製品コードのコミット前に、次の 2 つを両方とも通す（`docs/test-environment.md` 4.）。

1. 静的解析（PHPStan、level 5）
   ```
   composer analyse
   ```
2. フォーマット確認（PHP_CodeSniffer、PSR-12）
   ```
   composer format:check
   ```

- どちらも、エラーがあると終了コードが 0 以外になる。
- フォーマットの違反を自動で直すには `composer format:fix` を使う。直した後は、差分を確認してから `composer format:check` を再実行する。
- 静的解析の対象は `src/` と `tests/`。`src/` が無い段階では、`src` が無いことを示すエラーになる（製品コードの実装前は期待どおり）。
- 違反を解消するために、ツールの設定（`phpstan.neon`、`phpcs.xml`）を変更してはいけない。変更する場合は、理由を示して承認を得る。

## 4. 結果の読み方

| 出力 | 意味 |
|---|---|
| `OK (n tests, n assertions)` | 全テストが成功 |
| `Tests: n, Errors: n` などの失敗表示 | 失敗または未実装。テスト名と理由を記録する |
| `Command "test" is not defined.` | リポジトリのルートで実行していない、または `composer.json` の scripts が無い |

テストが失敗する状態の扱い：
- テストコードを先に作成した段階では、製品コードが無いため失敗する（`Class not found` など）。これは期待どおりの状態である。
- 製品コードを実装した後は、全テストが成功することを確認する（ワークフローの「全テスト成功の確認」）。
- 失敗を解消するためにテストの期待結果を変更してはいけない（`tests.md`）。

## 5. 結果の記録

テストを実施した人は、次の項目を PR の説明またはレビュー時に記録する。

| 項目 | 記載例 |
|---|---|
| 実施日 | 2026-12-18 |
| 実施者 | （GitHub ユーザ名） |
| ブランチ、コミット | feature/report-register、コミットID |
| PHP の版 | `php -v` の結果 |
| 実行コマンド | `composer test:unit`、`composer test:integration`、`composer test:all`（実施した種類に応じて一つ）、`composer analyse`、`composer format:check` |
| 結果 | OK / 失敗（テスト名と理由、または違反の内容） |

## 6. 結合テストの実施

1. リポジトリのルートで、結合テストだけを実行する。
   ```
   composer test:integration
   ```
   両方（単体と結合）をまとめて実行する場合は次を使う。
   ```
   composer test:all
   ```
2. 結果を記録する（第5節）。
- `tests/Integration/` のテストコードが未作成の段階では、`Test file "tests/Integration" not found` で終了する（想定どおり）。

## 7. 機能テストの実施

- 機能テストは Playwright のコードで書く。テストコードは `poc/02_playwright-ft-sample/` の構成（`tests/Feature/`）に倣う。
- 実行は人が手元で行う。CI では実行しない。
- 実行コマンドは `npm run test:feature` とする（テストの配置場所は機能ごとに `docs/features/<機能>/test-design.md` の FT-xxx に対応させる）。
- 手順の詳細は、FT-xxx ごとのテストコードのコメントと `test-design.md` に従う。
- 実施した FT-xxx ごとに、合否と日時を記録する。

## 8. よくある問題

| 症状 | 対処 |
|---|---|
| `composer: command not found` | Composer を導入する |
| `vendor/autoload.php` が無い | リポジトリのルートで `composer install` を実行する |
| `Command "test" is not defined.` | リポジトリのルートで実行しているか確認する |
| `Class not found` | 製品コードが未実装であることが原因。テストの失敗として記録する |
| PHP の版が古い | PHP 8.3 以上を導入し直す |

## 9. 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| T-02 | 【回答済み】結合テストの実行方法（`composer` のスクリプトに追加するか、別の方法にするか）。回答：`composer.json` の scripts に `test:unit`、`test:integration`、`test:all` を定め、単体・結合・両方を実行できるようにする。旧名 `test` は残さない。反映先：本書 2.、6.、`docs/test-environment.md` 2.、`composer.json` の scripts | 依頼者 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-18 | 初版作成（`docs/test-environment.md` から分離） | kazuaki-ishihara |
| 2 | 2026-12-20 | §7 機能テストを手動確認からコード（Playwright）で実行する方式に改訂 | kazuaki-ishihara |
| 3 | 2026-12-20 | §2 の単体テストのコマンドを `composer test:unit` に変更。§6 に結合テストの実行方法（`test:integration`、`test:all`）を定め、§9 の T-02 を回答済みにする。旧名 `test` は残さない | kazuaki-ishihara |
