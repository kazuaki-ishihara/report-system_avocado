<?php

/**
 * セッション学習用 POC の入口。
 *
 * 起動: php -S localhost:8080 -t public
 * 例:   http://localhost:8080/api/index.php/me
 */

declare(strict_types=1);

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $file = dirname(__DIR__, 2) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

use App\Database;
use App\JsonResponse;
use App\JstClock;
use App\Session\SessionAlreadyActiveException;
use App\Session\SessionController;
use App\Session\SessionCookie;
use App\Session\SessionRepository;
use App\Session\SessionService;
use App\Session\SessionToken;
use App\UserRepository;

$root = dirname(__DIR__, 2);
$pdo = Database::connect($root . '/database/session-sample.sqlite', $root . '/database/schema.sql');

$clock = new JstClock();
$controller = new SessionController(
    new SessionService(new SessionRepository($pdo), new SessionToken(), $clock),
    new SessionCookie(),
    new UserRepository($pdo),
);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = $_SERVER['PATH_INFO'] ?? '/';
$csrfHeader = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

try {
    if ($method === 'POST' && $path === '/login') {
        $controller->login($_COOKIE);
    } elseif ($method === 'GET' && $path === '/me') {
        $controller->me($_COOKIE);
    } elseif ($method === 'POST' && $path === '/logout') {
        $controller->logout($_COOKIE, $csrfHeader);
    } else {
        JsonResponse::send(404, ['message' => '見つかりません。']);
    }
} catch (SessionAlreadyActiveException) {
    JsonResponse::send(409, ['message' => 'すでにログインしています。ログアウトしてから、再度ログインしてください。']);
}
