// 機能テスト：レポート登録（report-register）
// 設計の正：docs/features/report-register/test-design.md 3.3
// 各テストの名前の先頭に FT 番号を付ける。FT-005 と FT-015 は設計上の欠番。
const fs = require('fs');
const { test, expect } = require('@playwright/test');
const {
  DB_PATH,
  resetDb,
  seedReports,
  makeRows,
  fillForm,
  registerViaUi,
  jstTodayLabel,
} = require('./helpers');

const SUCCESS = 'レポートを登録しました。';
const SAVE_FAILED = '登録できませんでした。時間をおいて再度お試しください。';
const LIST_FAILED = '一覧を表示できませんでした。時間をおいて再度お試しください。';
const EMPTY = '登録されたレポートはありません。';

// 最初の行の各セル（登録日時、氏名、案件名、現場作業状況、問題や困りごと）
function firstRowCells(page) {
  return page.locator('#report-rows tr').first().locator('td');
}

// 現在フォーカスされている要素の目印（id、またはリンクの文字）
async function focusedLabel(page) {
  return page.evaluate(() => {
    const el = document.activeElement;
    if (el.id) return el.id;
    return (el.textContent || '').trim();
  });
}

// Tab を押して、フォーカスされた要素の目印を順に集める
async function tabOrder(page, count) {
  const labels = [];
  for (let i = 0; i < count; i += 1) {
    await page.keyboard.press('Tab');
    labels.push(await focusedLabel(page));
  }
  return labels;
}

test.beforeEach(() => {
  // 各テストは空の DB から始める
  resetDb();
});

