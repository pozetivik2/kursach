<?php

declare(strict_types=1);

function entity_schemas(): array
{
    static $schemas = null;
    if ($schemas === null) {
        $schemas = require __DIR__ . '/entities.php';
    }
    return $schemas;
}

function entity_types(): array
{
    return array_keys(entity_schemas());
}

function entity_schema(string $type): array
{
    $schemas = entity_schemas();
    if (!isset($schemas[$type])) {
        throw new RuntimeException('Неизвестный тип сущности.');
    }
    return $schemas[$type];
}

function entity_options(string $source): array
{
    return match ($source) {
        'trainers' => db()->query(
            'SELECT id, CONCAT_WS(" ", surname, name, patronymic) AS label FROM trainers ORDER BY surname, name'
        )->fetchAll(PDO::FETCH_KEY_PAIR),
        'clients' => db()->query(
            'SELECT id, CONCAT(CONCAT_WS(" ", surname, name, patronymic), " · ", phone) AS label
             FROM clients ORDER BY surname, name'
        )->fetchAll(PDO::FETCH_KEY_PAIR),
        'activities' => db()->query(
            'SELECT id, CONCAT(title, " · ", ELT(day_of_week, "Пн","Вт","Ср","Чт","Пт","Сб","Вс"),
                    " ", TIME_FORMAT(time_start, "%H:%i"), " · зал ", hall_number) AS label
             FROM activities ORDER BY day_of_week, time_start'
        )->fetchAll(PDO::FETCH_KEY_PAIR),
        'subscriptions' => db()->query('SELECT id, number AS label FROM subscriptions ORDER BY number')->fetchAll(PDO::FETCH_KEY_PAIR),
        default => [],
    };
}

function entity_find(string $type, int $id): ?array
{
    entity_schema($type);
    $stmt = db()->prepare("SELECT * FROM `{$type}` WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function entity_validate(string $type, array $in): array
{
    $s = entity_schema($type);
    $errors = [];
    $data = [];
    foreach ($s['fields'] as $name => $def) {
        $raw = trim((string) ($in[$name] ?? ''));
        $label = $def['label'];
        if ($raw === '' && empty($def['required'])) {
            $data[$name] = null;
            continue;
        }
        if ($raw === '') {
            $errors[$name] = "Заполните поле «{$label}».";
            continue;
        }
        switch ($def['type']) {
            case 'int':
                if (preg_match('/^\d{1,6}$/', $raw) !== 1) {
                    $errors[$name] = "Поле «{$label}» должно быть целым числом.";
                    break;
                }
                $v = (int) $raw;
                if ($v < $def['min'] || $v > $def['max']) {
                    $errors[$name] = "Поле «{$label}»: допустимо от {$def['min']} до {$def['max']}.";
                    break;
                }
                $data[$name] = $v;
                break;
            case 'date':
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) !== 1 || strtotime($raw) === false) {
                    $errors[$name] = "Поле «{$label}»: неверная дата.";
                    break;
                }
                $data[$name] = $raw;
                break;
            case 'time':
                if (preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $raw) !== 1) {
                    $errors[$name] = "Поле «{$label}»: неверное время.";
                    break;
                }
                $data[$name] = strlen($raw) === 5 ? $raw . ':00' : $raw;
                break;
            case 'select':
                $key = $name === 'day_of_week' ? (int) $raw : $raw;
                if (!isset($def['options'][$key])) {
                    $errors[$name] = "Недопустимое значение поля «{$label}».";
                    break;
                }
                $data[$name] = $key;
                break;
            case 'fk':
                $options = entity_options($def['source']);
                if (!isset($options[(int) $raw])) {
                    $errors[$name] = "Выберите существующее значение поля «{$label}».";
                    break;
                }
                $data[$name] = (int) $raw;
                break;
            default:
                if (mb_strlen($raw) > (int) $def['max']) {
                    $errors[$name] = "Поле «{$label}»: не более {$def['max']} символов.";
                    break;
                }
                $data[$name] = $raw;
        }
    }

    if ($type === 'clients') {
        if (isset($data['email']) && $data['email'] !== null && filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Укажите корректный адрес электронной почты.';
        }
        if (isset($data['phone']) && preg_match('/^[0-9+() -]{5,20}$/', (string) $data['phone']) !== 1) {
            $errors['phone'] = 'Телефон: цифры, пробелы, скобки, дефис и «+» (5–20 символов).';
        }
        if (isset($data['birth_date']) && $data['birth_date'] > date('Y-m-d')) {
            $errors['birth_date'] = 'Дата рождения не может быть в будущем.';
        }
    }
    if ($type === 'trainers') {
        if (isset($data['phone']) && preg_match('/^[0-9+() -]{5,20}$/', (string) $data['phone']) !== 1) {
            $errors['phone'] = 'Телефон: цифры, пробелы, скобки, дефис и «+» (5–20 символов).';
        }
        if (isset($data['hire_date']) && $data['hire_date'] > date('Y-m-d')) {
            $errors['hire_date'] = 'Дата приёма не может быть в будущем.';
        }
    }
    if ($type === 'activities' && isset($data['time_start'], $data['time_end']) && $data['time_end'] <= $data['time_start']) {
        $errors['time_end'] = 'Время окончания должно быть позже времени начала.';
    }
    if ($type === 'subscriptions') {
        if (isset($data['date_start'], $data['date_end']) && $data['date_end'] < $data['date_start']) {
            $errors['date_end'] = 'Дата окончания раньше даты начала.';
        }
        if (isset($data['visits_used'], $data['visits_limit']) && $data['visits_used'] > $data['visits_limit']) {
            $errors['visits_used'] = 'Использовано посещений больше лимита.';
        }
    }
    if ($type === 'attendance' && isset($data['subscription_id'], $data['activity_id'])) {
        $sub = entity_find('subscriptions', (int) $data['subscription_id']);
        if ($sub && (int) $sub['activity_id'] !== (int) $data['activity_id']) {
            $errors['activity_id'] = 'Занятие не соответствует выбранному абонементу.';
        }
    }
    return ['errors' => $errors, 'data' => $data];
}

