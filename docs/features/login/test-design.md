# テスト設計：ログイン

要件定義（[requirements.md](requirements.md)）、基本設計（[basic-design.md](basic-design.md)）、詳細設計（[detailed-design.md](detailed-design.md)）、プログラム設計（[program-design.md](program-design.md)）の項目を満たしていることを確認する。

- テスト番号は、種類ごとに接頭辞を付ける。UT-LOGIN は単体、IT-IN-LOGIN は機能内の結合（ログイン機能の識別子 `LOGIN`）。機能テスト（Playwright による画面操作）は機能内結合に含め、IT-IN-UI_LOGIN の番号を振る（IT-IN-LOGIN とは別に 001 から振る）。
- 単体テストの識別子は LOGIN とし、番号は UT-LOGIN-001 から始める（機能ごとに 001 から振る）。
- 各テストに、対応する設計項目の番号を示す（トレーサビリティ）。
- 設計の番号は、要件定義 R-xxx、Q-xxx、基本設計 B-x、詳細設計 K-xx、L-xx、V-Lxx、プログラム設計 FB-xx、FF-xx、T-Lxx、G-xx を用いる。
- 単体テストは [test-design-unit.md](test-design-unit.md)、機能内結合テスト（API）は [test-design-integration-internal.md](test-design-integration-internal.md)、機能内結合テスト（API-画面）は [test-design-integration-internal-ui.md](test-design-integration-internal-ui.md) に記載する。
- 機能内結合（API-画面）は、バックエンド（PHP）を実際に動かし、SQLite のテスト DB を使い、Playwright で画面を操作して確認する。バックエンドはモック化しない。例外は T-L07（通信失敗）のみで、Playwright で通信を遮断して失敗を再現する。
- 機能内結合では、session 機能（SessionService、SessionToken、sessions テーブル）は実物を使う。時刻（JstClock）は固定値に差し替える。それ以外の機能外の処理はモック化しない。
- 機能内結合のうち、API の結果を確認するものは `test-design-integration-internal.md`、API と画面を組み合わせて確認するものは `test-design-integration-internal-ui.md` に置く。番号は機能内結合（API）と機能内結合（API-画面）で別々に振る（IT-IN-LOGIN-001〜018 は機能内結合（API）、IT-IN-UI_LOGIN-001〜009 は機能内結合（API-画面））。

## 1. 対応する設計と、テストの対応

