# プロジェクト構成の説明

本書は、リポジトリ内のファイルとフォルダの構成と、それぞれの役割を説明する。
特に、テスト環境を整えるために追加したファイルとフォルダの存在理由を明記する。

本書は説明のための文書であり、仕様は定めない。仕様は、各設計文書とテスト環境の文書（`docs/test-environment.md`、`docs/test-procedure.md`）に記載する。

## 1. 全体像

```
report-system_avocado/
├── CLAUDE.md                 AI への作業方針（全体の決まり）
├── README.md                 リポジトリの簡単な説明
├── .gitignore                Git に含めないファイルの指定
├── composer.json             PHP のライブラリとテストの実行コマンドの定義
├── composer.lock             ライブラリの版の固定（再現用）
├── package.json              Playwright（機能テスト）の定義
├── package-lock.json         Node.js ライブラリの版の固定（再現用）
├── playwright.config.js      機能テスト（Playwright）の設定
├── phpstan.neon              静的解析（PHPStan）の設定
├── phpcs.xml                 フォーマット確認（PHP_CodeSniffer）の設定
├── .claude/
│   └── rules/                工程ごとのルール（AI が従う決まり）
├── docs/
│   ├── README.md             文書の索引（一覧と確認の順序）
│   ├── test-environment.md   テスト環境の文書
│   ├── test-procedure.md     テスト実施手順の文書
│   ├── project-structure.md  本書
│   ├── gitignore.md          .gitignore の説明
│   └── features/
│       └── report-register/  機能「レポート登録」の設計文書
├── public/                   公開フォルダ（HTML、CSS、JavaScript、API の入口）
├── src/                      製品コード（PHP）
├── database/                 データベースの定義（schema.sql）
├── tests/
│   ├── Unit/                 単体テストのコード
│   ├── Integration/          結合テストのコード
│   └── Feature/              機能テスト（Playwright）のコード
├── poc/                      試作コード（テスト構成の参考元。docs/test-procedure.md 参照）
└── vendor/                   Composer が取得したライブラリ（Git に含めない・ローカルのみ）
```

- `src/`、`public/`、`database/` は、製品コードの工程（工程 7）で作成した。作成する内容は `docs/features/report-register/program-design.md` の 2. に定めている。
- 文書の一覧と確認の順序は `docs/README.md` に定めている。
- `vendor/` は `composer install` で作られる。`.gitignore` により Git の管理対象外である。

## 2. テスト環境のために追加したファイルとフォルダ

テスト環境は、次の4つの役割を果たすために必要である。

1. PHP のテストを実行する（PHPUnit）。
2. 静的解析（PHPStan）とフォーマット確認（PHP_CodeSniffer）を行う。
3. 同じライブラリの版で、誰が実行しても同じ結果になるようにする。
4. テストと実行方法を、人がレビューできるように文書にする。

| ファイル・フォルダ | 区分 | 存在理由 | 主な内容 | Git 管理 |
|---|---|---|---|---|
| `composer.json` | 設定 | PHP のライブラリ（依存関係）と、テストや検査のコマンド名を定義するため。Composer が読み込む中心の設定ファイル。 | `require-dev` に PHPUnit、PHPStan、PHP_CodeSniffer。`scripts` に `composer test:unit`、`composer test:integration`、`composer test:all`、`composer analyse`、`composer format:check`、`composer format:fix`。 | 含める |
| `composer.lock` | 設定 | 取得するライブラリの版を固定し、どの環境でも同じ版を使うため。 | 導入済みライブラリの正確な版と取得元。PHP 8.5.4 で生成した（PHP 8.3 での確認は未実施）。 | 含める（T-05 で回答済み） |
| `vendor/` | 生成物 | `composer install` で取得したライブラリの置き場所。実行ファイル（`vendor/bin/phpunit` など）もここにある。 | 外部ライブラリの本体。人が編集しない。 | 含めない（`.gitignore`） |
| `.gitignore` | 設定 | `vendor/` を Git に含めないため。 | `/vendor/` の1行。 | 含める |
| `phpstan.neon` | 設定 | 静的解析（PHPStan）の対象と厳しさを定めるため。 | 水準 level 5。対象は `src` と `tests`。（`docs/test-environment.md` 4.） | 含める |
| `phpcs.xml` | 設定 | フォーマット確認（PHP_CodeSniffer）の規則を定めるため。 | 規則は PSR-12。対象は `src` と `tests`。`tests/` のみ、メソッド名の規則と行の長さの規則を外す。（`docs/test-environment.md` 4.） | 含める |
| `tests/Unit/` | テストコード | 単体テスト（UT-xxx）を書くため。テストを先に書き、失敗を確認してから製品コードを作る（工程 6）。 | PHPUnit のテストクラス5ファイル（後述 3.）。 | 含める |
| `docs/test-environment.md` | 文書 | テストに必要な環境（PHP の版、ツール、依存ライブラリ、静的解析の方法）を人が確認できるようにするため。 | 対象と前提、テストの種類、依存ライブラリ、静的解析・フォーマット確認。 | 含める（承認済み） |
| `docs/test-procedure.md` | 文書 | テストの実行手順と、結果の記録方法を人が確認できるようにするため。 | 初回セットアップ、単体テスト、静的解析、結果の記録表。 | 含める（承認済み） |
| `.claude/rules/tests.md` | ルール | テストコードの書き方（設計 ID の付け方、先に失敗を確認すること など）を AI に守らせるため。 | `tests/**` に適用。 | 含める（承認済み） |
| `.claude/rules/workflow.md` | ルール | 承認、コミット、テスト環境の文書の位置づけなど、作業の進め方を定めるため。 | 全工程に適用。 | 含める（承認済み） |

