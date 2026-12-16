<?php

declare(strict_types=1);

use App\Database\Connection;
use PHPUnit\Framework\TestCase;

/**
 * Connectionクラスの単体テスト
 */
final class ConnectionTest extends TestCase
{
    /**
     * UT-CON-001：不正なパス
     *
     * データベースファイルのパスが不正な場合、
     * RuntimeExceptionが送出されることを確認する。
     *
     * また、パス検証に失敗した時点で処理が終了し、
     * PDOファクトリーが呼び出されないことも確認する。
     *
     * 検証対象：
     * ・空文字
     * ・相対パス
     * ・シンボリックリンク
     */
    public function testUT_CON_001_RejectsInvalidPaths(): void
    {
        // シンボリックリンクの検証に使用する一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // 実ファイルと、そのファイルを参照するシンボリックリンクを用意する。
        $targetFile = $tempDirectory . '/target.sqlite';
        $symlinkPath = $tempDirectory . '/link.sqlite';

        self::assertNotFalse(file_put_contents($targetFile, ''));

        self::assertTrue(symlink($targetFile, $symlinkPath));

        // パス検証で拒否されるべき3種類の入力を用意する。
        $invalidPaths = [
            '空文字' => '',
            '相対パス' => 'data/reports.sqlite',
            'シンボリックリンク' => $symlinkPath,
        ];

        // PDOファクトリーが呼び出された回数を記録する。
        $factoryCallCount = 0;

        // 不正なパスの場合はPDO生成処理まで到達しない想定のため、
        // 呼び出された場合には例外を発生させてテストの失敗を明確にする。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$factoryCallCount): PDO {
            $factoryCallCount++;

            throw new LogicException(
                '不正なパスではPDOファクトリーが呼び出されてはいけません。',
            );
        };

        try {
            // 各パスについて、ConnectionがRuntimeExceptionを送出することを確認する。
            foreach ($invalidPaths as $description => $path) {
                try {
                    $connection = new Connection($path, $pdoFactory);
                    $connection->connect();

                    // 例外が送出されず接続処理が完了した場合はテスト失敗とする。
                    self::fail(
                        $description . 'の場合、RuntimeExceptionが必要です。',
                    );
                } catch (RuntimeException $exception) {
                    // 不正なパスとして適切な例外が送出されたことを確認する。
                    self::assertInstanceOf(
                        RuntimeException::class,
                        $exception,
                    );
                }
            }

            // すべての不正なパスでPDOファクトリーが呼び出されていないことを確認する。
            self::assertSame(0, $factoryCallCount);
        } finally {
            // テストで作成したシンボリックリンク、実ファイル、一時ディレクトリを後片付けする。
            unlink($symlinkPath);
            unlink($targetFile);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-002：データベースファイルが存在しない
     *
     * 絶対パスで指定されたデータベースファイルが存在しない場合、
     * RuntimeExceptionが送出されることを確認する。
     *
     * また、ファイルの存在確認に失敗した時点で処理が終了し、
     * PDOファクトリーが呼び出されないことも確認する。
     */
    public function testUT_CON_002_RejectsNonexistentDatabaseFile(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // 一時ディレクトリ内に、存在しないデータベースファイルのパスを用意する。
        $databasePath = $tempDirectory . '/missing.sqlite';

        // PDOファクトリーが呼び出された回数を記録する。
        $factoryCallCount = 0;

        // ファイルが存在しない場合はPDO生成処理まで到達しない想定とする。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$factoryCallCount): PDO {
            $factoryCallCount++;

            throw new LogicException(
                '存在しないデータベースファイルではPDOファクトリーが呼び出されてはいけません。',
            );
        };

        try {
            // 指定したファイルが存在しないことを確認する。
            self::assertFileDoesNotExist($databasePath);

            try {
                $connection = new Connection($databasePath, $pdoFactory);
                $connection->connect();

                // 例外が送出されず接続処理が完了した場合はテスト失敗とする。
                self::fail(
                    '存在しないデータベースファイルの場合、RuntimeExceptionが必要です。',
                );
            } catch (RuntimeException $exception) {
                // ファイルが存在しない場合に適切な例外が送出されたことを確認する。
                self::assertInstanceOf(
                    RuntimeException::class,
                    $exception,
                );
            }

            // PDOファクトリーが呼び出されていないことを確認する。
            self::assertSame(0, $factoryCallCount);
        } finally {
            // テスト用の一時ディレクトリを削除する。
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-003：接続可能なパス
     *
     * 存在する通常ファイルを絶対パスで指定した場合、
     * パス検証を通過してPDOファクトリーが呼び出されることを確認する。
     *
     * また、PDOファクトリーから返されたPDOインスタンスが
     * connect()の戻り値になることを確認する。
     */
    public function testUT_CON_003_AcceptsValidDatabaseFilePath(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // 存在する通常ファイルを用意する。
        $databasePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databasePath, ''));

        // PDOファクトリーの呼び出し回数を記録する。
        $factoryCallCount = 0;

        // テスト用のPDOインスタンスを用意する。
        $expectedPdo = $this->createStub(PDO::class);

        // パス検証を通過した場合に呼び出されるPDOファクトリーを定義する。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$factoryCallCount, $expectedPdo): PDO {
            $factoryCallCount++;

            return $expectedPdo;
        };

