<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

if (current_user()) {
    redirect('/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!captcha_verify($_POST['captcha'] ?? null)) {
        flash_add('error', 'Капча собрана неверно или устарела. Задание обновлено.');
        redirect('/login.php');
    }
    $result = auth_attempt(post_str('login'), (string) ($_POST['password'] ?? ''));
    if ($result['error'] !== null) {
        flash_add('error', $result['error']);
        redirect('/login.php');
    }
    auth_begin_second_factor((int) $result['user']['id']);
    redirect('/verify.php');
}

auth_clear_pending();
if (captcha_tokens() === []) {
    captcha_generate();
}
$accounts = test_accounts();

layout_header('Вход', 'guest');
?>
<div class="auth-wrap">
    <div class="auth-card">
        <h1>Вход в систему</h1>
        <p class="muted">Шаг 1 из 2: логин, пароль и капча.</p>
        <form method="post" action="/login.php" class="auth-form">
            <?= csrf_field() ?>
            <div class="auth-col">
                <div class="form-row">
                    <label for="login">Логин</label>
                    <input type="text" id="login" name="login" required maxlength="64" autocomplete="username">
                </div>
                <div class="form-row">
                    <label for="password">Пароль</label>
                    <input type="password" id="password" name="password" required autocomplete="current-password">
                </div>
                <div class="form-actions">
                    <button class="btn" type="submit">Продолжить</button>
                    <a class="btn-link" href="/register.php">Регистрация</a>
                </div>
                <?php if ($accounts !== []): ?>
                    <div class="hint-panel" data-accounts="<?= e(json_encode($accounts, JSON_UNESCAPED_UNICODE)) ?>"
                         data-hint-url="/hint.php" data-csrf="<?= e(csrf_token()) ?>">
                        <div class="hint-head"><span class="hint-title">Тестовые данные</span></div>
                        <ul class="hint-list">
                            <?php foreach ($accounts as $account): ?>
                                <li class="hint-item">
                                    <span class="hint-dot hint-dot-<?= e($account['role']) ?>"></span>
                                    <span class="hint-cred" data-hint-cred="<?= e($account['role']) ?>"><?= e($account['label']) ?> — <?= e($account['login']) ?>/<?= $account['password'] === null ? '••••••' : e($account['password']) ?></span>
                                    <?php if ($account['locked']): ?>
                                        <span class="hint-state">до <?= e($account['lock_until']) ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="hint-issue hidden" data-hint-status></p>
                        <div class="hint-actions">
                            <?php foreach ($accounts as $account): ?>
                                <button type="button" class="btn btn-small hint-btn hint-btn-<?= e($account['role']) ?>"
                                        data-hint-role="<?= e($account['role']) ?>"<?= $account['locked'] ? ' disabled' : '' ?>>
                                    <?= e($account['label']) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="auth-col auth-col-side">
                <?php captcha_html() ?>
            </div>
        </form>
    </div>
</div>
<?php
layout_footer();