| 設計の項目 | 対応するテスト |
|---|---|
| R-001 利用者 ID とパスワードでログインし、ブラウザごとにセッションを作る | IT-IN-LOGIN-003、IT-IN-UI_LOGIN-004 |
| R-002 CSRF 対策（ログイン時の csrf_token と、トークンの照合） | UT-LOGIN-009、UT-LOGIN-010、IT-IN-LOGIN-009、IT-IN-LOGIN-010、IT-IN-LOGIN-013 |
| R-003 失敗時は共通の文言を表示し、利用者 ID の存在を区別しない | UT-LOGIN-017、UT-LOGIN-018、IT-IN-LOGIN-005、IT-IN-LOGIN-007、IT-IN-LOGIN-012、IT-IN-UI_LOGIN-005 |
| R-004 ログアウトは該当するブラウザのみに影響する | IT-IN-LOGIN-015、IT-IN-UI_LOGIN-006 |
| R-006 ログイン中のブラウザは、別の利用者でのログインを拒否する | IT-IN-LOGIN-008、IT-IN-UI_LOGIN-002 |
| R-007 60 分の無操作で期限切れになる（session の機能で確認する） | IT-IN-LOGIN-016（ログイン状態の確認）。期限切れの確認は session のテストによる |
| R-009 パスワードは 12〜64 文字。文字種は制限しない | UT-LOGIN-001、UT-LOGIN-003、UT-LOGIN-004、UT-LOGIN-005、IT-IN-LOGIN-011 |
| R-010 連続 5 回失敗で、その利用者 ID を 15 分停止する | UT-LOGIN-012〜UT-LOGIN-016、IT-IN-LOGIN-004、IT-IN-LOGIN-005、IT-IN-LOGIN-006、IT-IN-UI_LOGIN-003 |
| Q-006 の期限（60 分） | IT-IN-LOGIN-016（session の時刻前提を利用） |
| Q-008 共通の文言 | UT-LOGIN-021、IT-IN-LOGIN-012 |
| Q-009 連続失敗の扱い（存在しない ID も数える）。**B-3 と矛盾（後述 3.）** | UT-LOGIN-017、IT-IN-LOGIN-007（現行の B-3 に従う。要確認） |
| Q-101 sessions.user_id の外部キー | IT-IN-LOGIN-017 |
| Q-102 ログイン中に SC-03 を開いた場合は SC-04 へ移動 | IT-IN-UI_LOGIN-007 |
| B-3 存在する利用者 ID だけを記録する | UT-LOGIN-017、IT-IN-LOGIN-007 |
| B-4 存在しない利用者 ID でも照合に相当する処理を行う | UT-LOGIN-018、IT-IN-LOGIN-012 |
| B-6 停止期限を過ぎたら回数を 0 から数え直す | UT-LOGIN-013、IT-IN-LOGIN-006 |
| B-7 失敗時、利用者 ID は残し、パスワード欄は空にする | IT-IN-UI_LOGIN-002、IT-IN-UI_LOGIN-008 |
| SC-03 入力の検証（V-L01、V-L02） | UT-LOGIN-001、UT-LOGIN-002、UT-LOGIN-003、UT-LOGIN-006、IT-IN-LOGIN-011、IT-IN-UI_LOGIN-001 |
| SC-03 空入力の表示（200 ではなく 400。画面は文言を表示） | IT-IN-LOGIN-011、IT-IN-UI_LOGIN-001 |
| SC-04 ログイン成功後の表示とログアウト | IT-IN-UI_LOGIN-004 |
| SC-04 未ログインで開いた場合は SC-03 へ移動 | IT-IN-UI_LOGIN-008 |
| L-01 ログインの手順 1（ログイン中は 409） | UT-LOGIN-020、IT-IN-LOGIN-008 |
| L-01 手順 2（トークン不一致は 403） | UT-LOGIN-010、UT-LOGIN-021、IT-IN-LOGIN-009 |
| L-01 手順 3（空、形式違反、上限超過） | UT-LOGIN-001〜UT-LOGIN-006、IT-IN-LOGIN-011 |
| L-01 手順 4（停止中は照合せず 401） | UT-LOGIN-012、IT-IN-LOGIN-005 |
| L-01 手順 6（照合、ダミーのハッシュ） | UT-LOGIN-007、UT-LOGIN-008、UT-LOGIN-018 |
| L-01 手順 7（失敗の記録） | UT-LOGIN-014、UT-LOGIN-015、IT-IN-LOGIN-004、IT-IN-LOGIN-014 |
| L-01 手順 8（成功時の記録とセッション作成） | UT-LOGIN-016、IT-IN-LOGIN-003、IT-IN-LOGIN-014 |
| L-01 応答（手順 1〜8 の結果。200、400、401、403、409） | UT-LOGIN-021、UT-LOGIN-022、IT-IN-LOGIN-003、IT-IN-LOGIN-005、IT-IN-LOGIN-008、IT-IN-LOGIN-009、IT-IN-LOGIN-011 |
| L-02 ログイン画面の準備（トークンの発行） | UT-LOGIN-023、IT-IN-LOGIN-013 |
| L-03 ログアウト（session の P-04 の呼び出し） | IT-IN-LOGIN-015、IT-IN-UI_LOGIN-006 |
| L-04 ログイン状態の確認（session の P-05 の呼び出し） | IT-IN-LOGIN-016、IT-IN-UI_LOGIN-004、IT-IN-UI_LOGIN-008 |
| K-01 テーブル名と主キー | IT-IN-LOGIN-001 |
| K-02 パスワードのハッシュ化（password_hash、password_verify） | UT-LOGIN-007、IT-IN-LOGIN-002 |
| K-03 停止期限は 15 分後 | UT-LOGIN-014、IT-IN-LOGIN-004 |
| K-04 ダミーのハッシュ値 | UT-LOGIN-008、UT-LOGIN-018 |
| K-05 試行の記録はトランザクションで行う | UT-LOGIN-019、IT-IN-LOGIN-014 |
| K-06 利用者 ID は英数字、大文字と小文字を区別する | UT-LOGIN-002、IT-IN-LOGIN-002 |
| K-07 パスワードは 12〜64 文字。72 バイトを超える場合は上限超過（仮案） | UT-LOGIN-003〜UT-LOGIN-006、IT-IN-LOGIN-011 |
| K-08 禁止するパスワード一覧（本機能では扱わない） | テストは作らない（3. 参照） |
| K-09 期限切れの停止は回数を 0 から数え直す | UT-LOGIN-013 |
| K-10 Cookie の属性（HttpOnly、Secure、SameSite=Lax、Path=/、有効期限なし） | UT-LOGIN-009、UT-LOGIN-011 |
| K-102 停止中の処理時間の差（案 B） | UT-LOGIN-012（照合を行わないこと）。処理時間の差そのものは確認しない |
| FB-01〜FB-07 バックエンドのファイル | 対応する UT-LOGIN、IT-IN-LOGIN（3.1〜3.9 の節に従う） |
| FB-08 users、login_attempts の定義 | IT-IN-LOGIN-001、IT-IN-LOGIN-002 |
| FB-09 ルーティング（POST /api/login、GET /api/login/prepare） | IT-IN-LOGIN-003、IT-IN-LOGIN-013 |
| FF-01〜FF-06 フロントエンドのファイル | IT-IN-UI_LOGIN-001〜IT-IN-UI_LOGIN-008 |
| T-L02 成功時の本文（userId、csrfToken） | IT-IN-LOGIN-003 |
| T-L03 csrf_token は SessionToken::newCsrfToken() で作る | UT-LOGIN-016 |
| T-L04 prepare の応答（loggedIn）、トークンを再生成する | UT-LOGIN-022、IT-IN-LOGIN-013 |
| T-L05 500 の文言 | UT-LOGIN-024、IT-IN-LOGIN-018 |
| T-L06 パスワード上限超過（仮案） | UT-LOGIN-004、IT-IN-LOGIN-011 |
| T-L07 通信失敗の文言 | IT-IN-UI_LOGIN-009 |
| T-L08 MAX_FAILURES = 5、LOCK_MINUTES = 15 | UT-LOGIN-014、UT-LOGIN-015 |
| T-L09 LoginService の 2 つのトランザクション | IT-IN-LOGIN-014 |
| T-L10、T-L11 トークンは JS 変数で保持する（localStorage を使わない） | IT-IN-UI_LOGIN-009 |


