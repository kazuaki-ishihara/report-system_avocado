<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Report\ReportValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 単体テスト：入力検証（F-04）
 * 設計：テスト設計 3.1
 *
 * 入力は、項目名（name、projectName、workStatus、issue）をキーとする配列。
 * 出力は、項目名をキーとする誤りメッセージの配列（誤りがなければ空）。
 *
 * 各テストは、正しい値の入力（VALID_VALUES）のうち1項目だけを試験用の値に差し替えて検証する。
 * これにより、テスト対象の項目以外の誤りが結果に混ざらないようにしている。
 */
final class ReportValidatorTest extends TestCase
{
    /**
     * 正しい値（他の項目の検証に影響しないための既定値）。
     * 各テストは、この値をコピーして、対象の1項目だけを書き換える。
     */
    private const VALID_VALUES = [
        'name' => '山田太郎',
        'projectName' => '基幹システム更改',
        'workStatus' => '設計書を作成中',
        'issue' => '特になし',
    ];

    /**
     * UT-REPORT_REGISTER-002：必須項目が空（空白のみを含む）の場合、「○○を入力してください。」が1件返る。
     * 対応：V-01、R-004、G-07
     *
     * 前提条件：4項目のそれぞれに、空文字、半角スペースのみ、全角スペースのみ、タブのみ、改行のみを用いる。
     * 操作手順：入力の検証を行う。
     * 期待される結果：該当項目に「○○を入力してください。」（○○は項目名）が1件返る。
     *
     * 処理内容：データプロバイダ「空の値の一覧」の1件ごとに、対象項目へ空の値を入れて検証し、
     *           返ったエラーが「その項目の入力を促す1件だけ」であることを確認する。
     */
    #[DataProvider('空の値の一覧')]
    public function testUT002_必須項目が空なら入力を促すメッセージが1件返る(string $field, string $label, string $emptyValue): void
    {
        // 正しい値をコピーし、対象項目だけを空の値にする
        $values = self::VALID_VALUES;
        $values[$field] = $emptyValue;

        $errors = (new ReportValidator())->validate($values);

        // 対象項目のキーに「氏名を入力してください。」などが1件だけ入っていることを確認する
        $this->assertSame([$field => "{$label}を入力してください。"], $errors);
    }

    /**
     * UT-REPORT_REGISTER-002 のデータプロバイダ。
     * 4項目（項目名と表示名の組）× 空に相当する値5種類 = 20件のテストケースを作る。
     *
     * 戻り値：ケース名 => [項目名, 表示名, 空の値]
     *
     * @return array<string, array{string, string, string}>
     */
    public static function 空の値の一覧(): array
    {
        // 項目名 => メッセージに使う表示名
        $labels = [
            'name' => '氏名',
            'projectName' => '案件名',
            'workStatus' => '現場作業状況',
            'issue' => '問題や困りごと',
        ];
        // 空とみなされる値の種類（空白のみを含む）
        $emptyValues = [
            '空文字' => '',
            '半角スペースのみ' => '   ',
            '全角スペースのみ' => '　　',
            'タブのみ' => "\t",
            '改行のみ' => "\n",
        ];

        // 項目 × 空の値 の全組み合わせを作る
        $cases = [];
        foreach ($labels as $field => $label) {
            foreach ($emptyValues as $caseName => $value) {
                $cases["{$field}・{$caseName}"] = [$field, $label, $value];
            }
        }

        return $cases;
    }

    /**
     * UT-REPORT_REGISTER-003（1行項目）：氏名と案件名は、改行（LF、CR）を含むと誤りになる。
     * 対応：V-02、R-004
     *
     * 前提条件：氏名と案件名に LF、CR を含む値を用いる。
     * 操作手順：入力の検証を行う。
     * 期待される結果：「○○は1行で入力してください。」が1件返る。
     *
     * 処理内容：データプロバイダ「一行項目で改行を含む値の一覧」の1件ごとに、
     *           対象項目へ改行入りの値を入れて検証し、「1行で入力」のメッセージが1件だけ返ることを確認する。
     */
    #[DataProvider('一行項目で改行を含む値の一覧')]
    public function testUT003_氏名と案件名は改行を含むと1行で入力を促すメッセージが返る(string $field, string $label, string $value): void
    {
        // 正しい値をコピーし、対象項目だけを改行入りの値にする
        $values = self::VALID_VALUES;
        $values[$field] = $value;

        $errors = (new ReportValidator())->validate($values);

        // 対象項目に「氏名は1行で入力してください。」などが1件だけ入っていることを確認する
        $this->assertSame([$field => "{$label}は1行で入力してください。"], $errors);
    }

