<?php

declare(strict_types=1);

function subscription_change_status(int $id, string $target): ?string
{
    $row = entity_find('subscriptions', $id);
    if (!$row) {
        return 'Абонемент не найден.';
    }
    $allowed = entity_schema('subscriptions')['transitions'][$row['status']] ?? [];
    if (!in_array($target, $allowed, true)) {
        return 'Недопустимый переход статуса абонемента.';
    }
    if ($target === 'active') {
        if ((string) $row['date_end'] < date('Y-m-d')) {
            return 'Срок действия абонемента истёк. Продлите период действия.';
        }
        if ((int) $row['visits_used'] >= (int) $row['visits_limit']) {
            return 'Лимит посещений исчерпан. Увеличьте лимит.';
        }
    }
    db()->prepare('UPDATE subscriptions SET status = ? WHERE id = ?')->execute([$target, $id]);
    return null;
}

function checkin_visit(string $number, string $date, string $time): array
{
    $stmt = db()->prepare('SELECT * FROM subscriptions WHERE number = ?');
    $stmt->execute([$number]);
    $sub = $stmt->fetch();
    if (!$sub) {
        return ['error' => 'Абонемент с таким номером не найден.', 'id' => null];
    }
    if ($sub['status'] !== 'active') {
        return ['error' => 'Абонемент не действует: ' . status_label((string) $sub['status'], 'subscriptions') . '.', 'id' => null];
    }
    if ($date < (string) $sub['date_start'] || $date > (string) $sub['date_end']) {
        return ['error' => 'Дата посещения вне срока действия абонемента.', 'id' => null];
    }
    if ((int) $sub['visits_used'] >= (int) $sub['visits_limit']) {
        return ['error' => 'Лимит посещений по абонементу исчерпан.', 'id' => null];
    }
    $activity = entity_find('activities', (int) $sub['activity_id']);
    if (!$activity || $activity['status'] !== 'active') {
        return ['error' => 'Занятие абонемента отсутствует в расписании.', 'id' => null];
    }
    $stmt = db()->prepare(
        'SELECT id FROM attendance WHERE subscription_id = ? AND visit_date = ? AND status = "present"'
    );
    $stmt->execute([$sub['id'], $date]);
    if ($stmt->fetch()) {
        return ['error' => 'По этому абонементу уже есть отметка за выбранную дату.', 'id' => null];
    }
    $id = entity_insert('attendance', [
        'subscription_id' => (int) $sub['id'],
        'activity_id' => (int) $sub['activity_id'],
        'visit_date' => $date,
        'check_in_time' => strlen($time) === 5 ? $time . ':00' : $time,
        'status' => 'present',
    ]);
    log_action('create', 'attendance', $id, null, entity_find('attendance', $id));
    return ['error' => null, 'id' => $id];
}

function visit_cancel(int $id): ?string
{
    $row = entity_find('attendance', $id);
    if (!$row) {
        return 'Посещение не найдено.';
    }
    if ($row['status'] === 'cancelled') {
        return 'Посещение уже отменено.';
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE attendance SET status = "cancelled" WHERE id = ?')->execute([$id]);
        $pdo->prepare('UPDATE subscriptions SET visits_used = GREATEST(visits_used - 1, 0) WHERE id = ?')
            ->execute([$row['subscription_id']]);
        log_action('update', 'attendance', $id, $row, entity_find('attendance', $id));
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function visit_restore(int $id): ?string
{
    $row = entity_find('attendance', $id);
    if (!$row) {
        return 'Посещение не найдено.';
    }
    if ($row['status'] === 'present') {
        return 'Посещение уже отмечено.';
    }
    $sub = entity_find('subscriptions', (int) $row['subscription_id']);
    if (!$sub || (int) $sub['visits_used'] >= (int) $sub['visits_limit']) {
        return 'Лимит посещений абонемента исчерпан.';
    }
    db()->prepare('UPDATE attendance SET status = "present" WHERE id = ?')->execute([$id]);
    log_action('update', 'attendance', $id, $row, entity_find('attendance', $id));
    return null;
}

function schedule_rows(array $get): array
{
    return call_procedure('CALL sp_schedule_search(?, ?, ?, ?, ?)', [
        trim((string) ($get['q'] ?? '')),
        (int) ($get['trainer_id'] ?? 0),
        (int) ($get['hall_number'] ?? 0),
        (int) ($get['day_of_week'] ?? 0),
        trim((string) ($get['status'] ?? '')),
    ]);
}

function schedule_board(array $rows): array
{
    $board = array_fill_keys(range(1, 7), []);
    foreach ($rows as $row) {
        $board[(int) $row['day_of_week']][] = $row;
    }
    foreach ($board as &$items) {
        usort($items, static fn (array $a, array $b): int => strcmp((string) $a['time_start'], (string) $b['time_start']));
    }
    unset($items);
    return $board;
}

function hall_load(string $from, string $to): array
{
    return call_procedure('CALL sp_hall_load_report(?, ?)', [$from, $to]);
}

function client_summary(int $clientId): array
{
    $stmt = db()->prepare('SELECT * FROM clients WHERE id = ?');
    $stmt->execute([$clientId]);
    $client = $stmt->fetch();
    if (!$client) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT s.*, a.title AS activity_title, a.hall_number, fn_subscription_state(s.id) AS state_label
         FROM subscriptions s JOIN activities a ON a.id = s.activity_id WHERE s.client_id = ? ORDER BY s.date_start DESC'
    );
    $stmt->execute([$clientId]);
    $subscriptions = $stmt->fetchAll();
    $stmt = db()->prepare(
        'SELECT att.*, a.title AS activity_title, a.hall_number, s.number AS subscription_number,
                CONCAT_WS(" ", t.surname, t.name, t.patronymic) AS trainer_fio
         FROM attendance att
         JOIN subscriptions s ON s.id = att.subscription_id
         JOIN activities a ON a.id = att.activity_id
         JOIN trainers t ON t.id = a.trainer_id
         WHERE s.client_id = ? ORDER BY att.visit_date DESC, att.check_in_time DESC LIMIT 200'
    );
    $stmt->execute([$clientId]);
    return ['client' => $client, 'subscriptions' => $subscriptions, 'visits' => $stmt->fetchAll()];
}