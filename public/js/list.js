/*
 * list.js（F-16）
 *
 * 役割：SC-02（一覧画面 public/reports.html）の動きを担当する。
 *   - URL の ?page= から表示するページ番号を決める（省略・不正な値は 1 ページ目。仮案、詳細設計 P-02、K-08）。
 *   - window.ReportApi.list(page) で一覧を取得し、表（5 列）に表示する（詳細設計 3.1）。
 *   - 0 件のときは表の代わりに 0 件の文言を出す（K-09）。
 *   - 取得に失敗したときは表を出さず、失敗の文言を出す（K-10）。
 *   - 「前へ」「次へ」と「2 / 5」の形式のページ表示を出す（K-08）。
 *   - 登録直後は、SC-01 が sessionStorage に入れた成功の文言を 1 回だけ表示する（G-02）。
 *
 * 前提とする設計：
 *   - プログラム設計 program-design-frontend.md 3.16（F-16）
 *   - 詳細設計 detailed-design.md の P-02、3.1（SC-02 の表示）、K-08、K-09、K-10、G-02
 *
 * 依存：
 *   - js/api.js（F-14）の window.ReportApi.list(page)。戻り値は { status, data }。
 *   - reports.html（F-12）の要素 id（下の「画面の要素」を参照）。
 *   - css/style.css（F-13）。文字は textContent で入れる（HTML として解釈しない）。
 *
 * 画面の要素 id（reports.html（F-12）で、この id を付けること）：
 *   - flash-message : 登録直後の成功の文言（G-02）
 *   - list-error    : 取得失敗の文言（K-10）
 *   - list-empty    : 0 件の文言（K-09）
 *   - report-table  : 一覧の表（table）
 *   - report-rows   : 表の本体（tbody）
 *   - prev-button   : 「前へ」
 *   - next-button   : 「次へ」
 *   - page-status   : 「2 / 5」の表示
 */
