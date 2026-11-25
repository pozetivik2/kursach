<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_login();
$canEdit = in_array($user['role'], ['operator', 'admin'], true);
$rows = schedule_rows($_GET);
$board = schedule_board($rows);
$trainers = entity_options('trainers');

$minutes = static function (string $time): int {
    $parts = explode(':', $time);
    return ((int) $parts[0]) * 60 + (int) ($parts[1] ?? 0);
};

$startHour = 8;
$endHour = 21;
foreach ($rows as $row) {
    $startHour = min($startHour, (int) floor($minutes((string) $row['time_start']) / 60));
    $endHour = max($endHour, (int) ceil($minutes((string) $row['time_end']) / 60));
}
$startHour = max(0, $startHour);
$endHour = min(24, max($endHour, $startHour + 6));
$hours = range($startHour, $endHour - 1);
$today = (int) date('N');

layout_header('Расписание');
?>
<section class="panel">
    <h2>Отбор занятий</h2>
    <form method="get" action="/schedule.php" class="filters">
        <div class="form-row">
            <label for="q">Поиск</label>
            <input type="text" id="q" name="q" value="<?= e(get_str('q')) ?>" maxlength="100">
        </div>
        <div class="form-row">
            <label for="trainer_id">Тренер</label>
            <select id="trainer_id" name="trainer_id">
                <option value="0">Все</option>
                <?php foreach ($trainers as $id => $label): ?>
                    <option value="<?= (int) $id ?>"<?= (int) get_str('trainer_id') === (int) $id ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label for="hall_number">Зал</label>
            <input type="number" id="hall_number" name="hall_number" min="0" max="50" value="<?= e(get_str('hall_number')) ?>">
        </div>
        <div class="form-row">
            <label for="day_of_week">День</label>
            <select id="day_of_week" name="day_of_week">
                <option value="0">Все</option>
                <?php foreach (range(1, 7) as $d): ?>
                    <option value="<?= $d ?>"<?= (int) get_str('day_of_week') === $d ? ' selected' : '' ?>><?= e(day_label($d)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label for="status">Статус</label>
            <select id="status" name="status">
                <option value="">Все</option>
                <option value="active"<?= get_str('status') === 'active' ? ' selected' : '' ?>>В расписании</option>
                <option value="cancelled"<?= get_str('status') === 'cancelled' ? ' selected' : '' ?>>Отменено</option>
            </select>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Применить</button>
            <a class="btn-link" href="/schedule.php">Сбросить</a>
            <?php if ($canEdit): ?><a class="btn btn-secondary" href="/entity.php?type=activities&amp;new=1">Добавить занятие</a><?php endif; ?>
        </div>
    </form>
</section>

<div class="tt-scroll">
    <div class="tt">
        <div class="tt-head">
            <div class="tt-head-gutter"></div>
            <?php foreach (range(1, 7) as $d): ?>
                <div class="tt-day<?= $d === $today ? ' is-today' : '' ?>">
                    <?= e(day_short($d)) ?><small><?= count($board[$d]) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="tt-body">
            <div class="tt-gutter">
                <?php foreach ($hours as $h): ?>
                    <span class="tt-hour"><?= sprintf('%02d:00', $h) ?></span>
                <?php endforeach; ?>
            </div>
            <?php foreach (range(1, 7) as $d): ?>
                <div class="tt-col<?= $d === $today ? ' is-today' : '' ?>" style="--rows: <?= count($hours) ?>">
                    <?php foreach ($board[$d] as $row): ?>
                        <?php
                        $from = $minutes((string) $row['time_start']);
                        $to = $minutes((string) $row['time_end']);
                        $top = round(($from - $startHour * 60) / 60 * 64, 1);
                        $height = max(30, round(($to - $from) / 60 * 64, 1) - 2);
                        $tone = hall_tone((int) $row['hall_number']);
                        $off = $row['status'] !== 'active';
                        $tag = $canEdit ? 'a' : 'div';
                        $href = $canEdit ? ' href="/entity.php?type=activities&amp;edit=' . (int) $row['id'] . '"' : '';
                        ?>
                        <<?= $tag ?> class="slot <?= e($tone) ?><?= $off ? ' is-off' : '' ?>"<?= $href ?>
                            style="--top: <?= $top ?>px; --h: <?= $height ?>px">
                            <span class="slot-time"><?= e(fmt_time($row['time_start'])) ?>–<?= e(fmt_time($row['time_end'])) ?></span>
                            <span class="slot-title"><?= e($row['title']) ?></span>
                            <span class="slot-meta"><?= e($row['trainer_fio']) ?></span>
                            <span class="slot-cap">Зал <?= (int) $row['hall_number'] ?> · <?= (int) $row['visits_count'] ?>/<?= (int) $row['max_capacity'] ?></span>
                        </<?= $tag ?>>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php if ($rows === []): ?>
    <p class="empty">По заданным условиям занятий не найдено.</p>
<?php endif; ?>
<div class="tt-legend">
    <?php foreach (range(1, 5) as $h): ?>
        <span class="<?= e(hall_tone($h)) ?>"><i></i>Зал <?= $h ?></span>
    <?php endforeach; ?>
    <span>Пунктирная граница — занятие отменено</span>
</div>
<?php
layout_footer();