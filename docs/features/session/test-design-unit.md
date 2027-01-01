# テスト設計（単体）：セッション

概要は [test-design.md](test-design.md) を参照する。本書は、単体テスト UT-SESSION-001〜UT-SESSION-021 を記載する。

- 種類：単体テスト
- 配置：`tests/Unit/` 以下。クラス名は docs/project-structure.md に従う。
- DB と Cookie は使わない。SessionRepository、SessionCookie は差し替え（テストダブル）で置き換える。
- 時刻は固定した JstClock を使う（test-design.md 3.）。

## UT-SESSION-001 トークン ID の生成

- 対応する設計：F-02、R-001、A-1
- 前提条件：なし
- 操作手順：SessionToken::newSessionId() を 2 回呼ぶ。
- 期待される結果：
  - 各値は 64 文字の 16 進数字（小文字）である。
  - 2 つの値は異なる。

## UT-SESSION-002 ハッシュの計算

- 対応する設計：F-02、A-1、3.2
- 前提条件：なし
- 操作手順：
  1. SessionToken::hash("abc") を呼ぶ。
  2. SessionToken::hash("abc") をもう一度呼ぶ。
  3. hash("abd") を呼ぶ。
- 期待される結果：
  - 戻り値は SHA-256 の 16 進数 64 文字で、"abc" の SHA-256（ba7816bf…）と一致する。
  - 1 と 2 の値は一致する。
  - 3 の値は 1 と一致しない。

## UT-SESSION-003 Cookie の属性（設定）

- 対応する設計：F-01、2.、Q-101、A-3、R-003、G-02、T-07
- 前提条件：SessionCookie を、呼び出された引数を記録する送信処理を渡して生成する。
- 操作手順：SessionCookie::setValue("v") を呼ぶ。記録された送信処理の呼び出し（名前、値、オプション）を取得する。
- 期待される結果：
  - 名前は `avocado_session`、値は `v`。
  - 属性に Path=/、HttpOnly、Secure、SameSite=Lax を含む。
  - Expires と Max-Age を含まない（ブラウザを閉じても Cookie は残るが、期限は DB の last_operated_at で決まる）。

## UT-SESSION-004 CSRF トークンの生成

- 対応する設計：F-02、A-5
- 前提条件：なし
- 操作手順：SessionToken::newCsrfToken() を 2 回呼ぶ。
- 期待される結果：
  - 各値は 64 文字の 16 進数字である。
  - 2 つの値は異なる。

## UT-SESSION-005 Cookie の失効

- 対応する設計：F-01、2.、T-07
- 前提条件：SessionCookie を、呼び出された引数を記録する送信処理を渡して生成する。
- 操作手順：SessionCookie::expire() を呼ぶ。記録された送信処理の呼び出し（名前、値、オプション）を取得する。
- 期待される結果：
  - 値は空である。
  - 有効期限は Unix 時刻 1（過去）である。
  - UT-SESSION-003 と同じ Path、HttpOnly、Secure、SameSite を持つ。

## UT-SESSION-006 トークンの照合

- 対応する設計：F-02、K-01
- 前提条件：なし
- 操作手順：SessionToken::matches(...) を次の入力で呼ぶ。
  1. (`"abc"`, `"abc"`)
  2. (`"abd"`, `"abc"`)
  3. (`"ab"`, `"abc"`)（長さが異なる）
  4. (`null`, `"abc"`)
  5. (`""`, `"abc"`)
- 期待される結果：1 は true。2〜5 は false。

## UT-SESSION-007 ログイン中の再ログイン拒否

- 対応する設計：P-02（手順 1）、R-006、F-04、F-05
- 前提条件：Cookie に有効なセッション ID があり、SessionRepository の find が有効な行（last_operated_at が現在時刻の 1 分前）を返す。
- 操作手順：SessionService::create(2, 既存の Cookie 値) を呼ぶ。
- 期待される結果：
  - SessionAlreadyActiveException が投げられる（409 に対応する）。
  - insert と delete は呼ばれない。既存の行は変更されない。

