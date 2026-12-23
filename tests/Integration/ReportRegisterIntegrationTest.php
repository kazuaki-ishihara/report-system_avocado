<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * 結合テスト：報告登録・一覧（HTTP → API → 入力・検証 → SQLite）
 * 設計：テスト設計 3.2（IT-001 〜 IT-019。IT-018 は欠番）
 *
 * 方式：
 * - テストごとに、組み込みサーバー（php -S）で public/ を起動し、HTTP で要求を送る。
 * - DB は、テストごとに作る一時ファイル（SQLite）を使う。
 * - 組み込みサーバーには、環境変数 REPORT_DB_PATH で DB のパスを渡す（仮案。製品側の設定名）。
 * - テストの後、起動したサーバーのプロセスだけを停止する。
 *
 * 製品コード（public/api/index.php など）は、この工程ではまだ存在しない。
 * そのため、このテストは失敗する（期待どおりの失敗）。
 */
final class ReportRegisterIntegrationTest extends TestCase
{
    private const DB_ENV_NAME = 'REPORT_DB_PATH';

    private const SCHEMA_SQL = 'CREATE TABLE reports (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        project_name TEXT NOT NULL,
        work_status TEXT NOT NULL,
        issue TEXT NOT NULL,
        registered_at TEXT NOT NULL
    )';

    private const MSG_NAME_REQUIRED = '氏名を入力してください。';
    private const MSG_SAVE_FAILED = '登録できませんでした。時間をおいて再度お試しください。';
    private const MSG_LIST_FAILED = '一覧を表示できませんでした。時間をおいて再度お試しください。';

    /** @var resource|null 組み込みサーバーのプロセス（proc_open の戻り値） */
    private $server = null;

    /** @var string このテストで使う DB ファイルのパス（サーバーに REPORT_DB_PATH として渡す） */
    private string $dbPath = '';

    /** @var list<string> テスト後に削除する一時ファイル */
    private array $tempFiles = [];

    /**
     * 正しい登録値（4項目すべてが入力規則を満たす）。
     * 各テストは、このうち一部だけを書き換えて使う。
     *
     * @var array<string, mixed>
     */
    private const VALID_VALUES = [
        'name' => '山田 太郎',
        'projectName' => '基幹システム刷新',
        'workStatus' => '要件定義の書面作成',
        'issue' => '仕様の確認待ち',
    ];

    /**
     * 各テストの後始末。起動したサーバーだけを止め、一時ファイルを消す。
     * 書き込み不可（0444）にしたファイルは、消す前に 0644 に戻す。
     */
    protected function tearDown(): void
    {
        // 起動したサーバーのプロセスを終了し、リソースを閉じる
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        $this->server = null;

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @chmod($file, 0644);
                @unlink($file);
            }
        }
        $this->tempFiles = [];
    }

    // ------------------------------------------------------------------
    // 登録（POST /api/reports）
    // ------------------------------------------------------------------

    /**
     * IT-001：正しい4項目を POST すると 201 と id が返り、1件保存される。
     * 前提条件：テスト用の空の DB。
     * 操作手順：POST /api/reports に4項目の正しい値を JSON で送る。
     * 期待結果：ステータス 201、本文は {"id": 1}。reports に1件追加される。
     */
    public function testIT001PostValidValuesReturns201AndSavesOneRow(): void
    {
        $this->startServer($this->createEmptyDb());

        [$status, $body] = $this->request('POST', '/api/reports', self::VALID_VALUES);

        $this->assertSame(201, $status);
        $this->assertSame(['id' => 1], $this->decode($body));
        $this->assertSame(1, $this->countRows());
    }

    /**
     * IT-002：氏名が空だと 422 になり、保存されない。
     * 前提条件：テスト用の空の DB。
     * 操作手順：氏名を空にして POST /api/reports を送る。
     * 期待結果：ステータス 422。本文の errors に name があり、メッセージは「氏名を入力してください。」。件数は変わらない。
     */
    public function testIT002EmptyNameReturns422AndDoesNotSave(): void
    {
        $this->startServer($this->createEmptyDb());

        $values = self::VALID_VALUES;
        $values['name'] = '';
        [$status, $body] = $this->request('POST', '/api/reports', $values);

        $this->assertSame(422, $status);
        $this->assertSame(self::MSG_NAME_REQUIRED, $this->decode($body)['errors']['name'] ?? null);
        $this->assertSame(0, $this->countRows());
    }

    /**
     * IT-003：氏名が空、案件名が101文字だと 422 になり、各項目に1件のメッセージが付く。
     * 前提条件：テスト用の空の DB。
     * 操作手順：氏名を空、案件名を101文字にして POST を送る。
     * 期待結果：ステータス 422。errors に name と projectName があり、各1件のメッセージ。件数は変わらない。
     */
    public function testIT003EmptyNameAndLongProjectNameReturnBothErrors(): void
    {
        $this->startServer($this->createEmptyDb());

        $values = self::VALID_VALUES;
        $values['name'] = '';
        $values['projectName'] = str_repeat('あ', 101);
        [$status, $body] = $this->request('POST', '/api/reports', $values);

        $this->assertSame(422, $status);
        $errors = $this->decode($body)['errors'] ?? [];
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('projectName', $errors);
        $this->assertIsString($errors['name']);
        $this->assertIsString($errors['projectName']);
        $this->assertSame(0, $this->countRows());
    }

    /**
     * IT-004：DB に書き込めないと 500 になり、汎用メッセージが返る。
     * 前提条件：テスト用 DB の reports テーブルはあるが、ファイルを書き込み不可にする（保存に失敗する状態）。
     * 操作手順：正しい値で POST を送る。
     * 期待結果：ステータス 500。本文は {"message": "登録できませんでした。時間をおいて再度お試しください。"}。
     * 注意：root で実行すると書き込み不可の設定が効かないため、その場合は失敗（または未実施）として扱う。
     */
    public function testIT004WriteFailureReturns500WithGenericMessage(): void
    {
        $this->startServer($this->createDbWithSchema());
        // DB ファイルを読み取り専用にして、保存（INSERT）を失敗させる
        chmod($this->dbPath, 0444);

        [$status, $body] = $this->request('POST', '/api/reports', self::VALID_VALUES);

        $this->assertSame(500, $status);
        $this->assertSame(['message' => self::MSG_SAVE_FAILED], $this->decode($body));
    }

    /**
     * IT-005：保存に失敗したときの本文に、SQL 文、ファイルのパス、例外の文言を含まない。
     * 前提条件：IT-004 と同じ状態。
     * 操作手順：IT-004 の応答の本文を確認する。
     * 期待結果：本文に SQL 文、ファイルのパス、例外の文言（SQLSTATE、Exception など）を含まない。
     */
    public function testIT005FailureBodyHasNoSqlPathOrExceptionText(): void
    {
        $this->startServer($this->createDbWithSchema());
        // IT-004 と同じく、保存を失敗させる
        chmod($this->dbPath, 0444);

        [, $body] = $this->request('POST', '/api/reports', self::VALID_VALUES);

        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertStringNotContainsString('INSERT', $body);
        $this->assertStringNotContainsString('reports', $body);
        $this->assertStringNotContainsString($this->dbPath, $body);
        $this->assertStringNotContainsString('Exception', $body);
        $this->assertStringNotContainsString('.php', $body);
    }

    /**
     * IT-013：氏名に SQL 文の断片を含めても、値として保存され、テーブルは壊れない。
     * 前提条件：テスト用の空の DB。
     * 操作手順：name に「'); DROP TABLE reports; --」を含む値で POST を送り、続けて GET を送る。
     * 期待結果：POST は 201。reports は存在し続ける。GET で、値がそのまま1件保存されて返る。
     */
    public function testIT013SqlTextInNameIsStoredAsValue(): void
    {
        $this->startServer($this->createEmptyDb());
        // SQL 文の断片。文字列として保存されれば、SQL として実行されていないことになる
        $malicious = "'); DROP TABLE reports; --";

        $values = self::VALID_VALUES;
        $values['name'] = $malicious;
        [$status] = $this->request('POST', '/api/reports', $values);
        $this->assertSame(201, $status);

        $this->assertSame(1, $this->countRows(), 'reports テーブルが存在し、1件ある必要がある');

        [$listStatus, $listBody] = $this->request('GET', '/api/reports');
        $this->assertSame(200, $listStatus);
        $items = $this->decode($listBody)['items'] ?? [];
        $this->assertCount(1, $items);
        $this->assertSame($malicious, $items[0]['name'] ?? null);
    }

    /**
     * IT-016：同じ値を2回 POST すると、両方とも保存され、id は異なる。
     * 前提条件：テスト用の空の DB。
     * 操作手順：同じ4項目の値で POST を2回送る。
     * 期待結果：2回とも 201。id は異なる。reports の件数は2件。
     */
    public function testIT016SameValuesTwiceSavesTwoRowsWithDifferentIds(): void
    {
        $this->startServer($this->createEmptyDb());

        [$status1, $body1] = $this->request('POST', '/api/reports', self::VALID_VALUES);
        [$status2, $body2] = $this->request('POST', '/api/reports', self::VALID_VALUES);

        $this->assertSame(201, $status1);
        $this->assertSame(201, $status2);
        $id1 = $this->decode($body1)['id'] ?? null;
        $id2 = $this->decode($body2)['id'] ?? null;
        $this->assertNotNull($id1);
        $this->assertNotSame($id1, $id2);
        $this->assertSame(2, $this->countRows());
    }

    /**
     * IT-019：登録日時（registered_at）は「YYYY-MM-DD HH:MM:SS」の日本時間で、登録の前後の範囲に入る。
     * 前提条件：テスト用の空の DB。
     * 操作手順：正しい値で POST を送り、その前後の時刻を記録する。reports の registered_at を確認する。
     * 期待結果：registered_at は「YYYY-MM-DD HH:MM:SS」の形式で、記録した前後の日本時間の範囲に含まれる。
     */
    public function testIT019RegisteredAtIsJstFormatWithinRequestWindow(): void
    {
        $this->startServer($this->createEmptyDb());

        // 登録の前後の日本時間を記録し、registered_at がその間に入るかを後で確認する
        $before = $this->nowJst();
        [$status] = $this->request('POST', '/api/reports', self::VALID_VALUES);
        $after = $this->nowJst();

        $this->assertSame(201, $status);
        $registeredAt = $this->fetchValue('SELECT registered_at FROM reports LIMIT 1');
        $this->assertIsString($registeredAt);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $registeredAt);
        // 「YYYY-MM-DD HH:MM:SS」形式の文字列は、辞書順で比較すると時刻順になる
        $this->assertGreaterThanOrEqual($before, $registeredAt);
        $this->assertLessThanOrEqual($after, $registeredAt);
    }

    /**
     * IT-016 の補足は上記に含む。IT-018 は欠番のため定義しない。
     */

    // ------------------------------------------------------------------
    // 一覧（GET /api/reports）
    // ------------------------------------------------------------------

    /**
     * IT-006：0件のとき、items は空、page は1、totalPages と totalCount は0。
     * 前提条件：テスト用の空の DB。
     * 操作手順：GET /api/reports を送る。
     * 期待結果：ステータス 200。本文は items が空、page が1、totalPages が0、totalCount が0。
     */
    public function testIT006EmptyListReturnsZeroCounts(): void
    {
        $this->startServer($this->createEmptyDb());

        [$status, $body] = $this->request('GET', '/api/reports');

        $this->assertSame(200, $status);
        $data = $this->decode($body);
        $this->assertSame([], $data['items'] ?? null);
        $this->assertSame(1, $data['page'] ?? null);
        $this->assertSame(0, $data['totalPages'] ?? null);
        $this->assertSame(0, $data['totalCount'] ?? null);
    }

    /**
     * IT-007：登録日時の新しい順に並び、同じ日時は id の降順になる。
     * 前提条件：テスト用 DB に3件を直接投入する。id1 は「2026-12-17 10:00:00」、id2 は「2026-12-17 10:00:00」、id3 は「2026-12-17 09:00:00」。
     * 操作手順：GET /api/reports を送る。
     * 期待結果：items の順は id2、id1、id3。
     */
    public function testIT007ListOrderIsRegisteredAtDescThenIdDesc(): void
    {
        $this->startServer($this->createDbWithRows([
            ['name' => 'A', 'registered_at' => '2026-12-17 10:00:00'],
            ['name' => 'B', 'registered_at' => '2026-12-17 10:00:00'],
            ['name' => 'C', 'registered_at' => '2026-12-17 09:00:00'],
        ]));

        [, $body] = $this->request('GET', '/api/reports');

        // 応答の items から id だけを取り出して、並び順を比べる
        $ids = array_map(static fn (array $item): mixed => $item['id'] ?? null, $this->decode($body)['items'] ?? []);
        $this->assertSame([2, 1, 3], $ids);
    }

    /**
     * IT-008：21件あるとき、1ページは20件、総ページ数は2、総件数は21。2ページ目は1件。
     * 前提条件：テスト用 DB に21件を投入する。
     * 操作手順：GET /api/reports?page=1 と ?page=2 を送る。
     * 期待結果：page1 は20件、totalPages は2、totalCount は21。page2 は1件。
     */
    public function testIT008PagesHold20ThenRemainder(): void
    {
        $this->startServer($this->createDbWithRows($this->rows(21)));

        [$status1, $body1] = $this->request('GET', '/api/reports?page=1');
        [$status2, $body2] = $this->request('GET', '/api/reports?page=2');

        $this->assertSame(200, $status1);
        $data1 = $this->decode($body1);
        $this->assertCount(20, $data1['items'] ?? []);
        $this->assertSame(2, $data1['totalPages'] ?? null);
        $this->assertSame(21, $data1['totalCount'] ?? null);

        $this->assertSame(200, $status2);
        $this->assertCount(1, $this->decode($body2)['items'] ?? []);
    }

    /**
     * IT-009：範囲外のページ（page=99）は最後のページとして扱われる。
     * 前提条件：IT-008 と同じ DB（21件）。
     * 操作手順：GET /api/reports?page=99 を送る。
     * 期待結果：最後のページ（page は2）の1件が返る。page は2。
     */
    public function testIT009OutOfRangePageReturnsLastPage(): void
    {
        $this->startServer($this->createDbWithRows($this->rows(21)));

        [$status, $body] = $this->request('GET', '/api/reports?page=99');

        $this->assertSame(200, $status);
        $data = $this->decode($body);
        $this->assertSame(2, $data['page'] ?? null);
        $this->assertCount(1, $data['items'] ?? []);
    }

    /**
     * IT-010：page が数値でないときは1ページ目として扱われる。
     * 前提条件：IT-008 と同じ DB（21件）。
     * 操作手順：GET /api/reports?page=abc を送る。
     * 期待結果：page は1の20件が返る。ステータス 200。
     */
    public function testIT010NonNumericPageReturnsFirstPage(): void
    {
        $this->startServer($this->createDbWithRows($this->rows(21)));

        [$status, $body] = $this->request('GET', '/api/reports?page=abc');

        $this->assertSame(200, $status);
        $data = $this->decode($body);
        $this->assertSame(1, $data['page'] ?? null);
        $this->assertCount(20, $data['items'] ?? []);
    }

    /**
     * IT-012：一覧の1件に、4項目、登録日時（表示用の形式）が含まれる。
     * 前提条件：テスト用 DB に、4項目と登録日時「2026-12-17 10:00:00」を持つ1件を直接投入する。
     * 操作手順：GET /api/reports を送る。
     * 期待結果：items の1件に name、projectName、workStatus、issue、registeredAt（「2026年12月17日 10:00」）が含まれる。
     */
    public function testIT012ListItemHasFieldsAndDisplayDate(): void
    {
        $this->startServer($this->createDbWithRows([
            [
                'name' => '山田 太郎',
                'project_name' => '基幹システム刷新',
                'work_status' => '要件定義の書面作成',
                'issue' => '仕様の確認待ち',
                'registered_at' => '2026-12-17 10:00:00',
            ],
        ]));

        [, $body] = $this->request('GET', '/api/reports');

        $item = $this->decode($body)['items'][0] ?? [];
        $this->assertSame('山田 太郎', $item['name'] ?? null);
        $this->assertSame('基幹システム刷新', $item['projectName'] ?? null);
        $this->assertSame('要件定義の書面作成', $item['workStatus'] ?? null);
        $this->assertSame('仕様の確認待ち', $item['issue'] ?? null);
        $this->assertSame('2026年12月17日 10:00', $item['registeredAt'] ?? null);
    }

    /**
     * IT-017：DB に接続できないと一覧は 500 になり、汎用メッセージが返る。
     * 前提条件：DB に接続できない状態（存在しないフォルダのパスを設定する）。
     * 操作手順：GET /api/reports を送る。
     * 期待結果：ステータス 500。本文は {"message": "一覧を表示できませんでした。時間をおいて再度お試しください。"}。
     */
    public function testIT017ListFailureReturns500WithGenericMessage(): void
    {
        $this->startServer('/nonexistent-report-dir-' . bin2hex(random_bytes(4)) . '/reports.sqlite');

        [$status, $body] = $this->request('GET', '/api/reports');

        $this->assertSame(500, $status);
        $this->assertSame(['message' => self::MSG_LIST_FAILED], $this->decode($body));
    }

    /**
     * IT-015：DB に接続できないときの応答は、IT-017 と同じ内容で、例外の詳細を含まない。
     * 前提条件：接続先の DB を、存在しないフォルダのパスに設定する。
     * 操作手順：GET /api/reports を送る。
     * 期待結果：IT-017 と同じ内容が返る。パス、SQL、例外の文言を含まない。
     */
    public function testIT015ConnectionFailureBodyHasNoDetails(): void
    {
        $path = '/nonexistent-report-dir-' . bin2hex(random_bytes(4)) . '/reports.sqlite';
        $this->startServer($path);

        [$status, $body] = $this->request('GET', '/api/reports');

        $this->assertSame(500, $status);
        $this->assertSame(['message' => self::MSG_LIST_FAILED], $this->decode($body));
        $this->assertStringNotContainsString($path, $body);
        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertStringNotContainsString('Exception', $body);
    }

    /**
     * IT-014：DB ファイルも reports テーブルもない状態で最初の接続をすると、テーブルが作られる。
     * 前提条件：DB ファイルがなく、reports テーブルもない状態。
     * 操作手順：最初の接続で GET /api/reports を送る。
     * 期待結果：reports テーブルが作られる。列名、型、必須、主キー（id は自動採番）が詳細設計（detailed-design-data.md 2.）と一致する。
     */
    public function testIT014FirstConnectionCreatesReportsTableWithDesignedColumns(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/report-it014-' . bin2hex(random_bytes(4)) . '.sqlite';
        $this->tempFiles[] = $this->dbPath;
        $this->assertFileDoesNotExist($this->dbPath);
        $this->startServer($this->dbPath);

        // 最初の接続で、サーバー側がテーブルを作る想定
        [$status] = $this->request('GET', '/api/reports');

        $this->assertSame(200, $status);
        $pdo = new PDO('sqlite:' . $this->dbPath);
        // PRAGMA table_info で列の定義（名前、型、NOT NULL、主キー）を取得する
        $columns = $pdo->query('PRAGMA table_info(reports)')->fetchAll(PDO::FETCH_ASSOC);
        // 列名をキーにして、設計と比べやすい形に整える
        $actual = [];
        foreach ($columns as $column) {
            $actual[$column['name']] = [
                'type' => $column['type'],
                'notnull' => (int) $column['notnull'],
                'pk' => (int) $column['pk'],
            ];
        }
        $this->assertSame([
            'id' => ['type' => 'INTEGER', 'notnull' => 0, 'pk' => 1],
            'name' => ['type' => 'TEXT', 'notnull' => 1, 'pk' => 0],
            'project_name' => ['type' => 'TEXT', 'notnull' => 1, 'pk' => 0],
            'work_status' => ['type' => 'TEXT', 'notnull' => 1, 'pk' => 0],
            'issue' => ['type' => 'TEXT', 'notnull' => 1, 'pk' => 0],
            'registered_at' => ['type' => 'TEXT', 'notnull' => 1, 'pk' => 0],
        ], $actual);
        // PRAGMA では AUTOINCREMENT を判別できないため、テーブル定義の SQL 文を検索する
        $autoIncrement = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'reports' AND sql LIKE '%AUTOINCREMENT%'")->fetchColumn();
        $this->assertSame('reports', $autoIncrement, 'id は AUTOINCREMENT で自動採番される必要がある');
    }

    // ------------------------------------------------------------------
    // 経路（404、405）
    // ------------------------------------------------------------------

    /**
     * IT-011：対応しないパスは 404、対応しないメソッドは 405 になり、本文は JSON で例外の情報を含まない。
     * 前提条件：なし（テスト用の空の DB）。
     * 操作手順：GET /api/unknown と PUT /api/reports を送る。
     * 期待結果：それぞれ 404、405。本文は JSON で、例外の情報を含まない。
     */
    public function testIT011UnknownPathReturns404AndUnsupportedMethodReturns405(): void
    {
        $this->startServer($this->createEmptyDb());

        // 存在しないパス（GET）と、対応しないメソッド（PUT）を送る
        [$status404, $body404] = $this->request('GET', '/api/unknown');
        [$status405, $body405] = $this->request('PUT', '/api/reports', self::VALID_VALUES);

        $this->assertSame(404, $status404);
        $this->assertNotNull(json_decode($body404, true, 512, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Exception', $body404);
        $this->assertSame(405, $status405);
        $this->assertNotNull(json_decode($body405, true, 512, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Exception', $body405);
    }

    // ------------------------------------------------------------------
    // 補助
    // ------------------------------------------------------------------

    /**
     * 空の DB ファイルを作り、そのパスを返す（テーブルは作らない。F-10 が接続時に作る）。
     * tempnam() は空のファイルを作るので、SQLite はそれを空の DB として開く。
     */
    private function createEmptyDb(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'report-it-');
        $this->assertIsString($path);
        $this->tempFiles[] = $path;
        $this->dbPath = $path;

        return $path;
    }

    /**
     * reports テーブルを作った DB ファイルを作り、そのパスを返す。
     * テーブルは詳細設計（D-01）の定義（SCHEMA_SQL）どおりに作る。
     */
    private function createDbWithSchema(): string
    {
        $path = $this->createEmptyDb();
        // テストの前提として、テスト側から直接 DDL を実行する
        $pdo = new PDO('sqlite:' . $path);
        $pdo->exec(self::SCHEMA_SQL);

        return $path;
    }

    /**
     * reports テーブルを作り、行を直接投入した DB ファイルを作り、そのパスを返す。
     *
     * @param list<array<string, mixed>> $rows 投入する行（不足する項目は既定値で補う）
     */
    private function createDbWithRows(array $rows): string
    {
        $path = $this->createDbWithSchema();
        $pdo = new PDO('sqlite:' . $path);
        // プレースホルダ（:name など）を使うので、値は SQL 文として解釈されない
        $stmt = $pdo->prepare(
            'INSERT INTO reports (name, project_name, work_status, issue, registered_at)
             VALUES (:name, :project_name, :work_status, :issue, :registered_at)'
        );
        // 行ごとに、指定がない項目は既定値（正しい登録値）で補って投入する
        foreach ($rows as $row) {
            $stmt->execute([
                ':name' => $row['name'] ?? '山田 太郎',
                ':project_name' => $row['project_name'] ?? '基幹システム刷新',
                ':work_status' => $row['work_status'] ?? '要件定義の書面作成',
                ':issue' => $row['issue'] ?? '仕様の確認待ち',
                ':registered_at' => $row['registered_at'] ?? '2026-12-17 10:00:00',
            ]);
        }

        return $path;
    }

    /**
     * 指定件数の行データを作る（登録日時は1件ごとに1秒ずつずらす）。
     *
     * @return list<array<string, mixed>>
     */
    private function rows(int $count): array
    {
        $rows = [];
        $base = new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('Asia/Tokyo'));
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                'name' => '報告者' . ($i + 1),
                'registered_at' => $base->modify('+' . $i . ' seconds')->format('Y-m-d H:i:s'),
            ];
        }

        return $rows;
    }

    /**
     * 組み込みサーバー（php -S）を、public/ を公開する形で起動し、応答できるまで待つ。
     *
     * 処理の流れ：
     * 1. 空いているポートを選ぶ。
     * 2. 現在の環境変数を引き継ぎ、REPORT_DB_PATH にこのテストの DB のパスを足す。
     * 3. 作業フォルダをプロジェクト直下にして、php -S を別プロセスで起動する。
     * 4. 最長5秒、接続できるまで 50ms ごとに確認する。接続できなければテストを失敗にする。
     *
     * 引数 $dbPath は、サーバーが参照する DB ファイルのパス。
     */
    private function startServer(string $dbPath): void
    {
        $this->dbPath = $dbPath;
        $port = $this->freePort();
        // このファイル（tests/Integration）から2つ上がプロジェクト直下
        $root = dirname(__DIR__, 2);

        // 現在の環境変数に、DB のパスを追加して子プロセスへ渡す
        $env = getenv();
        $env[self::DB_ENV_NAME] = $dbPath;

        // 標準入出力は /dev/null に捨てる（テストの出力を汚さないため）
        // $pipes は、この方式では使わない（渡すだけ）
        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root . '/public'],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', '/dev/null', 'w'],
            ],
            $pipes,
            $root,
            $env
        );
        $this->assertIsResource($this->server, '組み込みサーバーを起動できない');

        // request() が使うポートを保存しておく
        $this->port = $port;
        // サーバーが起動して接続を受け付けるまで、短い間隔で待つ
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket !== false) {
                // 接続できたら、確認用の接続を閉じて準備完了
                fclose($socket);

                return;
            }
            usleep(50000);
        }
        // 5秒たっても応答がない。製品コードが無い場合もここで失敗する
        $this->fail('組み込みサーバーが応答しない（public/ や製品コードが未作成の可能性）');
    }

    /**
     * 組み込みサーバーの接続先ポート（startServer() で設定し、request() で使う）。
     * 宣言は、startServer() を含むメソッド群の後ろに置いている。
     */
    private int $port = 0;

    /**
     * 空いているポート番号を1つ返す。
     *
     * 127.0.0.1 の port 0 で一時的に待ち受けると、OS が空いているポートを割り当てる。
     * そのポート番号を読み取り、すぐ閉じて返す（閉じた直後に使うため、まれに競合する場合がある）。
     */
    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($socket);
        // 割り当てられた「127.0.0.1:ポート番号」の文字列を取得する
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->assertIsString($name);

        // 末尾の「:」より後ろがポート番号
        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /**
     * HTTP で要求を送り、[ステータス, 本文] を返す。
     *
     * 4xx や 5xx の応答も、例外にせず結果として返す（ignore_errors = true）。
     * 接続そのものに失敗した場合は、テストを失敗にする。
     *
     * @param array<string, mixed>|null $json 本文（JSON で送る）
     * @return array{0: int, 1: string}
     */
    private function request(string $method, string $path, ?array $json = null): array
    {
        // file_get_contents() で HTTP を送るための設定
        $options = [
            'http' => [
                'method' => $method,
                'header' => "Accept: application/json\r\n",
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ];
        // 本文がある場合は、JSON にして Content-Type を付ける（日本語はそのまま送る）
        if ($json !== null) {
            $options['http']['header'] .= "Content-Type: application/json\r\n";
            $options['http']['content'] = json_encode($json, JSON_UNESCAPED_UNICODE);
        }

        // 応答の本文を取得する。接続できなければ false になり、ここで失敗する
        $body = @file_get_contents(
            'http://127.0.0.1:' . $this->port . $path,
            false,
            stream_context_create($options)
        );
        $this->assertIsString($body, $method . ' ' . $path . ' に応答がない');

        // file_get_contents() が自動で設定する $http_response_header から、ステータス行（例：HTTP/1.1 201 Created）を探す
        // リダイレクトがあると行が複数になるため、最後に見つかった値を使う
        $status = 0;
        foreach ($http_response_header as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
            }
        }

        return [$status, $body];
    }

    /**
     * JSON の本文を連想配列にする。
     * JSON として読めない場合や、配列でない場合は空の配列を返す。
     * そのため、欠けた項目は呼び出し側の ?? で既定値になり、後の assert で失敗として見える。
     *
     * @return array<string, mixed>
     */
    private function decode(string $body): array
    {
        $data = json_decode($body, true);

        return is_array($data) ? $data : [];
    }

    /**
     * 現在の DB の reports の件数を返す（テストの後に、保存されたかを確認するため）。
     */
    private function countRows(): int
    {
        return (int) $this->fetchValue('SELECT COUNT(*) FROM reports');
    }

    /**
     * SQL を1回実行し、最初の行の最初の列の値を返す。
     * テスト側から、サーバーが保存した内容を直接読むために使う。
     */
    private function fetchValue(string $sql): mixed
    {
        // テスト専用の接続を新しく開く（サーバーとは別の接続）
        $pdo = new PDO('sqlite:' . $this->dbPath);

        return $pdo->query($sql)->fetchColumn();
    }

    /**
     * 現在の日本時間を「YYYY-MM-DD HH:MM:SS」の文字列で返す（IT-019 の範囲判定に使う）。
     */
    private function nowJst(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Tokyo')))->format('Y-m-d H:i:s');
    }
}