function entity_unique_error(string $type, array $data, ?int $excludeId = null): ?string
{
    $checks = [
        'clients' => ['phone = ?', [$data['phone'] ?? ''], 'Клиент с таким телефоном уже зарегистрирован.'],
        'trainers' => ['phone = ?', [$data['phone'] ?? ''], 'Тренер с таким телефоном уже есть.'],
        'activities' => ['trainer_id = ? AND title = ? AND day_of_week = ? AND time_start = ?',
            [$data['trainer_id'] ?? 0, $data['title'] ?? '', $data['day_of_week'] ?? 0, $data['time_start'] ?? ''],
            'Такое занятие у этого тренера уже есть в расписании.'],
        'subscriptions' => ['number = ?', [$data['number'] ?? ''], 'Абонемент с таким номером уже существует.'],
    ];
    if (!isset($checks[$type])) {
        return null;
    }
    [$cond, $params, $message] = $checks[$type];
    $sql = "SELECT id FROM `{$type}` WHERE {$cond}";
    if ($excludeId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ? $message : null;
}

function entity_insert(string $type, array $data): int
{
    $cols = array_keys(entity_schema($type)['fields']);
    $place = implode(', ', array_fill(0, count($cols), '?'));
    db()->prepare("INSERT INTO `{$type}` (`" . implode('`, `', $cols) . "`) VALUES ({$place})")
        ->execute(array_map(static fn (string $c) => $data[$c] ?? null, $cols));
    return (int) db()->lastInsertId();
}

function entity_update(string $type, int $id, array $data): void
{
    $cols = array_keys(entity_schema($type)['fields']);
    $set = implode(', ', array_map(static fn (string $c): string => "`{$c}` = ?", $cols));
    db()->prepare("UPDATE `{$type}` SET {$set} WHERE id = ?")
        ->execute([...array_map(static fn (string $c) => $data[$c] ?? null, $cols), $id]);
}

function entity_delete(string $type, int $id): ?string
{
    entity_schema($type);
    try {
        db()->prepare("DELETE FROM `{$type}` WHERE id = ?")->execute([$id]);
        return null;
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return 'Нельзя удалить запись: есть связанные записи. Сначала удалите или перенесите их.';
        }
        throw $e;
    }
}

function entity_change_status(string $type, int $id, string $target): ?string
{
    if ($type === 'subscriptions') {
        return subscription_change_status($id, $target);
    }
    if ($type === 'attendance') {
        return $target === 'cancelled' ? visit_cancel($id) : visit_restore($id);
    }
    $s = entity_schema($type);
    $row = entity_find($type, $id);
    if (!$row) {
        return 'Запись не найдена.';
    }
    if (!in_array($target, $s['transitions'][$row['status']] ?? [], true)) {
        return 'Недопустимый переход статуса.';
    }
    db()->prepare("UPDATE `{$type}` SET status = ? WHERE id = ?")->execute([$target, $id]);
    return null;
}

function entity_list(string $type, array $get): array
{
    $s = entity_schema($type);
    $where = [];
    $params = [];
    foreach ($s['filters'] as $f) {
        $raw = trim((string) ($get[$f['param']] ?? ''));
        if ($raw === '') {
            continue;
        }
        if ($f['kind'] === 'like') {
            $parts = [];
            foreach ($f['cols'] as $col) {
                $parts[] = $col . ' LIKE ?';
                $params[] = '%' . $raw . '%';
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        } elseif ($f['kind'] === 'eq') {
            $where[] = $f['col'] . ' = ?';
            $params[] = !empty($f['int']) ? (int) $raw : $raw;
        } elseif ($f['kind'] === 'gte') {
            $where[] = $f['col'] . ' >= ?';
            $params[] = !empty($f['int']) ? (int) $raw : $raw;
        } elseif ($f['kind'] === 'lte') {
            $where[] = $f['col'] . ' <= ?';
            $params[] = !empty($f['int']) ? (int) $raw : $raw;
        }
    }
    $sortExpr = $s['sortable'][(string) ($get['sort'] ?? '')] ?? $s['default_order'];
    $dir = strtolower((string) ($get['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
    $sql = $s['list_sql']
        . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY ' . $sortExpr . ' ' . $dir . ' LIMIT 300';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}