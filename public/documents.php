<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_login();
$clients = entity_options('clients');
$templates = db()->query('SELECT code, title FROM doc_templates ORDER BY id')->fetchAll();

layout_header('Документы');
?>
<h1>Документы</h1>
<?php if ($templates === []): ?>
    <div class="card"><p class="empty">Шаблоны не найдены.</p></div>
<?php endif; ?>
<div class="grid-3">
    <?php foreach ($templates as $t): ?>
        <div class="card">
            <h2><?= e($t['title']) ?></h2>
            <form method="post" action="/document.php">
                <?= csrf_field() ?>
                <input type="hidden" name="type" value="<?= e($t['code']) ?>">
                <?php if ($t['code'] !== 'hall_load_report'): ?>
                    <div class="form-row">
                        <label for="client_<?= e($t['code']) ?>">Клиент</label>
                        <select id="client_<?= e($t['code']) ?>" name="client_id" required>
                            <option value="">— выберите клиента —</option>
                            <?php foreach ($clients as $id => $label): ?>
                                <option value="<?= (int) $id ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <?php if ($t['code'] !== 'client_card'): ?>
                    <div class="form-row">
                        <label for="from_<?= e($t['code']) ?>">Период с</label>
                        <input type="date" id="from_<?= e($t['code']) ?>" name="from" value="<?= e(date('Y-m-01')) ?>" required>
                    </div>
                    <div class="form-row">
                        <label for="to_<?= e($t['code']) ?>">по</label>
                        <input type="date" id="to_<?= e($t['code']) ?>" name="to" value="<?= e(date('Y-m-d')) ?>" required>
                    </div>
                <?php endif; ?>
                <div class="form-actions"><button class="btn" type="submit">Сформировать PDF</button></div>
            </form>
        </div>
    <?php endforeach; ?>
</div>
<?php
layout_footer();