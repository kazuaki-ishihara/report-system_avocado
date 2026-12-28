# テスト設計：セッション

要件定義（[requirements.md](requirements.md)）、基本設計（[basic-design.md](basic-design.md)）、詳細設計（[detailed-design.md](detailed-design.md)）、プログラム設計（[program-design.md](program-design.md)）の項目を満たしていることを確認する。

- テスト番号は、種類ごとに接頭辞を付ける。UT は単体、IT-IN-SESSION は機能内の結合（セッション機能の識別子）、FT は機能。
- 単体テストの識別子は SESSION とし、番号は UT-SESSION-001 から始める（機能ごとに 001 から振る。他機能の番号とは区別される）。
- 各テストに、対応する設計項目の番号を示す（トレーサビリティ）。
- 設計の番号は、要件定義 R-xxx、Q-xxx、基本設計 A-x、詳細設計 P-xx、K-xx、S-xx、プログラム設計 F-xx、T-xx、G-xx を用いる。
- 単体テストは [test-design-unit.md](test-design-unit.md)、結合テストは [test-design-integration-internal.md](test-design-integration-internal.md)、機能テストは [test-design-feature.md](test-design-feature.md) に記載する。

## 1. 対応する設計と、テストの対応

| 設計の項目 | 対応するテスト |
|---|---|
| R-001 ログインすると、ブラウザごとにセッションが作られる | IT-IN-SESSION-004、IT-IN-SESSION-005、FT-101 |
| R-002 CSRF 対策（仮案）。更新系の操作にはトークンを照合する | UT-SESSION-009、UT-SESSION-010、UT-SESSION-017、IT-IN-SESSION-009、IT-IN-SESSION-010、IT-IN-SESSION-011、FT-101 |
| R-003 SameSite 属性（仮案） | UT-SESSION-003、IT-IN-SESSION-004 |
| R-004 ブラウザごとに独立し、ログアウトは該当するブラウザのみに影響する | IT-IN-SESSION-012、IT-IN-SESSION-013、FT-103、FT-104 |
| R-005 同じブラウザのタブは、同じセッションを共有する | IT-IN-SESSION-006、FT-102 |
| R-006 ログイン中のブラウザは、別の利用者でのログインを拒否する | UT-SESSION-007、IT-IN-SESSION-005、FT-105 |
| R-007 60 分の無操作で期限切れになる | UT-SESSION-011、UT-SESSION-012、UT-SESSION-013、IT-IN-SESSION-007、IT-IN-SESSION-008、FT-106 |
| Q-006 の期限（60 分） | UT-SESSION-011、UT-SESSION-012、IT-IN-SESSION-007、IT-IN-SESSION-008 |
| Q-101 HTTPS と Secure 属性 | UT-SESSION-003、IT-IN-SESSION-004、FT-101 |
| A-1 ハッシュのみ保存 | UT-SESSION-002、IT-IN-SESSION-003 |
| A-2 PHP 標準のセッションを使わない | IT-IN-SESSION-001（sessions テーブルで管理されること） |
| A-3 HttpOnly | UT-SESSION-003、FT-101 |
| A-4 操作ごとに期限を延長 | UT-SESSION-013、IT-IN-SESSION-006 |
| A-5 CSRF トークンはログイン時に発行し、期限まで維持 | UT-SESSION-004、IT-IN-SESSION-006 |
| A-6 期限切れの削除 | UT-SESSION-012、IT-IN-SESSION-008 |
| A-7 日時は日本時間の文字列 | UT-SESSION-015 |
| 2. Cookie の属性 | UT-SESSION-003、UT-SESSION-004、UT-SESSION-005、IT-IN-SESSION-004 |
| 3.1 sessions の項目と型（K-03） | IT-IN-SESSION-001、IT-IN-SESSION-002 |
| 3.2 ハッシュの保存 | IT-IN-SESSION-003 |
| P-01 セッションの確認（手順1〜6） | UT-SESSION-011〜UT-SESSION-014、IT-IN-SESSION-006〜IT-IN-SESSION-008 |
| P-02 ログイン（手順1〜6） | UT-SESSION-007、UT-SESSION-008、IT-IN-SESSION-004、IT-IN-SESSION-005 |
| P-03 CSRF 照合（K-01、手順1〜3） | UT-SESSION-009、UT-SESSION-010、IT-IN-SESSION-009、IT-IN-SESSION-010、IT-IN-SESSION-011 |
| P-04 ログアウト（K-02） | UT-SESSION-016、UT-SESSION-017、IT-IN-SESSION-012、IT-IN-SESSION-013、IT-IN-SESSION-014、IT-IN-SESSION-015 |
| P-05 状態の確認（S-09、K-04） | UT-SESSION-018、IT-IN-SESSION-006、IT-IN-SESSION-016 |
| 5. 応答（401、403、409、200） | UT-SESSION-018、IT-IN-SESSION-005、IT-IN-SESSION-010、IT-IN-SESSION-016 |
| 6. S-05 の 401 とログインへの遷移（Q-102） | FT-107（login 機能の完成後） |
| F-01 Cookie の扱い（3.1 属性） | UT-SESSION-003、UT-SESSION-004、UT-SESSION-005 |
| F-02 トークンの生成と照合 | UT-SESSION-001〜UT-SESSION-006 |
| F-03 sessions テーブルへのアクセス | IT-IN-SESSION-002、IT-IN-SESSION-003 |
| F-04 セッションの処理 | UT-SESSION-007〜UT-SESSION-016 |
| F-05 ログイン拒否の例外 | UT-SESSION-007 |
| F-06 API の処理 | UT-SESSION-016〜UT-SESSION-018、IT-IN-SESSION-004〜IT-IN-SESSION-016 |
| F-10 sessions テーブルの定義 | IT-IN-SESSION-001、IT-IN-SESSION-002 |
| F-08 接続、テーブルの作成（report-register の F-08） | IT-IN-SESSION-001 |
| T-01 経路 | IT-IN-SESSION-006、IT-IN-SESSION-012 |
| T-02 ログアウト成功時の応答 | IT-IN-SESSION-012 |
| T-03 予期しない例外 | IT-IN-SESSION-017 |
| T-04 current の戻り値 | UT-SESSION-014、IT-IN-SESSION-006 |
| T-05 日時（F-07） | UT-SESSION-015 |
| G-01 user_id の外部キー（未確定） | テストは作らない（login 機能の設計時に決める。テスト設計は改訂する） |
| G-02 Secure Cookie と HTTP（案A で回答済み） | UT-SESSION-003〜UT-SESSION-005（属性の確認）、FT-101（HTTPS の手作業確認） |

