<?php

declare(strict_types=1);

namespace App\Session;

use App\Support\JsonResponse;
use Throwable;

/**
 * セッション機能の API の処理を行う（F-06）。
 *
 * - ログイン状態の確認（P-05）：F-04 の current を呼び、401 または 200 の応答を組み立てる。
 * - ログアウト（P-04）：F-04 の logout を呼び、成功なら F-01 の expire で Cookie を失効させる。
 *
 * 要求の読み取りは行わない。Cookie の値と CSRF トークンは呼び出し元（F-01 を経由した public/api/index.php）が渡す。
 * 送信は行わない。応答は F-09 の配列で返し、送信は F-01 が行う。
 *
 * 例外の内容は利用者に見せない。ログに記録し、利用者には汎用メッセージを返す（仮案）。
 */
final class SessionController
{
    /** 未ログインのときに利用者へ返すメッセージ（S-08） */
    private const MSG_NOT_LOGGED_IN = 'ログインしてください。';

    /** CSRF トークンが一致しないときに利用者へ返すメッセージ（S-08） */
    private const MSG_CSRF_FAILED = '操作を完了できませんでした。画面を再読み込みして、もう一度お試しください。';

    /** 予期しない例外のときに利用者へ返すメッセージ（仮案。設計書に文言の定めがないため） */
    private const MSG_UNEXPECTED = '操作を完了できませんでした。時間をおいて再度お試しください。';

    /**
     * @param SessionService $service セッションの確認とログアウト（F-04）
     * @param SessionCookie $cookie Cookie の失効（F-01）
     * @param JsonResponse $json JSON 応答の組み立て（F-09）
     */
    public function __construct(
        private readonly SessionService $service,
        private readonly SessionCookie $cookie,
        private readonly JsonResponse $json,
    ) {
    }

    /**
     * ログイン状態の確認の要求を処理する（GET /api/session）。
     *
     * 有効なセッションなら 200 で利用者 ID と CSRF トークンを返す。
     * 未ログインなら 401 を返す。CSRF 照合は行わない（S-09）。
     *
     * @param ?string $cookieValue 要求の Cookie の値（無い場合は null）
     *
     * @return array{status: int, headers: array<string, string>, body: string} 応答
     */
    public function state(?string $cookieValue): array
    {
        try {
            // 1. 有効なセッションを確認する（F-04）。有効なら最終操作日時が更新される。
            $session = $this->service->current($cookieValue);
        } catch (Throwable $e) {
            // 例外の内容は利用者に見せない。ログに残し、汎用メッセージを返す。
            error_log('[SessionController::state] ' . $e::class . ': ' . $e->getMessage());

            return $this->json->render(500, ['message' => self::MSG_UNEXPECTED]);
        }

        // 2. 未ログインなら 401 を返す（S-08、S-09）。
        if ($session === null) {
            return $this->json->render(401, ['message' => self::MSG_NOT_LOGGED_IN]);
        }

        // 3. 有効なら利用者 ID と CSRF トークンを返す（S-09、K-04）。
        return $this->json->render(200, [
            'user_id' => $session['userId'],
            'csrf_token' => $session['csrfToken'],
        ]);
    }

    /**
     * ログアウトの要求を処理する（POST /api/session/logout）。
     *
     * CSRF トークンが一致すればログアウトし、Cookie を失効させて 200 を返す。
     * 一致しなければ 403 を返し、セッションは変更しない（K-02、S-07）。
     *
     * @param ?string $cookieValue 要求の Cookie の値（無い場合は null）
     * @param ?string $givenToken 要求ヘッダ X-CSRF-Token の値（無い場合は null）
     *
     * @return array{status: int, headers: array<string, string>, body: string} 応答
     */
    public function logout(?string $cookieValue, ?string $givenToken): array
    {
        try {
            // 1. F-04 でログアウトする。CSRF トークンが一致しなければ false を返す。
            $done = $this->service->logout($cookieValue, $givenToken);

            // 2. 完了したら、F-01 で Cookie を失効させる。
            if ($done) {
                $this->cookie->expire();
            }
        } catch (Throwable $e) {
            // 例外の内容は利用者に見せない。ログに残し、汎用メッセージを返す。
            error_log('[SessionController::logout] ' . $e::class . ': ' . $e->getMessage());

            return $this->json->render(500, ['message' => self::MSG_UNEXPECTED]);
        }

        // 3. CSRF 不一致なら 403 を返す（S-08）。
        if (!$done) {
            return $this->json->render(403, ['message' => self::MSG_CSRF_FAILED]);
        }

        // 4. 完了なら 200 を返す。本文は空のオブジェクト {} とする（仮案）。
        //    空の配列 [] のままだと JSON で [] になるため、(object) で {} にする。
        return $this->json->render(200, (object) []);
    }
}
