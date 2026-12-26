<?php

declare(strict_types=1);

namespace App\Session;

use App\Support\JstClock;
use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/**
 * セッションの確認、作成、CSRF 照合、ログアウトの処理を行う（F-04）。
 *
 * - P-01（確認）、P-02（作成）、P-03（CSRF 照合）、P-04（ログアウト）に対応する。
 * - HTTP（Cookie、要求ヘッダ、応答）には触れない。Cookie の読み書きは F-06 と F-01 が行う。
 * - 期限は最終操作日時から 60 分（S-05）。ちょうど 60 分は有効、60 分を超えると無効（S-06）。
 *
 * 依存先：F-02（SessionToken）、F-03（SessionRepository）、F-07（JstClock）、F-05（SessionAlreadyActiveException）。
 */
class SessionService
{
    /** 最終操作日時からの有効期間（分）。S-05。 */
    private const LIFETIME_SECONDS = 60 * 60;

    /** 保存用の日時の形式（F-07 と同じ）。 */
    private const SAVE_FORMAT = 'Y-m-d H:i:s';

    /** 日時の解釈に使う時刻帯（日本時間）。 */
    private const TIMEZONE = 'Asia/Tokyo';

    /**
     * @param SessionRepository $repository sessions テーブルへのアクセス（F-03）
     * @param SessionToken $token 識別子、CSRF トークン、ハッシュの生成と照合（F-02）
     * @param JstClock $clock 現在日時の取得（F-07）
     */
    public function __construct(
        private readonly SessionRepository $repository,
        private readonly SessionToken $token,
        private readonly JstClock $clock,
    ) {
    }

    /**
     * Cookie の値から、有効なセッションを確認する（P-01）。
     *
     * 有効なら最終操作日時を現在時刻に更新する。期限切れの行は削除する（S-06）。
     *
     * @return array{userId: int, csrfToken: string}|null 有効なら利用者 ID と CSRF トークン。無効なら null。
     */
    public function current(?string $cookieValue): ?array
    {
        $found = $this->findValid($cookieValue);
        if ($found === null) {
            return null;
        }

        // 手順 5：有効なら最終操作日時を更新する。
        $this->repository->touch($found['sessionHash'], $this->clock->now());

        // 手順 6：利用者 ID と CSRF トークンを返す。
        return [
            'userId' => $found['row']['user_id'],
            'csrfToken' => $found['row']['csrf_token'],
        ];
    }

    /**
     * 手順 1〜4：有効なセッションの行を探す。最終操作日時は更新しない（R-006 のため create からも使う）。
     *
     * @return array{sessionHash: string, row: array<string, mixed>}|null 有効な行。無効なら null。
     */
    private function findValid(?string $cookieValue): ?array
    {
        // 手順 1：Cookie が無ければ未ログイン。
        if ($cookieValue === null) {
            return null;
        }

        // 手順 2：Cookie の値からハッシュ値を求め、行を検索する。
        $sessionHash = $this->token->hash($cookieValue);
        $row = $this->repository->find($sessionHash);

        // 手順 3：行が無ければ未ログイン。
        if ($row === null) {
            return null;
        }

        // 手順 4：期限切れなら行を削除して未ログインとする。
        if ($this->elapsedSeconds($row['last_operated_at'], $this->clock->now()) > self::LIFETIME_SECONDS) {
            $this->repository->delete($sessionHash);

            return null;
        }

        return ['sessionHash' => $sessionHash, 'row' => $row];
    }

    /**
     * ログインでセッションを作成する（P-02）。
     *
     * 有効なセッションがある場合は例外を投げ、既存のセッションは変更しない（R-006）。
     * Cookie の設定は呼び出し元（F-06、login 機能）が F-01 の setValue で行う。
     *
     * @param int $userId ログインする利用者の ID
     * @param ?string $cookieValue 送られてきた Cookie の値（無ければ null）
     * @return array{cookieValue: string, csrfToken: string} Cookie に渡す識別子と、CSRF トークン
     * @throws SessionAlreadyActiveException ログイン中の場合（F-05）
     */
    public function create(int $userId, ?string $cookieValue): array
    {
        // 手順 1：ログイン中なら拒否する。
        if ($this->findValid($cookieValue) !== null) {
            throw new SessionAlreadyActiveException();
        }

        // 手順 2〜4：識別子と CSRF トークンを作り、識別子のハッシュ値を求める。
        $sessionId = $this->token->newSessionId();
        $csrfToken = $this->token->newCsrfToken();
        $sessionHash = $this->token->hash($sessionId);

        // 手順 5：行を追加する。識別子そのものは保存しない（A-1）。
        $now = $this->clock->now();
        $this->repository->insert($sessionHash, $userId, $csrfToken, $now);

        // 手順 6：識別子と CSRF トークンを返す。
        return [
            'cookieValue' => $sessionId,
            'csrfToken' => $csrfToken,
        ];
    }

    /**
     * 送られた CSRF トークンを、確認済みのセッションと照合する（P-03）。
     *
     * @param ?array{userId: int, csrfToken: string} $session current の結果。無効なら null。
     * @param ?string $givenToken 送られた CSRF トークン（無ければ null）
     * @return bool 一致すれば true。セッションが無い場合やトークンが無い場合は false。
     */
    public function verifyCsrf(?array $session, ?string $givenToken): bool
    {
        if ($session === null) {
            return false;
        }

        return $this->token->matches($givenToken, $session['csrfToken']);
    }

    /**
     * ログアウトする（P-04）。
     *
     * 有効なセッションがあり CSRF トークンが一致した場合のみ行を削除する。
     * Cookie の失効は呼び出し元（F-06）が F-01 の expire で行う。
     *
     * @param ?string $cookieValue 送られてきた Cookie の値（無ければ null）
     * @param ?string $givenToken 送られた CSRF トークン（無ければ null）
     * @return bool true は完了（呼び出し元は Cookie を失効させる）。false は CSRF 不一致（削除していない）。
     */
    public function logout(?string $cookieValue, ?string $givenToken): bool
    {
        // 手順 1・2：Cookie が無い、または有効なセッションが無ければ、そのまま完了とする。
        // 最終操作日時は更新しない（CSRF 確認の前に current を呼ばない）。
        if ($cookieValue === null) {
            return true;
        }

        $found = $this->findValid($cookieValue);
        if ($found === null) {
            return true;
        }

        // 手順 3：CSRF トークンが一致しなければ、削除も最終操作日時の更新もせず false を返す（S-07）。
        $session = [
            'userId' => $found['row']['user_id'],
            'csrfToken' => $found['row']['csrf_token'],
        ];
        if (!$this->verifyCsrf($session, $givenToken)) {
            return false;
        }

        // 手順 4：一致した場合のみ、この Cookie の行を削除する（R-004）。
        $this->repository->delete($found['sessionHash']);

        return true;
    }

    /**
     * 保存された最終操作日時から現在までの経過秒数を求める。
     *
     * @throws UnexpectedValueException 保存された日時の形式が不正な場合
     */
    private function elapsedSeconds(string $savedAt, string $now): int
    {
        $zone = new DateTimeZone(self::TIMEZONE);
        $from = DateTimeImmutable::createFromFormat(self::SAVE_FORMAT, $savedAt, $zone);
        $to = DateTimeImmutable::createFromFormat(self::SAVE_FORMAT, $now, $zone);

        if ($from === false || $to === false) {
            throw new UnexpectedValueException('セッションの日時の形式が不正です: ' . $savedAt);
        }

        return $to->getTimestamp() - $from->getTimestamp();
    }
}
