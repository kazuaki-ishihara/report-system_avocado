# テスト設計（結合）：セッション

概要は [test-design.md](test-design.md) を参照する。本書は、結合テスト IT-101〜IT-117 を記載する。

- 種類：結合テスト
- 対象：SessionService、SessionRepository、SessionCookie、SessionController、Connection（実際の SQLite）、JsonResponse。
- DB：テスト用の SQLite ファイルを使う（docs/test-environment.md に従う）。各テストの前に sessions テーブルを作り直す。
- HTTP：API は HTTP で呼ぶ（G-02 案A）。Cookie の属性は Set-Cookie ヘッダで確認する。
- ログイン API は本機能にないため、IT-104、IT-105 は SessionService::create を直接呼ぶ。
- 利用者として操作する確認（ブラウザでの Cookie 保存、ログイン状態）は機能テストで行う。

## IT-101 sessions テーブルの定義

- 対応する設計：F-10、3.1、K-03、F-08
- 前提条件：DB ファイルがない、または sessions テーブルがない。
- 操作手順：Connection で接続し、schema.sql を実行する。もう一度実行する。
- 期待される結果：
  - 1 回目と 2 回目のどちらも失敗しない（IF NOT EXISTS）。
  - PRAGMA table_info(sessions) の結果が、session_hash TEXT NOT NULL（主キー）、user_id INTEGER NOT NULL、csrf_token TEXT NOT NULL、created_at TEXT NOT NULL、last_operated_at TEXT NOT NULL と一致する。
  - 同じ DB の report-register のテーブルは変更されない。

## IT-102 sessions の登録、取得、更新、削除

- 対応する設計：F-03、F-10
- 前提条件：sessions テーブルが空である。
- 操作手順：SessionRepository で insert、find、touch、delete の順に行う。
- 期待される結果：
  - insert 後、find で user_id、csrf_token、last_operated_at が取得できる。
  - touch 後、last_operated_at が新しい値に変わる。
  - delete 後、find は null を返し、行数は 0 である。

## IT-103 ハッシュのみの保存

- 対応する設計：A-1、3.2、F-03
- 前提条件：sessions テーブルが空である。
- 操作手順：SessionService::create(2, null) で Cookie 値（ID）を取得する。sessions の内容を直接読む。
- 期待される結果：
  - session_hash は Cookie 値の SHA-256（64 文字）と一致する。
  - session_hash の値は Cookie 値と一致しない。

## IT-104 ログイン時の Cookie 属性

- 対応する設計：2.（Cookie の属性）、Q-101、R-001、R-003、F-01、G-02
- 前提条件：Cookie がない。
- 操作手順：SessionService::create(2, null) を呼ぶ。戻り値の cookieValue を SessionCookie::setValue に渡し、出力された Set-Cookie ヘッダを取得する。
- 期待される結果：
  - 名前は `avocado_session`、値は cookieValue（64 文字）である。
  - 属性は Path=/、HttpOnly、Secure、SameSite=Lax を含む。Expires と Max-Age を含まない。
  - sessions に 1 行追加されている。

## IT-105 ログイン中の再ログイン拒否

- 対応する設計：P-02（手順 1）、R-006、5.（409）
- 前提条件：SessionService::create(2, null) で作成したセッションがあり、その Cookie 値を持つ。
- 操作手順：SessionService::create(3, 既存の Cookie 値) を呼ぶ。
- 期待される結果：
  - SessionAlreadyActiveException が投げられる（409、本文の message は「すでにログインしています。ログアウトしてから、再度ログインしてください。」）。
  - sessions は 1 行のままで、user_id は 2 である。既存のセッションは変更されない。

## IT-106 状態の確認と最終操作日時の延長

