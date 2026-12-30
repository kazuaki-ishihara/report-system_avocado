# テスト設計（単体）：ログイン

概要は [test-design.md](test-design.md) を参照する。本書は、単体テスト UT-LOGIN-001〜UT-LOGIN-024 を記載する。

- 種類：単体テスト
- 配置：`tests/Unit/` 以下。クラス名は docs/project-structure.md に従う。
- DB と Cookie は使わない。PDO、UserRepository、LoginAttemptRepository、PasswordVerifier、SessionService、LoginTokenCookie の送信処理、LoginService、LoginController の依存先は差し替え（テストダブル）で置き換える。
- 時刻は固定した JstClock を使う（test-design.md 4.）。固定値は 2026-12-24 09:05:03（JST）とする。
- 実際の `password_hash` と `password_verify` は、PasswordVerifier のテスト（UT-LOGIN-007、UT-LOGIN-008）でのみ使う。
- 応答の状態コードと本文は、LoginController の戻り値（配列）で確認する。HTTP の送信は行わない。

## UT-LOGIN-001 入力の検証（空）

- 対応する設計：V-L01、V-L02、L-01 手順 3（空の場合は 400）、R-001
- 前提条件：なし
- 操作手順：LoginInputValidator::validate を次の入力で呼ぶ。
  1. (`""`, `"abcdefghijkl"`)（利用者 ID が空）
  2. (`"user01"`, `""`)（パスワードが空）
  3. (`null`, `"abcdefghijkl"`)（利用者 ID が文字列でない）
  4. (`"user01"`, なし)（パスワードの項目がない）
- 期待される結果：4 つとも `empty` を返す。

## UT-LOGIN-002 入力の検証（利用者 ID の形式）

- 対応する設計：K-06、V-L01、R-001
- 前提条件：パスワードは有効な値（`"abcdefghijkl"`）とする。
- 操作手順：LoginInputValidator::validate を次の利用者 ID で呼ぶ。
  1. `"Abc123"`（英大文字と小文字、数字）
  2. 英数字 64 文字（例：`str_repeat("a", 64)`）
  3. 英数字 1 文字（`"a"`）
  4. `"abc-def"`（記号を含む）
  5. 英数字 65 文字（例：`str_repeat("a", 65)`）
  6. `"日本語"`（英数字以外）
  7. `"ＡＢＣ"`（全角の英字）
- 期待される結果：1〜3 は null を返す（有効）。4〜7 は `format` を返す。

## UT-LOGIN-003 入力の検証（パスワードの文字数）

- 対応する設計：R-009、K-07、V-L02
- 前提条件：利用者 ID は有効な値（`"user01"`）とする。
- 操作手順：LoginInputValidator::validate を次のパスワードで呼ぶ。
  1. 英字 11 文字（`str_repeat("a", 11)`）
  2. 英字 12 文字（`str_repeat("a", 12)`）
  3. 英字 64 文字（`str_repeat("a", 64)`）
  4. 英字 65 文字（`str_repeat("a", 65)`）
- 期待される結果：1 は `format`、2 と 3 は null、4 は `format` を返す。

## UT-LOGIN-004 入力の検証（パスワードの上限：72 バイト）

- 対応する設計：T-L06（仮案）、K-07、L-01 手順 3
- 前提条件：利用者 ID は有効な値（`"user01"`）とする。
- 操作手順：LoginInputValidator::validate を次のパスワードで呼ぶ。
  1. 全角の文字 25 文字（UTF-8 で 75 バイト、文字数は 25。`str_repeat("あ", 25)`）
  2. 全角の文字 24 文字（UTF-8 で 72 バイト。`str_repeat("あ", 24)`）
- 期待される結果：1 は `password_too_long` を返す。2 は null を返す（文字数は 12〜64 の範囲内で、72 バイト以内）。

## UT-LOGIN-005 入力の検証（パスワードの文字種）

- 対応する設計：R-009、K-07
- 前提条件：利用者 ID は有効な値（`"user01"`）とする。
- 操作手順：LoginInputValidator::validate を次のパスワードで呼ぶ。
  1. 英字だけの 12 文字（`"abcdefghijkl"`）
  2. 数字だけの 12 文字（`"123456789012"`）
  3. 記号と空白を含む 12 文字（`"! @#$ %^&*()"`）
  4. 日本語を含む 12 文字（`"パスワードあいうえおかきく"`、12 文字）
  5. 利用者 ID と同じ文字列（`"user01user01"`）
