# テスト設計（機能内結合・API）：ログイン

概要は [test-design.md](test-design.md) を参照する。本書は、機能内結合テスト IT-IN-LOGIN-001〜IT-IN-LOGIN-018 を記載する。画面（Playwright）による機能内結合は [test-design-integration-internal-ui.md](test-design-integration-internal-ui.md) に記載する。

- 種類：機能内結合テスト（ログイン機能の中のクラス間の結合を確認する。HTTP の入口は使わない）。
- 対象：LoginController、LoginService、PasswordVerifier、LoginTokenService、UserRepository、LoginAttemptRepository、入力検証の各クラス、SessionService、SessionRepository、SessionCookie、Connection（実際の SQLite）、JsonResponse。
- 機能外のクラスのモック化：session 機能は実物を使う（モックにしない）。ログイン機能の中のクラスも、原則として実物を使う。
- DB：テスト用の SQLite ファイルを使う（docs/test-environment.md に従う）。各テストの前に `database/schema.sql` から作り直し、テストに必要な行だけを前提条件に従って投入する。
- 時刻：JstClock を注入し、テストごとに固定する。停止期限の確認は、テスト DB の `locked_until` を直接過去（または未来）の日時に書き換えて行う。日時は JST の「YYYY-MM-DD HH:mm:ss」文字列で保存する。
- HTTP：使わない。利用者の操作に当たる呼び出しは LoginController の `prepare`、`login`、`logout`、`state` を直接呼ぶ。応答は戻り値（`status`、`headers`、`body`）で確認する。
- Cookie の送信：SessionCookie と、ログイントークン用の Cookie の送信処理（`$sender`）に、送られた内容を記録する関数を渡して確認する。Set-Cookie の内容（名前、値、属性）はこの記録で確認する。
- 経路（`/api/login` などの振り分け）と HTTP での送信は、本書の対象外とする。画面からの操作は機能内結合（API-画面）で扱う。
- 参照する設計項目の番号は、詳細設計（L-01〜L-04、V-L01、V-L02）、プログラム設計（バックエンド）、要件定義、基本設計に従う。

## IT-IN-LOGIN-001 users テーブルと主キー

- 対応する設計：K-01、FB-08
- 前提条件：DB ファイルがない、または利用者テーブルがない。
- 操作手順：Connection で接続し、schema.sql を実行する。もう一度実行する。
- 期待される結果：
  - 1 回目と 2 回目のどちらも失敗しない（IF NOT EXISTS）。
  - users に id（整数、自動採番）と login_id（一意、COLLATE BINARY）がある。同じ login_id の行を 2 件目として挿入すると失敗する。
  - login_attempts に login_id（主キー、COLLATE BINARY）、failed_count（既定値 0）、locked_until（NULL 可）がある。login_attempts に外部キーはない。

## IT-IN-LOGIN-002 パスワードのハッシュ保存と照合、利用者 ID の形式

- 対応する設計：K-02、K-06、FB-08、FB-06
- 前提条件：利用者テーブルが空である。
- 操作手順：
  1. PasswordVerifier でパスワード「ExamplePass123」のハッシュを作成し、UserRepository で利用者を登録する。
  2. 利用者テーブルの password 列を直接読む。
  3. 同じパスワードを PasswordVerifier で照合する。違うパスワードを照合する。
  4. 利用者 ID「Abc123」「abc123」「ab-c」「空文字」を入力検証に渡す。
- 期待される結果：
  - password 列はパスワードと一致せず、password_hash の形式（`$2y$` で始まる）である。
  - 同じパスワードの照合は成功し、違うパスワードの照合は失敗する。
  - 「Abc123」と「abc123」は別の利用者として扱われる（検索結果が一致しない）。
  - 「ab-c」と空文字は形式違反として扱われる。

## IT-IN-LOGIN-003 正しい認証の成功

