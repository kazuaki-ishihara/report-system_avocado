# CLAUDE.md

本リポジトリで Claude Code が作業するときの全体方針です。詳細なルールは `.claude/rules/` に分けて置いています。作業対象に応じて、該当するルールを読んでください。

## 1. プロジェクト概要

- 名称：report-system_avocado
- 目的：AIを活用した矛盾検出と継続的な整合性維持を行うレポートシステム

## 2. 全体方針

- 小さな機能を1つずつ追加する（アジャイル）。
- 目的は、人がコードとドキュメントをレビューし、理解できること。
- AI が作成し、人が承認したものだけを次の工程に進める。
- 承認を得るまで、次の変更に進まない。
- 変更は依頼された範囲に限定する。不明な点は、`workflow.md` の未確定事項の基準に従って扱い、重大なものは確認を求め、それ以外は仮案として決めて提示する。

## 3. 段階別ルール一覧

| 対象 | ルール |
|---|---|
| 作業の進め方、承認、コミット、PR、報告（常に適用） | [.claude/rules/workflow.md](.claude/rules/workflow.md) |
| 要件定義 | [.claude/rules/requirements.md](.claude/rules/requirements.md) |
| 基本設計 | [.claude/rules/basic-design.md](.claude/rules/basic-design.md) |
| 詳細設計 | [.claude/rules/detailed-design.md](.claude/rules/detailed-design.md) |
| プログラム設計 | [.claude/rules/program-design.md](.claude/rules/program-design.md) |
| テスト設計 | [.claude/rules/test-design.md](.claude/rules/test-design.md) |
| テストコード | [.claude/rules/tests.md](.claude/rules/tests.md) |
| 製品コード | [.claude/rules/product-code.md](.claude/rules/product-code.md) |
| 画面デザイン（public/ 配下の画面） | [.claude/rules/ui-design.md](.claude/rules/ui-design.md) |

## 4. 技術構成

- バックエンド：PHP 8.3。フロントエンドからの要求を JSON の API で受けて応答する。
- データベース：SQLite（PDO）。PHP バックエンドからのみアクセスする。
- フロントエンド：HTML、CSS、JavaScript（ブラウザ標準）で画面を作る。ビルド工程は使わない。外部のフレームワークは使わない。
- フロントエンドとバックエンドは分離する。フロントエンドは、バックエンドの API を fetch で呼び出して画面を表示する。
- 本番環境：PHP 8.3 と PDO SQLite を利用できる（依頼者確認済み）。
