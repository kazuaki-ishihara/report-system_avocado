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
- 変更は依頼された範囲に限定し、推測で仕様を決めない。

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

## 4. 技術構成（要確認）

- バックエンド：PHP 8.3
- データベース：SQLite（PDO）。PHP バックエンドからのみアクセスする。
- 画面：PHP テンプレート。HTML と CSS が基本で、JavaScript は必要な箇所のみ。
- フロントエンドとバックエンドは分離しない。React は使用しない。

要確認：本番環境の PHP バージョンと PDO SQLite の利用可否、確認先。