- 対応する設計：R-001、T-L02、FB-09、L-01 手順 8、L-01 応答
- 前提条件：利用者「Alice01」（パスワード「ExamplePass123」、有効）が登録されている。LoginTokenService で発行したトークンを、Cookie とヘッダに同じ値で設定する（IT-IN-LOGIN-013 と同じ方法）。ログインしていない。
- 操作手順：LoginController::login に、利用者 ID「Alice01」、パスワード「ExamplePass123」、Cookie の値、ヘッダの値を渡して呼ぶ。
- 期待される結果：
  - status は 200 で、body は利用者 ID と csrf_token（64 文字）を含む JSON である。
  - sessions に 1 行追加され、session_hash は Cookie の値（セッション ID）の SHA-256 と一致する。
  - セッション Cookie の属性は HttpOnly、Secure、SameSite=Lax、Path=/ を含み、expires を含まない（セッション Cookie）。
  - 利用者の失敗回数は 0 に戻る（失敗の記録が残っていた場合）。
  - 本文に、パスワードの値や password_hash が含まれない。

## IT-IN-LOGIN-004 失敗 5 回で 15 分停止

- 対応する設計：R-010、K-03、L-01 手順 7、T-L08、B-3
- 前提条件：利用者「Alice01」（有効）が登録されている。失敗回数は 0 である。トークンは各回で発行して Cookie とヘッダに設定する。
- 操作手順：
  1. 誤ったパスワードで LoginController::login を 4 回呼ぶ。
  2. 5 回目として誤ったパスワードで呼ぶ。
  3. 利用者の locked_until と、失敗回数（LoginAttemptRepository の値）を直接読む。
- 期待される結果：
  - 1〜4 回目は status 401 で、失敗回数は 1〜4 である。
  - 5 回目は status 401 で、失敗回数は 5 である。
  - locked_until は、5 回目の失敗時刻（JstClock の値）の 15 分後である。
  - 各回の message は共通の認証失敗の文言「利用者 ID またはパスワードが正しくありません。しばらくしてから、もう一度お試しください。」である（停止であることを示す文言ではない）。

## IT-IN-LOGIN-005 停止中は照合せず 401

- 対応する設計：R-003、R-010、L-01 手順 4、K-102 案 B
- 前提条件：利用者「Alice01」の locked_until が、現在時刻の 10 分後である（直接設定）。
- 操作手順：
  1. 正しいパスワードで LoginController::login を呼ぶ。
  2. PasswordVerifier の照合が呼ばれた回数を記録する（照合のテスト用の差し替え、または呼び出し記録）。
- 期待される結果：
  - status は 401 で、message は共通の認証失敗の文言である。
  - 照合（password_verify 相当）は行われない（呼び出し回数は 0）。
  - 失敗回数は変わらず、sessions に行は追加されない。

## IT-IN-LOGIN-006 停止期限切れで回数を数え直す

- 対応する設計：R-010、B-6、K-09、K-03
- 前提条件：利用者「Alice01」の失敗回数が 5 で、locked_until が現在時刻の 1 分前（直接設定）である。
- 操作手順：
  1. 誤ったパスワードで LoginController::login を 1 回呼ぶ。
  2. 利用者の失敗回数と locked_until を直接読む。
  3. 誤ったパスワードで LoginController::login をさらに 4 回呼ぶ。
- 期待される結果：
  - 1. は停止期限が過ぎているため照合が行われ、status は 401 である。失敗回数は 0 から数え直して 1 になる。
  - 2. の locked_until は、1 回目の失敗後は 15 分後の時刻ではなく、停止の条件を満たさない値になる（失敗回数が 5 に達していないため停止は設定されない）。
  - 3. の後の失敗回数は 5 となり、locked_until は 3. の 5 回目の失敗時刻の 15 分後になる。

## IT-IN-LOGIN-007 存在しない利用者 ID は数えず、記録もしない

- 対応する設計：R-003、B-3、Q-009
- 前提条件：利用者テーブルに「Ghost99」がない。LoginAttemptRepository の行数は 0 である。
- 操作手順：誤った利用者 ID「Ghost99」で、トークンを正しく設定して LoginController::login を 6 回呼ぶ。
- 期待される結果：
  - 各回の status は 401 で、message は存在する利用者の失敗と同じ文言である。
  - login_attempts（失敗の記録）に「Ghost99」の行は追加されない（行数は 0 のまま）。
  - 利用者テーブルに「Ghost99」の行は追加されない。

## IT-IN-LOGIN-008 ログイン中は 409

- 対応する設計：R-006、L-01 手順 1、S-08
- 前提条件：IT-IN-LOGIN-003 と同じ方法でログイン済みである（Cookie の値を保持する）。
- 操作手順：ログイン済みの Cookie を付けた状態で、利用者「Alice01」、正しいパスワードで LoginController::login を呼ぶ。
- 期待される結果：
  - status は 409 で、message は「すでにログインしています。ログアウトしてから、再度ログインしてください。」である。
  - sessions は 1 行のままで、既存のセッションは変更されない。
  - 利用者の失敗回数は変わらない（照合は行われない）。

