<?php

declare(strict_types=1);

function app_icon(string $name, string $class = 'ms'): void
{
    $ligatures = [
        'grid' => 'dashboard',
        'calendar' => 'calendar_month',
        'people' => 'groups',
        'badge' => 'badge',
        'dumbbell' => 'fitness_center',
        'card' => 'credit_card',
        'check' => 'check_circle',
        'clock' => 'schedule',
        'swap' => 'swap_horiz',
        'doc' => 'description',
        'person' => 'person',
        'shield' => 'admin_panel_settings',
        'history' => 'history',
        'article' => 'article',
        'logout' => 'logout',
        'menu' => 'menu',
        'close' => 'close',
        'back' => 'arrow_back',
        'bolt' => 'bolt',
    ];
    $ligature = $ligatures[$name] ?? 'circle';
    echo '<span class="' . e($class) . '" aria-hidden="true">' . e($ligature) . '</span>';
}

function app_nav(string $area): array
{
    if ($area === 'admin') {
        return [
            'Управление' => [
                ['url' => '/admin/index.php', 'icon' => 'grid', 'label' => 'Обзор', 'match' => 'admin/index.php'],
                ['url' => '/admin/users.php', 'icon' => 'people', 'label' => 'Учётные записи', 'match' => 'admin/users.php'],
                ['url' => '/admin/audit.php', 'icon' => 'history', 'label' => 'Журнал действий', 'match' => 'admin/audit.php'],
                ['url' => '/admin/templates.php', 'icon' => 'article', 'label' => 'Шаблоны', 'match' => 'admin/templates.php'],
            ],
        ];
    }
    return [
        'Обзор' => [
            ['url' => '/index.php', 'icon' => 'grid', 'label' => 'Сводка', 'match' => 'index.php'],
            ['url' => '/schedule.php', 'icon' => 'calendar', 'label' => 'Расписание', 'match' => 'schedule.php'],
        ],
        'Справочник' => [
            ['url' => '/entity.php?type=clients', 'icon' => 'people', 'label' => 'Клиенты', 'match' => 'entity.php:clients'],
            ['url' => '/entity.php?type=trainers', 'icon' => 'badge', 'label' => 'Тренеры', 'match' => 'entity.php:trainers'],
            ['url' => '/entity.php?type=activities', 'icon' => 'dumbbell', 'label' => 'Занятия', 'match' => 'entity.php:activities'],
            ['url' => '/entity.php?type=subscriptions', 'icon' => 'card', 'label' => 'Абонементы', 'match' => 'entity.php:subscriptions'],
            ['url' => '/entity.php?type=attendance', 'icon' => 'check', 'label' => 'Посещения', 'match' => 'entity.php:attendance'],
        ],
        'Работа' => [
            ['url' => '/checkin.php', 'icon' => 'clock', 'label' => 'Отметка посещения', 'match' => 'checkin.php', 'roles' => ['operator', 'admin']],
            ['url' => '/data.php', 'icon' => 'swap', 'label' => 'Импорт и экспорт', 'match' => 'data.php', 'roles' => ['operator', 'admin']],
            ['url' => '/documents.php', 'icon' => 'doc', 'label' => 'Документы', 'match' => 'documents.php'],
            ['url' => '/profile.php', 'icon' => 'person', 'label' => 'Профиль', 'match' => 'profile.php'],
        ],
    ];
}

function app_nav_active(string $match): bool
{
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (str_contains($match, ':')) {
        [$file, $type] = explode(':', $match, 2);
        return $script === $file && get_str('type') === $type;
    }
    if (str_starts_with($match, 'admin/')) {
        return str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/' . $match);
    }
    return $script === $match;
}

