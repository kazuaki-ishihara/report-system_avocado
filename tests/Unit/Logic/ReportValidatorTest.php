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
     * 氏名が空文字の場合、必須入力エラーが返されることを確認する。
     */
    public function testReturnsRequiredErrorWhenNameIsEmpty(): void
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
     * 氏名が半角スペースのみの場合、必須入力エラーが返されることを確認する。
     */
    public function testReturnsRequiredErrorWhenNameContainsOnlyHalfWidthSpaces(): void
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
     * 氏名が全角スペースのみの場合、必須入力エラーが返されることを確認する。
     */
    public function testReturnsRequiredErrorWhenNameContainsOnlyFullWidthSpaces(): void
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
     * 必須項目に正常な文字列が入力されている場合、エラーが返されないことを確認する。
     */
    public function testReturnsNoErrorWhenRequiredFieldsContainValidStrings(): void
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
     * 必須項目にタブを含む文字列が入力されている場合、
     * エラーが返されないことを確認する。
     */
    public function testReturnsNoErrorWhenRequiredFieldsContainTab(): void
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
     * 必須項目に改行を含む文字列が入力されている場合、
     * エラーが返されないことを確認する。
     */
    public function testReturnsNoErrorWhenRequiredFieldsContainNewline(): void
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
}
