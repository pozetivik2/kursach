<?php

declare(strict_types=1);

function cfg(string $key, mixed $default = null): mixed
{
    $value = APP_CONFIG;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_log_write(string $message): void
{
    file_put_contents(APP_LOG, '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n", FILE_APPEND | LOCK_EX);
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash_add(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function flash_take(): array
{
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $all;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Запрос отклонён: неверный CSRF-токен. Обновите страницу и повторите действие.');
    }
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'CLI');
}

function post_str(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

function get_str(string $key): string
{
    return trim((string) ($_GET[$key] ?? ''));
}

function fmt_dt(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts === false ? '—' : date('d.m.Y H:i', $ts);
}

function fmt_date(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts === false ? '—' : date('d.m.Y', $ts);
}

function fmt_time(?string $value): string
{
    return $value === null || $value === '' ? '—' : substr($value, 0, 5);
}

function day_label(int $day): string
{
    return [1 => 'Понедельник', 2 => 'Вторник', 3 => 'Среда', 4 => 'Четверг',
        5 => 'Пятница', 6 => 'Суббота', 7 => 'Воскресенье'][$day] ?? '—';
}

function day_short(int $day): string
{
    return [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'][$day] ?? '—';
}

function role_label(string $role): string
{
    return ['admin' => 'Администратор', 'operator' => 'Оператор', 'user' => 'Пользователь'][$role] ?? $role;
}

function status_label(string $status, string $type = ''): string
{
    if ($type !== '' && in_array($type, entity_types(), true)) {
        $options = entity_schema($type)['fields']['status']['options'] ?? [];
        if (isset($options[$status])) {
            return $options[$status];
        }
    }
    return [
        'active' => 'Активен',
        'archived' => 'Архив',
        'cancelled' => 'Отменено',
        'suspended' => 'Приостановлен',
        'expired' => 'Истёк',
        'present' => 'Отмечено',
    ][$status] ?? $status;
}

function fio(array $row): string
{
    return trim(($row['surname'] ?? '') . ' ' . ($row['name'] ?? '') . ' ' . ($row['patronymic'] ?? ''));
}

function data_key(): string
{
    $key = hex2bin((string) cfg('security.data_key', ''));
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('Некорректный ключ шифрования: укажите в config.php 64 hex-символа.');
    }
    return $key;
}

function encrypt_field(?string $plain): ?string
{
    if ($plain === null || $plain === '') {
        return null;
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', data_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        throw new RuntimeException('Ошибка шифрования данных.');
    }
    return base64_encode($iv . $tag . $cipher);
}

function decrypt_field(?string $encoded): ?string
{
    if ($encoded === null || $encoded === '') {
        return null;
    }
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) {
        return '[не расшифровано]';
    }
    $plain = openssl_decrypt(
        substr($raw, 28),
        'aes-256-gcm',
        data_key(),
        OPENSSL_RAW_DATA,
        substr($raw, 0, 12),
        substr($raw, 12, 16)
    );
    if ($plain === false) {
        app_log_write('decrypt_field: значение не расшифровано');
        return '[не расшифровано]';
    }
    return $plain;
}

function app_password_algo(): string
{
    if (!defined('PASSWORD_ARGON2ID')) {
        throw new RuntimeException('PHP собран без поддержки Argon2id. Установите сборку PHP с libargon2.');
    }
    return PASSWORD_ARGON2ID;
}

function password_rules(): array
{
    return [
        'len' => 'Не менее 6 символов',
        'dig' => 'Хотя бы одна цифра',
        'low' => 'Хотя бы одна строчная буква',
        'up' => 'Хотя бы одна заглавная буква',
        'seq' => 'Без последовательностей 123, 321, abc, cba',
    ];
}

function password_has_forbidden_sequence(string $password): bool
{
    $lower = mb_strtolower($password, 'UTF-8');
    foreach (['123', '321', 'abc', 'cba'] as $sequence) {
        if (mb_strpos($lower, $sequence) !== false) {
            return true;
        }
    }
    return false;
}

function password_policy_errors(string $password): array
{
    $rules = password_rules();
    $errors = [];
    if (mb_strlen($password) < 6) {
        $errors['len'] = $rules['len'];
    }
    if (preg_match('/[0-9]/u', $password) !== 1) {
        $errors['dig'] = $rules['dig'];
    }
    if (preg_match('/[a-zа-яё]/u', $password) !== 1) {
        $errors['low'] = $rules['low'];
    }
    if (preg_match('/[A-ZА-ЯЁ]/u', $password) !== 1) {
        $errors['up'] = $rules['up'];
    }
    if ($password === '' || password_has_forbidden_sequence($password)) {
        $errors['seq'] = $rules['seq'];
    }
    return $errors;
}

function demo_password_for(string $role): string
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $digits = '23456789';
    $marks = '#$%&*+-=?@';
    $seed = hash_hmac('sha256', 'gym-demo:' . $role, data_key(), true);
    for ($round = 0; $round < 64; $round++) {
        $bytes = hash('sha256', $seed . pack('N', $round), true);
        $chars = [
            $upper[ord($bytes[0]) % strlen($upper)],
            $lower[ord($bytes[1]) % strlen($lower)],
            $digits[ord($bytes[2]) % strlen($digits)],
            $marks[ord($bytes[3]) % strlen($marks)],
            $lower[ord($bytes[4]) % strlen($lower)],
            $upper[ord($bytes[5]) % strlen($upper)],
            $digits[ord($bytes[6]) % strlen($digits)],
            $lower[ord($bytes[7]) % strlen($lower)],
        ];
        for ($i = 7; $i > 0; $i--) {
            $j = ord($bytes[8 + $i]) % ($i + 1);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        $password = implode('', $chars);
        if (password_policy_errors($password) === []) {
            return $password;
        }
    }
    throw new RuntimeException('Не удалось сформировать пароль тестового доступа.');
}

function call_procedure(string $sql, array $params = []): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    while ($stmt->nextRowset()) {
    }
    $stmt->closeCursor();
    return $rows;
}

function captcha_generate(): void
{
    $slots = [0, 1, 2, 3];
    do {
        shuffle($slots);
    } while ($slots === [0, 1, 2, 3]);
    $map = [];
    foreach ($slots as $slot) {
        $map[bin2hex(random_bytes(8))] = $slot;
    }
    $_SESSION['captcha'] = $map;
}

function captcha_tokens(): array
{
    return array_keys($_SESSION['captcha'] ?? []);
}

function captcha_verify(mixed $place): bool
{
    $map = $_SESSION['captcha'] ?? [];
    unset($_SESSION['captcha']);
    if (!is_array($place) || array_keys($place) !== [0, 1, 2, 3] || $map === []) {
        return false;
    }
    $used = [];
    foreach ($place as $cell => $token) {
        if (!is_string($token) || !isset($map[$token]) || $map[$token] !== $cell || isset($used[$token])) {
            return false;
        }
        $used[$token] = true;
    }
    return count($used) === 4;
}

function captcha_image_path(string $token): ?string
{
    $map = $_SESSION['captcha'] ?? [];
    if ($token === '' || !isset($map[$token])) {
        return null;
    }
    $order = cfg('app.captcha_order', [1, 2, 3, 4]);
    if (!is_array($order) || count($order) !== 4) {
        $order = [1, 2, 3, 4];
    }
    $fileNum = (int) ($order[(int) $map[$token]] ?? 0);
    if ($fileNum < 1 || $fileNum > 4) {
        return null;
    }
    $file = APP_ROOT . '/captcha/' . $fileNum . '.png';
    return is_file($file) ? $file : null;
}