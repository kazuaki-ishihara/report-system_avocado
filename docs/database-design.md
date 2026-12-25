# データベース設計：全機能共通

複数の機能が共有するデータベースの構成を定める。
本書は、テーブルの一覧、列の定義、保存先、接続時の初期化、テーブル間の関係、共通の規約を定める。
機能の処理（いつ読み書きするか）は、各機能の文書（レポート登録は [detailed-design-data.md](features/report-register/detailed-design-data.md) の 3.、セッションは [program-design.md](features/session/program-design.md) の 3.6）に記載する。

## 1. 全体の構成

| 項目 | 内容 | 根拠 |
|---|---|---|
| 種類 | SQLite（ファイル形式）。PHP の PDO で利用する | CLAUDE.md の技術構成 |
| アクセス | PHP バックエンドからのみ行う。フロントエンドから直接アクセスしない | CLAUDE.md、product-code.md |
| 既定のファイル | `database/reports.sqlite`（Git に含めない） | docs/gitignore.md |
| 定義ファイル | `database/schema.sql` の 1 つに、全テーブルの定義を置く | 本書 3. |
| 初期化 | 接続のたびに `schema.sql` を実行する。テーブルが存在する場合は作成しない（`CREATE TABLE IF NOT EXISTS`） | 未確定事項 G-06 |
| 接続 | `src/Database/Connection.php`（F-08）が行う。エラーは例外として扱い、ロック待機時間は 5000 ミリ秒 | 仮案 G-05 |

## 2. テーブル一覧

| テーブル名 | 役割 | 定義元 | 主な利用機能 |
|---|---|---|---|
| reports | レポートの登録内容を保存する | D-01（本書 4.1） | report-register |
| sessions | ログイン中のセッションを保存する | F-10（session/program-design.md 3.6） | session |

## 3. 定義ファイル（database/schema.sql）

- 全テーブルの定義を `database/schema.sql` に記載する。テーブルごとに、その定義の根拠となる文書を先頭のコメントに示す。
- 既存のテーブルの定義を変更する場合は、そのテーブルを定義する文書と本書を同時に更新し、承認を得てから `schema.sql` を変更する。
- `CREATE TABLE IF NOT EXISTS` を用いるため、既存のテーブルの定義は変更されない。定義を変更するには、利用者のデータを移行する手順を別途定める必要がある（移行は現時点で範囲外）。

## 4. テーブルの定義（概要）

テーブルの列（名前、型、制約）は本書に記載し、各機能の文書はここを参照する。テーブル間の関係と共通の規約も本書に記載する。

### 4.1 reports（D-01）

| 列名 | 型 | 制約 | 内容 |
|---|---|---|---|
| id | INTEGER | 主キー、自動採番、NOT NULL | データを一意に識別する。並び順には使わない（詳細設計 K-01） |
| name | TEXT | NOT NULL、1文字以上 100文字以下、改行を含まない | 氏名。入力の検証は詳細設計 2.2（V-01〜V-03）に従う |
| project_name | TEXT | NOT NULL、1文字以上 100文字以下、改行を含まない | 案件名。入力の検証は詳細設計 2.2 に従う |
| work_status | TEXT | NOT NULL、1文字以上 500文字以下、改行を含んでよい | 現場作業状況。入力の検証は詳細設計 2.2 に従う |
| issue | TEXT | NOT NULL、1文字以上 500文字以下、改行を含んでよい | 問題や困りごと。入力の検証は詳細設計 2.2 に従う |
| registered_at | TEXT | NOT NULL | 登録日時。「YYYY-MM-DD HH:MM:SS」、日本時間で保存する（詳細設計 K-05）。システムが登録時に記録し、利用者は入力しない（R-005） |

- 主キーは id（整数、自動採番）。
- 更新は登録のみ。既存の行は変更しない（編集、削除は範囲外）。
- 参照元と更新のタイミングは、[detailed-design-data.md](features/report-register/detailed-design-data.md) の 3. に記載する。

### 4.2 sessions（F-10）

| 列名 | 型 | 制約 | 内容 |
|---|---|---|---|
| session_hash | TEXT | 主キー、一意、NOT NULL | セッション識別子の SHA-256 のハッシュ値 |
| user_id | INTEGER | NOT NULL | 利用者 ID（外部キーは未確定事項 G-01） |
| csrf_token | TEXT | NOT NULL | CSRF トークン |
| created_at | TEXT | NOT NULL | 作成日時（「YYYY-MM-DD HH:MM:SS」、日本時間） |
| last_operated_at | TEXT | NOT NULL | 最終操作日時（「YYYY-MM-DD HH:MM:SS」、日本時間） |

- 主キーは session_hash（セッション識別子のハッシュ値）。セッション識別子そのものは保存しない（仮案 A-1）。
- 利用者 ID（user_id）は、login 機能のユーザ情報を参照する予定である。参照の制約は未確定（G-01）。
- 日時は「YYYY-MM-DD HH:MM:SS」の形式で、日本時間で保存する（仮案 A-7）。
- 期限切れの判定には最終操作日時（last_operated_at）を用いる（仮案 A-4、60 分）。期限切れの行の削除方法は、本書の対象外とする（未確定事項 G-07）。

## 5. テーブル間の関係

| 関係 | 内容 | 状態 |
|---|---|---|
| sessions.user_id → 利用者のテーブル | ログインした利用者を指す | 未確定（G-01）。利用者のテーブルは login 機能で定める |
| reports と sessions | 直接の関係はない | - |

## 6. 共通の規約

- 日時は文字列として、日本時間の「YYYY-MM-DD HH:MM:SS」の形式で保存する。
- 書き込みは短く保ち、関連する更新はトランザクションでまとめる（product-code.md）。
- 書き込み中に、メール送信など時間のかかる処理を行わない（product-code.md）。
- ロック競合時の再試行は、短い待機時間と回数の上限を設ける。上限に達した場合は処理を中止し、利用者に再試行を案内する（product-code.md）。

## 7. 未確定事項

| 番号 | 内容 | 確認先 |
|---|---|---|
| G-01 | sessions.user_id に、利用者のテーブルへの外部キー制約を付けるか。付ける場合、利用者のテーブルを login 機能で定める必要がある。 | 依頼者、login 機能の担当 |
| G-07 | 期限切れのセッションの行を、いつ、どのように削除するか（例：ログイン時に削除する、定期的に削除する）。 | 依頼者 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-25 | 初版作成（テーブル一覧、定義ファイル、共通の規約、未確定事項 G-01、G-07） | kazuaki-ishihara |
| 2 | 2026-12-25 | sessions の列（名前、型、制約、内容）を 4.2 に追加する。reports の列（名前、型、制約、内容）を 4.1 に追加する。列の定義を本書に一元化し、テーブル一覧と保存先の参照を本書の内容に合わせる | kazuaki-ishihara |