        try {
            // 接続処理を実行する。
            $connection = new Connection($databasePath, $pdoFactory);
            $actualPdo = $connection->connect();

            // PDOファクトリーが1回だけ呼び出されたことを確認する。
            self::assertSame(1, $factoryCallCount);

            // PDOファクトリーが返したインスタンスが返却されたことを確認する。
            self::assertSame($expectedPdo, $actualPdo);
        } finally {
            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databasePath);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-004：DSNの生成
     *
     * データベースファイルのパスが正規化され、
     * 正しいSQLite用DSNが生成されることを確認する。
     *
     * PDOファクトリーに渡されたDSNを検証することで、
     * 実際のデータベース接続を行わずに確認する。
     */
    public function testUT_CON_004_GeneratesCorrectDsn(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // 接続対象となるデータベースファイルを用意する。
        $databaseFilePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databaseFilePath, ''));

        // パスに「/.」を含め、正規化の有無を判別できるようにする。
        $databasePath = $tempDirectory . '/./reports.sqlite';

        // 正規化後のパスを取得する。
        $normalizedPath = realpath($databasePath);

        self::assertNotFalse($normalizedPath);

        // PDOファクトリーに渡されたDSNを記録する。
        $actualDsn = null;

        $expectedPdo = $this->createStub(PDO::class);

        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$actualDsn, $expectedPdo): PDO {
            $actualDsn = $dsn;

            return $expectedPdo;
        };

        try {
            // Connectionを生成して接続処理を実行する。
            $connection = new Connection($databasePath, $pdoFactory);
            $connection->connect();

            // 正規化されたパスを使用したDSNであることを確認する。
            self::assertSame(
                'sqlite:' . $normalizedPath,
                $actualDsn,
            );
        } finally {
            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databaseFilePath);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-005：PDOの生成
     *
     * PDOファクトリーに正しい接続情報とPDOオプションが
     * 渡されることを確認する。
     */
    public function testUT_CON_005_CreatesPdoWithCorrectArguments(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // 接続対象となるデータベースファイルを用意する。
        $databaseFilePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databaseFilePath, ''));

        // PDOファクトリーに渡された引数を記録する。
        $actualArguments = [];

        $expectedPdo = $this->createStub(PDO::class);

        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$actualArguments, $expectedPdo): PDO {
            $actualArguments = [
                'dsn' => $dsn,
                'username' => $username,
                'password' => $password,
                'options' => $options,
            ];

            return $expectedPdo;
        };

        try {
            // Connectionを生成して接続処理を実行する。
            $connection = new Connection($databaseFilePath, $pdoFactory);
            $connection->connect();

            // PDOファクトリーに渡された接続情報を確認する。
            self::assertSame(
                'sqlite:' . realpath($databaseFilePath),
                $actualArguments['dsn'],
            );

            self::assertNull($actualArguments['username']);
            self::assertNull($actualArguments['password']);

            // PDOのエラー処理設定が例外モードであることを確認する。
            self::assertSame(
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ],
                $actualArguments['options'],
            );
        } finally {
            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databaseFilePath);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-006：SQLite接続設定
     *
     * SQLiteの接続設定として、
     * busy_timeoutが500ミリ秒に設定されることを確認する。
     */
    public function testUT_CON_006_SetsSqliteBusyTimeout(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // 接続対象となるデータベースファイルを用意する。
        $databaseFilePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databaseFilePath, ''));

        // PDOのexec()が期待するSQLで1回呼び出されることを設定する。
        $expectedPdo = $this->createMock(PDO::class);

        $expectedPdo
            ->expects(self::once())
            ->method('exec')
            ->with('PRAGMA busy_timeout = 500')
            ->willReturn(0);

        // テスト用PDOを返すファクトリーを用意する。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use ($expectedPdo): PDO {
            return $expectedPdo;
        };

        try {
            // Connectionを生成して接続処理を実行する。
            $connection = new Connection($databaseFilePath, $pdoFactory);

            $connection->connect();
        } finally {
            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databaseFilePath);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-007：PDO生成時の例外
     *
     * PDOファクトリーで発生した例外が、
     * Connectionから呼び出し元へそのまま伝播することを確認する。
     */
    public function testUT_CON_007_PropagatesPdoCreationException(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // 接続対象となるデータベースファイルを用意する。
        $databaseFilePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databaseFilePath, ''));

        // PDO生成時に発生させる例外を用意する。
        $expectedException = new PDOException('PDOの生成に失敗しました。');

        // PDOファクトリーから例外を投げる。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use ($expectedException): PDO {
            throw $expectedException;
        };

        try {
            // Connectionを生成する。
            $connection = new Connection($databaseFilePath, $pdoFactory);

            // 発生した例外が元の例外と同一であることを確認する。
            try {
                $connection->connect();

                self::fail('PDO生成時の例外が伝播していません。');
            } catch (PDOException $actualException) {
                self::assertSame(
                    $expectedException,
                    $actualException,
                );
            }
        } finally {
            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databaseFilePath);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-008：接続失敗後の再試行
     *
     * 最初の接続に失敗した場合でも、
     * 同じConnectionインスタンスで再接続できることを確認する。
     */
    public function testUT_CON_008_RetriesConnectionAfterFailure(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // 接続対象となるデータベースファイルを用意する。
        $databaseFilePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databaseFilePath, ''));

        // 2回目の接続で返すテスト用PDOを用意する。
        $expectedPdo = $this->createStub(PDO::class);

        // PDOファクトリーの呼び出し回数を記録する。
        $factoryCallCount = 0;

        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$factoryCallCount, $expectedPdo): PDO {
            $factoryCallCount++;

            // 1回目の接続は例外で失敗させる。
            if ($factoryCallCount === 1) {
                throw new PDOException('最初の接続に失敗しました。');
            }

            // 2回目の接続ではテスト用PDOを返す。
            return $expectedPdo;
        };

        try {
            // 同じConnectionインスタンスで接続を試みる。
            $connection = new Connection($databaseFilePath, $pdoFactory);

            // 1回目の接続でPDOExceptionが発生することを確認する。
            try {
                $connection->connect();

                self::fail('1回目の接続で例外が発生していません。');
            } catch (PDOException $exception) {
                self::assertSame(
                    '最初の接続に失敗しました。',
                    $exception->getMessage(),
                );
            }

            // 同じインスタンスで2回目の接続を実行する。
            $actualPdo = $connection->connect();

            // 2回目の接続が成功したことを確認する。
            self::assertSame($expectedPdo, $actualPdo);

            // PDOファクトリーが合計2回呼び出されたことを確認する。
            self::assertSame(2, $factoryCallCount);
        } finally {
            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databaseFilePath);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-009：通常ファイル以外のパス
     *
     * ディレクトリをデータベースファイルのパスに指定した場合、
     * RuntimeExceptionが送出されることを確認する。
     *
     * また、通常ファイルでないことを検出した時点で処理が終了し、
     * PDOファクトリーが呼び出されないことも確認する。
     */
    public function testUT_CON_009_RejectsDirectoryPath(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // ディレクトリ自体をデータベースファイルのパスとして使用する。
        $databasePath = $tempDirectory;

        // PDOファクトリーが呼び出された回数を記録する。
        $factoryCallCount = 0;

        // ディレクトリの場合はPDO生成処理まで到達しない想定とする。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$factoryCallCount): PDO {
            $factoryCallCount++;

            throw new LogicException(
                'ディレクトリの場合はPDOファクトリーが呼び出されてはいけません。',
            );
        };

        try {
            // 指定したパスがディレクトリであることを確認する。
            self::assertDirectoryExists($databasePath);

            try {
                $connection = new Connection($databasePath, $pdoFactory);
                $connection->connect();

                // 例外が送出されず接続処理が完了した場合はテスト失敗とする。
                self::fail(
                    'ディレクトリの場合、RuntimeExceptionが必要です。',
                );
            } catch (RuntimeException $exception) {
                // ディレクトリの場合に適切な例外が送出されたことを確認する。
                self::assertInstanceOf(
                    RuntimeException::class,
                    $exception,
                );
            }

            // PDOファクトリーが呼び出されていないことを確認する。
            self::assertSame(0, $factoryCallCount);
        } finally {
            // テスト用の一時ディレクトリを削除する。
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-010：データベースファイルの読み取り権限がない
     *
     * データベースファイルに読み取り権限がない場合、
     * RuntimeExceptionが送出されることを確認する。
     *
     * また、権限検証に失敗した時点で処理が終了し、
     * PDOファクトリーが呼び出されないことも確認する。
     */
    public function testUT_CON_010_RejectsDatabaseFileWithoutReadPermission(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // データベースファイルを用意する。
        $databasePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databasePath, ''));

        // 元のアクセス権限を記録する。
        $permissions = fileperms($databasePath);

        self::assertNotFalse($permissions);

        $originalPermissions = $permissions & 0777;

        // PDOファクトリーが呼び出された回数を記録する。
        $factoryCallCount = 0;

        // 読み取り権限がない場合はPDO生成処理まで到達しない想定とする。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$factoryCallCount): PDO {
            $factoryCallCount++;

            throw new LogicException(
                '読み取り権限がない場合、PDOファクトリーが呼び出されてはいけません。',
            );
        };

        try {
            // 所有者の書き込み権限だけを残し、読み取り権限を外す。
            self::assertTrue(chmod($databasePath, 0200));

            // ファイルのアクセス権限情報を更新する。
            clearstatcache(true, $databasePath);

            // 読み取り権限がない状態になったことを確認する。
            self::assertFalse(is_readable($databasePath));

            try {
                $connection = new Connection($databasePath, $pdoFactory);
                $connection->connect();

                // 例外が送出されず接続処理が完了した場合はテスト失敗とする。
                self::fail(
                    '読み取り権限がない場合、RuntimeExceptionが必要です。',
                );
            } catch (RuntimeException $exception) {
                // 読み取り権限がない場合に適切な例外が送出されたことを確認する。
                self::assertInstanceOf(
                    RuntimeException::class,
                    $exception,
                );
            }

            // PDOファクトリーが呼び出されていないことを確認する。
            self::assertSame(0, $factoryCallCount);
        } finally {
            // 元のアクセス権限に戻す。
            chmod($databasePath, $originalPermissions);

            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databasePath);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-011：データベースファイルの書き込み権限がない
     *
     * データベースファイルに書き込み権限がない場合、
     * RuntimeExceptionが送出されることを確認する。
     *
     * また、権限検証に失敗した時点で処理が終了し、
     * PDOファクトリーが呼び出されないことも確認する。
     */
    public function testUT_CON_011_RejectsDatabaseFileWithoutWritePermission(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // データベースファイルを用意する。
        $databasePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databasePath, ''));

        // 元のアクセス権限を記録する。
        $permissions = fileperms($databasePath);

        self::assertNotFalse($permissions);

        $originalPermissions = $permissions & 0777;

        // PDOファクトリーが呼び出された回数を記録する。
        $factoryCallCount = 0;

        // 書き込み権限がない場合はPDO生成処理まで到達しない想定とする。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$factoryCallCount): PDO {
            $factoryCallCount++;

            throw new LogicException(
                '書き込み権限がない場合、PDOファクトリーが呼び出されてはいけません。',
            );
        };

        try {
            // 所有者の読み取り権限だけを残し、書き込み権限を外す。
            self::assertTrue(chmod($databasePath, 0400));

            // ファイルのアクセス権限情報を更新する。
            clearstatcache(true, $databasePath);

            // 書き込み権限がない状態になったことを確認する。
            self::assertFalse(is_writable($databasePath));

            try {
                $connection = new Connection($databasePath, $pdoFactory);
                $connection->connect();

                // 例外が送出されず接続処理が完了した場合はテスト失敗とする。
                self::fail(
                    '書き込み権限がない場合、RuntimeExceptionが必要です。',
                );
            } catch (RuntimeException $exception) {
                // 書き込み権限がない場合に適切な例外が送出されたことを確認する。
                self::assertInstanceOf(
                    RuntimeException::class,
                    $exception,
                );
            }

            // PDOファクトリーが呼び出されていないことを確認する。
            self::assertSame(0, $factoryCallCount);
        } finally {
            // 元のアクセス権限に戻す。
            chmod($databasePath, $originalPermissions);

            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databasePath);
            rmdir($tempDirectory);
        }
    }

    /**
     * UT-CON-012：データベースファイルの親ディレクトリに書き込み権限がない
     *
     * 親ディレクトリに書き込み権限がない場合、
     * RuntimeExceptionが送出されることを確認する。
     *
     * また、権限検証に失敗した時点で処理が終了し、
     * PDOファクトリーが呼び出されないことも確認する。
     */
    public function testUT_CON_012_RejectsParentDirectoryWithoutWritePermission(): void
    {
        // テスト用の一時ディレクトリを作成する。
        $tempDirectory = sys_get_temp_dir()
            . '/connection-test-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($tempDirectory));

        // データベースファイルを用意する。
        $databasePath = $tempDirectory . '/reports.sqlite';

        self::assertNotFalse(file_put_contents($databasePath, ''));

        // 元のディレクトリのアクセス権限を記録する。
        $permissions = fileperms($tempDirectory);

        self::assertNotFalse($permissions);

        $originalPermissions = $permissions & 0777;

        // PDOファクトリーが呼び出された回数を記録する。
        $factoryCallCount = 0;

        // 親ディレクトリに書き込み権限がない場合は、
        // PDO生成処理まで到達しない想定とする。
        $pdoFactory = static function (
            string $dsn,
            ?string $username,
            ?string $password,
            array $options,
        ) use (&$factoryCallCount): PDO {
            $factoryCallCount++;

            throw new LogicException(
                '親ディレクトリに書き込み権限がない場合、PDOファクトリーが呼び出されてはいけません。',
            );
        };

        try {
            // 所有者の読み取り・実行権限だけを残し、書き込み権限を外す。
            self::assertTrue(chmod($tempDirectory, 0500));

            // ディレクトリのアクセス権限情報を更新する。
            clearstatcache(true, $tempDirectory);

            // 親ディレクトリに書き込み権限がない状態になったことを確認する。
            self::assertFalse(is_writable($tempDirectory));

            try {
                $connection = new Connection($databasePath, $pdoFactory);
                $connection->connect();

                // 例外が送出されず接続処理が完了した場合はテスト失敗とする。
                self::fail(
                    '親ディレクトリに書き込み権限がない場合、RuntimeExceptionが必要です。',
                );
            } catch (RuntimeException $exception) {
                // 権限がない場合に適切な例外が送出されたことを確認する。
                self::assertInstanceOf(
                    RuntimeException::class,
                    $exception,
                );
            }

            // PDOファクトリーが呼び出されていないことを確認する。
            self::assertSame(0, $factoryCallCount);
        } finally {
            // 元のディレクトリのアクセス権限に戻す。
            chmod($tempDirectory, $originalPermissions);

            // テスト用ファイルと一時ディレクトリを削除する。
            unlink($databasePath);
            rmdir($tempDirectory);
        }
    }
}