- 期待される結果：5 つとも null を返す（文字種の組み合わせは制限せず、禁止するパスワードの検査はログイン時に行わない。基本設計 4.4）。

## UT-LOGIN-006 入力の検証の順序と、応答の状態コード

- 対応する設計：L-01 手順 3、5. 応答（400、401）、V-L01、V-L02、T-L06、Q-008
- 前提条件：
  - LoginController を、LoginInputValidator、LoginService、LoginTokenCookie、SessionService、SessionCookie の差し替えで生成する。
  - トークンの照合（手順 2）は成功する値とし、セッションは無い（SessionService::current は null を返す）。
- 操作手順：LoginController::login を次の本文で呼ぶ。
  1. 利用者 ID が空、パスワードが 72 バイトを超える（`["loginId" => "", "password" => str_repeat("あ", 25)]`）
  2. 利用者 ID が形式違反（`["loginId" => "user-01", "password" => "abcdefghijkl"]`）
  3. パスワードが 11 文字（`["loginId" => "user01", "password" => "abcdefghijk"]`）
  4. パスワードが 72 バイトを超える（`["loginId" => "user01", "password" => str_repeat("あ", 25)]`）
- 期待される結果：
  - 1 は 400 で、本文は `{"message": "利用者 ID とパスワードを入力してください。"}`（空が優先）。
  - 2、3 は 400 で、本文は `{"message": "利用者 ID またはパスワードが正しくありません。しばらくしてから、もう一度お試しください。"}`。LoginService::login は呼ばれない。
  - 4 は 400 で、本文は `{"message": "パスワードの長さが上限を超えています。"}`。LoginService::login は呼ばれない。
- 注記：形式違反（2、3）の状態コードは 400 とする（詳細設計 L-01 手順 3、5. 応答表、プログラム設計バックエンド 3.1 に合わせる）。

## UT-LOGIN-007 パスワードの照合

- 対応する設計：K-02、L-01 手順 6、FB-06
- 前提条件：ハッシュ値 `password_hash("correct-password-12", PASSWORD_DEFAULT)` を用意する。
- 操作手順：PasswordVerifier::verify を次の入力で呼ぶ。
  1. (ハッシュ値, `"correct-password-12"`)
  2. (ハッシュ値, `"wrong-password-123"`)
- 期待される結果：1 は true、2 は false。

## UT-LOGIN-008 利用者が存在しない場合のダミーの照合

- 対応する設計：K-04、B-4、L-01 手順 6、FB-06
- 前提条件：なし
- 操作手順：
  1. PasswordVerifier::DUMMY_HASH が、`password_get_info` で bcrypt（`$2y$`）と判定されることを確かめる。
  2. PasswordVerifier::verify(null, `"abcdefghijkl"`) を呼ぶ。
  3. PasswordVerifier::verify(null, `""`) を呼ぶ。
- 期待される結果：1 は bcrypt と判定される。2、3 は false を返す（ハッシュ値がない場合でも、例外を投げず、照合を行ったうえで不一致とする）。

## UT-LOGIN-009 ログイン用トークンの発行と読み取り

- 対応する設計：R-002、K-101、T-L03、FB-07、L-02 手順 2〜3
- 前提条件：LoginTokenCookie を、呼び出された引数を記録する送信処理（sender）を渡して生成する。
- 操作手順：
  1. LoginTokenCookie::issue() を呼ぶ。
  2. readValue に、`"avocado_login_token=<1 の値>; other=x"` を渡す。
  3. readValue に、`"other=x"` を渡す。
- 期待される結果：
  - 1 の戻り値は 64 文字の 16 進数字（小文字）である。送信処理は名前 `avocado_login_token`、値を 1 の戻り値として 1 回呼ばれる。
  - 2 は 1 の戻り値と一致する値を返す。
  - 3 は null を返す。

## UT-LOGIN-010 トークンの照合

- 対応する設計：R-002、K-101、L-01 手順 2、FB-07
- 前提条件：なし
- 操作手順：LoginTokenCookie::matches を次の入力で呼ぶ。
  1. (`"abc"`, `"abc"`)
  2. (`"abd"`, `"abc"`)
  3. (`"ab"`, `"abc"`)（長さが異なる）
  4. (`null`, `"abc"`)（Cookie がない）
  5. (`"abc"`, `null`)（ヘッダーがない）
  6. (`""`, `""`)（両方が空）
- 期待される結果：1 は true。2〜6 は false。