## IT-IN-LOGIN-009 トークン不一致は 403

- 対応する設計：R-002、L-01 手順 2、K-101 案 A
- 前提条件：利用者「Alice01」が登録されている。ログインしていない。
- 操作手順：次の 3 通りで LoginController::login を呼ぶ。
  1. Cookie の値「tokenA」、ヘッダの値「tokenB」。
  2. Cookie がない、ヘッダの値「tokenB」。
  3. Cookie の値「tokenA」、ヘッダがない。
- 期待される結果：
  - 3 通りとも status は 403 である。
  - 照合（password_verify 相当）は行われず、失敗回数は変わらない。
  - sessions に行は追加されない。

## IT-IN-LOGIN-010 正しいトークンで成功

- 対応する設計：R-002、K-101 案 A、L-02
- 前提条件：利用者「Alice01」が登録されている。LoginController::prepare を呼び、Cookie と本文の loginToken を取得する。
- 操作手順：LoginController::login に、利用者 ID「Alice01」、正しいパスワード、Cookie の値、ヘッダの値（本文の loginToken）を渡して呼ぶ。
- 期待される結果：
  - status は 200 である。
  - Cookie の値と、ヘッダの値は同じ文字列として照合される（`hash_equals` による一致）。
  - sessions に 1 行追加される。

## IT-IN-LOGIN-011 入力の形式は 400、数えない

- 対応する設計：R-009、K-07、V-L01、V-L02、T-L06、L-01 手順 3、L-01 応答表
- 前提条件：利用者「Alice01」が登録されている。失敗回数は 0 である。トークンは正しく設定する。
- 操作手順：LoginController::login に、次の入力を 1 件ずつ渡す。
  1. 利用者 ID が空、パスワードが空。
  2. 利用者 ID に記号を含む「Ali-ce」。
  3. パスワードが 11 文字（「ExamplePas1」）。
  4. パスワードが 65 文字。
  5. パスワードが UTF-8 で 72 バイトを超える（日本語 25 文字で 75 バイト）。
- 期待される結果：
  - 1〜5 の各回の status は 400 である。
  - 5. の message は「パスワードの長さが上限を超えています。」である（T-L06）。1〜4 の message は形式違反の文言である。
  - 1〜5 のいずれも失敗回数は増えず、LoginAttemptRepository の行は追加されない。
  - 照合（password_verify 相当）は行われない。
  - 12 文字のパスワード（「ExamplePass1」）と 64 文字のパスワードは形式として受け付けられ、照合まで進む（400 にならない）。

## IT-IN-LOGIN-012 存在しない利用者でも照合相当の処理を行い、応答は同じ

- 対応する設計：R-003、B-4、K-04
- 前提条件：利用者テーブルに「Ghost99」がない。
- 操作手順：
  1. 存在しない利用者「Ghost99」で、正しい形式のパスワードを入力して LoginController::login を呼ぶ。
  2. 存在する利用者「Alice01」に誤ったパスワードで LoginController::login を呼ぶ。
  3. 両方の照合の呼び出し回数と、応答の status、message を比べる。
- 期待される結果：
  - 1. でも PasswordVerifier::verify が、利用者のハッシュ値の代わりに null を受け取って 1 回呼ばれる。null のときに DUMMY_HASH と照合することは、UT-LOGIN-008 で確認する。
  - 1. と 2. の status（401）と message は同じである。
  - 1. と 2. の応答の本文の形式は同じである（利用者の有無を区別できる項目がない）。

## IT-IN-LOGIN-013 prepare でトークンを発行し、Cookie と本文を返す

- 対応する設計：R-002、L-02、FB-09、T-L04
- 前提条件：Cookie がない。
- 操作手順：LoginController::prepare を呼ぶ。送信内容を記録する `$sender` を渡す。
- 期待される結果：
  - status は 200 である。
  - 本文の loginToken は 64 文字の英数字で、Cookie の値と一致する。
  - Set-Cookie の名前は `avocado_login_token`、属性は HttpOnly、Secure、SameSite=Lax、Path=/ を含み、expires を含まない。
  - 同じ呼び出しを 2 回行うと、2 回目の値は 1 回目と異なる。

