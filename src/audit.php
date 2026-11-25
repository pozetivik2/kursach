<?php

declare(strict_types=1);

function log_action(
    string $action,
    ?string $entityType,
    ?int $entityId,
    ?array $before,
    ?array $after,
    ?int $actorId = null
): void {
    $actor = $actorId ?? (isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
    $stmt = db()->prepare(
        'INSERT INTO audit_log (user_id, entity_type, entity_id, action, state_before, state_after, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $actor,
        $entityType,
        $entityId,
        $action,
        $before === null ? null : encrypt_field(json_encode($before, JSON_UNESCAPED_UNICODE)),
        $after === null ? null : encrypt_field(json_encode($after, JSON_UNESCAPED_UNICODE)),
        encrypt_field(client_ip()),
    ]);
}

function audit_action_label(string $action): string
{
    return [
        'login' => 'Вход',
        'logout' => 'Выход',
        'create' => 'Создание',
        'read' => 'Чтение',
        'update' => 'Обновление',
        'delete' => 'Удаление',
        'import' => 'Импорт',
        'export' => 'Экспорт',
        'restore' => 'Восстановление',
        'lock' => 'Блокировка',
        'unlock' => 'Разблокировка',
        'login_failed' => 'Неудачный вход',
        'code_failed' => 'Неверный код',
    ][$action] ?? $action;
}

function audit_state(?string $encrypted): ?array
{
    $json = decrypt_field($encrypted);
    if ($json === null) {
        return null;
    }
    $data = json_decode($json, true);
    return is_array($data) ? $data : null;
}

function audit_restore_columns(string $type): array
{
    return [
        'clients' => ['id', 'surname', 'name', 'patronymic', 'phone', 'email', 'birth_date', 'gender', 'registration_date', 'status'],
        'trainers' => ['id', 'surname', 'name', 'patronymic', 'phone', 'specialization', 'hire_date', 'status'],
        'activities' => ['id', 'trainer_id', 'title', 'hall_number', 'day_of_week', 'time_start', 'time_end', 'max_capacity', 'status'],
        'subscriptions' => ['id', 'number', 'client_id', 'activity_id', 'date_start', 'date_end', 'visits_limit', 'visits_used', 'status'],
        'attendance' => ['id', 'subscription_id', 'activity_id', 'visit_date', 'check_in_time', 'status'],
        'users' => ['id', 'login', 'password_hash', 'role', 'email', 'phone', 'created_at', 'last_password_change',
            'is_locked', 'lock_until', 'login_fail_count', 'code_fail_count', 'is_test', 'test_password'],
    ][$type] ?? [];
}

function audit_can_restore(array $row): bool
{
    return in_array($row['entity_type'], array_keys(audit_restore_columns_map()), true)
        && in_array($row['action'], ['update', 'delete'], true)
        && !empty($row['state_before']);
}

function audit_restore_columns_map(): array
{
    return array_flip(['clients', 'trainers', 'activities', 'subscriptions', 'attendance', 'users']);
}

function audit_restore(array $row): ?string
{
    if (!audit_can_restore($row)) {
        return 'Эту запись журнала нельзя использовать для восстановления.';
    }
    $type = (string) $row['entity_type'];
    $id = (int) $row['entity_id'];
    $before = audit_state($row['state_before']);
    if ($before === null) {
        return 'Состояние «до» не читается.';
    }
    $data = array_intersect_key($before, array_flip(audit_restore_columns($type)));
    unset($data['id']);
    if ($data === []) {
        return 'Состояние «до» не содержит полей сущности.';
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM `{$type}` WHERE id = ?");
        $stmt->execute([$id]);
        $current = $stmt->fetch() ?: null;

        $parents = [
            'activities' => ['trainer_id' => 'trainers', 'Не найден тренер. Сначала восстановите тренера.'],
            'subscriptions' => ['client_id' => 'clients', 'Не найден клиент. Сначала восстановите клиента.'],
            'attendance' => ['subscription_id' => 'subscriptions', 'Не найден абонемент. Сначала восстановите абонемент.'],
        ];
        if (isset($parents[$type])) {
            [$field, $message] = $parents[$type];
            if (isset($data[$field])) {
                $p = $pdo->prepare("SELECT id FROM `{$parents[$type][0]}` WHERE id = ?");
                $p->execute([$data[$field]]);
                if (!$p->fetch()) {
                    $pdo->rollBack();
                    return $message;
                }
            }
        }
        if ($type === 'subscriptions' && isset($data['activity_id'])) {
            $p = $pdo->prepare('SELECT id FROM activities WHERE id = ?');
            $p->execute([$data['activity_id']]);
            if (!$p->fetch()) {
                $pdo->rollBack();
                return 'Не найдено занятие. Сначала восстановите занятие.';
            }
        }
        if ($type === 'attendance' && isset($data['activity_id'])) {
            $p = $pdo->prepare('SELECT id FROM activities WHERE id = ?');
            $p->execute([$data['activity_id']]);
            if (!$p->fetch()) {
                $pdo->rollBack();
                return 'Не найдено занятие. Сначала восстановите занятие.';
            }
        }

        $uniqueChecks = [
            'clients' => ['phone = ?', [$data['phone'] ?? '']],
            'trainers' => ['phone = ?', [$data['phone'] ?? '']],
            'activities' => ['trainer_id = ? AND title = ? AND day_of_week = ? AND time_start = ?',
                [$data['trainer_id'] ?? 0, $data['title'] ?? '', $data['day_of_week'] ?? 0, $data['time_start'] ?? '']],
            'subscriptions' => ['number = ?', [$data['number'] ?? '']],
            'attendance' => ['id = ?', [$id]],
            'users' => ['login = ?', [$data['login'] ?? '']],
        ];
        [$cond, $params] = $uniqueChecks[$type];
        $p = $pdo->prepare("SELECT id FROM `{$type}` WHERE {$cond} AND id <> ?");
        $p->execute([...$params, $id]);
        if ($p->fetch()) {
            $pdo->rollBack();
            return 'Уникальный ключ записи уже занят другой записью.';
        }

        if ($current === null) {
            $cols = ['id', ...array_keys($data)];
            $vals = [$id, ...array_values($data)];
            $place = implode(', ', array_fill(0, count($cols), '?'));
            $pdo->prepare("INSERT INTO `{$type}` (`" . implode('`, `', $cols) . "`) VALUES ({$place})")->execute($vals);
        } else {
            $set = implode(', ', array_map(static fn (string $c): string => "`{$c}` = ?", array_keys($data)));
            $pdo->prepare("UPDATE `{$type}` SET {$set} WHERE id = ?")->execute([...array_values($data), $id]);
        }
        log_action('restore', $type, $id, $current ?: null, $before);
        $pdo->commit();
        return null;
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') {
            return 'Конфликт ограничений базы данных. Восстановление отменено.';
        }
        throw $e;
    }
}

function audit_is_import_undo(array $row): bool
{
    return $row['action'] === 'import' && !empty($row['state_before']);
}

function audit_undo_import(array $row): ?string
{
    if (!audit_is_import_undo($row)) {
        return 'Для этой записи нет снимка состояния.';
    }
    $snapshot = audit_state($row['state_before']);
    if (!is_array($snapshot) || $snapshot === []) {
        return 'Снимок состояния не читается.';
    }
    try {
        db_restore_snapshot($snapshot);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return 'Конфликт ограничений базы данных при откате импорта.';
        }
        throw $e;
    }
    log_action('restore', null, null, null, ['undo_import' => (int) $row['id']]);
    return null;
}