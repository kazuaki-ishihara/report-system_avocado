# レポート登録 学習用サンプル（PHP JSON API の基礎）

設計書 `docs/features/report-register/program-design.md` の流れを、小さく動かして理解するための学習用サンプルです。
本番リポジトリの成果物ではありません。承認フローや TDD の対象にもしていません。

## 動かし方

```bash
cd poc/01_php-json-api-basic
php -S 127.0.0.1:8000 -t public
```

ブラウザで http://127.0.0.1:8000/ を開きます。初回アクセス時に `database/reports.sqlite` が作られます。

### API を直接叩く場合

```bash
# 登録（201 / 422）
curl -X POST http://127.0.0.1:8000/api/index.php/reports \
  -H 'Content-Type: application/json' \
  -d '{"name":"山田 太郎","project":"A市 道路工事","site_status":"舗装作業中","problem":"資材の搬入が遅れている"}'

# 一覧（ページ指定は ?page=N）
curl 'http://127.0.0.1:8000/api/index.php/reports?page=1'
```

## 構成

| ファイル | 役割 | 設計書の対応 |
|---|---|---|
| `public/api/index.php` | API の入口。自動読み込みと経路の受け渡し | F-01 |
| `src/ReportController.php` | 経路の振り分け、HTTP 応答の組み立て | F-02 |
| `src/ReportService.php` | 登録・一覧の手順、ページ計算 | F-05 |
| `src/ReportValidator.php` | 入力検証（V-01 必須、V-02 1行、V-03 文字数） | F-04 |
| `src/ReportRepository.php` | SQL の実行（プレースホルダ） | F-06 |
| `src/Database.php` | PDO（SQLite）の接続とスキーマ作成 | F-08 |
| `src/JsonResponse.php` | JSON 応答の出力 | F-09 |
| `database/schema.sql` | テーブル定義 | D-01 |
| `public/index.html`, `public/app.js` | 画面（登録フォームと一覧） | F-14〜F-16 |

## 読むと理解が深まるポイント

1. **層の分け方**: 入口 → Controller → Service → Repository の順に、責務が一つずつ分かれている。
2. **検証は保存の前**: `ReportValidator` が誤りを返したら、`ReportRepository` は呼ばれない（422 で「保存されていない」）。
3. **文字数は文字単位**: `mb_strlen` で数えるので、日本語 1 文字は 1 とみなす。
4. **SQL はプレースホルダ**: 値を文字列連結で組み立てない（SQL インジェクション対策）。
5. **画面の表示は `textContent`**: 入力された文字が HTML として解釈されない（XSS 対策）。
6. **ページ計算**: 総ページ数は「総件数 ÷ 20 の切り上げ」。範囲外のページ指定は最後のページに寄せる。
7. **HTTP ステータス**: 201 作成、422 検証誤り、400 形式不正、404 経路なし、405 メソッド不可、500 想定外。

## 本番設計との違い（簡略化した点）

- 設計書の `ReportInput` / `JstClock` / `ReportRepository` の細かい分割は省き、1 ファイルにまとめた部分がある。
- テスト（PHPUnit）、PHPStan、PHP_CodeSniffer は入れていない。
- 設定ファイル（`/private/config.php`）は使わず、DB のパスをコード内で決めている。
- 登録日時は JST（`Asia/Tokyo`）で記録する。
