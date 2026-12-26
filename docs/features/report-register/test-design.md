# テスト設計：レポート登録

要件定義（[requirements.md](requirements.md)）、基本設計（[basic-design.md](basic-design.md)）、詳細設計（[detailed-design.md](detailed-design.md)、[detailed-design-data.md](detailed-design-data.md)）、プログラム設計（[program-design.md](program-design.md)）の項目を満たしていることを確認する。

- テスト番号は、種類ごとに接頭辞を付ける。UT は単体、IT は結合、FT は機能。
- 各テストに、対応する設計項目の番号を示す（トレーサビリティ）。
- 設計の番号は、要件定義 R-xxx、Q-xxx、詳細設計 2.2 V-xx、K-xx、P-xx、プログラム設計 F-xx、G-xx を用いる。
- 「未確定事項 G-05」（ロック競合時の再試行）は値が未定のため、テストは作らない（4. を参照）。

## 1. 対応する設計と、テストの対応

| 設計の項目 | 対応するテスト |
|---|---|
| R-001 レポートを新規登録できる | FT-001、FT-002、IT-001 |
| R-002 登録項目は4つ（氏名、案件名、現場作業状況、問題や困りごと） | FT-001、FT-002、FT-007、IT-012 |
| R-003 一覧は登録日時の降順、全項目を表示 | FT-007、FT-008、IT-007、IT-012 |
| R-004 必須、入力形式、文字数上限 | UT-REPORT_REGISTER-002、UT-REPORT_REGISTER-003、UT-REPORT_REGISTER-004、FT-004 |
| R-005 登録日時は自動で記録 | UT-REPORT_REGISTER-011、IT-019、FT-002 |
| Q-007 重複登録は防がない | IT-016、FT-014 |
| 2.1 入力項目、操作部品（K-07） | FT-001、FT-013 |
| 2.2 V-01 必須 | UT-REPORT_REGISTER-002、UT-REPORT_REGISTER-006、FT-004 |
| 2.2 V-02 1行 | UT-REPORT_REGISTER-003、UT-REPORT_REGISTER-005（画面の入力欄では改行を入力できないため、機能テストの対象外） |
| 2.2 V-03 文字数上限 | UT-REPORT_REGISTER-004、UT-REPORT_REGISTER-005、FT-004 |
| 2.2 誤りの表示（K-03）、入力値の保持 | UT-REPORT_REGISTER-006、FT-004、FT-006 |
| ui-design 配色と文字（4.5:1 以上、仮案） | FT-017 |
| ui-design 操作性（Tab の順と、フォーカスの表示） | FT-018 |
| ui-design 操作性（横スクロールなし、仮案） | FT-020 |
| ui-design 二重送信の防止 | FT-019 |
| F-15 誤りの印（aria-invalid）、誤りへのフォーカス移動（仮案） | FT-019、FT-004 |
| 2.3 登録成功時の遷移と表示（K-04） | FT-002、FT-003 |
| 3.1 表示内容（5列、K-05） | FT-007、UT-REPORT_REGISTER-010 |
| 3.1 並び順（K-06） | IT-007、FT-008 |
| 3.1 20件ごとのページ送り（Q-103、K-08） | IT-008、IT-009、FT-009、FT-016 |
| 3.1 0件の表示（K-09） | IT-006、FT-010 |
| 3.1 SC-01 へのリンク | FT-013 |
| 3.2 文字列として表示（HTML として解釈しない） | FT-012、IT-013 |
| 3.2 一覧の読み込み失敗（K-10） | IT-017、FT-011 |
| P-01 手順1〜6 | UT-REPORT_REGISTER-001、UT-REPORT_REGISTER-002〜UT-REPORT_REGISTER-006、IT-001、IT-002、IT-003、IT-004、FT-002、FT-006 |
| P-02 手順1〜6 | UT-REPORT_REGISTER-007、UT-REPORT_REGISTER-008、UT-REPORT_REGISTER-009、IT-006〜IT-010、FT-009、FT-010、FT-011 |
| D-01 reports の項目、型、制約 | IT-014、IT-001、IT-019 |
| F-01 振り分け（G-01）、対応しない経路（G-08） | IT-001、IT-006、IT-011 |
| F-02 応答（G-08） | IT-001〜IT-006、IT-017 |
| F-03 入力の取り出しと空白の除去（G-07） | UT-REPORT_REGISTER-001 |
| F-04 入力検証（G-03） | UT-REPORT_REGISTER-002〜UT-REPORT_REGISTER-006 |
| F-05 登録とページ計算 | UT-REPORT_REGISTER-007〜UT-REPORT_REGISTER-009、IT-016 |
| F-06 追加、件数、ページ取得（G-04） | IT-001、IT-007、IT-013 |
| F-07 日時の保存形式と表示形式（K-05） | UT-REPORT_REGISTER-010、UT-REPORT_REGISTER-011 |
| F-08 接続、テーブルの自動作成（G-06） | IT-014、IT-017 |
| F-09 JSON 応答 | UT-REPORT_REGISTER-012 |
| F-10 テーブル定義（D-01） | IT-014 |
| F-11 SC-01 の画面 | FT-001、FT-013 |
| F-12 SC-02 の画面 | FT-007、FT-009 |
| F-13 スタイル（改行の保持） | FT-007 |
| F-14 API 通信（api.js） | FT-002、FT-011（test-design-feature.md を参照） |
| F-15 登録画面の動き（G-02） | FT-002、FT-004、FT-006 |
| F-16 一覧画面の動き（G-02、G-08） | FT-003、FT-007、FT-009、FT-010、FT-011 |

