<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

namespace Tests\Integration;

use App\Database;
use App\ReportController;
use App\ReportRepository;
use App\ReportService;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * 結合テストの学習用サンプル。
 *
 * 単体テスト（tests/Unit 相当）との違い:
 *  - 部品を単独で動かさず、実物の SQLite データベースを使って、複数の部品をつなげて確かめる。
 *  - テストごとに新しい空のデータベースファイルを作り、終わったら削除する（テスト同士が影響し合わない）。
 *
 * 対象: ReportService（検証と保存、一覧）→ ReportRepository → Database（PDO + SQLite）
 *       ReportController（HTTP の入口に近い層。応答の本文を確かめる）
 *
 * 注意: CLI では HTTP のステータスコード（200, 201, 422 など）を確かめられない。
 *       ステータスまで含めた確認は、機能テスト（Playwright）側で行う。
 */
final class ReportIntegrationTest extends TestCase
{
    /** テストごとに作る、空の SQLite ファイルのパス */
    private string $dbPath;

    /** テストの前に、空のデータベース（スキーマ込み）を用意する */
    protected function setUp(): void
    {
        parent::setUp();
        // 一時ファイルを作り、そのパスを SQLite の保存先にする
        $this->dbPath = (string) tempnam(sys_get_temp_dir(), 'report_it_');
        // 空ファイルのままでは SQLite として読めないので、接続時にスキーマを流してテーブルを作る
    }

    /** テストの後に、データベースファイルを削除する */
    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
        parent::tearDown();
    }

    /** 実物の SQLite に接続し、リポジトリを作る（テーブルが無ければ作られる） */
    private function repository(): ReportRepository
    {
        $schema = dirname(__DIR__, 2) . '/database/schema.sql';
        $pdo = Database::connect($this->dbPath, $schema);
        return new ReportRepository($pdo);
    }

    /** 検証を通る入力（全項目に値がある）を作る */
    private function validInput(string $name = '山田 太郎'): array
    {
        return [
            'name'        => $name,
            'project'     => 'データ作成',
            'site_status' => '作業中',
            'problem'     => 'なし',
        ];
    }

    /** 登録すると保存され、採番された id が返る */
    #[Test]
    public function registerSavesAndReturnsId(): void
    {
        $repo = $this->repository();

        $result = ReportService::register($repo, $this->validInput());

        $this->assertSame([], $result['errors']);
        $this->assertIsInt($result['id']);
        $this->assertSame(1, $repo->count());

        // 保存された行の内容を、DB から直接読んで確かめる
        $row = $repo->fetchPage(1, 20)[0];
        $this->assertSame($result['id'], (int) $row['id']);
        $this->assertSame('山田 太郎', $row['name']);
        $this->assertSame('データ作成', $row['project']);
        // 登録日時は「Y-m-d H:i:s」の形式で入っている
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $row['registered_at']);
    }

    /** 検証に失敗した入力は保存されない */
    #[Test]
    public function invalidInputIsNotSaved(): void
    {
        $repo = $this->repository();
        $input = $this->validInput();
        $input['name'] = '';

        $result = ReportService::register($repo, $input);

        $this->assertArrayHasKey('name', $result['errors']);
        $this->assertNull($result['id']);
        // 1 件も保存されていないことを、DB の件数で確かめる
        $this->assertSame(0, $repo->count());
    }

    /** 前後の空白は除いて保存される */
    #[Test]
    public function trimsSurroundingWhitespace(): void
    {
        $repo = $this->repository();

        ReportService::register($repo, $this->validInput('  山田 太郎  '));

        $this->assertSame('山田 太郎', $repo->fetchPage(1, 20)[0]['name']);
    }

    /** SQL の特殊文字を含む値もそのまま保存され、テーブルは壊れない */
    #[Test]
    public function specialCharactersAreStoredAsText(): void
    {
        $repo = $this->repository();
        $tricky = "O'Brien'); DROP TABLE reports; --";

        ReportService::register($repo, $this->validInput($tricky));

        // プレースホルダを使っているので、値は文字列としてそのまま入る
        $this->assertSame($tricky, $repo->fetchPage(1, 20)[0]['name']);
        $this->assertSame(1, $repo->count());
    }

    /** 一覧は登録の新しい順に 20 件ずつ分けて返る */
    #[Test]
    public function listIsNewestFirstAndPaged(): void
    {
        $repo = $this->repository();
        // 21 件登録する（1 ページ目は 20 件、2 ページ目は 1 件になる）
        for ($i = 1; $i <= 21; $i++) {
            ReportService::register($repo, $this->validInput("利用者{$i}"));
        }

        $first = ReportService::listPage($repo, '1');
        $this->assertSame(21, $first['total_count']);
        $this->assertSame(2, $first['total_pages']);
        $this->assertSame(1, $first['page']);
        $this->assertCount(20, $first['items']);
        // 新しい順なので、先頭は最後に登録した「利用者21」
        $this->assertSame('利用者21', $first['items'][0]['name']);

        $second = ReportService::listPage($repo, '2');
        $this->assertSame(2, $second['page']);
        $this->assertCount(1, $second['items']);
        // 2 ページ目の 1 件は、最初に登録された「利用者1」
        $this->assertSame('利用者1', $second['items'][0]['name']);
    }

    /** 件数が 0 件でも一覧は 1 ページ目の空の結果になる */
    #[Test]
    public function emptyListReturnsFirstPage(): void
    {
        $repo = $this->repository();

        $list = ReportService::listPage($repo, null);

        $this->assertSame(0, $list['total_count']);
        $this->assertSame(0, $list['total_pages']);
        $this->assertSame(1, $list['page']);
        $this->assertSame([], $list['items']);
    }

    /** 存在しないページを指定すると最後のページに寄せられる */
    #[Test]
    public function pageBeyondEndClampsToLastPage(): void
    {
        $repo = $this->repository();
        for ($i = 1; $i <= 21; $i++) {
            ReportService::register($repo, $this->validInput("利用者{$i}"));
        }

        $list = ReportService::listPage($repo, '99');

        $this->assertSame(2, $list['page']);
    }

    /** コントローラーは POST で登録し、応答の本文に id を返す */
    #[Test]
    public function controllerPostReturnsId(): void
    {
        $controller = new ReportController($this->repository());
        $body = json_encode($this->validInput(), JSON_THROW_ON_ERROR);

        // echo された応答を、出力バッファで受け取る
        ob_start();
        $controller->handle('POST', '/reports', $body, null);
        $output = (string) ob_get_clean();

        $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('id', $decoded);
        $this->assertIsInt($decoded['id']);
    }

    /** コントローラーは GET で一覧の本文を返す */
    #[Test]
    public function controllerGetReturnsList(): void
    {
        $repo = $this->repository();
        ReportService::register($repo, $this->validInput('山田 太郎'));
        $controller = new ReportController($repo);

        ob_start();
        $controller->handle('GET', '/reports', '', null);
        $output = (string) ob_get_clean();

        $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $decoded['total_count']);
        $this->assertSame('山田 太郎', $decoded['items'][0]['name']);
    }

    /** コントローラーは JSON でない本文に message を返す */
    #[Test]
    public function controllerInvalidJsonReturnsMessage(): void
    {
        $controller = new ReportController($this->repository());

        ob_start();
        $controller->handle('POST', '/reports', 'これは JSON ではない', null);
        $output = (string) ob_get_clean();

        $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('message', $decoded);
    }
}
