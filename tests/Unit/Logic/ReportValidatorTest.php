<?php

declare(strict_types=1);

use App\Logic\ReportValidator;
use PHPUnit\Framework\TestCase;

/**
 * レポート入力値の検証処理をテストする。
 */
final class ReportValidatorTest extends TestCase
{
    /**
     * UT-VAL-001: 氏名が空文字の場合、必須入力エラーが返されることを確認する。
     */
    public function testUT_VAL_001_ReturnsRequiredErrorWhenNameIsEmpty(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 氏名を空文字にし、その他の必須項目には値を設定する。
        $input = [
            'name' => '',
            'project_name' => '案件A',
            'work_status' => '現場作業状況',
            'issues' => '',
        ];

        // 氏名に対する必須入力エラーを期待する。
        $expected = [
            'name' => '必須項目を入力してください。',
        ];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }

    /**
     * UT-VAL-002: 氏名が半角スペースのみの場合、必須入力エラーが返されることを確認する。
     */
    public function testUT_VAL_002_ReturnsRequiredErrorWhenNameContainsOnlyHalfWidthSpaces(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 氏名を半角スペースのみとし、その他の必須項目には値を設定する。
        $input = [
            'name' => '   ',
            'project_name' => '案件A',
            'work_status' => '現場作業状況',
            'issues' => '',
        ];

        // 氏名に対する必須入力エラーを期待する。
        $expected = [
            'name' => '必須項目を入力してください。',
        ];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }

    /**
     * UT-VAL-002: 氏名が全角スペースのみの場合、必須入力エラーが返されることを確認する。
     */
    public function testUT_VAL_002_ReturnsRequiredErrorWhenNameContainsOnlyFullWidthSpaces(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 氏名を全角スペースのみとし、その他の必須項目には値を設定する。
        $input = [
            'name' => '　　',
            'project_name' => '案件A',
            'work_status' => '現場作業状況',
            'issues' => '',
        ];

        // 氏名に対する必須入力エラーを期待する。
        $expected = [
            'name' => '必須項目を入力してください。',
        ];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }

    /**
     * UT-VAL-003: 必須項目に正常な文字列が入力されている場合、エラーが返されないことを確認する。
     */
    public function testUT_VAL_003_ReturnsNoErrorWhenRequiredFieldsContainValidStrings(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 必須項目に正常な文字列を設定する。
        $input = [
            'name' => '山田　太郎',
            'project_name' => '案件 A',
            'work_status' => '現場で作業を実施中',
            'issues' => '',
        ];

        // エラーがないことを期待する。
        $expected = [];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }

    /**
     * UT-VAL-004: 必須項目にタブを含む文字列が入力されている場合、
     * エラーが返されないことを確認する。
     */
    public function testUT_VAL_004_ReturnsNoErrorWhenRequiredFieldsContainTab(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 必須項目にタブを含む文字列を設定する。
        $input = [
            'name' => "山田\t太郎",
            'project_name' => '案件A',
            'work_status' => '現場作業状況',
            'issues' => '',
        ];

        // エラーがないことを期待する。
        $expected = [];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }

    /**
     * UT-VAL-004: 必須項目に改行を含む文字列が入力されている場合、
     * エラーが返されないことを確認する。
     */
    public function testUT_VAL_004_ReturnsNoErrorWhenRequiredFieldsContainNewline(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 必須項目に改行を含む文字列を設定する。
        $input = [
            'name' => "山田\n太郎",
            'project_name' => '案件A',
            'work_status' => '現場作業状況',
            'issues' => '',
        ];

        // エラーがないことを期待する。
        $expected = [];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }

    /**
     * UT-VAL-005: 各項目が文字数上限ちょうどの場合、エラーが返されないことを確認する。
     */
    public function testUT_VAL_005_ReturnsNoErrorWhenAllFieldsAreAtMaximumLength(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 各項目に日本語の全角文字で文字数上限ちょうどの値を設定する。
        $input = [
            'name' => str_repeat('あ', 100),
            'project_name' => str_repeat('あ', 200),
            'work_status' => str_repeat('あ', 5000),
            'issues' => str_repeat('あ', 5000),
        ];

        // エラーがないことを期待する。
        $expected = [];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }

    /**
     * UT-VAL-006: 各項目が文字数上限を1文字超過した場合、文字数超過エラーが返されることを確認する。
     */
    public function testUT_VAL_006_ReturnsLengthExceededErrorsWhenAllFieldsExceedMaximumLength(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 各項目に日本語の全角文字で文字数上限を1文字超過した値を設定する。
        $input = [
            'name' => str_repeat('あ', 101),
            'project_name' => str_repeat('あ', 201),
            'work_status' => str_repeat('あ', 5001),
            'issues' => str_repeat('あ', 5001),
        ];

        // すべての項目に文字数超過エラーを期待する。
        $expected = [
            'name' => '入力できる文字数を超えています。',
            'project_name' => '入力できる文字数を超えています。',
            'work_status' => '入力できる文字数を超えています。',
            'issues' => '入力できる文字数を超えています。',
        ];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }

    /**
     * UT-VAL-007: 任意項目が空欄の場合、エラーが返されないことを確認する。
     */
    public function testUT_VAL_007_ReturnsNoErrorWhenOptionalFieldIsEmpty(): void
    {
        // 検証対象のReportValidatorを生成する。
        $validator = new ReportValidator();

        // 必須項目には正常な値を設定し、任意項目を空文字にする。
        $input = [
            'name' => '山田太郎',
            'project_name' => '案件A',
            'work_status' => '現場作業状況',
            'issues' => '',
        ];

        // エラーがないことを期待する。
        $expected = [];

        // 実際の検証結果が期待値と一致することを確認する。
        self::assertSame($expected, $validator->validate($input));
    }
}
