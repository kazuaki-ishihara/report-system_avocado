// 機能テスト（Playwright）の設定。test-procedure.md 7 に従う。
// 実行：npm run test:feature（人がローカル PC で実行する。CI では実行しない）。
const { defineConfig, devices } = require('@playwright/test');
const { DB_PATH } = require('./tests/Feature/helpers');

module.exports = defineConfig({
  testDir: './tests/Feature',
  // テストは1件ずつ順番に実行する（同じ DB を共有するため）
  workers: 1,
  // テスト開始前に DB を削除する（global-setup.js）
  globalSetup: require.resolve('./tests/Feature/global-setup.js'),
  use: {
    baseURL: 'http://127.0.0.1:8080',
    trace: 'on-first-retry',
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
  ],
  // PHP の内蔵サーバーを起動する（リポジトリ直下の public/ を公開する）。
  // 製品の既定の DB（database/reports.sqlite）には触れず、テスト用の DB を使う。
  webServer: {
    command: 'php -S 127.0.0.1:8080 -t public',
    cwd: __dirname,
    url: 'http://127.0.0.1:8080/',
    reuseExistingServer: false,
    env: { REPORT_DB_PATH: DB_PATH },
  },
});
