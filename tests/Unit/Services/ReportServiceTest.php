<?php

declare(strict_types=1);

use App\Logic\ReportValidatorInterface;
use App\Repositories\ReportRepositoryInterface;
use App\Services\ReportService;
use PHPUnit\Framework\TestCase;

/**
 * ReportServiceの単体テスト
 *
 * ValidatorとRepositoryはインターフェースを通じてモック化する。
 */
final class ReportServiceTest extends TestCase
{
    /**
     * UT-SVC-001
     *
     * 正常な入力の場合、検証と保存を実行し、
     * 保存結果を正常な戻り値として返すこと。
     */
    public function testUT_SVC_001_CreatesReportSuccessfully(): void
    {
        // テスト用の入力データを設定する。
        $input = [
            'name' => 'テストユーザー',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ];

        // Validatorのモックを作成する。
        $validator = $this->createMock(ReportValidatorInterface::class);

        // validate()が1回呼び出され、エラーなしを返すこと。
        $validator->expects(self::once())
            ->method('validate')
            ->with($input)
            ->willReturn([]);

        // Repositoryのモックを作成する。
        $repository = $this->createMock(ReportRepositoryInterface::class);

        // 保存済みレポートを設定する。
        $savedReport = [
            'id' => 1,
            'name' => 'テストユーザー',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ];

        // save()が1回呼び出され、保存結果を返すこと。
        $repository->expects(self::once())
            ->method('save')
            ->with($input)
            ->willReturn($savedReport);

        // ReportServiceを生成する。
        $service = new ReportService($validator, $repository);

        // レポート登録処理を実行する。
        $result = $service->create($input);

        // 正常終了の結果が返されること。
        self::assertSame([
            'success' => true,
            'data' => $savedReport,
        ], $result);
    }

    /**
     * UT-SVC-002
     *
     * Repositoryで例外が発生した場合、
     * その例外が呼び出し元に伝達されること。
     */
    public function testUT_SVC_002_PropagatesRepositoryException(): void
    {
        // テスト用の入力データを設定する。
        $input = [
            'name' => 'テストユーザー',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ];

        // Validatorのモックを作成する。
        $validator = $this->createMock(ReportValidatorInterface::class);

        // validate()が1回呼び出され、エラーなしを返すこと。
        $validator->expects(self::once())
            ->method('validate')
            ->with($input)
            ->willReturn([]);

        // Repositoryのモックを作成する。
        $repository = $this->createMock(ReportRepositoryInterface::class);

        // Repositoryで発生する例外を設定する。
        $exception = new RuntimeException('保存に失敗しました。');

        // save()が1回呼び出され、例外が発生すること。
        $repository->expects(self::once())
            ->method('save')
            ->with($input)
            ->willThrowException($exception);

        // ReportServiceを生成する。
        $service = new ReportService($validator, $repository);

        // 例外が同じインスタンスのまま呼び出し元に伝達されること。
        try {
            $service->create($input);

            self::fail('Repositoryの例外が伝達される必要があります。');
        } catch (RuntimeException $actualException) {
            self::assertSame($exception, $actualException);
        }
    }

    /**
     * UT-SVC-003
     *
     * 入力値の検証エラーがある場合、
     * Repositoryの保存処理を実行しないこと。
     */
    public function testUT_SVC_003_DoesNotSaveWhenValidationFails(): void
    {
        // テスト用の入力データを設定する。
        $input = [
            'name' => '',
            'project_name' => 'テスト案件',
            'work_status' => 'テスト作業',
            'issues' => '',
        ];

        // Validatorのモックを作成する。
        $validator = $this->createMock(ReportValidatorInterface::class);

        // 検証エラーを設定する。
        $errors = [
            'name' => '必須項目を入力してください。',
        ];

        // validate()が1回呼び出され、検証エラーを返すこと。
        $validator->expects(self::once())
            ->method('validate')
            ->with($input)
            ->willReturn($errors);

        // Repositoryのモックを作成する。
        $repository = $this->createMock(ReportRepositoryInterface::class);

        // save()が呼び出されないこと。
        $repository->expects(self::never())
            ->method('save');

        // ReportServiceを生成する。
        $service = new ReportService($validator, $repository);

        // レポート登録処理を実行する。
        $result = $service->create($input);

        // 入力エラーの結果が返されること。
        self::assertSame([
            'success' => false,
            'errors' => $errors,
        ], $result);
    }

    /**
     * UT-SVC-004
     *
     * レポート一覧取得時にRepositoryへ処理を委譲し、
     * Repositoryから返された一覧をそのまま返すことを確認する。
     */
    public function testUT_SVC_004_FindsAllReports(): void
    {
        $reports = [
            ['id' => 1, 'name' => 'ユーザーA'],
            ['id' => 2, 'name' => 'ユーザーB'],
        ];

        // Repositoryの一覧取得処理と呼び出し回数を確認するためのテスト用オブジェクト。
        $repository = new class($reports) implements ReportRepositoryInterface {
            public int $callCount = 0;

            public function __construct(private array $reports)
            {
            }

            public function save(array $input): array
            {
                throw new LogicException('このテストでは使用しません。');
            }

            public function findAll(): array
            {
                $this->callCount++;

                return $this->reports;
            }

            public function findById(int $id): ?array
            {
                throw new LogicException('このテストでは使用しません。');
            }
        };

        $validator = $this->createStub(ReportValidatorInterface::class);
        $service = new ReportService($validator, $repository);

        $result = $service->findAll();

        // Repositoryの取得結果がそのまま返されることを確認する。
        self::assertSame($reports, $result);

        // Repositoryの一覧取得処理が1回だけ呼び出されたことを確認する。
        self::assertSame(1, $repository->callCount);
    }

    /**
     * UT-SVC-005
     *
     * レポート詳細取得時に指定IDをRepositoryへ渡し、
     * Repositoryから返された詳細をそのまま返すことを確認する。
     */
    public function testUT_SVC_005_FindsReportById(): void
    {
        $report = ['id' => 1, 'name' => 'テストユーザー'];

        // Repositoryに渡されたIDと呼び出し回数を確認するためのテスト用オブジェクト。
        $repository = new class($report) implements ReportRepositoryInterface {
            public int $callCount = 0;
            public ?int $requestedId = null;

            public function __construct(private array $report)
            {
            }

            public function save(array $input): array
            {
                throw new LogicException('このテストでは使用しません。');
            }

            public function findAll(): array
            {
                throw new LogicException('このテストでは使用しません。');
            }

            public function findById(int $id): ?array
            {
                $this->callCount++;
                $this->requestedId = $id;

                return $this->report;
            }
        };

        $validator = $this->createStub(ReportValidatorInterface::class);
        $service = new ReportService($validator, $repository);

        $result = $service->findById(1);

        // Repositoryの取得結果がそのまま返されることを確認する。
        self::assertSame($report, $result);

        // Repositoryの詳細取得処理が1回だけ呼び出されたことを確認する。
        self::assertSame(1, $repository->callCount);

        // 指定したIDがRepositoryへ渡されたことを確認する。
        self::assertSame(1, $repository->requestedId);
    }
}
