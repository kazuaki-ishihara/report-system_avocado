// 機能テストの共通処理。
// テスト用 DB の削除と準備（件数や登録日時を直接投入する）、画面での入力と登録を行う。
// 投入は PHP（PDO）で行う。Node 側に SQLite のライブラリを入れないため。
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const ROOT = path.join(__dirname, '..', '..');
// テスト用 DB。製品の既定の DB（database/reports.sqlite）とは別のファイル。
const DB_PATH = path.join(ROOT, 'database', 'feature-test.sqlite');
const SCHEMA_PATH = path.join(ROOT, 'database', 'schema.sql');

// 登録画面の既定の入力値（誤りのない値）
const DEFAULT_FIELDS = {
  name: '山田 太郎',
  projectName: 'テスト案件',
  workStatus: '現場の作業状況',
  issue: '困りごとの内容',
};

// テスト用 DB を、schema.sql から作り直す（行は入れない）。
// テストの前提（空の DB がある状態）はここで用意し、テストの中では作らない。
function resetDb() {
  for (const file of [DB_PATH, `${DB_PATH}-journal`]) {
    if (fs.existsSync(file)) {
      fs.rmSync(file);
    }
  }
  seedReports([]);
}

// PHP で、テーブルを作成してから行を投入する。
// 引数：DB のパス、schema.sql のパス、投入する行の JSON
const PHP_SEED = `
$pdo = new PDO('sqlite:' . $argv[1]);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(file_get_contents($argv[2]));
$stmt = $pdo->prepare('INSERT INTO reports (name, project_name, work_status, issue, registered_at) VALUES (?, ?, ?, ?, ?)');
foreach (json_decode($argv[3], true) as $r) {
    $stmt->execute([$r['name'], $r['projectName'], $r['workStatus'], $r['issue'], $r['registeredAt']]);
}
`;

// 行を投入する（登録日時を指定できる）。rows は { name, projectName, workStatus, issue, registeredAt } の配列。
function seedReports(rows) {
  execFileSync('php', ['-r', PHP_SEED, DB_PATH, SCHEMA_PATH, JSON.stringify(rows)]);
}

// 21件の行（登録日時は1分ずつ新しくなる。名前は「件01」〜「件21」）
function makeRows(count) {
  const rows = [];
  for (let i = 1; i <= count; i += 1) {
    const mm = String(i).padStart(2, '0');
    rows.push({
      name: `件${String(i).padStart(2, '0')}`,
      projectName: `案件${mm}`,
      workStatus: `作業${mm}`,
      issue: `困りごと${mm}`,
      registeredAt: `2026-12-17 09:${mm}:00`,
    });
  }
  return rows;
}

// 登録画面に値を入力する。指定しなかった項目は既定の値を入れる。
async function fillForm(page, values = {}) {
  const fields = { ...DEFAULT_FIELDS, ...values };
  await page.goto('/index.html');
  for (const [id, value] of Object.entries(fields)) {
    await page.fill(`#${id}`, value);
  }
}

// 登録画面で入力し、「登録」を押して一覧（SC-02）に移るまで待つ。
async function registerViaUi(page, values = {}) {
  await fillForm(page, values);
  await page.click('#submit-button');
  await page.waitForURL(/reports\.html$/);
}

// 日本時間の今日の日付（表示形式：2026年12月17日）
function jstTodayLabel() {
  const iso = new Date(Date.now() + 9 * 60 * 60 * 1000).toISOString();
  return `${iso.slice(0, 4)}年${iso.slice(5, 7)}月${iso.slice(8, 10)}日`;
}

module.exports = {
  DB_PATH,
  DEFAULT_FIELDS,
  resetDb,
  seedReports,
  makeRows,
  fillForm,
  registerViaUi,
  jstTodayLabel,
};
