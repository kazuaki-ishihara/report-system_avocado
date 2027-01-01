<?php

declare(strict_types=1);

namespace App\Login;

use App\Session\SessionService;
use App\Support\JstClock;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * ログインの処理を行う（FB-02）。
 *
 * - 利用者 ID とパスワードを確認し、成功ならセッションを作る。
 * - 失敗の回数を数え、MAX_FAILURES 回目の失敗で LOCK_MINUTES 分の停止を設定する（K-03、仮案 T-L08）。
 * - 停止中の利用者は、パスワードを確認せずに失敗とする（K-102 案 B）。
 * - 存在しない利用者 ID も、ダミーのハッシュ値で照合し、同じ形の応答を返す（K-04）。
 *   存在しない利用者 ID の失敗は数えず、記録も作らない（B-3）。
 * - 例外は握りつぶさず、呼び出し元（FB-01）へ渡す。
 *
 * 依存先：F-08（PDO）、FB-04（UserRepository）、FB-05（LoginAttemptRepository）、
 *         FB-06（PasswordVerifier）、session の SessionService、F-07（JstClock）。
 */
class LoginService
{
    /** 停止になるまでの失敗回数（K-03、仮案 T-L08）。 */
    public const MAX_FAILURES = 5;

    /** 停止する時間（分）（K-03、仮案 T-L08）。 */
    public const LOCK_MINUTES = 15;

    /** 保存用の日時の形式（F-07 と同じ）。 */
    private const SAVE_FORMAT = 'Y-m-d H:i:s';

    /** 日時の解釈に使う時刻帯（日本時間）。 */
    private const TIMEZONE = 'Asia/Tokyo';

    /**
     * @param PDO $pdo トランザクションの開始、確定、取り消しに使う接続（F-08）
     * @param UserRepository $users 利用者の読み取り（FB-04）
     * @param LoginAttemptRepository $attempts ログイン試行の読み書き（FB-05）
     * @param PasswordVerifier $verifier パスワードの確認（FB-06）
     * @param SessionService $sessions セッションの作成
     * @param JstClock $clock 現在日時の取得（F-07）
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $users,
        private readonly LoginAttemptRepository $attempts,
        private readonly PasswordVerifier $verifier,
        private readonly SessionService $sessions,
        private readonly JstClock $clock,
    ) {
    }

    /**
     * 利用者 ID とパスワードでログインする。
     *
     * @param string $loginId 利用者 ID（入力の検証は FB-01 が済ませている）
     * @param string $password パスワード
     * @param ?string $sessionCookie 送られてきたセッション Cookie の値（無ければ null）
     * @return array{status: string, userId?: int, csrfToken?: string, cookieValue?: string}
     *         成功なら status、userId、csrfToken、cookieValue。失敗なら status のみ。
     * @throws \App\Session\SessionAlreadyActiveException ログイン中の場合（セッションの作成で投げられる）
     */
    public function login(string $loginId, string $password, ?string $sessionCookie): array
    {
        $now = $this->clock->now();

        // 手順 1・2：ログイン試行の行を取り、停止中なら照合せずに失敗とする（失敗回数は増やさない）。
        $attempt = $this->attempts->find($loginId);
        if ($attempt !== null && $attempt['locked_until'] !== null && $attempt['locked_until'] > $now) {
            return ['status' => 'failed'];
        }

        // 手順 3・4：利用者を取り、パスワードを照合する。利用者がいなければダミーのハッシュ値（null）で照合する。
        // 照合はトランザクションの開始前に行う。
        $user = $this->users->findByLoginId($loginId);
        $hash = $user === null ? null : $user['password_hash'];
        $matched = $this->verifier->verify($hash, $password);

        // 手順 5：成功なら成功の処理へ。
        if ($user !== null && $matched) {
            return $this->succeed($loginId, $user['id'], $attempt !== null, $sessionCookie);
        }

        // 手順 6：失敗なら失敗の処理へ。
        return $this->fail($loginId, $user !== null, $attempt, $now);
    }

    /**
     * 成功の処理（トランザクション内）。
     *
     * 行があれば失敗の記録を戻し、セッションを作る。例外が起きたらロールバックして再送出する。
     *
     * @return array{status: string, userId: int, csrfToken: string, cookieValue: string}
     */
    private function succeed(string $loginId, int $userId, bool $hasAttempt, ?string $sessionCookie): array
    {
        $this->pdo->beginTransaction();

        try {
            // 手順 1：行があれば失敗回数を 0、停止解除日時を NULL にする（行は作らない）。
            if ($hasAttempt) {
                $this->attempts->reset($loginId);
            }

            // 手順 2：セッションを作る。例外（SessionAlreadyActiveException を含む）は呼び出し元へ渡す。
            $session = $this->sessions->create($userId, $sessionCookie);

            // 手順 3：確定する。
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        return [
            'status' => 'success',
            'userId' => $userId,
            'csrfToken' => $session['csrfToken'],
            'cookieValue' => $session['cookieValue'],
        ];
    }

    /**
     * 失敗の処理（トランザクション内）。
     *
     * 利用者が存在する場合だけ失敗回数を増やし、上限に達したら停止を設定する。
     *
     * @param ?array{failed_count: int, locked_until: ?string} $attempt 開始時点のログイン試行の行（無ければ null）
     */
    private function fail(string $loginId, bool $userExists, ?array $attempt, string $now): array
    {
        $this->pdo->beginTransaction();

        try {
            // 手順 2：利用者が存在しなければ、行を作らず数えない（B-3）。
            if ($userExists) {
                // 手順 1：停止期限を過ぎていれば、0 から数え直す（B-6、K-09）。
                $count = $this->currentFailures($attempt, $now) + 1;

                // 手順 3：上限に達したら停止解除日時を設定する。それ以外は NULL。
                $lockedUntil = $count >= self::MAX_FAILURES ? $this->lockUntil($now) : null;

                // 手順 4：行を作るか更新する。
                $this->attempts->save($loginId, $count, $lockedUntil);
            }

            // 手順 5：確定する。
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        return ['status' => 'failed'];
    }

    /**
     * 停止期限が過ぎた行は 0 として扱い、それ以外は保存された失敗回数を返す。
     *
     * 期限切れの行は、save で新しい値に上書きされるため、reset は呼ばない。
     *
     * @param ?array{failed_count: int, locked_until: ?string} $attempt ログイン試行の行（無ければ null）
     */
    private function currentFailures(?array $attempt, string $now): int
    {
        if ($attempt === null) {
            return 0;
        }

        if ($attempt['locked_until'] !== null && $attempt['locked_until'] <= $now) {
            return 0;
        }

        return $attempt['failed_count'];
    }

    /**
     * 現在時刻から LOCK_MINUTES 分後の日時（保存用の文字列）を求める。
     */
    private function lockUntil(string $now): string
    {
        $zone = new DateTimeZone(self::TIMEZONE);

        return (new DateTimeImmutable($now, $zone))
            ->modify('+' . self::LOCK_MINUTES . ' minutes')
            ->format(self::SAVE_FORMAT);
    }
}