## UT-SESSION-008 ログインでセッションを作成

- 対応する設計：P-02（手順 2〜6）、A-1、F-04、F-03
- 前提条件：Cookie がない。SessionRepository の insert は記録のみ行う。
- 操作手順：SessionService::create(2, null) を呼ぶ。
- 期待される結果：
  - 戻り値の cookieValue は 64 文字、csrfToken は 64 文字である。
  - insert は 1 回呼ばれ、session_hash に cookieValue の SHA-256（ハッシュ）が渡される。cookieValue そのものは渡されない。
  - insert の user_id は 2、csrf_token は戻り値の csrfToken と一致する。
  - created_at と last_operated_at は同じ値で、"YYYY-MM-DD HH:mm:ss" 形式である。

## UT-SESSION-009 CSRF 照合（一致）

- 対応する設計：P-03、R-002、F-04
- 前提条件：$session は csrfToken が `"c1"` の有効なセッションを表す。
- 操作手順：verifyCsrf($session, "c1") を呼ぶ。
- 期待される結果：true。

## UT-SESSION-010 CSRF 照合（不一致・欠落）

- 対応する設計：P-03、K-01、S-07、F-04
- 前提条件：$session は csrfToken が `"c1"` の有効なセッションを表す。
- 操作手順：次の入力で verifyCsrf を呼ぶ。
  1. ("c2")（不一致）
  2. (null)（ヘッダなし）
  3. ("c10")（長さが異なる）
- 期待される結果：3 つとも false。repository の touch、delete は呼ばれない。

## UT-SESSION-011 期限の境界（ちょうど 60 分は有効）

- 対応する設計：P-01（手順 3）、R-007、Q-006、S-05、F-04
- 前提条件：現在時刻は固定値 T。find が last_operated_at = T − 60 分の行を返す。
- 操作手順：current(有効な Cookie 値) を呼ぶ。
- 期待される結果：戻り値は null ではない。delete は呼ばれない。

## UT-SESSION-012 期限切れ（60 分を超える）

- 対応する設計：P-01（手順 3）、A-6、S-06、F-04
- 前提条件：現在時刻は固定値 T。find が last_operated_at = T − 60 分 1 秒の行を返す。
- 操作手順：current(Cookie 値) を呼ぶ。
- 期待される結果：戻り値は null。delete がハッシュ値を指定して 1 回呼ばれる。

## UT-SESSION-013 有効な確認で最終操作日時を更新

- 対応する設計：P-01（手順 4、5）、A-4、F-04
- 前提条件：現在時刻は固定値 T。find が last_operated_at = T − 10 分の行を返す。
- 操作手順：current(Cookie 値) を呼ぶ。
- 期待される結果：touch が 1 回呼ばれ、日時の引数は T（"YYYY-MM-DD HH:mm:ss"）である。

## UT-SESSION-014 確認の戻り値

- 対応する設計：P-01（手順 6）、T-04、F-04
- 前提条件：find が user_id = 2、csrf_token = `"c1"`、有効な最終操作日時の行を返す。
- 操作手順：current(Cookie 値) を呼ぶ。
- 期待される結果：戻り値は userId = 2、csrfToken = `"c1"` を持つ。

## UT-SESSION-015 日時の形式

- 対応する設計：A-7、T-05、F-07
- 前提条件：JstClock の現在時刻を固定値 2026-12-24 09:05:03（JST）にする。
- 操作手順：JstClock の日時文字列を取得する。
- 期待される結果：`2026-12-24 09:05:03` と一致する（日本時間、秒まで、区切りは半角スペース）。

## UT-SESSION-016 ログアウト（Cookie なし、または有効なセッション）

- 対応する設計：P-04、F-04、F-06
- 前提条件：
  - ケース 1：Cookie がない。
  - ケース 2：有効なセッションがあり、csrf_token は `"c1"` である。
- 操作手順：
  1. logout(null, null) を呼ぶ。
  2. logout(有効な Cookie 値, "c1") を呼ぶ。
