// 画面の処理（設計書 F-14 / F-15 / F-16 の学習用サンプル）
// 通信は fetch で API を呼び、結果を画面に反映する。
//
// 全体の流れ
//  - 画面を開くと loadList(1) で一覧の1ページ目を取得して表示する
//  - 登録ボタンを押すと、入力内容を JSON にして POST し、結果に応じて表示を変える
//  - 前へ・次へのボタンで一覧のページを切り替える

// API の場所（index.html からの相対パス）
const API = 'api/index.php/reports';

// 画面の部品を、あらかじめ変数に取り出しておく（何度も探さなくて済むようにする）
const form = document.getElementById('report-form');
const messages = document.getElementById('messages');
const rows = document.getElementById('rows');
const pageInfo = document.getElementById('page-info');
const prevBtn = document.getElementById('prev');
const nextBtn = document.getElementById('next');

// 現在表示しているページと、総ページ数（サーバーから受け取った値を保持する）
let currentPage = 1;
let totalPages = 0;

/**
 * 一覧を読み込んで表示する。
 * 処理: API に GET → 応答を JSON として読む → 行・ページ情報・ボタンの状態を更新する
 *
 * @param {number} page 表示したいページ番号
 */
async function loadList(page) {
  // fetch で GET を送る（await で応答が来るまで待つ）
  const res = await fetch(`${API}?page=${page}`);
  // 通信は成功したがステータスが 200 番台でなければ、失敗メッセージを出して終わる
  if (!res.ok) {
    showMessages([`一覧の取得に失敗しました（${res.status}）。`], false);
    return;
  }
  // 応答の本文を JSON として読み、オブジェクトにする
  const data = await res.json();
  // サーバーが決めた「実際のページ」と「総ページ数」を保存する
  // （範囲外のページを要求されても、サーバーが寄せた値になる）
  currentPage = data.page;
  totalPages = data.total_pages;

  // 行を描画する
  renderRows(data.items);
  // 「1 / 2 ページ（全21件）」の形で表示する（総ページが 0 でも「1」と出す）
  pageInfo.textContent = `${data.page} / ${Math.max(data.total_pages, 1)} ページ（全${data.total_count}件）`;
  // 1ページ目では「前へ」、最終ページでは「次へ」を押せないようにする
  prevBtn.disabled = currentPage <= 1;
  nextBtn.disabled = currentPage >= totalPages;
}

/**
 * 一覧の行を作り直す。
 * textContent を使うので、入力された文字は HTML として解釈されない（XSS 対策）。
 * 注意: innerHTML に利用者の入力を入れると、悪意ある HTML が実行される危険がある。
 *
 * @param {Array<Object>} items サーバーから受け取ったレポートの配列
 */
function renderRows(items) {
  // 既存の行をすべて取り除く
  rows.replaceChildren();

  // 0 件のときは、その旨を1行だけ表示して終わる
  if (items.length === 0) {
    const tr = document.createElement('tr');
    const td = document.createElement('td');
    // 表の5列にまたがるように結合する
    td.colSpan = 5;
    td.textContent = 'レポートはまだありません。';
    tr.appendChild(td);
    rows.appendChild(tr);
    return;
  }

  // 1件ずつ、行（tr）と各列（td）を作る
  // 列の順序は index.html の見出しの順と合わせている
  for (const item of items) {
    const tr = document.createElement('tr');
    for (const key of ['registered_at', 'name', 'project', 'site_status', 'problem']) {
      const td = document.createElement('td');
      // 値を文字列としてそのまま入れる（HTML としては解釈されない）
      td.textContent = item[key];
      tr.appendChild(td);
    }
    rows.appendChild(tr);
  }
}

/**
 * messages 欄に文言を表示する。
 * 文言は1行ずつ div にして並べる。
 *
 * @param {string[]} lines 表示する文言の配列
 * @param {boolean} ok    true なら成功の色（緑）、false なら誤りの色（赤）
 */
function showMessages(lines, ok) {
  // 前回の表示を消す
  messages.replaceChildren();
  // ok のときだけ CSS のクラス "ok" を付ける（付け外しを toggle で切り替える）
  messages.classList.toggle('ok', ok);
  for (const line of lines) {
    const p = document.createElement('div');
    p.textContent = line;
    messages.appendChild(p);
  }
}

// 登録フォームが送信されたときの処理
form.addEventListener('submit', async (event) => {
  // ブラウザの既定の送信（ページ全体の再読み込み）を止め、画面のまま通信する
  event.preventDefault();

  // フォームの各入力の値を、name 属性をキーにしたオブジェクトにする
  // 例: { name: "山田 太郎", project: "...", site_status: "...", problem: "..." }
  const body = Object.fromEntries(new FormData(form));
  // JSON の本文を POST で送る（Content-Type で JSON であることを伝える）
  const res = await fetch(API, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  });
  // 応答の本文を JSON として読む（誤りや成功の内容が入っている）
  const data = await res.json();

  // 201: 登録成功。メッセージを出し、フォームを空にし、一覧の1ページ目を読み直す
  if (res.status === 201) {
    showMessages(['登録しました。'], true);
    form.reset();
    await loadList(1);
  } else if (res.status === 422) {
    // 422: 入力の誤り。項目ごとの誤りメッセージをすべて表示する（保存はされていない）
    showMessages(Object.values(data.errors), false);
  } else {
    // それ以外（400, 500 など）: サーバーのメッセージを表示する。無ければ既定の文言を出す
    showMessages([data.message ?? `登録に失敗しました（${res.status}）。`], false);
  }
});

// 前へ・次へのボタン: 現在のページから1つ前後のページを読み込む
prevBtn.addEventListener('click', () => loadList(currentPage - 1));
nextBtn.addEventListener('click', () => loadList(currentPage + 1));

// 画面を開いたときに、一覧の1ページ目を表示する
loadList(1);
