// 機能テスト（API-画面）：ログイン（login）
// 設計の正：docs/features/login/test-design-integration-internal-ui.md（IT-IN-UI_LOGIN-001〜009）
// 各テストの名前の先頭に IT-IN-UI_LOGIN 番号を付ける。
// 画面の要素は、ラベル（「利用者 ID」「パスワード」）とボタンの文字で探す（画面の id は設計で定めていないため）。
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { test, expect } = require('@playwright/test');
const { DB_PATH } = require('./helpers');

const SCHEMA_PATH = path.join(__dirname, '..', '..', 'database', 'schema.sql');

const CORRECT_PASSWORD = 'CorrectPass123';
const WRONG_PASSWORD = 'WrongPass999';
const COMMON_FAILURE = '利用者 ID またはパスワードが正しくありません。しばらくしてから、もう一度お試しください。';
const EMPTY_INPUT = '利用者 ID とパスワードを入力してください。';
const NETWORK_FAILURE = '通信に失敗しました。時間をおいて再度お試しください。';
const LOGGED_IN = 'ログイン中です。';

// テスト用 DB を schema.sql から作り直し、テスト用利用者 Alice01 を投入する（login_attempts と sessions は空）。
// 利用者の行は、前提条件（docs/features/login/test-design-integration-internal-ui.md）に従って投入する。
const PHP_RESET_WITH_USER = `
$pdo = new PDO('sqlite:' . $argv[1]);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(file_get_contents($argv[2]));
$stmt = $pdo->prepare('INSERT INTO users (login_id, password_hash, is_active) VALUES (?, ?, 1)');
$stmt->execute(['Alice01', password_hash($argv[3], PASSWORD_DEFAULT)]);
`;

// テスト DB に SQL を実行し、結果を JSON で返す（確認用）。引数：DB のパス、SQL、パラメータの JSON
const PHP_QUERY = `
$pdo = new PDO('sqlite:' . $argv[1]);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$stmt = $pdo->prepare($argv[2]);
$stmt->execute(json_decode($argv[3], true));
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
`;

function resetLoginDb() {
  for (const file of [DB_PATH, `${DB_PATH}-journal`]) {
    if (fs.existsSync(file)) {
      fs.rmSync(file);
    }
  }
  execFileSync('php', ['-r', PHP_RESET_WITH_USER, DB_PATH, SCHEMA_PATH, CORRECT_PASSWORD]);
}

function queryDb(sql, params = []) {
  const out = execFileSync('php', ['-r', PHP_QUERY, DB_PATH, sql, JSON.stringify(params)]);
  return JSON.parse(out.toString());
}

// JST の現在時刻を「YYYY-MM-DD HH:mm:ss」で返す（locked_until の形式と同じ）
function jstNow() {
  return new Date(Date.now() + 9 * 60 * 60 * 1000).toISOString().replace('T', ' ').slice(0, 19);
}

// login_attempts 文字列を Date（UTC 扱い）にする。JST の値を比べるため、同じ基準で扱う。
function parseJst(text) {
  return new Date(`${text.replace(' ', 'T')}Z`).getTime();
}

const loginIdField = (page) => page.getByLabel('利用者 ID');
const passwordField = (page) => page.getByLabel('パスワード');
const loginButton = (page) => page.getByRole('button', { name: 'ログインする' });
const logoutButton = (page) => page.getByRole('button', { name: 'ログアウトする' });

// 「ログインする」を押し、/api/login の応答を待つ
async function submitLogin(page, loginId, password) {
  await loginIdField(page).fill(loginId);
  await passwordField(page).fill(password);
  const [response] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/api/login') && r.request().method() === 'POST'),
    loginButton(page).click(),
  ]);
  return response;
}

test.beforeEach(() => {
  // 各テストは、利用者 Alice01 だけがいる空の DB から始める
  resetLoginDb();
});