## UT-LOGIN-011 Cookie の属性（発行、失効）

- 対応する設計：K-10、K-101、FB-07
- 前提条件：LoginTokenCookie を、呼び出された引数を記録する送信処理を渡して生成する。
- 操作手順：
  1. issue() を呼ぶ。
  2. 別の LoginTokenCookie で expire() を呼ぶ。
  3. それぞれ、記録された送信処理の呼び出し（名前、値、オプション）を取得する。
- 期待される結果：
  - 1 は、属性に Path=/、HttpOnly、Secure、SameSite=Lax を含み、Expires と Max-Age を含まない。
  - 2 は、値が空で、有効期限が過去（Unix 時刻 1）であり、1 と同じ属性を持つ。

## UT-LOGIN-012 停止中の利用者は、パスワードを照合しない

- 対応する設計：R-010、L-01 手順 4、K-102（案 B）、B-4
- 前提条件：
  - LoginAttemptRepository の find が、`failed_count = 5`、`locked_until = 2026-12-24 09:10:00`（現在より後）の行を返す。
  - PasswordVerifier の verify は、呼ばれたことを記録する。
- 操作手順：LoginService::login("user01", "correct-password-12", null) を呼ぶ。
- 期待される結果：
  - 戻り値は `['status' => 'failed']`。
  - PasswordVerifier::verify は呼ばれない。UserRepository::findByLoginId は呼ばれない。
  - LoginAttemptRepository::save と reset は呼ばれない（失敗回数を増やさない）。

## UT-LOGIN-013 停止期限を過ぎた後の失敗は、回数を 0 から数え直す

- 対応する設計：R-010、B-6、K-09、L-01 手順 7
- 前提条件：
  - find が `failed_count = 4`、`locked_until = 2026-12-24 09:00:00`（現在より前）の行を返す。
  - UserRepository が id = 2 の利用者を返し、PasswordVerifier::verify は false を返す。
  - トランザクションは、PDO の double で beginTransaction、commit を記録する。
- 操作手順：LoginService::login("user01", "wrong-password-123", null) を呼ぶ。
- 期待される結果：
  - 戻り値は `['status' => 'failed']`。
  - LoginAttemptRepository::save が (`user01`, 1, null) で 1 回呼ばれる（0 から数え直して 1 回目の失敗。停止は設定しない）。
  - beginTransaction と commit が 1 回ずつ呼ばれる。

## UT-LOGIN-014 5 回目の失敗で 15 分停止する

- 対応する設計：R-010、K-03、T-L08、L-01 手順 7、FB-02
- 前提条件：
  - find が `failed_count = 4`、`locked_until = null` の行を返す。
  - UserRepository が id = 2 の利用者を返し、PasswordVerifier::verify は false を返す。
  - JstClock の現在時刻は 2026-12-24 09:05:03。
- 操作手順：LoginService::login("user01", "wrong-password-123", null) を呼ぶ。
- 期待される結果：
  - 戻り値は `['status' => 'failed']`。
  - LoginAttemptRepository::save が (`user01`, 5, `2026-12-24 09:20:03`) で 1 回呼ばれる（現在時刻の 15 分後）。
  - 日時の形式は「YYYY-MM-DD HH:mm:ss」である。

## UT-LOGIN-015 4 回目までの失敗では停止しない

- 対応する設計：R-010、K-03、T-L08、FB-02
- 前提条件：
  - find が `failed_count = 3`、`locked_until = null` の行を返す。
  - UserRepository が id = 2 の利用者を返し、PasswordVerifier::verify は false を返す。
- 操作手順：LoginService::login("user01", "wrong-password-123", null) を呼ぶ。
- 期待される結果：LoginAttemptRepository::save が (`user01`, 4, null) で 1 回呼ばれる。locked_until は設定されない。
- 注記：定数の確認として、LoginService::MAX_FAILURES が 5、LOCK_MINUTES が 15 であることを確かめる（T-L08）。

## UT-LOGIN-016 成功時は失敗の記録を戻し、セッションを作る

- 対応する設計：R-001、R-002、R-010、L-01 手順 8、T-L02、T-L03、FB-02
- 前提条件：
  - find が `failed_count = 3`、`locked_until = null` の行を返す。
  - UserRepository が id = 2 の利用者を返し、PasswordVerifier::verify は true を返す。
  - SessionService::create(2, null) は `['cookieValue' => <64 文字>, 'csrfToken' => <64 文字>]` を返す double とする（csrfToken は SessionToken::newCsrfToken() の値。T-L03）。
