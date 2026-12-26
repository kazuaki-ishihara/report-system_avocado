# テスト実施手順

本書は、人がローカル PC でテストを実行する手順と、結果の記録方法を定める。
テスト環境（PHP、Composer の版、テストの種類と配置）は `docs/test-environment.md` に定める。
機能ごとのテスト項目は `docs/features/<機能>/test-design.md` に従う。

## 1. 初回セットアップ

前提：リポジトリのルートで実行する。

1. ブランチを取得し、対象の `feature/*` ブランチに切り替える。
   ```
   git switch <対象のブランチ名>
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
- 静的解析の対象は `src/` と `tests/`。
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
| 実行コマンド | `composer test:unit`、`composer test:integration`、`composer test:all`（実施した種類に応じて一つ）、`composer analyse`、`composer format:check`、`npm run test:feature`。機能間結合テストの実行コマンドは未定（T-09） |
| 結果 | OK / 失敗（テスト名と理由、または違反の内容） |

## 6. 機能内結合テストの実施（PHP）

1. リポジトリのルートで、機能内結合テスト（PHP）だけを実行する。
   ```
   composer test:integration
   ```
   両方（単体と結合）をまとめて実行する場合は次を使う。
   ```
   composer test:all
   ```
2. 結果を記録する（第5節）。

## 7. 機能内結合テストの実施（Playwright）

機能内結合テスト（Playwright）は、Playwright で画面を操作して確認する。テストコードは `poc/02_playwright-ft-sample/` の構成（`tests/Feature/`）に倣う。
項目は `docs/features/<機能>/test-design-feature.md` の FT-xxx に対応し、テストコードのコメントに FT-xxx の番号を示す。
実行は人が手元で行う。CI では実行しない。

### 7.1 初回セットアップ（初回、または `package.json` が変わったとき）

1. 依存ライブラリを取得する。
   ```
   npm install
   ```
2. ブラウザ（Chromium）を導入する。
   ```
   npx playwright install chromium
   ```
   - 上の 1. と 2. の手順は、未確定事項 T-06 の回答により本書の定めとする。既存のブラウザは使わず、Playwright が指定する版の Chromium を使う。版は `package.json` と `package-lock.json` で固定する。

### 7.2 実行

1. リポジトリのルートで次を実行する。
   ```
   npm run test:feature
   ```
2. テスト用の PHP サーバーと DB は、Playwright が自動で用意する（`playwright.config.js`）。
   - PHP の内蔵サーバーを `127.0.0.1:8080` で起動する。人が手動で起動してはいけない。
   - テスト用 DB（`database/feature-test.sqlite`）を使う。製品の DB（`database/reports.sqlite`）には触れない。
   - テスト開始前に、`database/schema.sql` から DB を作り直す。各テストの前にも、空の状態に戻す。
3. ポート 8080 が使用中だと開始できない（既存のサーバーは再利用しない設定）。使用中のプロセスが自分で起動したものである場合に限り、プロセス ID を確認して停止してから実行する。他の人が起動したプロセスは停止しない。
4. 実行中の進み具合を見る場合は、次のいずれかを使う（`npm` の後ろの `--` 以降は Playwright に渡される）。
   - ブラウザの動きを画面で見る: `npm run test:feature -- --headed`。テストは速く進むため、人の目が追いつかないことがある。
   - 対話型 UI で 1 件ずつ見る: `npm run test:feature -- --ui`。テストの一覧と実行状況、操作前後の画面を確認でき、特定のテストだけ再実行できる。
   - `--reporter=html` は実行後にレポートを作る形式のため、途中経過の確認には使えない。
5. セッション機能の FT-101〜FT-107 は、login 機能が完成してから実施する（`docs/features/session/test-design-feature.md` の前提）。

### 7.3 結果の確認

- 終了時に `N passed` または `N failed` が表示される。失敗したテスト名と理由は、同じ出力に表示される。
- テストの件数と内容は、`tests/Feature/` の spec ファイルと `test-design-feature.md` の一覧に従う。

### 7.4 失敗したとき

- 失敗を解消するために、期待結果を変更してはいけない（`tests.md`）。
- 失敗の理由を記録し、製品コードの不具合か、テストコードや手順の不備かを区別する。
- 同じ条件で再実行して結果が変わる場合は、その事実をそのまま記録する。

### 7.5 結果の記録

実施した FT-xxx ごとに、次の表を PR の説明またはレビュー時に記録する（第5節の項目も併せて記録する）。FT-xxx は 1 件ずつ別の行にする（例：セッション機能の FT-101〜FT-107 は 7 行）。

| FT | 合否 | 日時 | 失敗時の内容（テスト名と理由） |
|---|---|---|---|
| FT-001 | OK / 失敗 | 2026-12-23 10:00 | — |

## 8. よくある問題

| 症状 | 対処 |
|---|---|
| `composer: command not found` | Composer を導入する |
| `vendor/autoload.php` が無い | リポジトリのルートで `composer install` を実行する |
| `Command "test" is not defined.` | リポジトリのルートで実行しているか確認する |
| `Class not found` | 製品コードが未実装であることが原因。テストの失敗として記録する |
| PHP の版が古い | PHP 8.3 以上を導入し直す |
| `http://127.0.0.1:8080 is already used` | 8080 を使っているプロセスを確認する。自分で起動したものなら停止してから実行する（7.2 の 3.） |

