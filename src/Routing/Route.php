<?php

declare(strict_types=1);

namespace App\Routing;

use InvalidArgumentException;

/**
 * 経路の1件（F-02）。
 *
 * 1件の経路は「パス・メソッド・機能名・DB 失敗時の表示文言」の組である。
 * 生成時に規則を検証し、規則に合わない値からは経路を作れないようにする。
 * 値は生成後に変更できない（readonly）。
 */
final class Route
{
    /** HTTP メソッド：取得 */
    public const GET = 'GET';

    /** HTTP メソッド：登録・操作 */
    public const POST = 'POST';

    /**
     * 受け付ける機能名の一覧。
     * 新しい機能を追加するときは、ここと RouteDispatcher に渡すハンドラの両方に機能名を足す。
     *
     * @var list<string>
     */
    private const FEATURES = ['report-register', 'session'];

    /** 経路のパス（例：/api/reports）。/api/ で始まり、末尾は / でない。 */
    private readonly string $path;

    /** HTTP メソッド（GET または POST、大文字）。 */
    private readonly string $method;

    /** 機能名（report-register または session）。 */
    private readonly string $feature;

    /** DB 接続やクエリが失敗したときに利用者へ返す文言。空にできない。 */
    private readonly string $databaseFailureMessage;

    /**
     * 経路を作る。
     *
     * 検証の順序は、パス、メソッド、機能名、文言の順。
     * 最初に合わなかった規則の例外を投げる。
     *
     * @throws InvalidArgumentException 値が規則に合わない場合
     */
    public function __construct(string $path, string $method, string $feature, string $databaseFailureMessage)
    {
        // パスは /api/ で始まり、末尾に / を付けない（UT-ROUTING-001）。
        if (!str_starts_with($path, '/api/')) {
            throw new InvalidArgumentException('パスは /api/ で始めてください。');
        }
        if (str_ends_with($path, '/')) {
            throw new InvalidArgumentException('パスの末尾に / は付けられません。');
        }

        // メソッドは GET か POST のみ。小文字は受け付けない（UT-ROUTING-003）。
        if ($method !== self::GET && $method !== self::POST) {
            throw new InvalidArgumentException('メソッドは GET か POST のみです。');
        }

        // 機能名は登録済みのものに限る（UT-ROUTING-003）。
        if (!in_array($feature, self::FEATURES, true)) {
            throw new InvalidArgumentException('未知の機能名です。');
        }

        // 失敗時の文言は空にできない（UT-ROUTING-003）。
        if ($databaseFailureMessage === '') {
            throw new InvalidArgumentException('失敗時の文言が空です。');
        }

        $this->path = $path;
        $this->method = $method;
        $this->feature = $feature;
        $this->databaseFailureMessage = $databaseFailureMessage;
    }

    /** 経路のパスを返す。 */
    public function path(): string
    {
        return $this->path;
    }

    /** HTTP メソッドを返す。 */
    public function method(): string
    {
        return $this->method;
    }

    /** 機能名を返す。RouteDispatcher がハンドラを選ぶときに使う。 */
    public function feature(): string
    {
        return $this->feature;
    }

    /** DB 失敗時の文言を返す。RouteErrorResponse::databaseFailed が使う。 */
    public function databaseFailureMessage(): string
    {
        return $this->databaseFailureMessage;
    }
}
