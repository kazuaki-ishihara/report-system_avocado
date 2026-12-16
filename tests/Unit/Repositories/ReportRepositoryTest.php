<?php

declare(strict_types=1);

use App\Repositories\ReportRepository;
use PHPUnit\Framework\TestCase;

/**
 * ReportRepositoryの単体テスト
 *
 * SQLiteのbusy／lockedエラーに対する再試行処理を検証する。
 * PDOと待機処理はモック・差し替えによって制御する。
 */
final class ReportRepositoryTest extends TestCase
{
    /**
     * SQLiteのエラーコードを設定したPDOExceptionを生成する。
     */
    private function createDatabaseException(
        int $errorCode,
        string $message,
    ): PDOException {
        $exception = new PDOException($message);
        $exception->errorInfo = [
            'HY000',
            $errorCode,
            $message,
        ];

        return $exception;
    }

    /**
     * UT-REPO-001
     *
     * 初回にbusyエラーが発生した後、再試行で成功すること。
     * 再試行前に100ms待機すること。
     */
    public function testUT_REPO_001_RetriesAfterBusyErrorAndSucceeds(): void
    {
        // INSERT用のPDOStatementをモック化する。
        $insertStatement = $this->createStub(PDOStatement::class);

        $insertExecuteCount = 0;

        $insertStatement->method('execute')
            ->willReturnCallback(
                function (?array $params = null) use (&$insertExecuteCount): bool {
                    $insertExecuteCount++;

                    // 初回は拡張BUSYエラーを発生させる。
                    if ($insertExecuteCount === 1) {
                        throw $this->createDatabaseException(
                            261,
                            'database is locked',
                        );
                    }

                    return true;
                },
            );

        // SELECT用のPDOStatementをモック化する。
        $selectStatement = $this->createMock(PDOStatement::class);

        $selectStatement->expects(self::once())
            ->method('execute')
            ->willReturn(true);

        // 保存後の取得結果を設定する。
        $selectStatement->method('fetch')
            ->willReturn([
                'id' => 1,
                'name' => 'テストユーザー',
            ]);

        // PDOをモック化する。
        $pdo = $this->createStub(PDO::class);

        // 1回目のprepareはINSERT用、2回目はSELECT用を返す。
        $pdo->method('prepare')
            ->willReturnOnConsecutiveCalls(
                $insertStatement,
                $selectStatement,
            );

        $pdo->method('lastInsertId')->willReturn('1');

        // 待機時間を記録する。
        $waitTimes = [];

        $wait = static function (int $milliseconds) use (&$waitTimes): void {
            $waitTimes[] = $milliseconds;
        };

        // Repositoryを生成する。
        $repository = new ReportRepository($pdo, $wait);

        // 保存処理を実行する。
        $result = $repository->save([
            'name' => 'テストユーザー',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ]);

        // INSERTがBUSYエラー後に再試行され、成功すること。
        self::assertSame(2, $insertExecuteCount);

        // 再試行前に100ms待機すること。
        self::assertSame([100], $waitTimes);

        // 保存後に取得したデータが返されること。
        self::assertSame('テストユーザー', $result['name']);
    }

    /**
     * UT-REPO-002
     *
     * 3回ともbusy／lockedエラーが発生した場合、
     * 合計3回で処理を中止して例外を伝達すること。
     */
    public function testUT_REPO_002_StopsAfterThreeBusyErrors(): void
    {
        // PDOStatementの実行をモック化する。
        $statement = $this->createStub(PDOStatement::class);

        $executeCount = 0;

        $lastException = $this->createDatabaseException(
            6,
            'database table is locked',
        );

        $statement->method('execute')
            ->willReturnCallback(
                function (?array $params = null) use (
                    &$executeCount,
                    $lastException
                ): bool {
                    $executeCount++;

                    throw $lastException;
                },
            );

        // PDOをモック化する。
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        // 待機時間を記録する。
        $waitTimes = [];

        $wait = static function (int $milliseconds) use (&$waitTimes): void {
            $waitTimes[] = $milliseconds;
        };

        $repository = new ReportRepository($pdo, $wait);

        // 例外が呼び出し元に伝達されること。
        try {
            $repository->save([
                'name' => 'テストユーザー',
                'project_name' => 'テスト案件',
                'work_status' => 'テスト作業',
                'issues' => '',
            ]);

            self::fail('PDOExceptionが発生する必要があります。');
        } catch (PDOException $exception) {
            self::assertSame($lastException, $exception);
        }

        // 合計3回で処理が終了すること。
        self::assertSame(3, $executeCount);

        // 再試行前の待機時間が100ms、200msであること。
        self::assertSame([100, 200], $waitTimes);
    }

    /**
     * UT-REPO-003
     *
     * busy／locked以外のDBエラーでは再試行せず、
     * 例外を呼び出し元に伝達すること。
     */
    public function testUT_REPO_003_DoesNotRetryOtherDatabaseErrors(): void
    {
        // PDOStatementの実行をモック化する。
        $statement = $this->createStub(PDOStatement::class);

        $executeCount = 0;

        $databaseException = $this->createDatabaseException(
            1,
            'no such table',
        );

        $statement->method('execute')
            ->willReturnCallback(
                function (?array $params = null) use (
                    &$executeCount,
                    $databaseException
                ): bool {
                    $executeCount++;

                    throw $databaseException;
                },
            );

        // PDOをモック化する。
        $pdo = $this->createStub(PDO::class);
        $pdo->method('prepare')->willReturn($statement);

        // 待機時間を記録する。
        $waitTimes = [];

        $wait = static function (int $milliseconds) use (&$waitTimes): void {
            $waitTimes[] = $milliseconds;
        };

        $repository = new ReportRepository($pdo, $wait);

        // 例外が伝達され、再試行されないこと。
        try {
            $repository->save([
                'name' => 'テストユーザー',
                'project_name' => 'テスト案件',
                'work_status' => 'テスト作業',
                'issues' => '',
            ]);

            self::fail('PDOExceptionが発生する必要があります。');
        } catch (PDOException $exception) {
            self::assertSame($databaseException, $exception);
        }

        // 実行は初回の1回だけであること。
        self::assertSame(1, $executeCount);

        // 待機処理が呼び出されていないこと。
        self::assertSame([], $waitTimes);
    }

