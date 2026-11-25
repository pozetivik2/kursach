<?php

declare(strict_types=1);

function app_icon(string $name, string $class = 'ic'): void
{
    echo '<svg class="' . e($class) . '" aria-hidden="true"><use href="#i-' . e($name) . '"></use></svg>';
}

function app_icon_sprite(): void
{
    ?>
<svg class="sprite" aria-hidden="true" focusable="false">
    <symbol id="i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></symbol>
    <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></symbol>
    <symbol id="i-people" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5"/><path d="M16 5.6a3 3 0 0 1 0 5.4M17.5 14.7c2.1.7 3.5 2.3 3.5 4.5"/></symbol>
    <symbol id="i-badge" viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M9 6V4h6v2"/><circle cx="12" cy="12" r="2.3"/><path d="M8.6 17.4c.7-1.3 2-1.9 3.4-1.9s2.7.6 3.4 1.9"/></symbol>
    <symbol id="i-dumbbell" viewBox="0 0 24 24"><path d="M4 9v6M7 7v10M17 7v10M20 9v6M7 12h10"/></symbol>
    <symbol id="i-card" viewBox="0 0 24 24"><rect x="2.5" y="5.5" width="19" height="13" rx="2"/><path d="M2.5 10h19M6 15h4"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M8 12.4l2.6 2.6L16 9.4"/></symbol>
    <symbol id="i-swap" viewBox="0 0 24 24"><path d="M4 8h13l-3-3M20 16H7l3 3"/></symbol>
    <symbol id="i-doc" viewBox="0 0 24 24"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/></symbol>
    <symbol id="i-person" viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c0-3.6 3.1-6 7-6s7 2.4 7 6"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 3l7 3v6c0 4.2-2.9 7.6-7 9-4.1-1.4-7-4.8-7-9V6z"/><path d="M9 12l2 2 4-4"/></symbol>
    <symbol id="i-history" viewBox="0 0 24 24"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3 4v4h4"/><path d="M12 8v4.5l3 1.8"/></symbol>
    <symbol id="i-article" viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></symbol>
    <symbol id="i-logout" viewBox="0 0 24 24"><path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/><path d="M10 8l-4 4 4 4M6 12h9"/></symbol>
    <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></symbol>
    <symbol id="i-close" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></symbol>
    <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="6"/><path d="M15.6 15.6L20 20"/></symbol>
    <symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
    <symbol id="i-edit" viewBox="0 0 24 24"><path d="M4 20h4l10-10-4-4L4 16z"/><path d="M14 6l4 4"/></symbol>
    <symbol id="i-trash" viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></symbol>
    <symbol id="i-refresh" viewBox="0 0 24 24"><path d="M20 12a8 8 0 1 1-2.3-5.6"/><path d="M20 4v4h-4"/></symbol>
    <symbol id="i-bolt" viewBox="0 0 24 24"><path d="M13 3L5 14h6l-1 7 8-11h-6z"/></symbol>
    <symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 20V11M10 20V4M16 20v-7M2 20h20"/></symbol>
    <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.4 2"/></symbol>
    <symbol id="i-back" viewBox="0 0 24 24"><path d="M11 6l-6 6 6 6M5 12h14"/></symbol>
    <symbol id="i-pin" viewBox="0 0 24 24"><path d="M12 21s7-6.3 7-11a7 7 0 1 0-14 0c0 4.7 7 11 7 11z"/><circle cx="12" cy="10" r="2.4"/></symbol>
</svg>
<?php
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
<?php app_icon_sprite(); ?>
<?php if ($area === 'guest'): ?>
<div class="auth">
    <aside class="auth-brand">
        <div class="auth-brand-top">
            <span class="mark"><?php app_icon('bolt', 'ic ic-lg'); ?></span>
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
            <span class="mark"><?php app_icon('bolt', 'ic ic-lg'); ?></span>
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
    $guest = !current_user() && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['index.php'], true);
    ?>
<?php if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/login.php')
    || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/register.php')
    || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/verify.php')): ?>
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