- 対応する設計：P-05、P-01（手順 4〜6）、T-01、T-04、A-4、R-005、5.（200）
- 前提条件：ログイン済み（IT-104 と同じ方法で作成）。last_operated_at は現在時刻の 10 分前に直接設定する。
- 操作手順：GET /api/session を Cookie 付きで送る。
- 期待される結果：
  - 200 を返し、本文は user_id = 2、csrf_token（64 文字）の JSON である。
  - sessions の last_operated_at が現在時刻に更新されている。
  - 同じ Cookie でもう一度送っても 200 を返す（同じ Cookie 値のまま操作できる。タブ間の共有を含む）。

## IT-107 期限の境界（ちょうど 60 分は有効）

- 対応する設計：P-01（手順 3）、R-007、Q-006、S-05
- 前提条件：ログイン済み。last_operated_at を現在時刻の 60 分前（秒まで一致）に直接設定する。
- 操作手順：GET /api/session を Cookie 付きで送る。
- 期待される結果：200 を返す。

## IT-108 期限切れ（60 分 1 秒を超える）

- 対応する設計：P-01（手順 3）、R-007、A-6、S-06、5.（401）
- 前提条件：ログイン済み。last_operated_at を現在時刻の 60 分 1 秒前に直接設定する。
- 操作手順：GET /api/session を Cookie 付きで送る。
- 期待される結果：
  - 401 を返し、本文の message は「ログインしてください。」である。
  - sessions から該当する行が削除されている。

## IT-109 ログアウト（CSRF 一致）

- 対応する設計：P-04、P-03、K-02、K-01、T-02
- 前提条件：ログイン済み。csrf_token を取得している。
- 操作手順：POST /api/session/logout を Cookie 付き、ヘッダ X-CSRF-Token に csrf_token を付けて送る。
- 期待される結果：
  - 200 を返し、本文は `{}` である。
  - sessions から該当する行が削除されている。
  - Set-Cookie で `avocado_session` の値が空、有効期限が Unix 時刻 1 である。

## IT-110 ログアウト（CSRF 不一致）

- 対応する設計：P-03、K-01、S-07、S-08、5.（403）
- 前提条件：ログイン済み。
- 操作手順：POST /api/session/logout を Cookie 付き、X-CSRF-Token に誤った値を付けて送る。
- 期待される結果：
  - 403 を返し、本文の message は「操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。」である。
  - sessions の行は削除されず、last_operated_at も変わらない。
  - Cookie の失効（Set-Cookie）は行わない。

## IT-111 ログアウト（CSRF ヘッダなし）

- 対応する設計：P-03（手順 1）、K-01、5.（403）
- 前提条件：ログイン済み。
- 操作手順：POST /api/session/logout を Cookie 付き、X-CSRF-Token なしで送る。
- 期待される結果：IT-110 と同じ（403、行は残る、Cookie は失効しない）。

## IT-112 ログアウトは該当するセッションだけを削除する

- 対応する設計：P-04、R-004、T-02
- 前提条件：利用者 2 のセッション A と、利用者 2 のセッション B（別の Cookie 値）の 2 つがある。
- 操作手順：セッション A の Cookie と csrf_token で POST /api/session/logout を送る。その後、セッション B の Cookie で GET /api/session を送る。
- 期待される結果：
  - 1 つ目は 200 を返す。A の行は削除され、B の行は残っている。
  - 2 つ目は 200 を返し、B の csrf_token は変わらない。

## IT-113 ログアウト（Cookie なし）

- 対応する設計：P-04（手順 1）、R-004
- 前提条件：sessions に行が 1 つある（別の Cookie 値の有効なセッション）。
- 操作手順：Cookie なしで POST /api/session/logout を送る。
- 期待される結果：200 を返す。sessions の行数は変わらない。

## IT-114 ログアウト（期限切れの Cookie）

- 対応する設計：P-04（手順 2）
- 前提条件：ログイン済み。last_operated_at を 60 分 1 秒前に直接設定する。
- 操作手順：csrf_token を付けず、期限切れの Cookie で POST /api/session/logout を送る。
- 期待される結果：
  - 200 を返す。
  - Set-Cookie で Cookie が失効する（値が空、有効期限が Unix 時刻 1）。
  - CSRF の照合は行わない（ヘッダなしでも 403 にならない）。

