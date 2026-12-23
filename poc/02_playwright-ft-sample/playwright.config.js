// @ts-check
const { defineConfig, devices } = require('@playwright/test');

module.exports = defineConfig({
  testDir: './tests/Feature',
  // テストは1件ずつ順番に実行する（同じ DB を共有するため）
  workers: 1,
  // テスト開始前に DB を空にする（globalSetup.js）
  globalSetup: require.resolve('./globalSetup.js'),
  use: {
    baseURL: 'http://127.0.0.1:8080',
    trace: 'on-first-retry',
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
  ],
  // PHP の内蔵サーバーを起動する（製品コード app/ の中の public/ を公開する）
  webServer: {
    command: 'php -S 127.0.0.1:8080 -t public',
    cwd: './app',
    url: 'http://127.0.0.1:8080/',
    reuseExistingServer: false,
  },
});
