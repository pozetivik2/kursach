<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Скрипт выполняется только из командной строки: php scripts/seed_users.php');
}

require dirname(__DIR__) . '/src/bootstrap.php';

$accounts = [
    ['login' => 'admin', 'password' => 'Admin#2026', 'role' => 'admin',
        'email' => 'admin@gym.local', 'phone' => '+7 (900) 000-00-01'],
    ['login' => 'operator', 'password' => 'Smena#2026', 'role' => 'operator',
        'email' => 'operator@gym.local', 'phone' => '+7 (900) 000-00-02'],
    ['login' => 'user', 'password' => 'User#2026', 'role' => 'user',
        'email' => 'user@gym.local', 'phone' => null],
];

echo "АИС «Спортзал»: создание учётных записей\n";

if (!defined('PASSWORD_ARGON2ID')) {
    fwrite(STDERR, "PHP собран без поддержки Argon2id. Установите сборку PHP с libargon2.\n");
    exit(1);
}

foreach ($accounts as $account) {
    $policyErrors = password_policy_errors($account['password']);
    if ($policyErrors !== []) {
        fwrite(STDERR, "Пароль для «{$account['login']}» не соответствует политике: " . implode(' ', $policyErrors) . "\n");
        exit(1);
    }
    $stmt = db()->prepare('SELECT id, role, is_test FROM users WHERE login = ?');
    $stmt->execute([$account['login']]);
    $existing = $stmt->fetch();

    if ($existing) {
        echo "[пропуск] Логин «{$account['login']}» уже занят (роль: {$existing['role']}). Пароль не изменяется.\n";
        if ((int) $existing['is_test'] !== 1) {
            db()->prepare('UPDATE users SET is_test = 1 WHERE id = ?')->execute([$existing['id']]);
            echo "[обновлено] Для «{$account['login']}» включена выдача пароля по кнопке.\n";
        }
        continue;
    }

    $now = date('Y-m-d H:i:s');
    $hash = password_hash($account['password'], PASSWORD_ARGON2ID);
    db()->prepare(
        'INSERT INTO users (login, password_hash, role, email, phone, created_at, last_password_change,
                            is_locked, lock_until, login_fail_count, code_fail_count, is_test)
         VALUES (?, ?, ?, ?, ?, ?, ?, 0, NULL, 0, 0, 1)'
    )->execute([
        $account['login'],
        $hash,
        $account['role'],
        encrypt_field($account['email']),
        $account['phone'] === null ? null : encrypt_field($account['phone']),
        $now,
        $now,
    ]);
    $id = (int) db()->lastInsertId();
    log_action('create', 'users', $id, null, ['login' => $account['login'], 'role' => $account['role']], $id);
    echo "[создано] {$account['login']} (роль: {$account['role']}, id: {$id})\n";
}

echo "Готово.\n";