    /**
     * UT-REPO-004
     *
     * 保存後のSELECTでfetch()がfalseを返した場合、
     * RuntimeExceptionが送出されること。
     */
    public function testUT_REPO_004_ThrowsExceptionWhenSavedReportCannotBeFetched(): void
    {
        // INSERT用のPDOStatementをスタブ化する。
        $insertStatement = $this->createStub(PDOStatement::class);

        $insertStatement->method('execute')
            ->willReturn(true);

        // SELECT用のPDOStatementをモック化する。
        $selectStatement = $this->createMock(PDOStatement::class);

        $selectStatement->expects(self::once())
            ->method('execute')
            ->willReturn(true);

        // 保存後の取得結果がfalseになるように設定する。
        $selectStatement->expects(self::once())
            ->method('fetch')
            ->with(PDO::FETCH_ASSOC)
            ->willReturn(false);

        // PDOをスタブ化する。
        $pdo = $this->createStub(PDO::class);

        // 1回目のprepareはINSERT用、2回目はSELECT用を返す。
        $pdo->method('prepare')
            ->willReturnOnConsecutiveCalls(
                $insertStatement,
                $selectStatement,
            );

        $pdo->method('lastInsertId')->willReturn('1');

        $repository = new ReportRepository($pdo);

        // fetch()がfalseの場合、RuntimeExceptionが送出されること。
        $this->expectException(RuntimeException::class);

        $repository->save([
            'name' => 'テストユーザー',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ]);
    }

    /**
     * UT-REPO-005
     *
     * レポート一覧を取得し、作成日時の降順で取得するSQLが
     * 実行され、取得したレコード配列が返されること。
     */
    public function testUT_REPO_005_FindsAllReportsInCreatedAtDescendingOrder(): void
    {
        // 一覧取得結果を設定する。
        $reports = [
            ['id' => 2, 'name' => 'ユーザーB'],
            ['id' => 1, 'name' => 'ユーザーA'],
        ];

        // 一覧取得用のPDOStatementをモック化する。
        $statement = $this->createMock(PDOStatement::class);

        $statement->expects(self::once())
            ->method('execute')
            ->with([])
            ->willReturn(true);

        $statement->expects(self::once())
            ->method('fetchAll')
            ->with(PDO::FETCH_ASSOC)
            ->willReturn($reports);

        // PDOが一覧取得SQLを準備することを確認する。
        $pdo = $this->createMock(PDO::class);

        $pdo->expects(self::once())
            ->method('prepare')
            ->with(self::callback(
                static fn(string $sql): bool
                    => str_contains($sql, 'ORDER BY created_at DESC'),
            ))
            ->willReturn($statement);

        $repository = new ReportRepository($pdo);

        // 一覧取得結果がそのまま返されること。
        self::assertSame($reports, $repository->findAll());
    }

    /**
     * UT-REPO-006
     *
     * 指定IDのレポートを取得し、取得したレコード配列が
     * 返されること。
     */
    public function testUT_REPO_006_FindsReportById(): void
    {
        $reportId = 10;

        // 詳細取得結果を設定する。
        $report = [
            'id' => $reportId,
            'name' => 'テストユーザー',
        ];

        // 詳細取得用のPDOStatementをモック化する。
        $statement = $this->createMock(PDOStatement::class);

        $statement->expects(self::once())
            ->method('execute')
            ->with([':id' => $reportId])
            ->willReturn(true);

        $statement->expects(self::once())
            ->method('fetch')
            ->with(PDO::FETCH_ASSOC)
            ->willReturn($report);

        // 指定IDを条件とするSQLが準備されることを確認する。
        $pdo = $this->createMock(PDO::class);

        $pdo->expects(self::once())
            ->method('prepare')
            ->with(self::callback(
                static fn(string $sql): bool
                    => str_contains($sql, 'WHERE id = :id'),
            ))
            ->willReturn($statement);

        $repository = new ReportRepository($pdo);

        // 指定IDのレポートが返されること。
        self::assertSame($report, $repository->findById($reportId));
    }

    /**
     * UT-REPO-007
     *
     * 指定IDのレポートが存在しない場合、
     * nullが返されること。
     */
    public function testUT_REPO_007_ReturnsNullWhenReportDoesNotExist(): void
    {
        $reportId = 999;

        // 該当レポートが存在しない状態を設定する。
        $statement = $this->createMock(PDOStatement::class);

        $statement->expects(self::once())
            ->method('execute')
            ->with([':id' => $reportId])
            ->willReturn(true);

        $statement->expects(self::once())
            ->method('fetch')
            ->with(PDO::FETCH_ASSOC)
            ->willReturn(false);

        // 指定IDを条件とするSQLが準備されることを確認する。
        $pdo = $this->createMock(PDO::class);

        $pdo->expects(self::once())
            ->method('prepare')
            ->with(self::callback(
                static fn(string $sql): bool
                    => str_contains($sql, 'WHERE id = :id'),
            ))
            ->willReturn($statement);

        $repository = new ReportRepository($pdo);

        // 対象が存在しない場合はnullが返されること。
        self::assertNull($repository->findById($reportId));
    }
}
