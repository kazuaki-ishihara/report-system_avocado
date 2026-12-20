// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

// 各テストの前に DB ファイルを削除する（テストごとに空の DB から始めるため）。
// 次に API か画面を呼ぶと、schema.sql から空の DB が作り直される。
const DB_PATH = path.join(__dirname, '..', '..', 'app', 'database', 'reports.sqlite');

test.beforeEach(() => {
  if (fs.existsSync(DB_PATH)) {
    fs.rmSync(DB_PATH);
  }
});

// 登録 API に 1 件送る（FT-003 の前提データ作成に使う）
// 必須項目（site_status, problem）も空にできないため、値を入れて送る
async function registerViaApi(request, name) {
  const res = await request.post('/api/index.php/reports', {
    data: { name, project: 'データ作成', site_status: '作業中', problem: 'なし' },
  });
  expect(res.status()).toBe(201);
}

test.describe('レポート登録（機能テスト）', () => {

  test('FT-001 正しい内容を入力すると、登録され一覧に表示される', async ({ page }) => {
    // 前提: 画面を開く
    await page.goto('/');

    // 操作: 各項目に入力する（ラベルの文字で入力欄を探す）
    const name = '山田 太郎';
    await page.getByLabel('氏名').fill(name);
    await page.getByLabel('案件名').fill('テスト案件');
    await page.getByLabel('現場作業状況').fill('順調に進んでいる');
    await page.getByLabel('問題や困りごと').fill('特になし');

    // 操作: 「登録する」を押す
    await page.getByRole('button', { name: '登録する' }).click();

    // 期待: 成功メッセージが出る
    await expect(page.locator('#messages')).toHaveText('登録しました。');

    // 期待: 一覧の先頭に、入力した氏名が表示される
    await expect(page.locator('#rows tr').first()).toContainText(name);

    // 期待: 登録後はフォームが空になる
    await expect(page.getByLabel('氏名')).toHaveValue('');
  });

  test('FT-002 氏名が空のまま送信すると、誤りメッセージが出て登録されない', async ({ page }) => {
    // 前提: 画面を開く
    await page.goto('/');

    // 操作: 氏名を空にしたまま、他の項目だけ入力する
    await page.getByLabel('案件名').fill('テスト案件');
    await page.getByLabel('現場作業状況').fill('順調に進んでいる');
    await page.getByLabel('問題や困りごと').fill('特になし');
    await page.getByRole('button', { name: '登録する' }).click();

    // 期待: 誤りメッセージが出る（赤い表示 = ok クラスが無い）
    const messages = page.locator('#messages');
    await expect(messages).toHaveText('氏名を入力してください。');
    await expect(messages).not.toHaveClass(/ok/);

    // 期待: 一覧は 0 件のまま
    await expect(page.locator('#page-info')).toHaveText('1 / 1 ページ（全0件）');
  });

  test('FT-003 21 件を超えると「次へ」「前へ」でページを切り替えられる', async ({ page }) => {
    // 前提: 21 件登録する（1 ページは 20 件のため、2 ページ目ができる）
    for (let i = 1; i <= 21; i++) {
      await registerViaApi(page.request, `利用者${String(i).padStart(2, '0')}`);
    }

    // 前提: 画面を開くと 1 ページ目が表示される
    await page.goto('/');
    const pageInfo = page.locator('#page-info');
    await expect(pageInfo).toHaveText('1 / 2 ページ（全21件）');

    // 期待: 1 ページ目では「前へ」が押せず、「次へ」が押せる
    const prev = page.getByRole('button', { name: '前へ' });
    const next = page.getByRole('button', { name: '次へ' });
    await expect(prev).toBeDisabled();
    await expect(next).toBeEnabled();

    // 操作: 「次へ」を押す
    await next.click();

    // 期待: 2 ページ目に切り替わり、残りの 1 件が表示される
    await expect(pageInfo).toHaveText('2 / 2 ページ（全21件）');
    await expect(page.locator('#rows tr')).toHaveCount(1);
    await expect(next).toBeDisabled();
    await expect(prev).toBeEnabled();

    // 操作: 「前へ」を押す
    await prev.click();

    // 期待: 1 ページ目に戻る
    await expect(pageInfo).toHaveText('1 / 2 ページ（全21件）');
  });
});