## IT-115 ログアウト後に同じ Cookie を使う

- 対応する設計：P-04（手順 2、3）、P-01（手順 2）、R-004
- 前提条件：IT-109 の操作の後である。
- 操作手順：ログアウト前の Cookie で GET /api/session を送る。
- 期待される結果：401 を返す（行は削除済み）。

## IT-116 Cookie なしでの状態の確認

- 対応する設計：P-05（手順 1）、P-01（手順 1）、5.（401）、K-04
- 前提条件：sessions は空、または有効なセッションがあっても Cookie を付けない。
- 操作手順：Cookie なしで GET /api/session を送る。
- 期待される結果：401 を返し、本文の message は「ログインしてください。」である。CSRF の照合は行わない。

## IT-117 予期しない例外

- 対応する設計：T-03、3.8
- 前提条件：sessions テーブルがない状態で、ログイン済みの Cookie を付ける（テーブルを削除して再現する）。
- 操作手順：GET /api/session を送る。
- 期待される結果：
  - 500 を返す。
  - 本文に例外の詳細（スタックトレース、SQL 文）を含まない。
  - error_log に内容が記録される。

## テストケースとテストクラス・メソッドの対応

各テストケースが、テストコード（`tests/Integration/`）のどのクラスのどのメソッドで実装されているかを示す。テストメソッド名は、テストケース番号で始まる。

| テストケース | テストクラス（tests/Integration/） | テストメソッド |
|---|---|---|
| IT-101 | SessionIntegrationTest | testIT101SchemaCanRunTwiceAndSessionsTableMatchesDesign |
| IT-102 | SessionIntegrationTest | testIT102RepositoryInsertFindTouchDeleteWork |
| IT-103 | SessionIntegrationTest | testIT103OnlyHashOfSessionIdIsStored |
| IT-104 | SessionIntegrationTest | testIT104LoginSetsCookieWithDesignedAttributes |
| IT-105 | SessionIntegrationTest | testIT105LoginWhileActiveIsRejectedAndSessionUnchanged |
| IT-106 | SessionIntegrationTest | testIT106StateCheckReturnsUserAndExtendsLastOperated |
| IT-107 | SessionIntegrationTest | testIT107ExactlySixtyMinutesIsStillValid |
| IT-108 | SessionIntegrationTest | testIT108SixtyMinutesOneSecondIsExpired |
| IT-109 | SessionIntegrationTest | testIT109LogoutWithMatchingCsrfDeletesSessionAndExpiresCookie |
| IT-110 | SessionIntegrationTest | testIT110LogoutWithWrongCsrfReturns403AndKeepsSession |
| IT-111 | SessionIntegrationTest | testIT111LogoutWithoutCsrfHeaderReturns403 |
| IT-112 | SessionIntegrationTest | testIT112LogoutDeletesOnlyThatSession |
| IT-113 | SessionIntegrationTest | testIT113LogoutWithoutCookieKeepsOtherSessions |
| IT-114 | SessionIntegrationTest | testIT114LogoutWithExpiredCookieSkipsCsrfAndExpiresCookie |
| IT-115 | SessionIntegrationTest | testIT115SameCookieAfterLogoutReturns401 |
| IT-116 | SessionIntegrationTest | testIT116StateCheckWithoutCookieReturns401 |
| IT-117 | SessionIntegrationTest | testIT117UnexpectedExceptionReturns500WithoutDetailsAndLogsError |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-24 | 初版作成（結合テスト IT-101〜IT-117） | kazuaki-ishihara |
| 2 | 2026-12-24 | テストケースとテストクラス・メソッドの対応表を追加（IT-101〜IT-117） | kazuaki-ishihara |
| 3 | 2026-12-25 | IT-101 の期待値を修正（session_hash を NOT NULL の主キーとする。database-design.md に合わせる） | kazuaki-ishihara |
