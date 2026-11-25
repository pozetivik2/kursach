<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_login();

$stats = db()->query(
    'SELECT
        (SELECT COUNT(*) FROM clients WHERE status = "active") AS clients,
        (SELECT COUNT(*) FROM trainers WHERE status = "active") AS trainers,
        (SELECT COUNT(*) FROM activities WHERE status = "active") AS activities,
        (SELECT COUNT(*) FROM subscriptions WHERE status = "active") AS subscriptions,
        (SELECT COUNT(*) FROM attendance WHERE status = "present" AND visit_date = CURDATE()) AS today'
)->fetch();

$today = (int) date('N');
$stmt = db()->prepare(
    'SELECT a.*, CONCAT_WS(" ", t.surname, t.name, t.patronymic) AS trainer_fio,
            (SELECT COUNT(*) FROM attendance att WHERE att.activity_id = a.id AND att.status = "present") AS visits_count
     FROM activities a JOIN trainers t ON t.id = a.trainer_id
     WHERE a.day_of_week = ? AND a.status = "active" ORDER BY a.time_start LIMIT 12'
);
$stmt->execute([$today]);
$todayRows = $stmt->fetchAll();

$monthFrom = date('Y-m-01');
$monthTo = date('Y-m-t');
$load = hall_load($monthFrom, $monthTo);

$breakdown = db()->query('SELECT status, COUNT(*) AS cnt FROM subscriptions GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$totalSubs = array_sum(array_map('intval', $breakdown));
$tones = ['active' => 'var(--ok)', 'suspended' => 'var(--amber)', 'expired' => 'var(--danger)'];

$recent = db()->query(
    'SELECT att.*, s.number, CONCAT_WS(" ", c.surname, c.name) AS client_fio, c.id AS client_id, a.title, a.hall_number
     FROM attendance att
     JOIN subscriptions s ON s.id = att.subscription_id
     JOIN clients c ON c.id = s.client_id
     JOIN activities a ON a.id = att.activity_id
     ORDER BY att.id DESC LIMIT 8'
)->fetchAll();

layout_header('Сводка');
?>
<div class="stats">
    <div class="stat"><span class="stat-value"><?= (int) $stats['clients'] ?></span><span class="stat-label">Клиентов</span></div>
    <div class="stat"><span class="stat-value"><?= (int) $stats['trainers'] ?></span><span class="stat-label">Тренеров</span></div>
    <div class="stat"><span class="stat-value"><?= (int) $stats['activities'] ?></span><span class="stat-label">Занятий</span></div>
    <div class="stat"><span class="stat-value"><?= (int) $stats['subscriptions'] ?></span><span class="stat-label">Абонементов</span></div>
    <div class="stat"><span class="stat-value"><?= (int) $stats['today'] ?></span><span class="stat-label">Посещений сегодня</span></div>
</div>

<div class="dash">
    <section class="panel">
        <h2>Сегодня · <?= e(day_label($today)) ?></h2>
        <?php if ($todayRows === []): ?>
            <p class="empty">На сегодня занятий в расписании нет.</p>
        <?php else: ?>
            <ul class="timeline">
                <?php foreach ($todayRows as $row): ?>
                    <?php $tone = hall_tone((int) $row['hall_number']); ?>
                    <li>
                        <span class="timeline-time"><?= e(fmt_time($row['time_start'])) ?><small><?= e(fmt_time($row['time_end'])) ?></small></span>
                        <span class="timeline-body">
                            <span class="timeline-title"><?= e($row['title']) ?></span>
                            <span class="timeline-meta"><?= e($row['trainer_fio']) ?> · <?= (int) $row['visits_count'] ?> из <?= (int) $row['max_capacity'] ?> мест</span>
                        </span>
                        <span class="timeline-hall <?= e($tone) ?> tone">Зал <?= (int) $row['hall_number'] ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="form-actions">
            <a class="btn btn-small" href="/schedule.php">Открыть расписание</a>
            <?php if (in_array($user['role'], ['operator', 'admin'], true)): ?>
                <a class="btn btn-small btn-secondary" href="/checkin.php">Отметить посещение</a>
            <?php endif; ?>
        </div>
    </section>

    <div>
        <section class="panel">
            <h2>Загрузка залов · <?= e(date('m.Y')) ?></h2>
            <?php if ($load === []): ?>
                <p class="empty">Данных о загрузке пока нет.</p>
            <?php else: ?>
                <?php foreach ($load as $row): ?>
                    <?php
                    $tone = hall_tone((int) $row['hall_number']);
                    $percent = (int) ($row['load_percent'] ?? 0);
                    $width = max(2, min(100, $percent));
                    ?>
                    <div class="meter <?= e($tone) ?>">
                        <div class="meter-top">
                            <span class="meter-name">Зал <?= (int) $row['hall_number'] ?></span>
                            <span class="meter-val"><?= $percent ?>%</span>
                        </div>
                        <div class="meter-track"><span class="meter-fill tone" style="--w: <?= $width ?>%"></span></div>
                        <p class="meter-note"><?= (int) $row['visits_count'] ?> посещений · <?= (int) $row['activities_count'] ?> занятий · <?= (int) $row['capacity_total'] ?> мест</p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="panel">
            <h2>Состояние абонементов</h2>
            <?php if ($totalSubs === 0): ?>
                <p class="empty">Абонементы ещё не оформлены.</p>
            <?php else: ?>
                <div class="split-bars">
                    <?php foreach ($tones as $key => $color): ?>
                        <?php $cnt = (int) ($breakdown[$key] ?? 0); ?>
                        <?php if ($cnt > 0): ?>
                            <span style="width: <?= round($cnt / $totalSubs * 100, 2) ?>%; background: <?= e($color) ?>"></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <ul class="split-legend">
                    <?php foreach ($tones as $key => $color): ?>
                        <li><i style="background: <?= e($color) ?>"></i><?= e(status_label($key, 'subscriptions')) ?><b><?= (int) ($breakdown[$key] ?? 0) ?></b></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="form-actions"><a class="btn btn-small btn-secondary" href="/entity.php?type=subscriptions">Все абонементы</a></div>
        </section>
    </div>
</div>

<section class="panel">
    <h2>Последние отметки</h2>
    <?php if ($recent === []): ?>
        <p class="empty">Посещений пока нет.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="list">
                <thead><tr><th>Дата</th><th>Время</th><th>Клиент</th><th>Занятие</th><th>Зал</th><th>Абонемент</th><th>Статус</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($recent as $row): ?>
                    <tr>
                        <td><?= e(fmt_date($row['visit_date'])) ?></td>
                        <td><?= e(fmt_time($row['check_in_time'])) ?></td>
                        <td><?= e($row['client_fio']) ?></td>
                        <td><?= e($row['title']) ?></td>
                        <td><span class="timeline-hall <?= e(hall_tone((int) $row['hall_number'])) ?> tone"><?= (int) $row['hall_number'] ?></span></td>
                        <td><?= e($row['number']) ?></td>
                        <td><?php status_badge((string) $row['status'], 'attendance'); ?></td>
                        <td class="actions"><a class="btn btn-small btn-secondary" href="/client_card.php?id=<?= (int) $row['client_id'] ?>">Карточка</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php
layout_footer();