# .gitignore の説明

## 1. 目的

本書は、リポジトリ直下の `.gitignore` に書いた各行が何を Git の管理対象から外すのかを、人が理解してレビューできるようにするための文書である。
仕様は定めない。`.gitignore` の内容は、ここに書いた範囲に限る。

## 2. 対象

- ファイル：`.gitignore`（リポジトリ直下）
- 分類：設定ファイル（工程に属さない。`docs/project-structure.md` の一覧に含まれる）
- 前提とする文書：`docs/test-environment.md`、`docs/test-procedure.md`、`docs/project-structure.md`

## 3. 基本設計との対応

- 本書は基本設計の機能（報告登録など）には対応しない。
- 機能テストの生成物の扱いは、`docs/test-environment.md`（テストの前提）と `docs/test-procedure.md`（テストの実行手順）に従う。

## 4. 記載内容

`.gitignore` は次の 2 つの区分に分かれる。

| 区分 | 行 | 除外する対象 | 生成する手段 | 理由 |
|---|---|---|---|---|
| 1. Composer | `/vendor/` | `composer install` で取得したライブラリ一式（実行ファイル `vendor/bin/` を含む） | `composer install` | 外部ライブラリの本体であり、人が編集せず、再作成できるため。 |
| 1. Composer | `/database/reports.sqlite` | 製品の既定の DB ファイル | 製品コードの実行（`public/api/index.php` が既定のパスで作成する） | 利用者の実データを含むため、Git に入れない。 |
| 2. 機能テスト（Playwright） | `/node_modules/` | `npm install` で取得した Playwright などの依存ライブラリ | `npm install` | 外部ライブラリの本体であり、`package.json` と `package-lock.json` から再作成できるため。 |
| 2. 機能テスト（Playwright） | `/test-results/` | テスト失敗時のスクリーンショットや trace などの出力 | `npm run test:feature`（Playwright の既定の出力先） | 実行ごとに作られる生成物のため。 |
| 2. 機能テスト（Playwright） | `/playwright-report/` | HTML レポートの出力 | Playwright の HTML レポーター（現在の `playwright.config.js` では未設定。後述 5.） | 実行ごとに作られる生成物のため。 |
| 2. 機能テスト（Playwright） | `/database/feature-test.sqlite*` | 機能テスト専用の DB。`*` により `-journal`、`-wal`、`-shm` などの付随ファイルも対象 | 機能テストの実行（`tests/Feature/helpers.js` の `DB_PATH`、および `REPORT_DB_PATH` 経由で PHP のサーバーが作成する） | 製品の DB と分けるため。テストの開始時に削除されるため、Git に入れる必要がない。 |

### 4.1 各行の補足

- 行頭の `/` は、リポジトリ直下のファイルやフォルダだけを対象にすることを示す。
- 末尾の `/` は、フォルダであることを示す。
- `*` は、同じ名前で始まるファイルをすべて対象にすることを示す。

### 4.2 `.gitignore` に入れないもの

次のものは、`.gitignore` に書かず、Git の管理対象に含める。

- `phpstan.neon`、`phpcs.xml`（静的解析とフォーマット確認の設定）
- `composer.json`、`composer.lock`、`package.json`、`package-lock.json`（依存関係の定義。再現のため管理する）
- `playwright.config.js`（機能テストの設定）

## 5. 未確定事項・仮案

本書で扱う項目は、いずれも決め方を誤っても利用者の操作、保存するデータ、安全性に影響せず、後から変えても設計の複数箇所を直す必要がない。そのため未確定事項の一覧には載せず、仮案として記載する。

| 番号 | 内容 | 扱い |
|---|---|---|
| 仮案 G-1 | `/playwright-report/` は、現在の `playwright.config.js` で HTML レポーターを設定していないため、生成されない。行を残すか削除するかを決める。 | 仮案：行を残す。HTML レポーターを使うことになった時点で、その行の必要性を再確認する。 |
| 仮案 G-2 | `docs/project-structure.md` の `.gitignore` の行（「`/vendor/` の1行」）は、現在の内容と合わない。 | 仮案：本書の 4. の内容に合わせて、同文書の説明を更新する（別コミットで承認を得る）。 |
| 仮案 G-3 | `poc/` 配下の生成物（`node_modules/`、`vendor/`、`test-results/`、`.phpunit.result.cache`、`app/database/reports.sqlite`）は、`.gitignore` ではなく、`poc/` 配下の各 `.gitignore` で除外している。本書の `.gitignore` の対象外である。 | 仮案：`poc/` 配下の `.gitignore` は変更しない。 |

## 6. 検証

- `git check-ignore` で、`poc/` 配下の生成物が各フォルダの `.gitignore` により除外されていることを確認した。
- 本書の作成時点で、`.gitignore` の行とテストの出力先（`tests/Feature/helpers.js` の `DB_PATH`、Playwright の既定の出力先）が一致することを、コードの記述により確認した。
- 機能テストの実行（`npm run test:feature`）による生成物の確認は、まだ行っていない。

## 7. 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-23 | 初版作成 | kazuaki-ishihara |
