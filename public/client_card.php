<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_login();
$id = (int) get_str('id');
$data = client_summary($id);
if ($data === []) {
    http_response_code(404);
    layout_header('Клиент не найден');
    echo '<div class="card"><h1>404</h1><p>Клиент не найден.</p><p><a class="btn" href="/entity.php?type=clients">К списку клиентов</a></p></div>';
    layout_footer();
    exit;
}
$client = $data['client'];
log_action('read', 'clients', $id, null, ['view' => 'client_card']);
$present = array_values(array_filter($data['visits'], static fn (array $v): bool => $v['status'] === 'present'));

layout_header('Карточка клиента');
?>
<h1><?= e(fio($client)) ?></h1>
<div class="card">
    <h2>Данные клиента</h2>
    <table class="props">
        <tr><th>Телефон</th><td><?= e($client['phone']) ?></td></tr>
        <tr><th>Электронная почта</th><td><?= e($client['email'] ?? '—') ?></td></tr>
        <tr><th>Дата рождения</th><td><?= e(fmt_date($client['birth_date'])) ?></td></tr>
        <tr><th>Пол</th><td><?= $client['gender'] === 'м' ? 'Мужской' : 'Женский' ?></td></tr>
        <tr><th>Дата регистрации</th><td><?= e(fmt_date($client['registration_date'])) ?></td></tr>
        <tr><th>Статус</th><td><?php status_badge((string) $client['status'], 'clients'); ?></td></tr>
        <tr><th>Посещений</th><td><?= count($present) ?></td></tr>
    </table>
    <div class="form-actions">
        <form method="post" action="/document.php" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="type" value="client_card">
            <input type="hidden" name="client_id" value="<?= $id ?>">
            <button class="btn" type="submit">Карточка в PDF</button>
        </form>
        <form method="post" action="/document.php" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="type" value="visits_certificate">
            <input type="hidden" name="client_id" value="<?= $id ?>">
            <input type="hidden" name="from" value="<?= e(date('Y-m-01')) ?>">
            <input type="hidden" name="to" value="<?= e(date('Y-m-d')) ?>">
            <button class="btn btn-secondary" type="submit">Справка о посещениях</button>
        </form>
        <a class="btn-link" href="/entity.php?type=clients">К списку клиентов</a>
    </div>
</div>
<div class="card">
    <h2>Абонементы (<?= count($data['subscriptions']) ?>)</h2>
    <?php if ($data['subscriptions'] === []): ?>
        <p class="empty">Абонементов нет.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>Номер</th><th>Занятие</th><th>Период</th><th>Посещений</th><th>Состояние</th><th>Статус</th></tr></thead>
                <tbody>
                <?php foreach ($data['subscriptions'] as $s): ?>
                    <tr>
                        <td><?= e($s['number']) ?></td>
                        <td><?= e($s['activity_title']) ?> · зал <?= (int) $s['hall_number'] ?></td>
                        <td><?= e(fmt_date($s['date_start'])) ?> — <?= e(fmt_date($s['date_end'])) ?></td>
                        <td><?= (int) $s['visits_used'] ?> из <?= (int) $s['visits_limit'] ?></td>
                        <td><?= e($s['state_label']) ?></td>
                        <td><?php status_badge((string) $s['status'], 'subscriptions'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<div class="card">
    <h2>Посещения (<?= count($data['visits']) ?>)</h2>
    <?php if ($data['visits'] === []): ?>
        <p class="empty">Посещений нет.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>Дата</th><th>Время</th><th>Занятие</th><th>Зал</th><th>Тренер</th><th>Абонемент</th><th>Статус</th></tr></thead>
                <tbody>
                <?php foreach ($data['visits'] as $v): ?>
                    <tr>
                        <td><?= e(fmt_date($v['visit_date'])) ?></td>
                        <td><?= e(fmt_time($v['check_in_time'])) ?></td>
                        <td><?= e($v['activity_title']) ?></td>
                        <td><?= (int) $v['hall_number'] ?></td>
                        <td><?= e($v['trainer_fio']) ?></td>
                        <td><?= e($v['subscription_number']) ?></td>
                        <td><?php status_badge((string) $v['status'], 'attendance'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php
layout_footer();