- 期待される結果：
  - 1 は true を返し、delete は呼ばれない。
  - 2 は true を返し、delete がハッシュ値を指定して 1 回呼ばれる。他のセッションには触れない。

## UT-SESSION-017 ログアウト（CSRF 不一致）

- 対応する設計：P-04（K-02）、S-07、F-04
- 前提条件：有効なセッションがあり、csrf_token は `"c1"` である。
- 操作手順：logout(有効な Cookie 値, "c2") を呼ぶ。
- 期待される結果：false を返す。delete は呼ばれない。Cookie の失効も行わない（呼び出し側は 403 を返す）。

## UT-SESSION-018 状態の確認 API の応答

- 対応する設計：P-05、S-09、K-04、5.（応答）、F-06、F-09、T-01、T-06
- 前提条件：SessionService の current をテストダブルで置き換える。
- 操作手順：
  1. current が null を返す状態で SessionController::state(null) を呼ぶ。
  2. current が userId = 2、csrfToken = `"c1"` を返す状態で state(有効な Cookie 値) を呼ぶ。
- 期待される結果：
  1. 戻り値の配列の status は 401 であり、body は message が「ログインしてください。」の JSON 文字列である。
  2. 戻り値の配列の status は 200 であり、body は `{"userId":2,"csrfToken":"c1"}` の JSON 文字列である。CSRF 照合は行わない。

## UT-SESSION-019 ログアウト API の応答（成功）

- 対応する設計：P-04、S-07、F-06、F-09、T-06、T-07
- 前提条件：SessionService の logout と SessionCookie の送信処理をテストダブルで置き換える。logout は true を返す状態にする。
- 操作手順：SessionController::logout(有効な Cookie 値, "c1") を呼ぶ。
- 期待される結果：
  - 戻り値の配列の status は 200 であり、body は `{}` の JSON 文字列である（program-design 3.8 の仮案。未確定事項を参照）。
  - SessionCookie の失効（expire）が 1 回呼ばれる。

## UT-SESSION-020 ログアウト API の応答（CSRF 不一致）

- 対応する設計：P-04（K-02）、S-07、S-08、5.（応答）、F-06、F-09、T-06
- 前提条件：SessionService の logout をテストダブルで置き換える。logout は false を返す状態にする。
- 操作手順：SessionController::logout(有効な Cookie 値, "c2") を呼ぶ。
- 期待される結果：
  - 戻り値の配列の status は 403 であり、body は message が「操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。」の JSON 文字列である。
  - SessionCookie の失効（expire）は呼ばれない。

## UT-SESSION-021 ログアウト API の応答（予期しない例外）

- 対応する設計：P-04、F-06、F-09、T-06
- 前提条件：SessionService の logout をテストダブルで置き換える。logout は例外（RuntimeException）を投げる状態にする。
- 操作手順：SessionController::logout(有効な Cookie 値, "c1") を呼ぶ。
- 期待される結果：
  - 戻り値の配列の status は 500 であり、body は message が「操作を完了できませんでした。時間をおいて再度お試しください。」の JSON 文字列である（仮案。未確定事項を参照）。
  - SessionCookie の失効（expire）は呼ばれない。
  - 例外は呼び出し側へ伝播しない。

## テストケースとテストクラス・メソッドの対応

各テストケースが、テストコード（`tests/Unit/`）のどのクラスのどのメソッドで実装されているかを示す。テストメソッド名は、テストケース番号で始まる。