## 2. テストの記載項目

各テストは、次の項目を持つ。

- 番号と種類（単体、結合、機能）
- 対応する設計項目
- 前提条件
- 操作手順
- 期待される結果

前提条件の「テスト用 DB」は、テストごとに新しい SQLite ファイルを使い、reports テーブルを D-01 の定義で作成した状態とする（テストデータを個別に指定した場合は、その内容を前提条件に示す）。

## 3. テストの一覧

テストは種類ごとに次の3つのファイルに分ける。テスト番号、前提条件、操作手順、期待される結果は、各ファイルに記載する。

| 種類 | ファイル | テスト番号 | 対象 |
|---|---|---|---|
| 単体 | [test-design-unit.md](test-design-unit.md) | UT-REPORT_REGISTER-001〜UT-REPORT_REGISTER-012 | 入力の取り出し、入力検証、ページ計算、日時、JSON 応答 |
| 結合 | [test-design-integration.md](test-design-integration.md) | IT-001〜IT-019（IT-018 は欠番） | HTTP の要求から API、入力、検証、DB 操作まで |
| 機能 | [test-design-feature.md](test-design-feature.md) | FT-001〜FT-020（FT-005、FT-015 は欠番） | 画面での利用者操作 |

## 4. 対応するテストがない設計項目

| 設計項目 | 理由 |
|---|---|
| 未確定事項 G-05（ロック競合時の再試行回数と待機時間） | 具体的な値が未定のため、テストの期待結果を決められない。値を決めた後に、テストを追加する。 |
| 3.14 F-14 `public/js/api.js`（API 通信）の単独テスト | JavaScript の単体テストを実行する手段は、リポジトリに未定義のため作らない。通信の動作は FT-002、FT-011 で確認する。単体テストの手段を定めた後に追加する。 |
| 3.5 F-06 の書き込みのトランザクション | 1件の追加は1つの SQL 文で行うため（プログラム設計 3.5）、テストの対象としない。 |

## 変更履歴

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-18 | 初版作成 | kazuaki-ishihara |
| 2 | 2026-12-18 | 3.1 に単体テストのテストクラス（ファイル）と番号の対応を追加 | kazuaki-ishihara |
| 3 | 2026-12-22 | UI の確認を追加：FT-017（配色のコントラスト、仮案）、FT-018（Tab の順とフォーカス）、FT-019（送信中のボタン無効、aria-invalid、フォーカス移動）、FT-020（横スクロールなし、仮案）。1 の対応表に追加 | kazuaki-ishihara |
| 4 | 2026-12-22 | 案件名の改行の確認を機能テストから外す（入力欄 type=text は改行を入力できないため。V-02 は UT-003、UT-005 で確認）。FT-004 と FT-019(2) は案件名の操作を変更（FT-004 は案件名の誤りを除き2項目、FT-019(2) は案件名を101文字に変更）。対応表の V-02 の行を更新 | kazuaki-ishihara |
| 5 | 2026-12-23 | FT-020（横スクロールなし、仮案）の期待結果に「画面が表示されていること」を追加（表示されていない画面では横スクロールの確認が成立しないため）。SC-01 は登録ボタン、SC-02 は一覧の表と「1 / 2」の表示を確認 | kazuaki-ishihara |
| 6 | 2026-12-23 | テスト設計を単体、結合、機能の3ファイルに分割。本書は索引と対応表に変更（テストの番号と内容は変更していない） | kazuaki-ishihara |
| 7 | 2026-12-27 | 単体テストの番号を機能識別子付きの形式に変更する（UT-001〜UT-012 を UT-REPORT_REGISTER-001〜012）。対応表と索引の参照を更新する（テストの番号と内容は変更していない） | kazuaki-ishihara |
