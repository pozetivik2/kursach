<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_role(['operator', 'admin']);
$errors = [];
$number = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (post_str('action') === 'checkin') {
        $number = post_str('number');
        $date = post_str('visit_date');
        $time = post_str('check_in_time');
        if ($number === '') {
            $errors[] = 'Укажите номер абонемента.';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $errors[] = 'Неверная дата посещения.';
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            $errors[] = 'Неверное время отметки.';
        }
        if ($errors === []) {
            $result = checkin_visit($number, $date, $time);
            if ($result['error'] !== null) {
                $errors[] = $result['error'];
            } else {
                flash_add('success', 'Посещение отмечено.');
                redirect('/checkin.php');
            }
        }
    } elseif (post_str('action') === 'cancel') {
        $id = (int) post_str('id');
        $error = visit_cancel($id);
        flash_add($error === null ? 'success' : 'error', $error ?? 'Посещение отменено.');
        redirect('/checkin.php');
    }
}

$recent = db()->query(
    'SELECT att.*, s.number, CONCAT_WS(" ", c.surname, c.name) AS client_fio, a.title, a.hall_number
     FROM attendance att
     JOIN subscriptions s ON s.id = att.subscription_id
     JOIN clients c ON c.id = s.client_id
     JOIN activities a ON a.id = att.activity_id
     ORDER BY att.id DESC LIMIT 25'
)->fetchAll();

layout_header('Отметка посещения');
?>
<h1>Отметка посещения</h1>
<div class="grid-2">
    <div class="card">
        <h2>Новая отметка</h2>
        <?php errors_block($errors) ?>
        <form method="post" action="/checkin.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="checkin">
            <div class="form-row">
                <label for="number">Номер абонемента <span class="req">*</span></label>
                <input type="text" id="number" name="number" required maxlength="30" value="<?= e($number) ?>" autofocus>
            </div>
            <div class="form-row">
                <label for="visit_date">Дата посещения <span class="req">*</span></label>
                <input type="date" id="visit_date" name="visit_date" required value="<?= e(date('Y-m-d')) ?>">
            </div>
            <div class="form-row">
                <label for="check_in_time">Время отметки <span class="req">*</span></label>
                <input type="time" id="check_in_time" name="check_in_time" required value="<?= e(date('H:i')) ?>">
            </div>
            <div class="form-actions"><button class="btn" type="submit">Отметить</button></div>
        </form>
    </div>
    <div class="card">
        <h2>Последние отметки</h2>
        <?php if ($recent === []): ?>
            <p class="empty">Посещений пока нет.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="list">
                    <thead><tr><th>Дата</th><th>Время</th><th>Клиент</th><th>Абонемент</th><th>Занятие</th><th>Статус</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $row): ?>
                        <tr>
                            <td><?= e(fmt_date($row['visit_date'])) ?></td>
                            <td><?= e(fmt_time($row['check_in_time'])) ?></td>
                            <td><?= e($row['client_fio']) ?></td>
                            <td><?= e($row['number']) ?></td>
                            <td><?= e($row['title']) ?> · зал <?= (int) $row['hall_number'] ?></td>
                            <td><?php status_badge((string) $row['status'], 'attendance'); ?></td>
                            <td class="actions">
                                <?php if ($row['status'] === 'present'): ?>
                                    <form method="post" action="/checkin.php" class="inline-form"
                                          data-confirm="Отменить посещение №<?= (int) $row['id'] ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <button class="btn btn-small btn-danger" type="submit">Отменить</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php
layout_footer();