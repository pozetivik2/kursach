<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Метод не поддерживается.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$sent = (string) ($_POST['csrf'] ?? '');
if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
    http_response_code(400);
    echo json_encode(['error' => 'Неверный CSRF-токен. Обновите страницу.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $result = test_account_issue(post_str('role'));
} catch (Throwable $e) {
    app_log_write('hint: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Не удалось выдать пароль. Подробности в журнале сервера.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($result['error'] !== null) {
    http_response_code(409);
    echo json_encode(['error' => $result['error']], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['login' => $result['login'], 'password' => $result['password']], JSON_UNESCAPED_UNICODE);
exit;