## 2. テストの一覧

| 種類 | 番号 | 件数 | 記載先 |
|---|---|---|---|
| 単体 | UT-LOGIN-001〜UT-LOGIN-024 | 24 | [test-design-unit.md](test-design-unit.md) |
| 機能内結合（API） | IT-IN-LOGIN-001〜IT-IN-LOGIN-018 | 18 | [test-design-integration-internal.md](test-design-integration-internal.md) |
| 機能内結合（API-画面、Playwright） | IT-IN-UI_LOGIN-001〜IT-IN-UI_LOGIN-009 | 9 | [test-design-integration-internal-ui.md](test-design-integration-internal-ui.md) |

- 機能間結合（IT-CR-xxx）は、本機能の設計では対象としない。session 機能との組み合わせは、両機能がマージされた後に人の指示で作る（workflow.md）。

## 3. 未確定事項と、テストの扱い

| 項目 | テストの扱い |
|---|---|
| **【回答済み】R-010 と B-3 の矛盾**。依頼者の決定により、存在しない利用者 ID は数えず、記録しない（B-3 に合わせる）。要件定義 R-010 と Q-009 を版 2 で修正済み（コミット acdf6e8）。 | UT-LOGIN-017 と IT-IN-LOGIN-007 は B-3 に従って書く |
| K-08 禁止するパスワード一覧 | 本機能では扱わない（アカウント管理機能で使う）。テストは作らない |

## 4. 時刻に関する前提

- 停止の期限（UT-LOGIN-012〜UT-LOGIN-015、IT-IN-LOGIN-004〜IT-IN-LOGIN-006）は、現在時刻を差し替えられることが前提である。LoginService は JstClock を受け取り、テストでは固定した JstClock を使う。
- 期限切れの確認（停止期限を過ぎたら成功する）は、テスト DB の locked_until を直接過去の日時に書き換えて行う（session の 3. と同じ方法）。
- 日時は「YYYY-MM-DD HH:mm:ss」（日本時間）の文字列で保存する（session の A-7、detailed-design 3.2）。

## 5. 設計項目のうち、テストを作らない項目

| 設計の項目 | 理由 |
|---|---|
| K-08 禁止するパスワード一覧 | 本機能の範囲外（アカウント管理機能で使う） |
| 処理時間の差（K-102 案 B） | 差を許容する設計のため、時間の計測は行わない。停止中は照合を行わないことだけを確認する（UT-LOGIN-012） |
| G-02 HTTPS と Secure 属性の実環境での確認 | session の FT-101 で手作業として確認する（本機能では、属性の単体確認のみ行う） |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-30 | 初版作成（要求 R-001〜R-010 と、詳細設計、プログラム設計の項目に対応するテストの一覧。単体 24 件、機能内結合（API）18 件、機能内結合（画面）9 件。R-010 と B-3 の矛盾は 3. に記載） | kazuaki-ishihara |
| 2 | 2026-12-30 | 対応表の SC-04 ログイン成功後の表示とログアウト、L-04 ログイン状態の確認の対応を IT-IN-UI_LOGIN-003 から 004 へ修正 | kazuaki-ishihara |
| 3 | 2026-12-30 | 対応表の K-05 試行の記録はトランザクションで行う に UT-LOGIN-019 を追加 | kazuaki-ishihara |