test.describe('SC-01 登録画面', () => {
  test('FT-001: 登録画面に入力項目、登録ボタン、一覧へのリンクがある', async ({ page }) => {
    await page.goto('/index.html');

    await expect(page.locator('label[for="name"]')).toContainText('氏名');
    await expect(page.locator('label[for="projectName"]')).toContainText('案件名');
    await expect(page.locator('label[for="workStatus"]')).toContainText('現場作業状況');
    await expect(page.locator('label[for="issue"]')).toContainText('問題や困りごと');

    await expect(page.locator('input#name')).toHaveAttribute('type', 'text');
    await expect(page.locator('input#projectName')).toHaveAttribute('type', 'text');
    await expect(page.locator('textarea#workStatus')).toBeVisible();
    await expect(page.locator('textarea#issue')).toBeVisible();

    await expect(page.locator('#submit-button')).toHaveText('登録');
    await expect(page.getByRole('link', { name: '一覧へ' })).toBeVisible();
    await expect(page.getByRole('link', { name: '一覧へ' })).toHaveAttribute('href', 'reports.html');
  });

  test('FT-004: 入力に誤りがあると、各項目の下に誤りを表示し、入力値を残し、登録しない', async ({ page }) => {
    await fillForm(page, {
      name: '',
      workStatus: 'あ'.repeat(501),
      issue: '困りごと',
    });
    await page.click('#submit-button');

    // 画面は登録画面のまま
    await expect(page).toHaveURL(/index\.html$/);

    await expect(page.locator('#error-name')).toHaveText('氏名を入力してください。');
    await expect(page.locator('#error-workStatus')).toHaveText('現場作業状況は上限文字以内で入力してください。');
    await expect(page.locator('#name')).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#workStatus')).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#projectName')).toHaveAttribute('aria-invalid', 'false');

    // 入力値は残る
    await expect(page.locator('#workStatus')).toHaveValue('あ'.repeat(501));
    await expect(page.locator('#workStatus')).toHaveValue('あ'.repeat(501));

    // 登録されていない
    const list = await page.request.get('/api/reports?page=1');
    expect((await list.json()).totalCount).toBe(0);
  });

  test('FT-006: DB に書き込めないと、登録できなかったと表示し、入力値を残す', async ({ page }) => {
    fs.chmodSync(DB_PATH, 0o444);
    try {
      await fillForm(page);
      await page.click('#submit-button');

      await expect(page.locator('#form-message')).toHaveText(SAVE_FAILED);
      await expect(page).toHaveURL(/index\.html$/);
      await expect(page.locator('#name')).toHaveValue('山田 太郎');
      await expect(page.locator('#issue')).toHaveValue('困りごとの内容');
    } finally {
      fs.chmodSync(DB_PATH, 0o644);
    }
  });

  test('FT-014: 同じ内容を2回登録すると、両方とも成功し、一覧に2件表示される', async ({ page }) => {
    await registerViaUi(page);
    await expect(page.locator('#report-rows tr')).toHaveCount(1);

    await page.goto('/index.html');
    await registerViaUi(page);

    await page.goto('/reports.html');
    await expect(page.locator('#report-rows tr')).toHaveCount(2);
  });

  test('FT-018: Tab で全操作に移動でき、フォーカス位置が見える（SC-01）', async ({ page }) => {
    await page.goto('/index.html');

    const order = await tabOrder(page, 6);
    expect(order).toEqual(['name', 'projectName', 'workStatus', 'issue', 'submit-button', '一覧へ']);

    // フォーカス中の要素に枠線（outline）が出ている
    const outline = await page.evaluate(() => {
      const s = getComputedStyle(document.activeElement);
      return { style: s.outlineStyle, width: s.outlineWidth };
    });
    expect(outline.style).not.toBe('none');
    expect(outline.width).not.toBe('0px');
  });

  test('FT-019: 誤りがある項目へフォーカスが移り、登録中は登録ボタンが押せない', async ({ page }) => {
    // (1) 氏名が空
    await fillForm(page, { name: '' });
    await page.click('#submit-button');
    await expect(page.locator('#name')).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#projectName')).toHaveAttribute('aria-invalid', 'false');
    await expect(page.locator('#workStatus')).toHaveAttribute('aria-invalid', 'false');
    await expect(page.locator('#issue')).toHaveAttribute('aria-invalid', 'false');
    expect(await focusedLabel(page)).toBe('name');

    // (2) 案件名が101文字（上限100文字を超える）
    await fillForm(page, { projectName: 'あ'.repeat(101) });
    await page.click('#submit-button');
    await expect(page.locator('#projectName')).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#name')).toHaveAttribute('aria-invalid', 'false');
    expect(await focusedLabel(page)).toBe('projectName');

    // (3) 正しい入力で、応答を遅らせて登録ボタンを2回押す
    let postCount = 0;
    await page.route('**/api/reports', async (route) => {
      if (route.request().method() === 'POST') {
        postCount += 1;
        await new Promise((resolve) => setTimeout(resolve, 1500));
      }
      await route.continue();
    });
    await fillForm(page);
    await page.click('#submit-button');
    await expect(page.locator('#submit-button')).toBeDisabled();
    // 送信中に利用者がもう一度「登録」を押す操作を再現する。
    // 無効なボタンには click イベントは発生しないため、押下が届いてもリクエストは増えないことを確認する。
    // force は、無効化されたボタンへの操作待ち（actionability）を省くためのもの。マウスの押下自体は行われる。
    await page.click('#submit-button', { force: true });

    await page.waitForURL(/reports\.html$/);
    expect(postCount).toBe(1);
  });

  test('FT-020: 幅 375px でも横スクロールが出ない（SC-01）', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    const response = await page.goto('/index.html');
    expect(response.status()).toBe(200);
    // 画面が表示されていること（空の文書では横スクロールが出ないため、先に確認する）
    await expect(page.locator('#submit-button')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  });
});

test.describe('登録の確認', () => {
  test('FT-002: 正しい値を登録すると一覧に移り、成功を表示し、先頭に新しい行が出る', async ({ page }) => {
    await registerViaUi(page);

    await expect(page).toHaveURL(/reports\.html$/);
    await expect(page.locator('#flash-message')).toHaveText(SUCCESS);

    const cells = firstRowCells(page);
    await expect(cells.nth(1)).toHaveText('山田 太郎');
    await expect(cells.nth(2)).toHaveText('テスト案件');
    await expect(cells.nth(3)).toHaveText('現場の作業状況');
    await expect(cells.nth(4)).toHaveText('困りごとの内容');

    // 登録日時は今日（日本時間）の日付で表示される
    const registeredAt = await cells.nth(0).textContent();
    expect(registeredAt).toMatch(/^\d{4}年\d{2}月\d{2}日 \d{2}:\d{2}$/);
    expect(registeredAt.startsWith(jstTodayLabel())).toBe(true);
  });

  test('FT-003: 成功の表示は一度だけ出る（再読み込みすると出ない）', async ({ page }) => {
    await registerViaUi(page);
    await expect(page.locator('#flash-message')).toHaveText(SUCCESS);

    await page.reload();
    await expect(page.locator('#flash-message')).toBeHidden();
  });

  test('FT-012: 入力した HTML は文字として表示される（太字にならない）', async ({ page }) => {
    await registerViaUi(page, { name: '<b>テスト</b>' });

    const name = firstRowCells(page).nth(1);
    await expect(name).toHaveText('<b>テスト</b>');
    await expect(page.locator('#report-rows b')).toHaveCount(0);
  });

  test('FT-013: 画面間のリンクで行き来できる', async ({ page }) => {
    await page.goto('/reports.html');
    await page.getByRole('link', { name: '登録画面へ' }).click();
    await expect(page).toHaveURL(/index\.html$/);

    await page.getByRole('link', { name: '一覧へ' }).click();
    await expect(page).toHaveURL(/reports\.html$/);
  });
});