## 9. 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| T-02 | 【回答済み】結合テストの実行方法（`composer` のスクリプトに追加するか、別の方法にするか）。回答：`composer.json` の scripts に `test:unit`、`test:integration`、`test:all` を定め、単体・結合・両方を実行できるようにする。旧名 `test` は残さない。反映先：本書 2.、6.、`docs/test-environment.md` 2.、`composer.json` の scripts | 依頼者 |
| T-06 | 【回答済み】機能テストの準備手順（`npm install`、`npx playwright install chromium`）を本書の定めとしてよいか。ブラウザの版の扱い。回答：2 つの手順を本書の定めとする。既存のブラウザは使わず、Playwright が指定する版の Chromium を `npx playwright install chromium` で入れる。版は `package.json` と `package-lock.json` で固定する。反映先：本書 7.1 | 依頼者 |
| T-07 | 【取り下げ】機能テストの実行を遅くする方法（`FT_SLOW_MO` などの環境変数）。依頼者が取り下げた。途中経過の確認は 4. の `--headed` と `--ui` で行う。反映先：本書 7.2 | 依頼者 |
| T-08 | 機能テストで Secure 付き Cookie が HTTP で保存されるか（未確認）。内容と確認先は `docs/test-environment.md` 5. の T-08 を参照。結果により 7.2 の実行環境が変わる可能性がある | 依頼者 |
| T-09 | 機能間結合テストの配置と実行コマンド。保留とし、機能内結合テストを実施する時に改めて検討する。内容と確認先は `docs/test-environment.md` 5. の T-09 を参照 | 依頼者 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-18 | 初版作成（`docs/test-environment.md` から分離） | kazuaki-ishihara |
| 2 | 2026-12-20 | §7 機能テストを手動確認からコード（Playwright）で実行する方式に改訂 | kazuaki-ishihara |
| 3 | 2026-12-20 | §2 の単体テストのコマンドを `composer test:unit` に変更。§6 に結合テストの実行方法（`test:integration`、`test:all`）を定め、§9 の T-02 を回答済みにする。旧名 `test` は残さない | kazuaki-ishihara |
| 4 | 2026-12-23 | §7 機能テストの実施（7.1〜7.5）を追加。§5 に `npm run test:feature` を追加。§8 にポート使用中の対処を追加。§9 に T-06、T-07 を追加 | kazuaki-ishihara |
| 5 | 2026-12-23 | §1 の切り替え先を対象のブランチ名に変更（固定のブランチ名を削除）。§3 と §6 の「`src/`、`tests/Integration/` が無い段階」の注記を削除（両方とも作成済みのため） | kazuaki-ishihara |
| 6 | 2026-12-24 | §7.2 にセッション機能の FT-101〜FT-107 を login 機能の完成後に実施する旨を追加。§7.5 に FT-xxx ごとに 1 行で記録する旨を追加。§9 に T-08 の参照行を追加 | kazuaki-ishihara |
| 7 | 2026-12-24 | §7.1 の仮の注記を削除し、ブラウザの導入を Playwright 指定の版の Chromium に固定する定めに変更。§9 の T-06 を回答済みにする | kazuaki-ishihara |
| 8 | 2026-12-24 | 未確定事項 T-07（機能テストを遅くする方法）を取り下げ。§7.2 の速度を落とす方法の注記を削除し、§9 の T-07 を取り下げ扱いにする | kazuaki-ishihara |
| 9 | 2026-12-26 | §6、§7 の見出しを機能内結合テスト（PHP、Playwright）の区分に変更。§5 に機能間結合テストの実行コマンドが未定（T-09）である旨を追加。§9 に T-09 を追加 | kazuaki-ishihara |
