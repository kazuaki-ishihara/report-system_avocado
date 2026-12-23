// テスト開始前に、テスト用 DB を schema.sql から作り直す（空の DB）。
// 各テストの前にも同じ処理を行う（tests/Feature/report-register.spec.js の beforeEach）。
const { resetDb } = require('./helpers');

module.exports = async () => {
  resetDb();
};
