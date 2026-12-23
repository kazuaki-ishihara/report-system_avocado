# PHP 単体テストのサンプル（PHPUnit）

`poc/01_php-json-api-basic` の製品コードを元に、**単体テスト**（1つの関数・クラスを、DB や HTTP を使わずに確認するテスト）を書いたサンプルです。
結合テスト（03）と違い、SQLite も HTTP サーバーも使いません。

## フォルダ構成

| パス | 区分 | 内容 |
|------|------|------|
| `src/` | 製品コード | 01 からコピー（変更なし） |
| `public/` | 製品コード | 01 からコピー（変更なし。テストでは使わない） |
| `database/schema.sql` | 製品コード | 01 からコピー（変更なし。テストでは使わない） |
| `tests/Unit/ReportServiceTest.php` | テストコード | ページ計算の単体テスト |
| `tests/Unit/ReportValidatorTest.php` | テストコード | 入力値の検証・整形の単体テスト |
| `phpunit.xml` | テスト設定 | テストの場所（`tests/Unit`）を指定 |
| `composer.json` | 設定 | PHPUnit と、クラス読み込みの設定 |
| `composer.lock` | 設定 | 使ったライブラリの版を固定 |
| `vendor/` | 生成物 | `composer install` で作られる（Git 対象外） |
| `.phpunit.result.cache` | 生成物 | PHPUnit が作るキャッシュ（Git 対象外） |

## 単体テストの対象

| クラス | テストする内容 | テスト数 |
|--------|----------------|----------|
| `App\ReportService` | ページ番号の解釈（`parsePage`）、総ページ数（`totalPages`）、表示ページの決定（`resolvePage`） | 一部 |
| `App\ReportValidator` | 前後の空白除去（`clean`）、必須・1行・文字数上限の検証（`validate`） | 一部 |

### 対象外にしたもの

- `ReportService::register` / `listPage`：`ReportRepository`（DB 操作）を使うため、**結合テスト（03）で確認する**。
- `ReportRepository` / `Database`：PDO を使うため、単体テストの対象外。
- `ReportController` / `JsonResponse`：HTTP の出力を扱うため、結合テストで確認する。

## 実行方法

**プロジェクトルート（`poc/04_php-unit-test-sample/`）で実行してください。**
別のフォルダで実行すると、`vendor/` や `phpunit.xml` が見つからずに失敗します。

```bash
cd poc/04_php-unit-test-sample
composer install            # 初回のみ（PHPUnit などを vendor/ に入れる）
vendor/bin/phpunit          # テストを実行
composer test               # 上と同じ（composer.json の scripts に登録）
```

## 注意

- テストメソッド名は英字（ASCII）で書いています。PHP の識別子に空白や日本語は使えないためです。何をテストしているかは、各メソッドの直前の日本語のコメント（docblock）を見てください。
- `cleanDoesNotTrimFullWidthSpace` は、全角スペースが除かれない**現在の挙動**を記録しています。全角スペースも除きたい場合は、製品コード（`ReportValidator::clean`）の修正とテストの書き換えが必要です。