    /**
     * UT-REPORT_REGISTER-003 のデータプロバイダ（1行項目）。
     * 2項目（氏名、案件名）× 改行の種類2種類（LF、CR）= 4件のテストケースを作る。
     *
     * 戻り値：ケース名 => [項目名, 表示名, 改行を含む値]
     *
     * @return array<string, array{string, string, string}>
     */
    public static function 一行項目で改行を含む値の一覧(): array
    {
        // 1行項目の項目名 => 表示名
        $labels = [
            'name' => '氏名',
            'projectName' => '案件名',
        ];
        // 改行の種類ごとの値（LF は "\n"、CR は "\r"）
        $values = [
            'LF' => "一行目\n二行目",
            'CR' => "一行目\r二行目",
        ];

        // 項目 × 改行の種類 の全組み合わせを作る
        $cases = [];
        foreach ($labels as $field => $label) {
            foreach ($values as $caseName => $value) {
                $cases["{$field}・{$caseName}"] = [$field, $label, $value];
            }
        }

        return $cases;
    }

    /**
     * UT-REPORT_REGISTER-003（複数行項目）：現場作業状況と問題や困りごとは、改行（LF、CR）を含んでも誤りにならない。
     * 対応：V-02、R-004
     *
     * 前提条件：現場作業状況と問題や困りごとに LF、CR を含む値を用いる。
     * 操作手順：入力の検証を行う。
     * 期待される結果：誤りのメッセージは返らず、空の配列が返る。
     *
     * 処理内容：データプロバイダ「複数行項目で改行を含む値の一覧」の1件ごとに、
     *           対象項目へ改行入りの値を入れて検証し、エラーが1件も返らないことを確認する。
     */
    #[DataProvider('複数行項目で改行を含む値の一覧')]
    public function testUT003_現場作業状況と問題や困りごとは改行を含んでも誤りにならない(string $field, string $value): void
    {
        // 正しい値をコピーし、対象項目だけを改行入りの値にする
        $values = self::VALID_VALUES;
        $values[$field] = $value;

        $errors = (new ReportValidator())->validate($values);

        // 誤りが1件もないこと（空の配列）を確認する
        $this->assertSame([], $errors);
    }

    /**
     * UT-REPORT_REGISTER-003 のデータプロバイダ（複数行項目）。
     * 2項目（現場作業状況、問題や困りごと）× 改行の種類2種類（LF、CR）= 4件のテストケースを作る。
     *
     * 戻り値：ケース名 => [項目名, 改行を含む値]
     *
     * @return array<string, array{string, string}>
     */
    public static function 複数行項目で改行を含む値の一覧(): array
    {
        // 複数行を許可する項目名
        $fields = ['workStatus', 'issue'];
        // 改行の種類ごとの値（LF は "\n"、CR は "\r"）
        $values = [
            'LF' => "一行目\n二行目",
            'CR' => "一行目\r二行目",
        ];

        // 項目 × 改行の種類 の全組み合わせを作る
        $cases = [];
        foreach ($fields as $field) {
            foreach ($values as $caseName => $value) {
                $cases["{$field}・{$caseName}"] = [$field, $value];
            }
        }

        return $cases;
    }

    /**
     * UT-REPORT_REGISTER-004：文字数の上限ちょうどは誤りにならず、上限を超えると誤りになる。
     * 対応：V-03、R-004
     *
     * 前提条件：氏名、案件名は100文字と101文字。現場作業状況、問題や困りごとは500文字と501文字。
     *           漢字、かな、絵文字を1文字として数える。
     * 操作手順：入力の検証を行う。
     * 期待される結果：上限ちょうどは誤りにならない。上限を超える値は「○○は上限文字以内で入力してください。」が返る。
     *
     * 処理内容：データプロバイダ「文字数の境界の一覧」の1件ごとに、対象項目へ指定文字数の「漢」を並べた値を入れて検証する。
     *           期待が「誤り」のケースは上限超過メッセージが1件返ることを、
     *           期待が「誤りなし」のケースは誤りが1件も返らないことを確認する。
     */
    #[DataProvider('文字数の境界の一覧')]
    public function testUT004_文字数の上限ちょうどは許可し_超えると誤りになる(string $field, string $label, int $length, bool $expectError): void
    {
        // 正しい値をコピーし、対象項目だけを「漢」を指定文字数分並べた値にする
        $values = self::VALID_VALUES;
        $values[$field] = str_repeat('漢', $length);

        $errors = (new ReportValidator())->validate($values);

        if ($expectError) {
            // 上限超過：対象項目に上限文字以内のメッセージが1件だけ入っていることを確認する
            $this->assertSame([$field => "{$label}は上限文字以内で入力してください。"], $errors);
        } else {
            // 上限ちょうど：誤りが1件もないことを確認する
            $this->assertSame([], $errors);
        }
    }