test.describe('SC-02 一覧画面', () => {
  test('FT-007: 改行は残り、登録日時は年月日時分で表示される（5列）', async ({ page }) => {
    seedReports([
      {
        name: '田中',
        projectName: '案件A',
        workStatus: '1行目\n2行目',
        issue: '困り1\n困り2',
        registeredAt: '2026-12-17 09:05:00',
      },
    ]);
    await page.goto('/reports.html');

    const headers = await page.locator('#report-table thead th').allTextContents();
    expect(headers).toEqual(['登録日時', '氏名', '案件名', '現場作業状況', '問題や困りごと']);

    const cells = firstRowCells(page);
    await expect(cells.nth(0)).toHaveText('2026年12月17日 09:05');
    await expect(cells.nth(1)).toHaveText('田中');
    await expect(cells.nth(2)).toHaveText('案件A');
    expect(await cells.nth(3).textContent()).toBe('1行目\n2行目');
    expect(await cells.nth(4).textContent()).toBe('困り1\n困り2');
    const whiteSpace = await cells.nth(3).evaluate((el) => getComputedStyle(el).whiteSpace);
    expect(whiteSpace).toMatch(/pre/);
  });

  test('FT-008: 新しい順に並ぶ。登録日時が同じ場合は ID が大きい方が先', async ({ page }) => {
    seedReports([
      { name: 'A', projectName: 'p', workStatus: 'w', issue: 'i', registeredAt: '2026-12-17 09:00:00' },
      { name: 'B', projectName: 'p', workStatus: 'w', issue: 'i', registeredAt: '2026-12-17 10:00:00' },
      { name: 'C', projectName: 'p', workStatus: 'w', issue: 'i', registeredAt: '2026-12-17 11:00:00' },
      { name: 'D', projectName: 'p', workStatus: 'w', issue: 'i', registeredAt: '2026-12-17 11:00:00' },
    ]);
    await page.goto('/reports.html');

    const names = await page.locator('#report-rows tr td:nth-child(2)').allTextContents();
    expect(names).toEqual(['D', 'C', 'B', 'A']);
  });

  test('FT-009: 1ページ20件で、前へ・次へで移動できる', async ({ page }) => {
    seedReports(makeRows(21));
    await page.goto('/reports.html');

    await expect(page.locator('#report-rows tr')).toHaveCount(20);
    await expect(page.locator('#prev-button')).toBeHidden();
    await expect(page.locator('#next-button')).toBeVisible();
    await expect(page.locator('#page-status')).toHaveText('1 / 2');

    await page.click('#next-button');
    await expect(page.locator('#report-rows tr')).toHaveCount(1);
    await expect(page.locator('#next-button')).toBeHidden();
    await expect(page.locator('#prev-button')).toBeVisible();
    await expect(page.locator('#page-status')).toHaveText('2 / 2');
  });

  test('FT-010: 0件のときは表を出さず、0件の表示を出す', async ({ page }) => {
    await page.goto('/reports.html');

    await expect(page.locator('#list-empty')).toHaveText(EMPTY);
    await expect(page.locator('#report-table')).toBeHidden();
  });

  test('FT-011: 一覧を取得できないと、失敗を表示し、表を出さない', async ({ page }) => {
    fs.chmodSync(DB_PATH, 0o000);
    try {
      await page.goto('/reports.html');

      await expect(page.locator('#list-error')).toHaveText(LIST_FAILED);
      await expect(page.locator('#report-table')).toBeHidden();
    } finally {
      fs.chmodSync(DB_PATH, 0o644);
    }
  });

  test('FT-016: 存在しないページ番号を指定すると、最後のページを表示する', async ({ page }) => {
    seedReports(makeRows(21));
    await page.goto('/reports.html?page=99');

    await expect(page.locator('#page-status')).toHaveText('2 / 2');
    await expect(page.locator('#report-rows tr')).toHaveCount(1);
  });

  test('FT-017: 文字と背景のコントラスト比が 4.5:1 以上（仮案）', async ({ page }) => {
    seedReports(makeRows(3));

    for (const path of ['/index.html', '/reports.html']) {
      await page.goto(path);
      const pairs = await page.evaluate(() => {
        const selectors = ['h1', 'label', 'button', 'a', 'th', 'td', 'p', 'textarea', 'input'];
        const parse = (c) => {
          const m = c.match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?\)/);
          return m ? { r: +m[1], g: +m[2], b: +m[3], a: m[4] === undefined ? 1 : +m[4] } : null;
        };
        // 背景が透明な場合は親をたどる。最後まで透明なら白とみなす
        const background = (el) => {
          for (let e = el; e; e = e.parentElement) {
            const c = parse(getComputedStyle(e).backgroundColor);
            if (c && c.a > 0) return c;
          }
          return { r: 255, g: 255, b: 255, a: 1 };
        };
        const result = [];
        for (const sel of selectors) {
          for (const el of document.querySelectorAll(sel)) {
            const rects = el.getClientRects();
            if (rects.length === 0) continue;
            const text = (el.value !== undefined && el.tagName !== 'BUTTON' ? el.value : el.textContent || '').trim();
            if (!text) continue;
            const fg = parse(getComputedStyle(el).color);
            if (!fg) continue;
            result.push({ sel, text: text.slice(0, 20), fg, bg: background(el) });
          }
        }
        return result;
      });

      const lum = (c) => {
        const f = (v) => {
          const s = v / 255;
          return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
      };
      expect(pairs.length, `${path}: 対象の文字が見つからない`).toBeGreaterThan(0);
      for (const p of pairs) {
        const hi = Math.max(lum(p.fg), lum(p.bg));
        const lo = Math.min(lum(p.fg), lum(p.bg));
        const ratio = (hi + 0.05) / (lo + 0.05);
        expect(ratio, `${path} ${p.sel} 「${p.text}」`).toBeGreaterThanOrEqual(4.5);
      }
    }
  });

  test('FT-018: Tab で全操作に移動でき、フォーカス位置が見える（SC-02）', async ({ page }) => {
    seedReports(makeRows(21));
    await page.goto('/reports.html');
    // 一覧の取得と表示が終わるまで待つ（「前へ」の表示は取得後に決まるため）
    await expect(page.locator('#page-status')).toHaveText('1 / 2');

    // 1ページ目：前へは出ない。登録画面へ → 次へ の順
    const order = await tabOrder(page, 2);
    expect(order).toEqual(['登録画面へ', 'next-button']);
    const outline = await page.evaluate(() => {
      const s = getComputedStyle(document.activeElement);
      return { style: s.outlineStyle, width: s.outlineWidth };
    });
    expect(outline.style).not.toBe('none');
    expect(outline.width).not.toBe('0px');

    // キーボードで次へを押し、2ページ目で前へに移れる
    await page.keyboard.press('Enter');
    await expect(page.locator('#page-status')).toHaveText('2 / 2');
    await page.getByRole('button', { name: '前へ' }).focus();
    expect(await focusedLabel(page)).toBe('prev-button');
  });

  test('FT-020: 幅 375px でも横スクロールが出ない（SC-02、21件）', async ({ page }) => {
    seedReports(makeRows(21));
    await page.setViewportSize({ width: 375, height: 800 });
    const response = await page.goto('/reports.html');
    expect(response.status()).toBe(200);
    // 画面が表示されていること（一覧の描画完了を待ってから確認する）
    await expect(page.locator('#page-status')).toHaveText('1 / 2');
    await expect(page.locator('#report-table')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  });
});