- 操作手順：LoginService::login("user01", "correct-password-12", null) を呼ぶ。
- 期待される結果：
  - 戻り値は `['status' => 'success', 'userId' => 2, 'csrfToken' => <create の csrfToken>, 'cookieValue' => <create の cookieValue>]`。
  - LoginAttemptRepository::reset("user01") が 1 回呼ばれる。save は呼ばれない。
  - SessionService::create が (2, null) で 1 回呼ばれる。
  - beginTransaction と commit が 1 回ずつ呼ばれ、rollBack は呼ばれない。

## UT-LOGIN-017 存在しない利用者 ID は数えず、記録もしない

- 対応する設計：R-003、Q-009、R-010、B-3、L-01 手順 7
- 前提条件：
  - UserRepository::findByLoginId("ghost") は null を返す。
  - LoginAttemptRepository::find("ghost") は null を返す。
  - PasswordVerifier::verify は false を返す。
- 操作手順：LoginService::login("ghost", "wrong-password-123", null) を呼ぶ。
- 期待される結果：
  - 戻り値は `['status' => 'failed']`。
  - LoginAttemptRepository::save と reset は呼ばれない（行を作らない、回数を数えない）。
  - トランザクションは開始され、コミットされる（失敗の処理の手順 2 で終了する）。

## UT-LOGIN-018 存在しない利用者 ID も、同じ形の応答と照合の処理を行う

- 対応する設計：R-003、B-4、K-04、L-01 手順 6
- 前提条件：
  - UserRepository::findByLoginId("ghost") は null を返す。
  - LoginAttemptRepository::find("ghost") は null を返す。
  - PasswordVerifier の verify は、引数を記録する double とする。
- 操作手順：
  1. LoginService::login("ghost", "wrong-password-123", null) を呼ぶ。
  2. 利用者が存在し、パスワードが違う場合（UserRepository が id = 2 を返し、verify は false を返す）として LoginService::login("user01", "wrong-password-123", null) を呼ぶ。
- 期待される結果：
  - 1 で verify は (null, `"wrong-password-123"`) で 1 回呼ばれる（ダミーの照合）。
  - 1 と 2 の戻り値は、どちらも `['status' => 'failed']` で、同じ形である。

## UT-LOGIN-019 セッションの作成に失敗したときは、ロールバックする

- 対応する設計：K-05、T-L09、FB-02（成功の処理）
- 前提条件：
  - find は `failed_count = 0`、`locked_until = null` の行を返す。
  - UserRepository が id = 2 の利用者を返し、PasswordVerifier::verify は true を返す。
  - SessionService::create が例外（SessionAlreadyActiveException）を投げる double とする。
  - PDO の double で beginTransaction、commit、rollBack を記録する。
- 操作手順：LoginService::login("user01", "correct-password-12", "<既存のセッション Cookie の値>") を呼ぶ。
- 期待される結果：
  - SessionAlreadyActiveException が呼び出し元へ投げられる（握りつぶさない）。
  - rollBack が 1 回呼ばれ、commit は呼ばれない。
- 注記：本テストは、基本設計 4.2 と詳細設計 L-01 手順 8 のトランザクションの範囲を確認する。対応する設計項目は、詳細設計の K-05（試行の記録をトランザクションで行う）とプログラム設計の T-L09（LoginService の PDO トランザクション）である。

## UT-LOGIN-020 ログイン中は、ログインを拒否する

- 対応する設計：R-006、R-007、L-01 手順 1、S-08、FB-01
- 前提条件：
  - LoginController を差し替えで生成する。
  - SessionService::current は有効なセッション（userId = 3、csrfToken = `"c1"`）を返す。
- 操作手順：LoginController::login(有効な本文, "<セッション Cookie の値>", "<ログイン用トークン>", "<ログイン用トークン>") を呼ぶ。
- 期待される結果：
  - 状態コードは 409。本文は `{"message": "すでにログインしています。ログアウトしてから、再度ログインしてください。"}`。
  - LoginTokenCookie::matches、LoginInputValidator::validate、LoginService::login は呼ばれない。

## UT-LOGIN-021 トークンが一致しない場合は、ログインを拒否する

- 対応する設計：R-002、R-003、K-101、L-01 手順 2、Q-008、FB-01
- 前提条件：
  - SessionService::current は null を返す（ログイン中ではない）。
  - LoginTokenCookie::matches は、引数に応じた結果を返す（引数が一致する場合のみ true）。
