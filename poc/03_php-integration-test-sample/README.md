# 結合テストのサンプル（PHPUnit + SQLite）

`poc/01_php-json-api-basic` の製品コード（`src/`, `public/`, `database/`）を元に、
PHPUnit で書いた結合テストの学習用サンプルです。

## 構成

| パス | 区分 | 内容 |
|---|---|---|
| `src/`, `public/`, `database/` | 製品コード | 01 と同じ。変更していない |
| `tests/Integration/ReportIntegrationTest.php` | テストコード | 結合テスト（実物の SQLite を使う） |
| `phpunit.xml` | テスト設定 | テストスイート `Integration` の定義 |
| `composer.json`, `composer.lock` | 依存関係 | PHPUnit を開発用に入れる |

## 単体テストとの違い

- 単体テストは部品を単独で動かす。
- 結合テストは `Database` → `ReportRepository` → `ReportService` → `ReportController` を実際につなぎ、
  一時ファイルの SQLite に保存して、DB の中身まで確かめる。
- テストごとに空のデータベースを作り、終わったら削除する。

## 実行方法

以下のコマンドは、**プロジェクトルート（`poc/03_php-integration-test-sample/`）で実行してください。**
別のフォルダで実行すると、`composer.json` や `phpunit.xml` が見つからずに失敗します。

```bash
composer install
composer test        # = vendor/bin/phpunit
```

## 注意

- CLI では HTTP のステータスコード（201, 422 など）を確かめられない。コントローラーのテストでは応答の本文を確かめる。
  ステータスコードまで含めた確認は機能テスト（Playwright）の役割。
- IT の実施方法（T-02）は `docs/test-procedure.md` で未決定。このサンプルは学習用で、プロジェクトの IT 運用ルールは変えない。
