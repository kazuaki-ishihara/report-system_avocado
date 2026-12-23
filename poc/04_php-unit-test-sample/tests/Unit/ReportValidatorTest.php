<?php

// strict_types: 関数の引数の型を厳密にチェックする
declare(strict_types=1);

namespace Tests\Unit;

use App\ReportValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ReportValidator の単体テスト。
 *
 * 対象: clean（前後の空白除去）、validate（必須・1行・文字数上限）
 * 対象外: なし（DB を使わない純粋な関数）
 */
#[CoversClass(ReportValidator::class)]
final class ReportValidatorTest extends TestCase
{
    /** 全項目が正しい入力なら、誤りは無い */
    #[Test]
    public function validPassesWithoutErrors(): void
    {
        $this->assertSame([], ReportValidator::validate(self::validInput()));
    }

    /** 前後の半角空白・タブ・改行は除かれ、中の空白は残る */
    #[Test]
    public function cleanTrimsSurroundingAsciiWhitespaceOnly(): void
    {
        $clean = ReportValidator::clean([
            'name' => "  山田 太郎 \t",
            'project' => "\n案件A\r\n",
            'site_status' => ' 現場 状況 ',
            'problem' => ' ',
        ]);

        $this->assertSame('山田 太郎', $clean['name']);
        $this->assertSame('案件A', $clean['project']);
        $this->assertSame('現場 状況', $clean['site_status']);
        $this->assertSame('', $clean['problem']);
    }

    /**
     * 全角スペース（U+3000）は trim() の対象外のため除かれない。
     * 現在の製品コードの挙動をそのまま記録している（全角空白を除くかは別途判断が必要）。
     */
    #[Test]
    public function cleanDoesNotTrimFullWidthSpace(): void
    {
        $clean = ReportValidator::clean(['name' => '　山田　']);

        $this->assertSame('　山田　', $clean['name']);
    }

    /** 送られていない項目は空文字として扱われる */
    #[Test]
    public function cleanFillsMissingFieldsWithEmptyString(): void
    {
        $clean = ReportValidator::clean([]);

        $this->assertSame(['name' => '', 'project' => '', 'site_status' => '', 'problem' => ''], $clean);
    }

    /** 定義されていない項目は取り除かれる */
    #[Test]
    public function cleanDropsUnknownFields(): void
    {
        $clean = ReportValidator::clean(self::validInput() + ['extra' => 'x']);

        $this->assertArrayNotHasKey('extra', $clean);
    }

    /** 必須項目が空なら、その項目だけ「入力してください」の誤りになる */
    #[Test]
    #[DataProvider('requiredFieldProvider')]
    public function validateReportsEmptyRequiredField(string $field, string $label): void
    {
        $input = self::validInput();
        $input[$field] = '';

        $this->assertSame([$field => "{$label}を入力してください。"], ReportValidator::validate($input));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function requiredFieldProvider(): array
    {
        return [
            '氏名' => ['name', '氏名'],
            '案件名' => ['project', '案件名'],
            '現場作業状況' => ['site_status', '現場作業状況'],
            '問題や困りごと' => ['problem', '問題や困りごと'],
        ];
    }

    /** 氏名と案件名は改行を含むと「1行で入力してください」の誤りになる */
    #[Test]
    #[DataProvider('singleLineProvider')]
    public function validateRejectsNewlineInSingleLineField(string $field, string $label): void
    {
        $input = self::validInput();
        $input[$field] = "1行目\n2行目";

        $this->assertSame([$field => "{$label}は1行で入力してください。"], ReportValidator::validate($input));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function singleLineProvider(): array
    {
        return [
            '氏名' => ['name', '氏名'],
            '案件名' => ['project', '案件名'],
        ];
    }

    /** 現場作業状況と問題や困りごとは、改行を含んでも誤りにならない */
    #[Test]
    public function validateAllowsNewlineInMultiLineFields(): void
    {
        $input = self::validInput();
        $input['site_status'] = "1行目\n2行目";
        $input['problem'] = "A\r\nB";

        $this->assertSame([], ReportValidator::validate($input));
    }

    /** 氏名と案件名は 100 文字まで OK、101 文字で誤り（日本語も 1 文字と数える） */
    #[Test]
    public function validateCountsJapaneseCharactersForNameLimit(): void
    {
        $input = self::validInput();
        $input['name'] = str_repeat('あ', 100);
        $this->assertSame([], ReportValidator::validate($input));

        $input['name'] = str_repeat('あ', 101);
        $this->assertSame(
            ['name' => '氏名は100文字以内で入力してください。'],
            ReportValidator::validate($input)
        );
    }

    /** 現場作業状況と問題や困りごとは 500 文字まで OK、501 文字で誤り */
    #[Test]
    #[DataProvider('longTextProvider')]
    public function validateEnforcesLimitOf500ForTextFields(string $field, string $label): void
    {
        $input = self::validInput();
        $input[$field] = str_repeat('a', 500);
        $this->assertSame([], ReportValidator::validate($input));

        $input[$field] = str_repeat('a', 501);
        $this->assertSame(
            [$field => "{$label}は500文字以内で入力してください。"],
            ReportValidator::validate($input)
        );
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function longTextProvider(): array
    {
        return [
            '現場作業状況' => ['site_status', '現場作業状況'],
            '問題や困りごと' => ['problem', '問題や困りごと'],
        ];
    }

    /** 1項目に複数の誤りがあっても、その項目の誤りは 1 つだけ（必須が先に判定される） */
    #[Test]
    public function validateReportsOnlyFirstErrorPerField(): void
    {
        $input = self::validInput();
        $input['name'] = '';

        $errors = ReportValidator::validate($input);

        $this->assertCount(1, $errors);
        $this->assertSame('氏名を入力してください。', $errors['name']);
    }

    /** 複数の項目が誤りなら、誤りの項目がそれぞれ入る */
    #[Test]
    public function validateCollectsErrorsFromSeveralFields(): void
    {
        $errors = ReportValidator::validate([
            'name' => '',
            'project' => "a\nb",
            'site_status' => str_repeat('a', 501),
            'problem' => 'OK',
        ]);

        $this->assertSame(
            [
                'name' => '氏名を入力してください。',
                'project' => '案件名は1行で入力してください。',
                'site_status' => '現場作業状況は500文字以内で入力してください。',
            ],
            $errors
        );
    }

    /** @return array<string, string> */
    private static function validInput(): array
    {
        return [
            'name' => '山田 太郎',
            'project' => '案件A',
            'site_status' => '作業は順調',
            'problem' => '特になし',
        ];
    }
}