(function () {
  'use strict';

  // 登録直後の成功の文言を入れておく sessionStorage のキー（register.js と一致させる。G-02）
  var FLASH_KEY = 'reportRegisterFlash';

  // 一覧の取得失敗の文言（K-10）
  var LIST_FAILED_MESSAGE = '一覧を表示できませんでした。時間をおいて再度お試しください。';

  // 0 件の文言（K-09）
  var EMPTY_MESSAGE = '登録されたレポートはありません。';

  // このページの URL（ページ送りの移動先に使う）
  var LIST_PAGE = 'reports.html';

  // ---- 画面の要素 ----

  var flashMessage = document.getElementById('flash-message');
  var listError = document.getElementById('list-error');
  var listEmpty = document.getElementById('list-empty');
  var reportTable = document.getElementById('report-table');
  var reportRows = document.getElementById('report-rows');
  var prevButton = document.getElementById('prev-button');
  var nextButton = document.getElementById('next-button');
  var pageStatus = document.getElementById('page-status');

  // ---- 補助関数 ----

  // URL の ?page= を読む。
  // 省略・数値でない・1 未満は 1 ページ目として扱う（仮案、P-02、K-08）。
  // 注意：Number(null) と Number('') は 0 になるため、そのままでは 1 未満として扱われる。
  // raw === null の判定は、省略（?page= がない）を分かりやすく示すためにも残している。
  function pageFromUrl() {
    // URLSearchParams.get は、?page= がなければ null を返す。
    var raw = new URLSearchParams(window.location.search).get('page');
    var n = Number(raw);
    // 小数（2.5）や負の数（-1）は整数でないか 1 未満なので、1 ページ目になる。
    if (raw === null || !Number.isInteger(n) || n < 1) {
      return 1;
    }
    return n;
  }

  // 1 行分の表（tr）を作る。列の順は 登録日時、氏名、案件名、現場作業状況、問題や困りごと（3.1）。
  // 値は textContent で入れるので、入力された文字は HTML として解釈されない。
  function createRow(item) {
    var tr = document.createElement('tr');
    var values = [item.registeredAt, item.name, item.projectName, item.workStatus, item.issue];
    for (var i = 0; i < values.length; i++) {
      var td = document.createElement('td');
      td.textContent = values[i];
      tr.appendChild(td);
    }
    return tr;
  }

  // 表の中身を、取得した件数分だけ作り直す。
  function renderRows(items) {
    reportRows.textContent = '';
    for (var i = 0; i < items.length; i++) {
      reportRows.appendChild(createRow(items[i]));
    }
  }

  // 登録直後の成功の文言を 1 回だけ表示する（G-02）。
  // 表示したら sessionStorage から消し、再読み込みでは出さない。
  // sessionStorage が使えない場合は、表示せずに一覧だけを出す。
  function showFlashOnce() {
    try {
      var text = window.sessionStorage.getItem(FLASH_KEY);
      if (text === null) {
        return;
      }
      window.sessionStorage.removeItem(FLASH_KEY);
      flashMessage.textContent = text;
      flashMessage.hidden = false;
    } catch (e) {
      // 表示できなくても一覧は表示する。例外の内容は利用者に出さない。
    }
  }

  // 取得に失敗したときの表示。表は出さず、失敗の文言だけを出す（K-10）。
  function showFailure() {
    listError.textContent = LIST_FAILED_MESSAGE;
    listError.hidden = false;
    listEmpty.hidden = true;
    reportTable.hidden = true;
    prevButton.hidden = true;
    nextButton.hidden = true;
    pageStatus.textContent = '';
  }

  // 0 件のときの表示。表の代わりに 0 件の文言を出す（K-09）。
  function showEmpty() {
    listEmpty.textContent = EMPTY_MESSAGE;
    listEmpty.hidden = false;
    reportTable.hidden = true;
    prevButton.hidden = true;
    nextButton.hidden = true;
    pageStatus.textContent = '';
  }

  // 1 件以上のときの表示。表とページ送りを出す（3.1、K-08）。
  // 先頭のページでは「前へ」、末尾のページでは「次へ」を隠す（ui-design.md）。
  function showRows(data) {
    listError.hidden = true;
    listEmpty.hidden = true;
    reportTable.hidden = false;

    renderRows(data.items);

    // 表示するページ番号と総ページ数は、API の応答に従う（範囲外なら最後のページになる。K-08）。
    pageStatus.textContent = data.page + ' / ' + data.totalPages;

    prevButton.hidden = data.page <= 1;
    nextButton.hidden = data.page >= data.totalPages;
  }

  // 「前へ」「次へ」を押したとき、そのページの URL へ移動する。
  function goToPage(page) {
    window.location.href = LIST_PAGE + '?page=' + encodeURIComponent(String(page));
  }

  // ---- 画面の処理 ----

  // 一覧を取得して表示する。
  // 処理の流れ：ページ番号を決める → API で取得 → 失敗・0 件・1 件以上のいずれかの表示に分ける。
  function load() {
    var page = pageFromUrl();

    // api.js の list は、通信失敗のときも例外を投げず { status: 0, data: null } を返す。
    // 第 2 引数の showFailure は、ここまでで予期しない例外が起きた場合の受け皿になる。
    window.ReportApi.list(page).then(function (result) {
      // 200 以外（通信失敗の 0、サーバーエラーの 500 など）は失敗として扱う（K-10）。
      if (result.status !== 200 || result.data === null) {
        showFailure();
        return;
      }

      var data = result.data;
      // 件数が 0 のときは表を作らず、0 件の文言を出す（K-09）。
      // totalCount と items の両方を見るのは、どちらか一方だけが 0 の応答にも備えるため。
      if (data.totalCount === 0 || data.items.length === 0) {
        showEmpty();
        return;
      }

      showRows(data);

      // 「前へ」「次へ」は、表示中のページ（data.page）を基準に移動先を決める。
      // 範囲外の番号を指定された場合も、data.page は実際に表示したページ番号になる。
      prevButton.onclick = function () {
        goToPage(data.page - 1);
      };
      nextButton.onclick = function () {
        goToPage(data.page + 1);
      };
    }, showFailure);
  }

  // 実行順：先に成功の文言を出し（G-02）、そのあと一覧を取得して表示する。
  showFlashOnce();
  load();
})();
