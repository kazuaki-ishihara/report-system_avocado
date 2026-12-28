# テスト設計（機能）：セッション

概要は [test-design.md](test-design.md) を参照する。本書は、機能テスト FT-101〜FT-107 を記載する。

- 種類：機能テスト（Playwright で画面を操作して確認する。`tests/Feature/` に書き、人がローカル PC で `npm run test:feature` を実行する。CI では実行しない）
- 環境：docs/test-environment.md と docs/test-procedure.md に従う。テスト用サーバーは `http://127.0.0.1:8080`（HTTP）で、Playwright が起動する。
- 未確定：Secure 付きの Cookie が HTTP の `127.0.0.1` で保存されるかは未確認である（docs/test-environment.md 5. の T-08）。結果により、実施の環境と本書の手順を改訂する。Secure 属性そのものは UT-SESSION-003、UT-SESSION-005、IT-IN-SESSION-004 で確認する（G-02 案A）。
- 前提：ログインの操作はログイン画面から行うため、FT-101〜FT-106 は login 機能の完成後に実施する（test-design.md 4.、未確定事項を参照）。
- Cookie の値と属性は、Playwright の `context.cookies()` で確認する。HttpOnly により、`document.cookie` に表示されないことは `page.evaluate()` で確認する。
- 利用者の 2 つのブラウザは、別々の BrowserContext（Cookie を共有しない）で表す。同じブラウザの 2 つのタブは、同じ BrowserContext 内の 2 つの Page で表す。

## FT-101 ログインと CSRF、Cookie の属性

- 対応する設計：R-001、R-002、R-003、A-3、Q-101、G-02、UT-SESSION-003、IT-IN-SESSION-004
- 前提条件：利用者が登録されている。ブラウザに `avocado_session` の Cookie がない。
- 操作手順：
  1. ログイン画面からログインする。
  2. `context.cookies()` で Cookie `avocado_session` を取得する。
  3. `page.evaluate(() => document.cookie)` を実行する。
  4. 更新系の操作（報告の登録など）を 1 回行い、`page.on('request')` でリクエストヘッダを確認する。ヘッダを外した操作（テストでヘッダを取り除いて送る）も 1 回行う。
- 期待される結果：
  - 2：Cookie が保存されている。`secure`、`httpOnly` が true、`sameSite` が Lax である。`expires` が -1（有効期限なし）である。
  - 3：`avocado_session` を含まない（HttpOnly のため JavaScript から読めない）。
  - 4：リクエストに X-CSRF-Token ヘッダが付いていて、操作が成功する。ヘッダを外すと 403 になり、画面の入力内容は残る。

## FT-102 同じブラウザのタブでセッションを共有する

- 対応する設計：R-005、A-4、IT-IN-SESSION-006
- 前提条件：FT-101 の後で、同じ BrowserContext にログイン済みの Page が 1 つある。
- 操作手順：
  1. 同じ BrowserContext で別の Page を開き、業務の画面を表示する。
  2. 2 つ目の Page で操作（報告の一覧の表示など）をする。
  3. 1 つ目の Page で操作をする。
- 期待される結果：どちらのタブも再ログインを求められず、操作できる。

## FT-103 ログアウトは該当するブラウザのみに影響する

- 対応する設計：R-004、P-04、IT-IN-SESSION-012
- 前提条件：BrowserContext A と B（別々の Cookie を持つ、別のブラウザ）で、同じ利用者がログイン済みである。
- 操作手順：
  1. BrowserContext A でログアウトする。
  2. BrowserContext B で操作をする。
- 期待される結果：
  - 1：A の Page はログイン画面に遷移する。`context.cookies()` で A の Cookie `avocado_session` を取得すると、値が空、または存在しない（失効）。
  - 2：B は再ログインを求められず、操作できる。

## FT-104 ログアウト後は古い Cookie を使えない

- 対応する設計：P-04、P-01（手順 2）、IT-IN-SESSION-015
- 前提条件：FT-103 の 1. の前に、BrowserContext A の Cookie `avocado_session` の値を `context.cookies()` で控えておく。
- 操作手順：
  1. BrowserContext A でログアウトする。
  2. 控えた Cookie の値を `context.addCookies()` で BrowserContext A に設定し、業務の画面を開く。
- 期待される結果：2 の後、ログイン画面に遷移する（401）。入力内容は残らない（Q-102）。

## FT-105 ログイン中のブラウザで別の利用者のログインを拒否する

- 対応する設計：R-006、P-02（手順 1）、IT-IN-SESSION-005、UT-SESSION-007
- 前提条件：BrowserContext に利用者 A でログイン済みである。
- 操作手順：同じ BrowserContext の Page でログイン画面を開き、利用者 B でログインを試みる。
- 期待される結果：
  - 「すでにログインしています。ログアウトしてから、再度ログインしてください。」が表示される（409）。
  - 利用者 A のセッションは変わらず、画面の操作を続けられる。

## FT-106 60 分の無操作で期限切れになる

- 対応する設計：R-007、Q-006、P-01（手順 3）、S-05、IT-IN-SESSION-007、IT-IN-SESSION-008
- 前提条件：BrowserContext にログイン済みである。最後の操作から 60 分以上経過させる（60 分待つ、またはテスト用 DB の last_operated_at を 60 分より前に直接設定する。手順は docs/test-procedure.md に従う）。
- 操作手順：
  1. 最後の操作から 60 分ちょうど経過した状態で、業務の画面で操作をする。
  2. 60 分 1 秒以上経過した状態で、業務の画面で操作をする。
- 期待される結果：
  - 1：操作できる（ちょうど 60 分は有効）。
  - 2：ログイン画面に遷移する（401）。入力内容は残らない。

## FT-107 未ログインの状態での業務画面の表示（login 機能の完成後）

- 対応する設計：S-05、Q-102、P-05、IT-IN-SESSION-016
- 前提条件：Cookie がない BrowserContext である。login 機能が完成している。
- 操作手順：業務の画面の URL を直接開く。
- 期待される結果：ログイン画面に遷移する。入力中の内容は残らない。

※ Q-007（既存 API のログイン必須化）は本機能の範囲外のため、機能テストに含めない（test-design.md 4.）。

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-24 | 初版作成（機能テスト FT-101〜FT-107） | kazuaki-ishihara |
| 2 | 2026-12-24 | 機能テストを Playwright（自動、`tests/Feature/`、`127.0.0.1:8080` の HTTP）に改訂。手作業と HTTPS の前提を削除し、Cookie の確認を `context.cookies()` に変更。ブラウザ A/B を BrowserContext、タブを Page で表す。Secure 付き Cookie の HTTP 保存は T-08 として未確認 | kazuaki-ishihara |
| 3 | 2026-12-27 | 単体テストの番号を機能識別子付きの形式に変更（UT-SESSION-003、UT-SESSION-005、UT-SESSION-007） | kazuaki-ishihara |
| 4 | 2026-12-28 | 結合テストの番号を IT-IN-SESSION-001〜017 に変更（対応する設計の IT-104〜IT-116 を IT-IN-SESSION-004〜016 に更新） | kazuaki-ishihara |