## 2. テストの記載項目

各テストは、次の項目を持つ。

| 項目 | 内容 |
|---|---|
| 番号 | UT-xxx、IT-xxx、FT-xxx |
| 対応する設計 | 上の 1. の番号 |
| 前提条件 | テストの開始時点の状態（DB の内容、Cookie の有無など） |
| 操作手順 | テストで行う操作 |
| 期待される結果 | 応答の状態、本文、DB の内容、Cookie の属性など |

## 3. 時刻に関する前提

- 60 分の期限（UT-SESSION-011〜UT-SESSION-013）は、現在時刻を差し替えられることが前提である。プログラム設計 F-04 は JstClock を受け取るため、テストでは時刻を固定した JstClock を使う。差し替えの方法は、テストコードの工程で確認する。
- 結合テスト（IT-IN-SESSION-007、IT-IN-SESSION-008）では、テスト用の DB の last_operated_at を直接書き換えて、期限の境界を確かめる。

## 4. 対応するテストがない設計項目

| 設計の項目 | 理由 |
|---|---|
| G-01 user_id の外部キー | login 機能の設計で決まるまで定義できないため。決まった時点でテストを追加する。 |
| Q-007 既存 API のログイン必須化 | 残作業で、本機能の範囲外のため（requirements.md）。 |
| ログインの画面の表示（SC の入力、エラー表示） | login 機能の範囲のため。 |
| 同時実行時のロック競合 | 未確定の方針（report-register の G-05 と同じ接続の方針）に従うため。本機能では再試行を作らない。 |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-24 | 初版作成（テスト設計の概要、対応表、記載項目、時刻の前提、対応するテストがない項目） | kazuaki-ishihara |
| 2 | 2026-12-27 | 単体テストの番号を機能識別子付きの形式に変更（UT-SESSION-001〜UT-SESSION-018） | kazuaki-ishihara |
| 3 | 2026-12-28 | 結合テストの番号を IT-IN-SESSION-001〜017 に変更し、結合テストの文書を test-design-integration-internal.md に変更する。1 章の対応表と 3 章の参照を更新する | kazuaki-ishihara |