    /**
     * UT-REPORT_REGISTER-004 のデータプロバイダ。
     * 項目ごとに上限ちょうど（許可）と上限+1（誤り）の2件を並べた、計8件のテストケースを作る。
     *
     * 戻り値：ケース名 => [項目名, 表示名, 文字数, 誤りを期待するか]
     *
     * @return array<string, array{string, string, int, bool}>
     */
    public static function 文字数の境界の一覧(): array
    {
        return [
            // 氏名：上限100文字は許可、101文字は誤り
            '氏名・100文字は許可' => ['name', '氏名', 100, false],
            '氏名・101文字は誤り' => ['name', '氏名', 101, true],
            // 案件名：上限100文字は許可、101文字は誤り
            '案件名・100文字は許可' => ['projectName', '案件名', 100, false],
            '案件名・101文字は誤り' => ['projectName', '案件名', 101, true],
            // 現場作業状況：上限500文字は許可、501文字は誤り
            '現場作業状況・500文字は許可' => ['workStatus', '現場作業状況', 500, false],
            '現場作業状況・501文字は誤り' => ['workStatus', '現場作業状況', 501, true],
            // 問題や困りごと：上限500文字は許可、501文字は誤り
            '問題や困りごと・500文字は許可' => ['issue', '問題や困りごと', 500, false],
            '問題や困りごと・501文字は誤り' => ['issue', '問題や困りごと', 501, true],
        ];
    }

    /**
     * UT-REPORT_REGISTER-005：1項目に1行の誤りと上限超過が同時にある場合、V-02 のメッセージだけが返る。
     * 対応：V-02、V-03、G-03
     *
     * 前提条件：氏名は101文字で、改行を含む。
     * 操作手順：入力の検証を行う。
     * 期待される結果：「氏名は1行で入力してください。」の1件だけが返る（V-03 は示さない）。
     *
     * 処理内容：氏名に「漢」100文字、改行、「漢」1文字を入れる（合計101文字かつ改行あり）。
     *           検証順序は V-01 → V-02 → V-03 のため、1行の誤りで止まり、文字数の誤りは返らないことを確認する。
     */
    public function testUT005_1行の誤りを優先し_上限の誤りは示さない(): void
    {
        // 正しい値をコピーし、氏名だけを「改行あり・合計101文字」の値にする
        $values = self::VALID_VALUES;
        $values['name'] = str_repeat('漢', 100) . "\n" . '漢';

        $errors = (new ReportValidator())->validate($values);

        // 1行の誤りのメッセージだけが返り、文字数のメッセージは含まれないことを確認する
        $this->assertSame(['name' => '氏名は1行で入力してください。'], $errors);
    }

    /**
     * UT-REPORT_REGISTER-006：誤りのある項目すべてについて、1件ずつメッセージが返る。すべて正しい場合は空の配列。
     * 対応：2.2 誤りの表示、F-04 出力、K-03
     *
     * 前提条件：氏名は空、案件名は101文字。現場作業状況と問題や困りごとは正しい値。
     * 操作手順：入力の検証を行う。
     * 期待される結果：氏名と案件名の2項目に、それぞれ1件ずつメッセージが返る。誤りのない項目は含まれない。
     *                 すべて正しい場合は空の配列が返る。
     *
     * 処理内容：(1) 氏名を空、案件名を101文字にして、2項目分の誤りが返ることを確認する。
     *           (2) 正しい値のままで検証し、空の配列が返ることを確認する。
     */
    public function testUT006_誤りのある項目すべてに1件ずつ返し_正しい場合は空配列(): void
    {
        // 正しい値をコピーし、氏名を空、案件名を101文字にする（2項目に誤りを作る）
        $values = self::VALID_VALUES;
        $values['name'] = '';
        $values['projectName'] = str_repeat('案', 101);

        $errors = (new ReportValidator())->validate($values);

        // 誤りのある2項目に、それぞれ1件ずつメッセージが入っていることを確認する（誤りのない項目は含まれない）
        $this->assertSame(
            [
                'name' => '氏名を入力してください。',
                'projectName' => '案件名は上限文字以内で入力してください。',
            ],
            $errors
        );

        // 正しい値だけの入力では、誤りが1件もないこと（空の配列）を確認する
        $this->assertSame([], (new ReportValidator())->validate(self::VALID_VALUES));
    }
}
