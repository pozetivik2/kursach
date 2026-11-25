<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function api_send(int $status, mixed $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    try {
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        api_send(400, ['error' => 'Некорректный JSON: ' . $e->getMessage()]);
    }
    if (!is_array($data)) {
        api_send(400, ['error' => 'Тело запроса должно быть JSON-объектом.']);
    }
    return $data;
}

try {
    $path = trim((string) ($_SERVER['PATH_INFO'] ?? ($_GET['r'] ?? '')), '/');
    $segments = $path === '' ? [] : explode('/', $path);
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $resource = $segments[0] ?? '';

    if ($resource === 'auth') {
        $action = $segments[1] ?? '';
        if ($method === 'POST' && $action === 'login') {
            $body = api_body();
            $result = auth_attempt(trim((string) ($body['login'] ?? '')), (string) ($body['password'] ?? ''));
            if ($result['error'] !== null) {
                api_send(401, ['error' => $result['error']]);
            }
            auth_begin_second_factor((int) $result['user']['id']);
            api_send(200, [
                'challenge' => session_id(),
                'expires_in' => (int) cfg('security.otp_ttl', 300),
                'code' => $_SESSION['otp']['code'],
            ]);
        }
        if ($method === 'POST' && $action === 'verify') {
            $body = api_body();
            $user = auth_pending_user();
            $otp = $_SESSION['otp'] ?? null;
            if (!$user || !$otp) {
                api_send(400, ['error' => 'Сначала выполните /api/auth/login.']);
            }
            if (time() > (int) $otp['expires']) {
                api_send(400, ['error' => 'Срок действия кода истёк.']);
            }
            if (!password_verify((string) ($body['code'] ?? ''), (string) $otp['hash'])) {
                $fails = (int) $user['code_fail_count'] + 1;
                db()->prepare('UPDATE users SET code_fail_count = ? WHERE id = ?')->execute([$fails, $user['id']]);
                if ($fails >= (int) cfg('security.max_attempts', 3)) {
                    auth_lock_user((int) $user['id']);
                    auth_clear_pending();
                    api_send(423, ['error' => 'Учётная запись заблокирована.']);
                }
                api_send(401, ['error' => 'Неверный код.']);
            }
            unset($_SESSION['otp']);
            auth_finish_login($user);
            api_send(200, ['token' => (string) cfg('security.api_token')]);
        }
        api_send(404, ['error' => 'Ресурс не найден.']);
    }

    $token = (string) ($_SERVER['HTTP_X_API_TOKEN'] ?? '');
    if ($token === '' || !hash_equals((string) cfg('security.api_token'), $token)) {
        api_send(401, ['error' => 'Неверный или отсутствующий заголовок X-API-Token.']);
    }

    if (in_array($resource, entity_types(), true)) {
        $id = isset($segments[1]) ? (int) $segments[1] : (int) get_str('id');
        if ($method === 'GET' && $id > 0) {
            $row = entity_find($resource, $id);
            $row ? api_send(200, $row) : api_send(404, ['error' => 'Запись не найдена.']);
        }
        if ($method === 'GET') {
            api_send(200, entity_list($resource, $_GET));
        }
        if ($method === 'POST') {
            $check = entity_validate($resource, api_body());
            if ($check['errors'] !== []) {
                api_send(422, ['error' => 'Ошибка валидации', 'fields' => $check['errors']]);
            }
            $unique = entity_unique_error($resource, $check['data']);
            if ($unique !== null) {
                api_send(409, ['error' => $unique]);
            }
            $newId = entity_insert($resource, $check['data']);
            log_action('create', $resource, $newId, null, entity_find($resource, $newId));
            api_send(201, ['id' => $newId]);
        }
        if ($method === 'PUT') {
            $body = api_body();
            $id = (int) ($body['id'] ?? 0);
            $existing = $id > 0 ? entity_find($resource, $id) : null;
            if (!$existing) {
                api_send(404, ['error' => 'Запись не найдена (передайте id).']);
            }
            $check = entity_validate($resource, $body);
            if ($check['errors'] !== []) {
                api_send(422, ['error' => 'Ошибка валидации', 'fields' => $check['errors']]);
            }
            $unique = entity_unique_error($resource, $check['data'], $id);
            if ($unique !== null) {
                api_send(409, ['error' => $unique]);
            }
            entity_update($resource, $id, $check['data']);
            log_action('update', $resource, $id, $existing, entity_find($resource, $id));
            api_send(200, ['updated' => $id]);
        }
        if ($method === 'DELETE') {
            $existing = $id > 0 ? entity_find($resource, $id) : null;
            if (!$existing) {
                api_send(404, ['error' => 'Запись не найдена (передайте ?id=).']);
            }
            $error = entity_delete($resource, $id);
            if ($error !== null) {
                api_send(409, ['error' => $error]);
            }
            log_action('delete', $resource, $id, $existing, null);
            api_send(200, ['deleted' => $id]);
        }
        api_send(405, ['error' => 'Метод не поддерживается.']);
    }

    if ($resource === 'users' && $method === 'GET') {
        $rows = db()->query('SELECT id, login, role, created_at, last_password_change, is_locked, lock_until FROM users ORDER BY id')->fetchAll();
        api_send(200, $rows);
    }
    if ($resource === 'audit_log') {
        if ($method === 'GET') {
            $rows = db()->query('SELECT * FROM audit_log ORDER BY id DESC LIMIT 300')->fetchAll();
            foreach ($rows as &$row) {
                $row['state_before'] = audit_state($row['state_before']);
                $row['state_after'] = audit_state($row['state_after']);
                $row['ip_address'] = decrypt_field($row['ip_address']);
            }
            unset($row);
            api_send(200, $rows);
        }
        if ($method === 'POST' && ($segments[1] ?? '') === 'restore') {
            $id = (int) (api_body()['id'] ?? 0);
            $stmt = db()->prepare('SELECT * FROM audit_log WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                api_send(404, ['error' => 'Запись журнала не найдена.']);
            }
            $error = audit_can_restore($row) ? audit_restore($row) : audit_undo_import($row);
            $error === null ? api_send(200, ['restored' => $id]) : api_send(409, ['error' => $error]);
        }
    }
    if ($resource === 'export' && $method === 'GET') {
        log_action('export', null, null, null, ['format' => 'json', 'source' => 'api']);
        api_send(200, json_export_payload());
    }
    if ($resource === 'report' && ($segments[1] ?? '') === 'halls' && $method === 'GET') {
        api_send(200, hall_load(get_str('from') ?: date('Y-m-01'), get_str('to') ?: date('Y-m-d')));
    }
    if ($resource === 'documents' && isset($segments[1]) && $method === 'GET') {
        $type = $segments[1];
        if (!in_array($type, ['client_card', 'visits_certificate', 'hall_load_report'], true)) {
            api_send(404, ['error' => 'Неизвестный тип документа.']);
        }
        $payload = document_payload($type, [
            'client_id' => (int) get_str('client_id'),
            'from' => get_str('from') ?: date('Y-m-01'),
            'to' => get_str('to') ?: date('Y-m-d'),
        ]);
        $pdf = build_pdf($payload['lines']);
        log_action('export', null, null, null, ['document' => $type, 'source' => 'api']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $payload['filename'] . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
    api_send(404, ['error' => 'Ресурс не найден.']);
} catch (DbUnavailableException $e) {
    api_send(503, ['error' => 'База данных недоступна.']);
} catch (Throwable $e) {
    app_log_write('API: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    api_send(500, ['error' => 'Внутренняя ошибка сервера.']);
}