## IT-IN-LOGIN-014 失敗・成功の記録はトランザクションで行う

- 対応する設計：K-05、L-01 手順 7・8、T-L09
- 前提条件：利用者「Alice01」が登録されている。
- 操作手順：
  1. 失敗の記録の途中（失敗回数の更新の後、停止の設定の前）で例外が起きるように、LoginAttemptRepository の更新を差し替える（テスト用の差し替え）。誤ったパスワードで LoginController::login を呼ぶ。
  2. 成功の記録の途中（sessions の挿入の後、利用者の失敗回数の初期化の前）で例外が起きるように差し替える。正しいパスワードで LoginController::login を呼ぶ。
  3. 利用者の失敗回数、locked_until、sessions の行数を直接読む。
- 期待される結果：
  - 1. の status は 500 で、message は T-L05 の文言である。失敗回数と locked_until は変更されていない（ロールバック）。
  - 2. の status は 500 である。sessions に行は追加されず、失敗回数は変わらない。
  - 成功の記録と失敗の記録は、途中で失敗した場合に一部だけ反映されない。

## IT-IN-LOGIN-015 ログアウトは当該ブラウザのみに影響

- 対応する設計：R-004、L-03
- 前提条件：利用者「Alice01」で 2 つのセッション A と B を作成する（IT-IN-LOGIN-003 と同じ方法を 2 回、Cookie の値は別々に保持する）。
- 操作手順：
  1. LoginController::logout に、セッション A の Cookie の値を渡して呼ぶ。
  2. LoginController::state に、セッション A と B の Cookie の値を渡して、それぞれ呼ぶ。
- 期待される結果：
  - 1. の status は 200 で、Set-Cookie で `avocado_session` の有効期限が過去の値に設定される（削除の指示）。
  - sessions から A の行が削除され、B の行は残る。
  - 2. で A の state は 401 を返し、B の state は 200 を返す。

## IT-IN-LOGIN-016 ログイン状態の確認

- 対応する設計：R-007、L-04
- 前提条件：利用者「Alice01」でログイン済みのセッションがある。
- 操作手順：
  1. LoginController::state に、ログイン済みの Cookie の値を渡して呼ぶ。
  2. Cookie がない状態で呼ぶ。
  3. 未知の Cookie の値（sessions にない値）で呼ぶ。
- 期待される結果：
  - 1. の status は 200 で、body は利用者 ID と csrf_token を含む。
  - 2. と 3. の status は 401 である。
  - 60 分の期限切れ（無操作による期限切れ）は、session 機能の機能内結合（IT-IN-SESSION-008）で確認するため、本テストでは扱わない。

## IT-IN-LOGIN-017 sessions.user_id の外部キー

- 対応する設計：Q-101、K-01
- 前提条件：users に id 999 の行がない。
- 操作手順：sessions に、存在しない user_id（999）を指定して行を挿入する。
- 期待される結果：
  - 挿入は失敗する（外部キー制約違反）。
  - sessions に行は追加されない。

## IT-IN-LOGIN-018 想定外の例外は 500 と定められた文言

- 対応する設計：T-L05、L-01 応答表（想定外）
- 前提条件：利用者テーブルへの読み取りが例外を投げるように差し替える（テスト用の差し替え）。
- 操作手順：LoginController::login に、利用者 ID「Alice01」、正しいパスワード、正しいトークンを渡して呼ぶ。
- 期待される結果：
  - status は 500 で、message は T-L05 で定めた文言「ログインできませんでした。時間をおいて再度お試しください。」である。
  - 例外の内容（クラス名、SQL、スタックトレース）は本文に含まれない。
  - sessions に行は追加されない。

---

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-30 | 初版作成（機能内結合（API）IT-IN-LOGIN-001〜018。テーブルと照合、認証、停止、トークン、入力の形式、prepare、トランザクション、ログアウト、状態確認、外部キー、500 応答） | kazuaki-ishihara |
| 2 | 2027-01-02 | IT-IN-LOGIN-012 の期待結果を修正（存在しない利用者の照合は、PasswordVerifier::verify が null を受け取って 1 回呼ばれることを確認する。DUMMY_HASH との照合は UT-LOGIN-008 で確認する） | kazuaki-ishihara |