function layout_header(string $title, string $area = 'work'): void
{
    $user = current_user();
    ?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — АИС «Спортзал»</title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body class="area-<?= e($area) ?>">
<?php if ($area === 'guest'): ?>
<div class="auth">
    <aside class="auth-brand">
        <div class="auth-brand-top">
            <span class="mark"><?php app_icon('bolt', 'ms ms-lg'); ?></span>
            <span class="mark-text">Спортзал<small>учёт клиентов и расписания</small></span>
        </div>
        <div class="auth-brand-mid">
            <p class="auth-kicker">Автоматизированная система</p>
            <p class="auth-lead">Клиенты, тренеры, занятия, абонементы и посещения — в одном рабочем пространстве.</p>
            <ul class="auth-facts">
                <li><span>01</span>Двухэтапный вход с одноразовым кодом</li>
                <li><span>02</span>Недельная сетка расписания по залам</li>
                <li><span>03</span>Журнал операций с восстановлением записей</li>
            </ul>
        </div>
        <div class="auth-brand-grid" aria-hidden="true">
            <?php for ($i = 0; $i < 28; $i++): ?><span class="cell<?= $i % 5 === 0 ? ' on' : ($i % 3 === 0 ? ' mid' : '') ?>"></span><?php endfor; ?>
        </div>
    </aside>
    <div class="auth-body">
        <main class="auth-scroll">
<?php else: ?>
<div class="shell">
    <div class="scrim" data-rail-close></div>
    <aside class="rail" id="rail">
        <div class="rail-top">
            <span class="mark"><?php app_icon('bolt', 'ms ms-lg'); ?></span>
            <span class="mark-text">Спортзал<small><?= $area === 'admin' ? 'администрирование' : 'рабочая область' ?></small></span>
            <button type="button" class="rail-x" data-rail-close aria-label="Закрыть меню"><?php app_icon('close'); ?></button>
        </div>
        <?php if ($area === 'admin'): ?><div class="rail-mode">Режим администратора</div><?php endif; ?>
        <nav class="rail-nav">
            <?php foreach (app_nav($area) as $group => $items): ?>
                <?php $visible = array_filter($items, static fn (array $i): bool => !isset($i['roles']) || in_array($user['role'] ?? '', $i['roles'], true)); ?>
                <?php if ($visible === []) { continue; } ?>
                <p class="rail-group"><?= e($group) ?></p>
                <?php foreach ($visible as $item): ?>
                    <a class="rail-link<?= app_nav_active($item['match']) ? ' is-active' : '' ?>" href="<?= e($item['url']) ?>">
                        <?php app_icon($item['icon']); ?><span><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <div class="rail-foot">
            <?php if ($user && $user['role'] === 'admin'): ?>
                <a class="rail-switch" href="<?= $area === 'admin' ? '/index.php' : '/admin/index.php' ?>">
                    <?php app_icon($area === 'admin' ? 'back' : 'shield'); ?>
                    <span><?= $area === 'admin' ? 'В рабочую область' : 'Админ-область' ?></span>
                </a>
            <?php endif; ?>
            <?php if ($user): ?>
                <div class="rail-user">
                    <span class="rail-avatar"><?= e(mb_strtoupper(mb_substr($user['login'], 0, 1))) ?></span>
                    <span class="rail-user-text"><?= e($user['login']) ?><small><?= e(role_label($user['role'])) ?></small></span>
                </div>
                <form method="post" action="/logout.php">
                    <?= csrf_field() ?>
                    <button class="rail-out" type="submit"><?php app_icon('logout'); ?><span>Выход</span></button>
                </form>
            <?php endif; ?>
        </div>
    </aside>
    <div class="work">
        <header class="command">
            <button type="button" class="rail-toggle" data-rail-open aria-label="Открыть меню"><?php app_icon('menu'); ?></button>
            <h1 class="command-title"><span class="command-dot"></span><?= e($title) ?></h1>
            <div class="command-side">
                <span class="command-date"><?= e(date('d.m.Y')) ?></span>
                <span class="command-time" data-clock><?= e(date('H:i')) ?></span>
            </div>
        </header>
        <main class="content">
<?php endif; ?>
<?php foreach (flash_take() as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>">
        <span><?= nl2br(e($f['msg'])) ?></span>
        <button type="button" class="flash-close" aria-label="Закрыть">×</button>
    </div>
<?php endforeach; ?>
<?php
}

function layout_footer(): void
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $guest = str_contains($script, '/login.php') || str_contains($script, '/register.php') || str_contains($script, '/verify.php');
    ?>
<?php if ($guest): ?>
        </main>
        <footer class="auth-foot">АИС «Спортзал» · <?= e(date('d.m.Y H:i')) ?></footer>
    </div>
</div>
<?php else: ?>
        </main>
        <footer class="sitefoot">
            <span>АИС «Спортзал»</span>
            <span><?= e(date('d.m.Y H:i')) ?></span>
        </footer>
    </div>
</div>
<?php endif; ?>
<script src="/assets/app.js"></script>
</body>
</html>
<?php
}

function errors_block(array $errors): void
{
    if ($errors === []) {
        return;
    }
    echo '<div class="flash flash-error"><ul class="error-list">';
    foreach ($errors as $msg) {
        echo '<li>' . e($msg) . '</li>';
    }
    echo '</ul></div>';
}