| テストケース | テストクラス（tests/Unit/） | テストメソッド |
|---|---|---|
| UT-SESSION-001 | SessionTokenTest | testUT101_トークンIDは64文字の16進数で毎回異なる |
| UT-SESSION-002 | SessionTokenTest | testUT102_ハッシュはSHA256の16進数で決定的に計算される |
| UT-SESSION-003 | SessionCookieTest | testUT103_Cookieの属性を設定する |
| UT-SESSION-004 | SessionTokenTest | testUT104_CSRFトークンは64文字の16進数で毎回異なる |
| UT-SESSION-005 | SessionCookieTest | testUT105_Cookieを失効させる |
| UT-SESSION-006 | SessionTokenTest | testUT106_照合は一致するときだけtrueになる |
| UT-SESSION-007 | SessionServiceTest | testUT107_ログイン中の再ログインを拒否する |
| UT-SESSION-008 | SessionServiceTest | testUT108_ログインでセッションを作成する |
| UT-SESSION-009 | SessionServiceTest | testUT109_CSRF照合が一致すると真を返す |
| UT-SESSION-010 | SessionServiceTest | testUT110_CSRF照合が不一致または欠落の場合は偽を返す |
| UT-SESSION-011 | SessionServiceTest | testUT111_期限ちょうど60分は有効と判定する |
| UT-SESSION-012 | SessionServiceTest | testUT112_期限切れのセッションは無効として削除する |
| UT-SESSION-013 | SessionServiceTest | testUT113_有効な確認で最終操作日時を更新する |
| UT-SESSION-014 | SessionServiceTest | testUT114_確認の戻り値は利用者IDとCSRFトークンを含む |
| UT-SESSION-015 | JstClockTest | testUT115_日本時間の固定時刻を保存形式でそのまま返す |
| UT-SESSION-016 | SessionServiceTest | testUT116_Cookieがないかまたは有効なセッションのログアウトは成功する |
| UT-SESSION-017 | SessionServiceTest | testUT117_CSRF不一致のログアウトは拒否し削除しない |
| UT-SESSION-018 | SessionControllerTest | testUT118_状態の確認の応答を返す |
| UT-SESSION-019 | SessionControllerTest | testUT119_ログアウトの成功は200を返しCookieを失効させる |
| UT-SESSION-020 | SessionControllerTest | testUT120_CSRF不一致のログアウトは403を返しCookieを失効させない |
| UT-SESSION-021 | SessionControllerTest | testUT121_ログアウトで予期しない例外が起きたら500を返す |

## 変更履歴

| 版 | 日付 | 変更内容 | 承認者 |
|---|---|---|---|
| 1 | 2026-12-24 | 初版作成（単体テスト UT-101〜UT-118） | kazuaki-ishihara |
| 2 | 2026-12-24 | UT-118 の期待される結果を、F-06 の戻り値（F-09 の render の配列の status と body）を確認する文言に変更し、対応に F-09、T-06 を追加（program-design 版 2 に合わせる） | kazuaki-ishihara |
| 3 | 2026-12-24 | テストケースとテストクラス・メソッドの対応表を追加（UT-101〜UT-118） | kazuaki-ishihara |
| 4 | 2026-12-24 | UT-103、UT-105 の確認方法を、CLI で Set-Cookie を取得できないため記録用の送信処理の呼び出しを確認する方法に変更し、対応に T-07 を追加（program-design 版 3 に合わせる）。期待される結果は変更なし | kazuaki-ishihara |
| 5 | 2026-12-25 | ログアウト API の応答の単体テストを追加（UT-119〜UT-121、SessionController::logout の成功、CSRF 不一致、予期しない例外）。UT-119 の成功時の本文 `{}`、UT-121 の 500 の文言は仮案（program-design 3.8 に合わせる）。見出しを UT-101〜UT-121 に更新 | kazuaki-ishihara |
| 6 | 2026-12-27 | 単体テストの番号を機能識別子付きの形式に変更（UT-101〜UT-121 → UT-SESSION-001〜UT-SESSION-021）。見出し、本文の参照、テストクラス対応表を更新。テストメソッド名は変更なし（テストコード工程で扱う） | kazuaki-ishihara |
| 7 | 2027-01-02 | 状態取得（state）の応答の本文の例を camelCase にする（`{"userId":2,"csrfToken":"c1"}`）。DB の列名（user_id、csrf_token）の記述は変更しない（detailed-design.md 版 2、program-design.md の T-09 の回答を反映） | kazuaki-ishihara |
