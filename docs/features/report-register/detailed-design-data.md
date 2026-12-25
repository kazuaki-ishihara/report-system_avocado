# 詳細設計（データ）：レポート登録

基本設計（[basic-design.md](basic-design.md)）の 5. データ と対応付けて記載する。
画面と処理は [detailed-design.md](detailed-design.md) を参照する。

## 1. 対応する設計

| 基本設計の項目 | 本書での記載 |
|---|---|
| 5.1 保存する情報（レポート） | 2. D-01 レポート |
| 5.2 参照元と更新のタイミング | 3. 参照元と更新 |
| 5.3 保存先 | 4. 保存先 |

## 2. D-01 レポート（テーブル名：reports）

列の定義（項目、型、必須、制約、備考）は [database-design.md](../../database-design.md) の 4.1 を正とする。本節には列を記載しない。

- 項目：id、name（氏名）、project_name（案件名）、work_status（現場作業状況）、issue（問題や困りごと）、registered_at（登録日時）。
- 入力の検証は本書の 2. ではなく [detailed-design.md](detailed-design.md) の 2.2（V-01〜V-03）に従う。
- 主キー（K-01）と登録日時の形式（K-05）は、database-design.md 4.1 の内容に従う。

## 3. 参照元と更新

- 参照元：SC-01 の入力（name、project_name、work_status、issue）と、システムの現在の日時（registered_at）。
- 更新：P-01 の成功時に1件追加する。既存の行は変更しない（編集、削除は範囲外）。
- 参照：P-02 の実行時（登録日時の降順、同じ場合は id の降順）。

## 4. 保存先

保存先（SQLite、PDO、PHP バックエンドからのみアクセス、データベースのファイル、接続時の初期化）は [database-design.md](../../database-design.md) の 1. と 6. を正とする。本節には記載しない。

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-17 | 初版作成 | kazuaki-ishihara |
| 2 | 2026-12-17 | id の備考を「データを一意に識別するため」に変更（K-01）。並び順には使わない。 | kazuaki-ishihara |
| 3 | 2026-12-25 | 2.（列の定義）と 4.（保存先）を database-design.md の 4.1、1. と 6. への参照に変更し、DB 情報を全機能共通のデータベース設計に一元化する。 | kazuaki-ishihara |
