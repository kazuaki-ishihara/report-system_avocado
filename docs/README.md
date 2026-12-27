# ドキュメントの索引

本書は、`docs/` 内の文書の一覧と、レビューの順序を示す。
各文書の内容と承認の履歴は、それぞれの文書の末尾の変更履歴に記載する。

## 1. レビューの順序

機能の文書は、上位の工程から順に確認する（workflow.md の「工程の順序」）。
共通の文書は、機能の文書を確認する前に確認する。

1. 共通の文書（2. の表）
2. 要件定義（`features/report-register/requirements.md`）
3. 基本設計（`features/report-register/basic-design.md`）
4. 詳細設計（`features/report-register/detailed-design.md`、`detailed-design-data.md`）
5. プログラム設計（`features/report-register/program-design.md`、`program-design-backend.md`、`program-design-frontend.md`）
6. テスト設計（`features/report-register/test-design.md`、`test-design-unit.md`、`test-design-integration.md`、`test-design-feature.md`）

## 2. 共通の文書

全機能で共通の文書である。機能ごとには作らない。

| 文書 | 役割 |
|---|---|
| `test-environment.md` | テストに必要な環境（PHP の版、ツール、依存ライブラリ、静的解析）を定める。 |
| `test-procedure.md` | テストの実行手順と、結果の記録方法を定める。 |
| `project-structure.md` | リポジトリのファイルとフォルダの構成と、それぞれの役割を説明する。 |
| `gitignore.md` | `.gitignore` の内容を説明する。 |

## 3. 機能の文書（`features/<機能>/`）

機能「レポート登録」（`features/report-register/`）の文書である。工程ごとに、次のファイルに分けている。

| 工程 | 文書 | 役割 |
|---|---|---|
| 1 | `requirements.md` | 要件定義。利用者の要求を定める。 |
| 2 | `basic-design.md` | 基本設計。機能の全体の構成を定める。 |
| 3 | `detailed-design.md` | 詳細設計。画面の操作、入力の規則などを定める。 |
| 3 | `detailed-design-data.md` | 詳細設計（データ）。保存するデータの定義を定める。 |
| 4 | `program-design.md` | プログラム設計。全体の概要と、ファイルの構成を定める。 |
| 4 | `program-design-backend.md` | プログラム設計（バックエンド）。F-01〜F-10 の節を定める。 |
| 4 | `program-design-frontend.md` | プログラム設計（フロントエンド）。F-11〜F-16 の節を定める。 |
| 5 | `test-design.md` | テスト設計の索引。テスト項目と設計項目の対応表を定める。 |
| 5 | `test-design-unit.md` | テスト設計（単体テスト）。UT-<機能識別子>-xxx のテスト項目を定める。 |
| 5 | `test-design-integration.md` | テスト設計（結合テスト）。IT-xxx のテスト項目を定める。 |
| 5 | `test-design-feature.md` | テスト設計（機能テスト）。FT-xxx のテスト項目を定める。 |

新しい機能を追加する場合は、`features/<機能名>/` を作り、この表と同じ形で索引に追加する。
