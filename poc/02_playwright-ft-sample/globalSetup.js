// テスト開始前に、前回の実行で作られた DB ファイルを削除する。
// 次に API を呼ぶと、空の DB が作り直される（テストは空の DB から始める）。
const fs = require('fs');
const path = require('path');

module.exports = async () => {
  const dbPath = path.join(__dirname, 'app', 'database', 'reports.sqlite');
  if (fs.existsSync(dbPath)) {
    fs.rmSync(dbPath);
  }
};
