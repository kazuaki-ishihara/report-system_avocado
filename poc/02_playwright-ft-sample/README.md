# 02_playwright-ft-sample

Playwright による機能テスト（FT）のサンプルです。製品コードとテストコードを次のように分けています。

## 製品コード（テスト対象のアプリ）: `app/`

| パス | 役割 |
|---|---|
| `app/public/` | 公開フォルダ。`index.html`（画面）、`app.js`（画面の動き）、`api/index.php`（API の入口） |
| `app/src/` | PHP のクラス一式（API の処理、検証、DB 接続など） |
| `app/database/schema.sql` | テーブル定義（製品コードの一部） |
| `app/database/reports.sqlite` | 実行時に作られる DB（テストの前に削除される。Git の対象外） |

## テストコード: `tests/`、設定ファイル

| パス | 役割 |
|---|---|
| `tests/Feature/report-register.spec.js` | 機能テスト本体（FT-001 〜 FT-003） |
| `playwright.config.js` | Playwright の設定（テストの場所、ブラウザ、`app/` の PHP サーバーの起動） |
| `globalSetup.js` | テスト開始前に DB を削除する |
| `package.json` / `package-lock.json` | テストに使うライブラリの定義 |

## 実行で生成されるもの（Git の対象外）

| パス | 役割 |
|---|---|
| `node_modules/` | `npm install` で入るライブラリ |
| `test-results/` | テストの実行結果 |

## 実行方法

```
npm install
npm run test:feature
```