function password_rules_html(string $inputId, ?string $confirmId = null, bool $optional = false): void
{
    ?>
<ul class="pw-rules" data-for="<?= e($inputId) ?>"<?= $optional ? ' data-optional="1"' : '' ?>>
    <?php foreach (password_rules() as $key => $label): ?>
        <li data-rule="<?= e($key) ?>"><span class="pw-mark">✗</span> <?= e($label) ?></li>
    <?php endforeach; ?>
</ul>
<?php if ($confirmId !== null): ?>
<p class="pw-match" data-password="<?= e($inputId) ?>" data-confirm="<?= e($confirmId) ?>"><span class="pw-mark">✗</span> Пароль и подтверждение совпадают</p>
<?php endif;
}

function field_html(array $def, string $name, mixed $value, array $options = []): void
{
    $id = 'f_' . $name;
    echo '<div class="form-row"><label for="' . e($id) . '">' . e($def['label'])
        . (!empty($def['required']) ? ' <span class="req">*</span>' : '') . '</label>';
    if ($def['type'] === 'select' || $def['type'] === 'fk') {
        echo '<select id="' . e($id) . '" name="' . e($name) . '">';
        if (empty($def['required'])) {
            echo '<option value="">— не указано —</option>';
        }
        foreach ($options as $key => $label) {
            $selected = (string) $key === (string) $value ? ' selected' : '';
            echo '<option value="' . e((string) $key) . '"' . $selected . '>' . e((string) $label) . '</option>';
        }
        echo '</select>';
    } elseif ($def['type'] === 'int') {
        echo '<input type="number" id="' . e($id) . '" name="' . e($name) . '" value="' . e((string) ($value ?? ''))
            . '" min="' . (int) $def['min'] . '" max="' . (int) $def['max'] . '" step="1"'
            . (!empty($def['required']) ? ' required' : '') . '>';
    } elseif ($def['type'] === 'date' || $def['type'] === 'time') {
        $val = $def['type'] === 'time' ? substr((string) ($value ?? ''), 0, 5) : (string) ($value ?? '');
        echo '<input type="' . $def['type'] . '" id="' . e($id) . '" name="' . e($name) . '" value="' . e($val) . '"'
            . (!empty($def['required']) ? ' required' : '') . '>';
    } else {
        echo '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e((string) ($value ?? ''))
            . '" maxlength="' . (int) ($def['max'] ?? 120) . '"'
            . (!empty($def['required']) ? ' required' : '') . '>';
    }
    echo '</div>';
}

function status_badge(string $status, string $type = ''): void
{
    echo '<span class="badge badge-' . e($status) . '">' . e(status_label($status, $type)) . '</span>';
}

function hall_tone(int $hall): string
{
    return 'hall-' . ((($hall - 1) % 5) + 1);
}

function captcha_html(): void
{
    if (captcha_tokens() === []) {
        captcha_generate();
    }
    $tokens = captcha_tokens();
    $ghostSrc = '/captcha.php?t=' . urlencode($tokens[0]);
    ?>
<div class="captcha" data-captcha
     data-tokens="<?= e(json_encode($tokens, JSON_UNESCAPED_UNICODE)) ?>"
     data-src="/captcha.php"
     data-csrf="<?= e(csrf_token()) ?>">
    <p class="captcha-task">Соберите изображение: перетащите фрагменты в ячейки или кликните фрагмент, затем ячейку.</p>
    <div class="captcha-board">
        <?php for ($i = 0; $i < 4; $i++): ?>
            <div class="captcha-cell" data-cell="<?= $i ?>">
                <img class="captcha-ghost" src="<?= e($ghostSrc) ?>" alt="" aria-hidden="true">
            </div>
        <?php endfor; ?>
    </div>
    <div class="captcha-tray" data-captcha-tray></div>
    <div class="captcha-controls">
        <button type="button" class="btn btn-small btn-secondary" data-captcha-refresh>Обновить</button>
        <button type="button" class="btn btn-small btn-secondary" data-captcha-reset>Сбросить</button>
    </div>
    <p class="captcha-hint hidden" data-captcha-hint>Заполните все четыре ячейки.</p>
    <p class="captcha-warning hidden" data-captcha-warning>Задание устарело. Нажмите «Обновить».</p>
    <input type="hidden" name="captcha[0]" value="" data-captcha-cell="0">
    <input type="hidden" name="captcha[1]" value="" data-captcha-cell="1">
    <input type="hidden" name="captcha[2]" value="" data-captcha-cell="2">
    <input type="hidden" name="captcha[3]" value="" data-captcha-cell="3">
</div>
<?php
}