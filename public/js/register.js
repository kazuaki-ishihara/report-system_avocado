/*
  ファイル: public/js/register.js
  番号: F-15（製品コードの1ファイル。プログラム設計の番号）
  対応する画面: SC-01 レポート登録画面（public/index.html）
    - index.html の末尾で読み込まれ、この画面の「登録」ボタンの動きを担当する。
    - SC-02（一覧画面、public/reports.html）の動きは F-16（js/list.js）が担当する。
  対応する設計:
    - プログラム設計: docs/features/report-register/program-design-frontend.md 3.15（F-15）
    - 詳細設計: docs/features/report-register/detailed-design.md
        2.2 入力の検証（V-01〜V-03。検証の仕様そのものは PHP 側）
        2.3 成功時の遷移（SC-02 へ移り「レポートを登録しました。」を表示）
        K-04 成功の文言、K-10 失敗の文言
    - 画面デザイン: .claude/rules/ui-design.md（二重送信の防止、誤りの表示位置など）
  依存先:
    - public/js/api.js（F-14）: window.ReportApi.register(fields) で登録の要求を送る。
      戻り値は Promise で、{ status, data } の形。
    - public/index.html の要素 id（report-form、submit-button、form-message、
      name / projectName / workStatus / issue、error-<項目名>）。
  主な決まり:
    - 入力の検証はサーバー（PHP）が行う。この画面は 422 の応答に含まれる
      誤り（data.errors）を、項目ごとに表示するだけである。
    - 表示する文字列は textContent で設定する（HTML として解釈させない。詳細設計 3.2）。
    - 登録の途中で入力値は消さない。誤りがあっても入力し直さずに済むようにする。
*/
(function () {
  'use strict';

  // ---- 定数 ----

  // 成功後に SC-02 へ渡す文言の保存先（sessionStorage のキー）。
  // SC-02 が表示したら消す。G-02 の仮案（program-design.md 参照）。
  var FLASH_KEY = 'reportRegisterFlash';

  // 登録成功時の文言（K-04）
  var SUCCESS_MESSAGE = 'レポートを登録しました。';

  // 保存に失敗したときの文言（K-10）。通信失敗や 500 のときに使う。
  var SAVE_FAILED_MESSAGE = '登録できませんでした。時間をおいて再度お試しください。';

  // 成功後に移動する先（SC-02 の画面ファイル。G-01）
  var LIST_PAGE = 'reports.html';

  // 登録する4項目の名前。
  // index.html の入力欄の id と name、API に送るキー、詳細設計 2.1 の項目名と一致させる。
  var FIELD_NAMES = ['name', 'projectName', 'workStatus', 'issue'];

  // ---- 画面の要素 ----

  // 入力フォーム（「登録」の submit を受け取る）
  var form = document.getElementById('report-form');

  // 「登録」ボタン（送信中は無効にする）
  var submitButton = document.getElementById('submit-button');

  // 画面全体の誤り・失敗を表示する場所（項目と結びつかないメッセージ用）
  var formMessage = document.getElementById('form-message');

  // ---- 補助関数 ----

  // 項目名に対応する入力欄を返す。
  // 入力欄の id は項目名と同じ（例: name、workStatus）。
  function inputOf(name) {
    return document.getElementById(name);
  }

  // 項目名に対応する誤りの表示場所を返す。
  // 誤りは入力欄の直下の <p id="error-<項目名>"> に出す（ui-design.md、G-03）。
  function errorOf(name) {
    return document.getElementById('error-' + name);
  }

  // 画面全体のメッセージを表示する（保存失敗など。K-10）。
  function showFormMessage(text) {
    formMessage.textContent = text;
    formMessage.hidden = false;
  }

  // 画面全体のメッセージを消す。
  function hideFormMessage() {
    formMessage.textContent = '';
    formMessage.hidden = true;
  }

  // 前回の誤りの表示を消す。
  // 入力欄の aria-invalid は false に戻す（style.css が true のときだけ枠を赤くする）。
  function clearFieldErrors() {
    FIELD_NAMES.forEach(function (name) {
      var input = inputOf(name);
      var error = errorOf(name);
      if (input) {
        input.setAttribute('aria-invalid', 'false');
      }
      if (error) {
        error.textContent = '';
      }
    });
  }

  // 422 の応答に含まれる誤り（errors: 項目名 → メッセージ）を、項目ごとに表示する。
  // 誤りのある項目の入力欄に aria-invalid="true" を付ける。
  // 入力済みの値は変えない（詳細設計 2.2）。
  // 戻り値: 表示できた項目の数（0 のときは、項目と結びつかない誤りだった）。
  function showFieldErrors(errors) {
    var shown = 0;
    FIELD_NAMES.forEach(function (name) {
      var message = errors[name];
      // 文字列のメッセージがない項目は、誤りなしとして扱う。
      if (typeof message !== 'string' || message === '') {
        return;
      }
      var input = inputOf(name);
      var error = errorOf(name);
      if (error) {
        error.textContent = message;
      }
      if (input) {
        input.setAttribute('aria-invalid', 'true');
      }
      shown += 1;
    });
    return shown;
  }

  // 送信中かどうかで「登録」ボタンを有効・無効にする。
  // 送信中は無効にして、二重送信を防ぐ（ui-design.md）。
  function setSending(sending) {
    submitButton.disabled = sending;
  }

  // ---- 「登録」の操作 ----

  // フォームの submit（「登録」ボタンを押したとき）を受け取る。
  // 4項目を ReportApi.register に渡し、応答の status で画面の動きを変える。
  //   201: 成功。SC-02 へ移動する（詳細設計 2.3）。
  //   422: 入力の誤り。項目ごとに表示し、同じ画面にとどまる（詳細設計 2.2）。
  //   それ以外（500、通信失敗の 0 など）: 保存失敗として全体のメッセージを出す（K-10）。
  function onSubmit(event) {
    // ブラウザの標準の送信（ページの再読み込み）を止め、この関数で処理する。
    event.preventDefault();

    // 前回の表示を消し、送信中の状態にする。
    clearFieldErrors();
    hideFormMessage();
    setSending(true);

    // 4項目の入力値を集める。キーは API のキーと同じ（詳細設計 2.1）。
    var fields = {};
    FIELD_NAMES.forEach(function (name) {
      var input = inputOf(name);
      fields[name] = input ? input.value : '';
    });

    // ReportApi.register は必ず解決される Promise を返す（通信失敗も status 0 で返る）。
    // そのため、ここでは result.status だけを見ればよい。
    window.ReportApi.register(fields).then(function (result) {
      // ---- 成功（201） ----
      if (result.status === 201) {
        // 成功の文言を SC-02 へ一度だけ渡す（G-02）。
        // sessionStorage はこのタブ内だけで有効な保存領域。SC-02 が表示して消す。
        try {
          sessionStorage.setItem(FLASH_KEY, SUCCESS_MESSAGE);
        } catch (e) {
          // 保存できなくても、登録は済んでいる。一覧へ移動だけは行う。
        }
        // 一覧へ移動する。ページが変わるまでボタンは無効のままにし、二重送信を防ぐ。
        window.location.href = LIST_PAGE;
        return;
      }

      // ---- 入力の誤り（422） ----
      if (result.status === 422) {
        // 応答の data.errors を取り出す。形が想定外なら空として扱う。
        var errors = result.data && result.data.errors ? result.data.errors : {};
        var shown = showFieldErrors(errors);
        if (shown > 0) {
          // 最初に誤りがあった項目へフォーカスを移す。
          // キーボードや支援技術の利用者が、誤りに気づけるようにするため（ui-design.md）。
          var firstName = FIELD_NAMES.filter(function (name) {
            return inputOf(name) && inputOf(name).getAttribute('aria-invalid') === 'true';
          })[0];
          inputOf(firstName).focus();
        } else {
          // 誤りが項目と結びつかない 422 は、保存の問題として扱い、全体のメッセージを出す。
          showFormMessage(SAVE_FAILED_MESSAGE);
        }
        setSending(false);
        return;
      }

      // ---- 保存失敗（500）、通信失敗（0）、その他 ----
      // 利用者には内部の情報を見せず、K-10 の文言だけを出す（ui-design.md）。
      showFormMessage(SAVE_FAILED_MESSAGE);
      setSending(false);
    });
  }

  // 「登録」の submit に onSubmit を結びつける。
  form.addEventListener('submit', onSubmit);
})();
