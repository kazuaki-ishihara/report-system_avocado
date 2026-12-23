// F-14 public/js/api.js（API 通信）
// 設計: docs/features/report-register/program-design-frontend.md の 3.14（仮案）
//
// API への通信を1か所にまとめる。画面の表示は行わない。
// 公開先は window.ReportApi。ビルド工程と外部フレームワークは使わない。
(function () {
  'use strict';

  // 登録と一覧で使う API のパス（絶対パス）。
  var API_PATH = '/api/reports';

  // 登録で送る項目。ここに無い項目は送らない（仮案）。
  var REGISTER_KEYS = ['name', 'projectName', 'workStatus', 'issue'];

  // 通信が失敗したとき（接続できない等）の戻り値。例外は投げない。
  function failed() {
    return { status: 0, data: null };
  }

  // 応答を { status, data } にまとめる。
  // 本文を JSON として解析できなければ data は null とする。
  function toResult(response) {
    return response.text().then(function (text) {
      var data = null;
      try {
        data = JSON.parse(text);
      } catch (e) {
        // 解析できない本文は null のまま返す（ログには出さない）。
        data = null;
      }
      return { status: response.status, data: data };
    });
  }

  // レポートを登録する（POST /api/reports）。
  // fields は name, projectName, workStatus, issue を持つオブジェクト。
  // 解決値は { status, data }。
  function register(fields) {
    // REGISTER_KEYS の4項目だけを取り出して送る。
    var body = {};
    REGISTER_KEYS.forEach(function (key) {
      if (fields && fields[key] !== undefined) {
        body[key] = fields[key];
      }
    });

    return fetch(API_PATH, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify(body)
    }).then(toResult, failed).catch(failed);
  }

  // 一覧の1ページを取得する（GET /api/reports?page=N）。
  // page は1以上の整数。範囲外の値は呼び出し側の誤りとして TypeError を投げる。
  // 解決値は { status, data }。
  function list(page) {
    var n = Number(page);
    if (!Number.isInteger(n) || n < 1) {
      throw new TypeError('page は1以上の整数で指定してください');
    }

    // キャッシュされた古い一覧を表示しないよう no-store を指定する（仮案）。
    return fetch(API_PATH + '?page=' + encodeURIComponent(String(n)), {
      method: 'GET',
      headers: {
        'Accept': 'application/json'
      },
      cache: 'no-store'
    }).then(toResult, failed).catch(failed);
  }

  window.ReportApi = {
    register: register,
    list: list
  };
})();