### 2.1 追加の理由の要点

- `composer.json` と `composer.lock` は、「テストを動かすために必要な道具を、誰が入れても同じ版で入れる」ための組である。
- `phpstan.neon` と `phpcs.xml` は、「製品コードを確認する基準」を文書ではなく設定ファイルとして固定するためのものである。コミット前に必ず通す（`docs/test-procedure.md` 3.）。
- `vendor/` は道具本体であり、設計の対象ではない。Git に含めないことで、リポジトリを小さく保つ。
- `docs/test-environment.md` と `docs/test-procedure.md` を分けたのは、「環境の前提（何を使うか）」と「手順（どう実行するか）」を別々に承認できるようにするためである（workflow.md の「必要ドキュメント」）。

## 3. `tests/Unit/` の内容

| ファイル | テスト ID | 対象 |
|---|---|---|
| `ReportInputTest.php` | UT-REPORT_REGISTER-001 | 入力の取り出しと、前後の空白の除去 |
| `ReportValidatorTest.php` | UT-REPORT_REGISTER-002〜UT-REPORT_REGISTER-006 | 入力値の検証（必須、1行、文字数の上限） |
| `ReportServiceTest.php` | UT-REPORT_REGISTER-007〜UT-REPORT_REGISTER-009 | ページ番号の解釈、総ページ数、ページの決定 |
| `JstClockTest.php` | UT-REPORT_REGISTER-010〜UT-REPORT_REGISTER-011 | 日本時間の日時の生成 |
| `JsonResponseTest.php` | UT-REPORT_REGISTER-012 | JSON 応答の出力 |

- テストが対象とするクラスは `src/` に作成済みである。2026-12-23 に `composer test:all` を実行し、単体と結合を合わせて 69 件（233 アサーション）が通過した（PHP 8.5.4）。
- クラス名とメソッド名は仮案である（`program-design.md` の F-xx に合わせて承認時に確定する）。

## 4. 実行コマンド

実行コマンドと役割は `docs/test-procedure.md` に定める。本書には記載しない。

## 5. 未確定事項・注意点

- PHP 8.3 での `composer install`、`composer test:unit`、`composer test:integration`、`composer test:all`、`composer analyse`、`composer format:check` の結果は未記録である。現在のローカル確認は PHP 8.5.4 で行っている。
- `composer.lock` は PHP 8.5.4 で生成しているため、PHP 8.3 で再度確認する必要がある。
- ルールの PER Coding Style 3.1 と、`phpcs.xml` の PSR-12 の関係は未解決である。
- テスト実行の対象は、`tests/Unit/` と `tests/Integration/` である。結合テストの実行方法は T-02 の回答により `composer test:integration`（`docs/test-procedure.md` 6.）と定めた。

## 6. 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-18 | 初版作成（プロジェクト構成の説明） | kazuaki-ishihara |
| 2 | 2026-12-20 | テストのコマンドを `test:unit`、`test:integration`、`test:all` に変更（旧 `composer test` は残さない）。T-02 の回答を反映 | kazuaki-ishihara |
| 3 | 2026-12-23 | §1 のツリーを現在の構成に合わせる（`package.json`、`playwright.config.js`、`docs/README.md`、`docs/gitignore.md`、`tests/Integration/`、`tests/Feature/`、`poc/` を追加。`src/`、`public/`、`database/` を作成済みに変更）。§4 の実行コマンド表を削除し、`docs/test-procedure.md` への参照に変更（重複の削除） | kazuaki-ishihara |
| 4 | 2026-12-23 | §2 の `tests/Unit/` の行を Git に含める状態に変更。§3 の「クラスは未作成」を「`src/` に作成済み、`composer test:all` で 69 件通過」に変更。§5 の「テストコードは未作成」を削除 | kazuaki-ishihara |