test.describe('SC-03 ログイン画面（API-画面）', () => {
  test('IT-IN-UI_LOGIN-001: 入力の検証と、形式違反の表示（送信しない）', async ({ page }) => {
    const loginRequests = [];
    page.on('request', (req) => {
      if (req.url().includes('/api/login') && req.method() === 'POST') {
        loginRequests.push(req.url());
      }
    });

    await page.goto('/login.html');

    // 2. 両方とも空のまま送信する
    await loginButton(page).click();
    await expect(page.getByText(EMPTY_INPUT)).toBeVisible();
    expect(loginRequests).toHaveLength(0);

    // 3. 記号を含む利用者 ID、12 文字未満のパスワード
    await loginIdField(page).fill('Alice-01');
    await passwordField(page).fill('Short1');
    await loginButton(page).click();
    await expect(loginIdField(page)).toHaveValue('Alice-01');
    expect(loginRequests).toHaveLength(0);

    // 4. 65 文字のパスワード（上限超え）
    await loginIdField(page).fill('Alice01');
    await passwordField(page).fill('a'.repeat(65));
    await loginButton(page).click();
    await expect(passwordField(page)).toHaveValue('a'.repeat(65));
    expect(loginRequests).toHaveLength(0);

    // 期待：失敗の回数は増えず、共通の文言は表示されない
    await expect(page.getByText(COMMON_FAILURE)).toHaveCount(0);
    expect(queryDb('SELECT COUNT(*) AS n FROM login_attempts WHERE login_id = ?', ['Alice01'])[0].n).toBe(0);
  });

  test('IT-IN-UI_LOGIN-002: 誤ったパスワードの後の入力欄と、ログイン中に別の利用者で送信した場合', async ({ context, page }) => {
    await page.goto('/login.html');

    // 2. 誤ったパスワード
    const wrong = await submitLogin(page, 'Alice01', WRONG_PASSWORD);
    expect(wrong.status()).toBe(401);
    await expect(page.getByText(COMMON_FAILURE)).toBeVisible();
    await expect(loginIdField(page)).toHaveValue('Alice01');
    await expect(passwordField(page)).toHaveValue('');
    expect(queryDb('SELECT failed_count FROM login_attempts WHERE login_id = ?', ['Alice01'])[0].failed_count).toBe(1);

    // 3. 別のタブ（同じブラウザコンテキスト）で正しくログインし、セッションを作る
    const other = await context.newPage();
    await other.goto('/login.html');
    const first = await submitLogin(other, 'Alice01', CORRECT_PASSWORD);
    expect(first.status()).toBe(200);
    await other.waitForURL(/top\.html$/);
    const sessionsAfterOther = queryDb('SELECT COUNT(*) AS n FROM sessions')[0].n;
    expect(sessionsAfterOther).toBe(1);

    // 4. 最初のタブで正しいパスワードを送信する（ログイン中のため 409）
    await page.bringToFront();
    const conflict = await submitLogin(page, 'Alice01', CORRECT_PASSWORD);
    expect(conflict.status()).toBe(409);
    await page.waitForURL(/top\.html$/);
    await expect(page.getByText(LOGGED_IN)).toBeVisible();
    await expect(page.getByText('Alice01')).toBeVisible();
    expect(queryDb('SELECT COUNT(*) AS n FROM sessions')[0].n).toBe(sessionsAfterOther);
  });

  test('IT-IN-UI_LOGIN-003: 5 回連続で失敗した後の停止', async ({ page }) => {
    await page.goto('/login.html');

    // 2. 誤ったパスワードで 5 回（1 回ごとに応答を確認する）
    for (let i = 0; i < 5; i += 1) {
      const res = await submitLogin(page, 'Alice01', WRONG_PASSWORD);
      expect(res.status()).toBe(401);
      await expect(page.getByText(COMMON_FAILURE)).toBeVisible();
    }

    // 3. 正しいパスワードでも照合されない（停止中）
    const blocked = await submitLogin(page, 'Alice01', CORRECT_PASSWORD);
    expect(blocked.status()).toBe(401);
    await expect(page.getByText(COMMON_FAILURE)).toBeVisible();
    await expect(page).toHaveURL(/login\.html$/);

    // 期待：locked_until は現在の JST 時刻の 15 分後（許容差 2 分）。
    // 実時刻との差で確認する（JstClock の固定値は、テスト環境の文書に定めがないため使わない）。
    const [row] = queryDb('SELECT locked_until FROM login_attempts WHERE login_id = ?', ['Alice01']);
    expect(row.locked_until).toMatch(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/);
    const diffMinutes = (parseJst(row.locked_until) - parseJst(jstNow())) / 60000;
    expect(diffMinutes).toBeGreaterThan(13);
    expect(diffMinutes).toBeLessThan(17);

    expect(queryDb('SELECT COUNT(*) AS n FROM sessions')[0].n).toBe(0);
  });

  test('IT-IN-UI_LOGIN-004: 正しいログイン後の表示と、ログアウト', async ({ page }) => {
    await page.goto('/login.html');

    // 2. 正しいログイン
    const res = await submitLogin(page, 'Alice01', CORRECT_PASSWORD);
    expect(res.status()).toBe(200);

    // 3. top.html の表示、利用者 ID、状態の確認（/api/session は 200）
    await page.waitForURL(/top\.html$/);
    await expect(page.getByText(LOGGED_IN)).toBeVisible();
    await expect(page.getByText('Alice01')).toBeVisible();

    // CSRF トークンは Cookie にも localStorage にもない（T-L11）
    const cookieText = await page.evaluate(() => document.cookie);
    expect(cookieText).not.toContain('csrf');
    const stored = await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }));
    expect(stored).not.toContain('csrf');

    // 4. ログアウト
    await logoutButton(page).click();
    await page.waitForURL(/login\.html$/);
    await expect(loginIdField(page)).toBeVisible();
    expect(queryDb('SELECT COUNT(*) AS n FROM sessions')[0].n).toBe(0);
  });

  test('IT-IN-UI_LOGIN-005: 利用者 ID の存在を区別しない共通の文言', async ({ page }) => {
    await page.goto('/login.html');

    // 2. 存在する利用者 ID、誤ったパスワード
    const existing = await submitLogin(page, 'Alice01', WRONG_PASSWORD);
    expect(existing.status()).toBe(401);
    await expect(page.getByText(COMMON_FAILURE)).toBeVisible();

    // 3. 存在しない利用者 ID
    const missing = await submitLogin(page, 'Nobody99', WRONG_PASSWORD);
    expect(missing.status()).toBe(401);
    await expect(page.getByText(COMMON_FAILURE)).toBeVisible();

    // 期待：同じ文言。存在しない ID は login_attempts に記録しない（B-3、Q-009）
    expect(queryDb('SELECT COUNT(*) AS n FROM login_attempts WHERE login_id = ?', ['Nobody99'])[0].n).toBe(0);
  });

  test('IT-IN-UI_LOGIN-006: ログアウトは該当するブラウザのみに影響する', async ({ browser }) => {
    // ブラウザコンテキスト A と B は Cookie を共有しない
    const contextA = await browser.newContext();
    const contextB = await browser.newContext();
    try {
      const pageA = await contextA.newPage();
      const pageB = await contextB.newPage();

      // 1. A でログインする
      await pageA.goto('/login.html');
      await submitLogin(pageA, 'Alice01', CORRECT_PASSWORD);
      await pageA.waitForURL(/top\.html$/);

      // 2. B で top.html を開く（B はログインしていない）
      await pageB.goto('/top.html');
      await pageB.waitForURL(/login\.html$/);

      // 3. A でログアウトする
      await logoutButton(pageA).click();
      await pageA.waitForURL(/login\.html$/);

      // 4. B で top.html を再読み込みする（A のログアウトの影響は受けない）
      await pageB.goto('/top.html');
      await expect(pageB).toHaveURL(/login\.html$/);

      expect(queryDb('SELECT COUNT(*) AS n FROM sessions')[0].n).toBe(0);
    } finally {
      await contextA.close();
      await contextB.close();
    }
  });

  test('IT-IN-UI_LOGIN-007: ログイン中に SC-03 を開いた場合は SC-04 へ移動', async ({ page }) => {
    // 1. A でログインする
    await page.goto('/login.html');
    await submitLogin(page, 'Alice01', CORRECT_PASSWORD);
    await page.waitForURL(/top\.html$/);
    const sessionCount = queryDb('SELECT COUNT(*) AS n FROM sessions')[0].n;

    // 2. login.html を開く
    const [prepare] = await Promise.all([
      page.waitForResponse((r) => r.url().includes('/api/login/prepare')),
      page.goto('/login.html'),
    ]);
    expect(prepare.status()).toBe(200);
    expect((await prepare.json()).loggedIn).toBe(true);

    await page.waitForURL(/top\.html$/);
    await expect(loginIdField(page)).toHaveCount(0);
    await expect(passwordField(page)).toHaveCount(0);
    expect(queryDb('SELECT COUNT(*) AS n FROM sessions')[0].n).toBe(sessionCount);
  });

  test('IT-IN-UI_LOGIN-008: 未ログインで SC-04 を開いた場合は SC-03 へ移動', async ({ page }) => {
    // 1. ログインしていない状態で top.html を開く
    const [state] = await Promise.all([
      page.waitForResponse((r) => r.url().includes('/api/session')),
      page.goto('/top.html'),
    ]);
    expect(state.status()).toBe(401);
    await page.waitForURL(/login\.html$/);
    await expect(page.getByText(LOGGED_IN)).toHaveCount(0);

    // 2. 誤ったパスワードで送信する
    const res = await submitLogin(page, 'Alice01', WRONG_PASSWORD);
    expect(res.status()).toBe(401);
    await expect(page.getByText(COMMON_FAILURE)).toBeVisible();

    // 3. 利用者 ID は残り、パスワードは空になる（B-7）
    await expect(loginIdField(page)).toHaveValue('Alice01');
    await expect(passwordField(page)).toHaveValue('');
  });

  test('IT-IN-UI_LOGIN-009: 通信の失敗時の文言と、トークンの保持', async ({ page }) => {
    // 1. login.html を開き、ログイン用トークンを取得する（200）
    const [prepare] = await Promise.all([
      page.waitForResponse((r) => r.url().includes('/api/login/prepare')),
      page.goto('/login.html'),
    ]);
    expect(prepare.status()).toBe(200);

    // 2. /api/login の通信を失敗させる
    let blockLogin = true;
    await page.route('**/api/login', (route) => {
      if (blockLogin && route.request().method() === 'POST') {
        return route.abort();
      }
      return route.continue();
    });

    // 3. 通信が失敗して送信する
    await loginIdField(page).fill('Alice01');
    await passwordField(page).fill(CORRECT_PASSWORD);
    await loginButton(page).click();
    await expect(page.getByText(NETWORK_FAILURE)).toBeVisible();
    await expect(page).toHaveURL(/login\.html$/);
    await expect(loginIdField(page)).toHaveValue('Alice01');
    expect(queryDb('SELECT COUNT(*) AS n FROM sessions')[0].n).toBe(0);

    // トークンは Cookie の値として読まれていない（T-L10。avocado_login_token は HttpOnly）
    const cookieText = await page.evaluate(() => document.cookie);
    expect(cookieText).not.toContain('avocado_login_token');

    // 4. 遮断を解除し、同じ画面で再送信すると top.html へ移動する
    blockLogin = false;
    const retry = await submitLogin(page, 'Alice01', CORRECT_PASSWORD);
    expect(retry.status()).toBe(200);
    await page.waitForURL(/top\.html$/);

    // 5. /api/session の通信を失敗させて top.html を再読み込みする
    await page.route('**/api/session', (route) => route.abort());
    await page.reload();
    await expect(page.getByText(NETWORK_FAILURE)).toBeVisible();

    // CSRF トークンは localStorage と sessionStorage に保存されていない（T-L11）
    const stored = await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }));
    expect(stored).not.toContain('csrf');
  });
});