- 操作手順：LoginController::login(有効な本文, null, "abc", "abd") を呼ぶ。次に、LoginController::login(有効な本文, null, "abc", null) を呼ぶ。
- 期待される結果：2 回とも、状態コードは 403。本文は共通の文言（`{"message": "利用者 ID またはパスワードが正しくありません。しばらくしてから、もう一度お試しください。"}`）。LoginInputValidator::validate と LoginService::login は呼ばれない。

## UT-LOGIN-022 ログイン画面の準備（ログイン中）

- 対応する設計：L-02 手順 1、T-L04、Q-102、FB-01
- 前提条件：SessionService::current は有効なセッションを返す。LoginTokenCookie::issue は呼ばれたことを記録する double とする。
- 操作手順：LoginController::prepare("<セッション Cookie の値>") を呼ぶ。
- 期待される結果：
  - 状態コードは 200。本文は `{"loggedIn": true}`（トークンを含まない）。
  - LoginTokenCookie::issue は呼ばれない。Cookie は設定されない。

## UT-LOGIN-023 ログイン画面の準備（未ログイン）で、トークンを発行する

- 対応する設計：L-02 手順 2〜3、K-101、B-9、T-L04、FB-01、FB-07
- 前提条件：
  - SessionService::current は null を返す。
  - LoginTokenCookie::issue は、呼ばれるたびに異なる値（例：`"t1"`、`"t2"`）を返す double とする。
- 操作手順：
  1. LoginController::prepare(null) を呼ぶ。
  2. もう一度 LoginController::prepare(null) を呼ぶ。
- 期待される結果：
  - 1 の状態コードは 200。本文は `{"loggedIn": false, "loginToken": "t1"}`。issue が 1 回呼ばれる。
  - 2 の本文は `{"loggedIn": false, "loginToken": "t2"}`（トークンは画面を開くたびに作り直す。T-L04）。
  - 戻り値のトークンは、Cookie の設定（issue の戻り値）と一致する。

## UT-LOGIN-024 予期しない例外は、500 と共通の文言で返す

- 対応する設計：T-L05、L-01 手順 8 の失敗（例外）、FB-01
- 前提条件：
  - SessionService::current は null を返す。LoginTokenCookie::matches は true を返す。
  - LoginInputValidator::validate は null を返す（形式は正しい）。
  - LoginService::login は RuntimeException（内容は `"db down"`）を投げる double とする。
  - 記録先は error_log とする。テストでは error_log の出力先を一時ファイルに向け、テストの後に元へ戻す（tests/Integration/RoutingDispatchTest.php と同じ方法）。LoginController のコンストラクタには記録先の引数を設けない。
- 操作手順：LoginController::login(有効な本文, null, "abc", "abc") を呼ぶ。
- 期待される結果：
  - 状態コードは 500。本文は `{"message": "ログインできませんでした。時間をおいて再度お試しください。"}`。
  - 本文に `"db down"` を含まない（例外の内容は利用者に返さない）。
  - error_log の出力先（一時ファイル）に、例外の内容 `"db down"` を含む記録がちょうど 1 件ある。

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-30 | 初版作成（単体テスト UT-LOGIN-001〜024。入力の検証（FB-03）、パスワードとトークンの処理（FB-06、FB-07）、ログインの処理（FB-02）、コントローラ（FB-01）の応答。UT-LOGIN-019 は K-05、T-L09 に対応付け（仮）。L-01 手順 3 の形式違反は 401 とする（確認待ち）） | kazuaki-ishihara |
| 2 | 2026-12-30 | UT-LOGIN-006 の形式違反（2、3）の状態コードを 401 から 400 に変更（詳細設計 L-01 手順 3、応答表、プログラム設計バックエンド 3.1 に合わせた）。注記を更新 | kazuaki-ishihara |
| 3 | 2026-12-31 | UT-LOGIN-019 の注記を修正。「3. の確認事項に記載」の参照先が存在しないため削除し、対応する設計項目（K-05、T-L09）を明記した。対応付けは既存の設計項目に基づくため（仮）を外した | kazuaki-ishihara |
| 4 | 2026-12-31 | UT-LOGIN-024 の記録の方法を修正。引数を記録する double を、error_log の出力先を一時ファイルに向ける方法に変更（tests/Integration/RoutingDispatchTest.php と同じ方法。LoginController のコンストラクタは変えない） | kazuaki-ishihara |
