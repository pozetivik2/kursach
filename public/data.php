<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_role(['operator', 'admin']);
$isAdmin = $user['role'] === 'admin';

const IMPORT_MAX_BYTES = 16777216;
const IMPORT_MAX_RECORDS = 500;
const SNAPSHOT_MAX_BYTES = 15000000;

function json_export_payload(): array
{
    return [
        'clients' => db()->query('SELECT surname, name, patronymic, phone, email, birth_date, gender, registration_date, status FROM clients ORDER BY surname, name')->fetchAll(),
        'trainers' => db()->query('SELECT surname, name, patronymic, phone, specialization, hire_date, status FROM trainers ORDER BY surname, name')->fetchAll(),
        'activities' => db()->query(
            'SELECT CONCAT_WS(" ", t.surname, t.name, t.patronymic) AS trainer, a.title, a.hall_number, a.day_of_week,
                    a.time_start, a.time_end, a.max_capacity, a.status
             FROM activities a JOIN trainers t ON t.id = a.trainer_id ORDER BY a.day_of_week, a.time_start'
        )->fetchAll(),
        'subscriptions' => db()->query(
            'SELECT s.number, c.phone AS client_phone, a.title AS activity_title, a.day_of_week, a.time_start,
                    s.date_start, s.date_end, s.visits_limit, s.visits_used, s.status
             FROM subscriptions s JOIN clients c ON c.id = s.client_id JOIN activities a ON a.id = s.activity_id ORDER BY s.number'
        )->fetchAll(),
        'attendance' => db()->query(
            'SELECT s.number AS subscription_number, att.visit_date, att.check_in_time, att.status
             FROM attendance att JOIN subscriptions s ON s.id = att.subscription_id ORDER BY att.visit_date, att.check_in_time'
        )->fetchAll(),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = post_str('action');

    if ($action === 'export') {
        $format = post_str('format') === 'sql' ? 'sql' : 'json';
        if ($format === 'sql') {
            $content = sql_dump();
            $mime = 'application/sql; charset=utf-8';
        } else {
            $content = json_encode(json_export_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $mime = 'application/json; charset=utf-8';
        }
        log_action('export', null, null, null, ['format' => $format]);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="gym_export_' . date('Ymd_His') . '.' . $format . '"');
        header('Content-Length: ' . strlen($content));
        header('X-Content-Type-Options: nosniff');
        echo $content;
        exit;
    }

    if ($action === 'import_sql') {
        if (!$isAdmin) {
            http_response_code(403);
            exit('Импорт SQL доступен только администратору.');
        }
        if (empty($_FILES['sql_file']['tmp_name']) || !is_uploaded_file($_FILES['sql_file']['tmp_name'])) {
            flash_add('error', 'Выберите файл SQL.');
            redirect('/data.php');
        }
        if ((int) $_FILES['sql_file']['size'] > IMPORT_MAX_BYTES) {
            flash_add('error', 'Файл больше 16 МБ.');
            redirect('/data.php');
        }
        $script = (string) file_get_contents($_FILES['sql_file']['tmp_name']);
        $snapshot = db_snapshot();
        if (strlen((string) encrypt_field(json_encode($snapshot, JSON_UNESCAPED_UNICODE))) > SNAPSHOT_MAX_BYTES) {
            flash_add('error', 'База слишком большая для отката через журнал.');
            redirect('/data.php');
        }
        try {
            $result = sql_import($script);
            log_action('import', null, null, $snapshot, ['format' => 'sql', 'statements' => $result['statements']]);
            flash_add('success', 'Импорт SQL выполнен: ' . $result['statements'] . ' команд.');
        } catch (Throwable $e) {
            app_log_write('SQL import: ' . $e->getMessage());
            log_action('import', null, null, $snapshot, ['format' => 'sql', 'error' => $e->getMessage()]);
            flash_add('error', 'Импорт SQL прерван. Откат доступен через журнал.');
        }
        redirect('/data.php');
    }

    if ($action === 'import_json') {
        $raw = '';
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            if ((int) $_FILES['file']['size'] > IMPORT_MAX_BYTES) {
                flash_add('error', 'Файл больше 16 МБ.');
                redirect('/data.php');
            }
            $raw = (string) file_get_contents($_FILES['file']['tmp_name']);
        } else {
            $raw = (string) ($_POST['json'] ?? '');
        }
        if (trim($raw) === '') {
            flash_add('error', 'Передайте файл или текст JSON.');
            redirect('/data.php');
        }
        try {
            $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            flash_add('error', 'Некорректный JSON: ' . $e->getMessage());
            redirect('/data.php');
        }
        if (!is_array($data)) {
            flash_add('error', 'Ожидается объект с ключами clients, trainers, activities, subscriptions, attendance.');
            redirect('/data.php');
        }
        $order = ['clients', 'trainers', 'activities', 'subscriptions', 'attendance'];
        $errors = [];
        foreach ($order as $key) {
            $records = $data[$key] ?? [];
            if (!is_array($records)) {
                $errors[] = "Раздел {$key} должен быть массивом.";
            } elseif (count($records) > IMPORT_MAX_RECORDS) {
                $errors[] = "Раздел {$key}: не более " . IMPORT_MAX_RECORDS . ' записей.';
            }
        }
        if ($errors !== []) {
            flash_add('error', implode("\n", $errors));
            redirect('/data.php');
        }

        $snapshot = db_snapshot($order);
        $pdo = db();
        $pdo->beginTransaction();
        $counts = ['created' => 0, 'updated' => 0];
        try {
            $findId = static function (string $table, string $cond, array $params) use ($pdo) {
                $stmt = $pdo->prepare("SELECT id FROM `{$table}` WHERE {$cond}");
                $stmt->execute($params);
                return $stmt->fetchColumn();
            };
            $upsert = static function (string $type, array $clean, $existingId) use (&$counts): void {
                if ($existingId !== false && $existingId !== null) {
                    entity_update($type, (int) $existingId, $clean);
                    $counts['updated']++;
                } else {
                    entity_insert($type, $clean);
                    $counts['created']++;
                }
            };

            foreach (($data['clients'] ?? []) as $i => $record) {
                $check = entity_validate('clients', (array) $record);
                if ($check['errors'] !== []) {
                    throw new RuntimeException('clients №' . ($i + 1) . ': ' . implode(' ', $check['errors']));
                }
                $upsert('clients', $check['data'], $findId('clients', 'phone = ?', [$check['data']['phone']]));
            }
            foreach (($data['trainers'] ?? []) as $i => $record) {
                $check = entity_validate('trainers', (array) $record);
                if ($check['errors'] !== []) {
                    throw new RuntimeException('trainers №' . ($i + 1) . ': ' . implode(' ', $check['errors']));
                }
                $upsert('trainers', $check['data'], $findId('trainers', 'phone = ?', [$check['data']['phone']]));
            }
            foreach (($data['activities'] ?? []) as $i => $record) {
                $record = (array) $record;
                $trainerId = $findId('trainers', 'CONCAT_WS(" ", surname, name, patronymic) = ?', [trim((string) ($record['trainer'] ?? ''))]);
                if ($trainerId === false) {
                    throw new RuntimeException('activities №' . ($i + 1) . ': тренер не найден.');
                }
                $record['trainer_id'] = (int) $trainerId;
                $check = entity_validate('activities', $record);
                if ($check['errors'] !== []) {
                    throw new RuntimeException('activities №' . ($i + 1) . ': ' . implode(' ', $check['errors']));
                }
                $existing = $findId('activities', 'trainer_id = ? AND title = ? AND day_of_week = ? AND time_start = ?',
                    [$check['data']['trainer_id'], $check['data']['title'], $check['data']['day_of_week'], $check['data']['time_start']]);
                $upsert('activities', $check['data'], $existing);
            }
            foreach (($data['subscriptions'] ?? []) as $i => $record) {
                $record = (array) $record;
                $clientId = $findId('clients', 'phone = ?', [trim((string) ($record['client_phone'] ?? ''))]);
                if ($clientId === false) {
                    throw new RuntimeException('subscriptions №' . ($i + 1) . ': клиент не найден.');
                }
                $activityId = $findId('activities', 'title = ? AND day_of_week = ? AND time_start = ?', [
                    trim((string) ($record['activity_title'] ?? '')),
                    (int) ($record['day_of_week'] ?? 0),
                    strlen((string) ($record['time_start'] ?? '')) === 5 ? $record['time_start'] . ':00' : (string) ($record['time_start'] ?? ''),
                ]);
                if ($activityId === false) {
                    throw new RuntimeException('subscriptions №' . ($i + 1) . ': занятие не найдено.');
                }
                $record['client_id'] = (int) $clientId;
                $record['activity_id'] = (int) $activityId;
                $check = entity_validate('subscriptions', $record);
                if ($check['errors'] !== []) {
                    throw new RuntimeException('subscriptions №' . ($i + 1) . ': ' . implode(' ', $check['errors']));
                }
                $upsert('subscriptions', $check['data'], $findId('subscriptions', 'number = ?', [$check['data']['number']]));
            }
            foreach (($data['attendance'] ?? []) as $i => $record) {
                $record = (array) $record;
                $stmt = $pdo->prepare('SELECT id, activity_id FROM subscriptions WHERE number = ?');
                $stmt->execute([trim((string) ($record['subscription_number'] ?? ''))]);
                $sub = $stmt->fetch();
                if (!$sub) {
                    throw new RuntimeException('attendance №' . ($i + 1) . ': абонемент не найден.');
                }
                $record['subscription_id'] = (int) $sub['id'];
                $record['activity_id'] = (int) $sub['activity_id'];
                $check = entity_validate('attendance', $record);
                if ($check['errors'] !== []) {
                    throw new RuntimeException('attendance №' . ($i + 1) . ': ' . implode(' ', $check['errors']));
                }
                $existing = $findId('attendance', 'subscription_id = ? AND visit_date = ? AND check_in_time = ?',
                    [$check['data']['subscription_id'], $check['data']['visit_date'], $check['data']['check_in_time']]);
                $upsert('attendance', $check['data'], $existing);
            }
            log_action('import', null, null, $snapshot, ['format' => 'json'] + $counts);
            $pdo->commit();
            flash_add('success', "Импорт JSON: создано {$counts['created']}, обновлено {$counts['updated']}.");
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            flash_add('error', 'Импорт отменён: ' . $e->getMessage());
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ($e->getCode() === '23000') {
                flash_add('error', 'Импорт отменён: конфликт уникальности или внешних ключей.');
            } else {
                throw $e;
            }
        }
        redirect('/data.php');
    }
    redirect('/data.php');
}

layout_header('Импорт и экспорт');
?>
<h1>Импорт и экспорт</h1>
<div class="grid-3">
    <div class="card">
        <h2>Экспорт</h2>
        <form method="post" action="/data.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="export">
            <div class="form-actions">
                <button class="btn" type="submit" name="format" value="json">JSON</button>
                <button class="btn" type="submit" name="format" value="sql">SQL</button>
            </div>
        </form>
    </div>
    <div class="card">
        <h2>Импорт JSON</h2>
        <form method="post" action="/data.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="import_json">
            <div class="form-row">
                <label for="file">Файл</label>
                <input type="file" id="file" name="file" accept=".json,application/json">
            </div>
            <div class="form-row">
                <label for="json">Текст JSON</label>
                <textarea id="json" name="json" rows="6"></textarea>
            </div>
            <button class="btn" type="submit">Импортировать</button>
        </form>
    </div>
    <?php if ($isAdmin): ?>
        <div class="card">
            <h2>Импорт SQL</h2>
            <form method="post" action="/data.php" enctype="multipart/form-data"
                  data-confirm="Импорт SQL заменит содержимое базы. Продолжить?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="import_sql">
                <div class="form-row">
                    <label for="sql_file">Файл</label>
                    <input type="file" id="sql_file" name="sql_file" accept=".sql,text/plain" required>
                </div>
                <button class="btn" type="submit">Импортировать</button>
            </form>
        </div>
    <?php endif; ?>
</div>
<?php
layout_footer();