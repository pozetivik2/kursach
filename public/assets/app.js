'use strict';

function passwordPolicyResults(value) {
    const chars = Array.from(value);
    return {
        len: chars.length >= 6,
        dig: /[0-9]/u.test(value),
        low: /[a-zа-яё]/u.test(value),
        up: /[A-ZА-ЯЁ]/u.test(value),
        seq: chars.length > 0 && !/(123|321|abc|cba)/i.test(value)
    };
}

function setRuleState(el, state) {
    el.classList.remove('ok', 'fail');
    const mark = el.querySelector('.pw-mark');
    if (state === 'ok') { el.classList.add('ok'); if (mark) mark.textContent = '✓'; }
    else if (state === 'fail') { el.classList.add('fail'); if (mark) mark.textContent = '✗'; }
    else if (mark) { mark.textContent = '·'; }
}

function initPasswordRules() {
    document.querySelectorAll('.pw-rules[data-for]').forEach((box) => {
        const input = document.getElementById(box.getAttribute('data-for'));
        if (!input) return;
        const optional = box.hasAttribute('data-optional');
        const refresh = () => {
            const neutral = optional && input.value === '';
            const results = passwordPolicyResults(input.value);
            box.querySelectorAll('[data-rule]').forEach((li) => {
                const key = li.getAttribute('data-rule');
                setRuleState(li, neutral ? 'neutral' : (results[key] ? 'ok' : 'fail'));
            });
        };
        input.addEventListener('input', refresh);
        refresh();
        const form = box.closest('form');
        if (form && !optional) {
            form.addEventListener('submit', (ev) => {
                if (!Object.values(passwordPolicyResults(input.value)).every(Boolean)) {
                    ev.preventDefault();
                    input.focus();
                }
            });
        }
    });
    document.querySelectorAll('.pw-match[data-password][data-confirm]').forEach((el) => {
        const pw = document.getElementById(el.getAttribute('data-password'));
        const confirm = document.getElementById(el.getAttribute('data-confirm'));
        if (!pw || !confirm) return;
        const rulesBox = document.querySelector('.pw-rules[data-for="' + pw.id + '"]');
        const optional = rulesBox && rulesBox.hasAttribute('data-optional');
        const refresh = () => {
            if (optional && pw.value === '' && confirm.value === '') { setRuleState(el, 'neutral'); return; }
            setRuleState(el, pw.value !== '' && pw.value === confirm.value ? 'ok' : 'fail');
        };
        pw.addEventListener('input', refresh);
        confirm.addEventListener('input', refresh);
        refresh();
    });
}

function initCaptcha() {
    document.querySelectorAll('[data-captcha]').forEach((box) => {
        const form = box.closest('form');
        const tray = box.querySelector('[data-captcha-tray]');
        const cells = Array.from(box.querySelectorAll('.captcha-cell'));
        const inputs = Array.from(box.querySelectorAll('input[data-captcha-cell]'));
        const hint = box.querySelector('[data-captcha-hint]');
        const warning = box.querySelector('[data-captcha-warning]');
        const src = box.getAttribute('data-src');
        const csrf = box.getAttribute('data-csrf');
        let selected = null;

        function sync() {
            cells.forEach((cell, i) => {
                const piece = cell.querySelector('.captcha-piece');
                cell.classList.toggle('filled', !!piece);
                inputs[i].value = piece ? piece.getAttribute('data-token') : '';
            });
            if (inputs.every((input) => input.value !== '')) hint.classList.add('hidden');
        }

        function setSelected(piece) {
            if (selected) selected.classList.remove('selected');
            selected = (selected === piece) ? null : piece;
            if (selected) selected.classList.add('selected');
        }

        function placeInto(piece, cell) {
            const from = piece.parentElement;
            const existing = cell.querySelector('.captcha-piece');
            if (existing && existing !== piece) from.appendChild(existing);
            cell.appendChild(piece);
            setSelected(null);
            sync();
        }

        function findByToken(token) {
            return box.querySelector('.captcha-piece[data-token="' + token + '"]');
        }

        function build(tokens) {
            tray.innerHTML = '';
            cells.forEach((cell) => cell.querySelectorAll('.captcha-piece').forEach((p) => p.remove()));
            const ghostSrc = src + '?t=' + encodeURIComponent(tokens[0]);
            box.querySelectorAll('.captcha-ghost').forEach((ghost) => { ghost.src = ghostSrc; });
            selected = null;
            tokens.forEach((token) => {
                const piece = document.createElement('div');
                piece.className = 'captcha-piece';
                piece.setAttribute('draggable', 'true');
                piece.setAttribute('data-token', token);
                const img = document.createElement('img');
                img.src = src + '?t=' + encodeURIComponent(token);
                img.alt = 'Фрагмент изображения';
                img.addEventListener('error', () => {
                    box.classList.add('captcha-broken');
                    warning.classList.remove('hidden');
                });
                piece.appendChild(img);
                piece.addEventListener('click', () => setSelected(piece));
                piece.addEventListener('dragstart', (ev) => ev.dataTransfer.setData('text/plain', token));
                tray.appendChild(piece);
            });
            sync();
        }

        cells.forEach((cell) => {
            cell.addEventListener('click', () => { if (selected) placeInto(selected, cell); });
            cell.addEventListener('dragover', (ev) => ev.preventDefault());
            cell.addEventListener('drop', (ev) => {
                ev.preventDefault();
                const piece = findByToken(ev.dataTransfer.getData('text/plain'));
                if (piece) placeInto(piece, cell);
            });
        });

        tray.addEventListener('click', (ev) => {
            if (!selected || ev.target.closest('.captcha-piece')) return;
            tray.appendChild(selected);
            setSelected(null);
            sync();
        });
        tray.addEventListener('dragover', (ev) => ev.preventDefault());
        tray.addEventListener('drop', (ev) => {
            ev.preventDefault();
            const piece = findByToken(ev.dataTransfer.getData('text/plain'));
            if (piece) { tray.appendChild(piece); setSelected(null); sync(); }
        });

        box.querySelector('[data-captcha-reset]').addEventListener('click', () => {
            box.querySelectorAll('.captcha-piece').forEach((piece) => tray.appendChild(piece));
            setSelected(null);
            sync();
        });

        box.querySelector('[data-captcha-refresh]').addEventListener('click', () => {
            fetch(src, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=refresh&csrf=' + encodeURIComponent(csrf)
            })
                .then((r) => { if (!r.ok) throw new Error('refresh'); return r.json(); })
                .then((data) => {
                    box.classList.remove('captcha-broken');
                    warning.classList.add('hidden');
                    build(data.tokens);
                })
                .catch(() => warning.classList.remove('hidden'));
        });

        if (form) {
            form.addEventListener('submit', (ev) => {
                sync();
                if (inputs.some((input) => input.value === '')) {
                    ev.preventDefault();
                    hint.classList.remove('hidden');
                }
            });
        }

        build(JSON.parse(box.getAttribute('data-tokens')));
    });
}

function initCountdown() {
    const el = document.querySelector('[data-countdown]');
    if (!el) return;
    const expires = parseInt(el.getAttribute('data-expires'), 10) || 0;
    const serverNow = parseInt(el.getAttribute('data-now'), 10) || 0;
    const offset = serverNow * 1000 - Date.now();
    const form = document.querySelector('form[data-code-form]');
    const expiredHint = document.querySelector('[data-expired-hint]');
    const tick = () => {
        const left = Math.max(0, Math.round((expires * 1000 - (Date.now() + offset)) / 1000));
        if (left <= 0) {
            el.textContent = 'истёк';
            el.classList.add('expired');
            if (form) {
                const submit = form.querySelector('button[type="submit"]');
                if (submit) submit.disabled = true;
            }
            if (expiredHint) expiredHint.classList.remove('hidden');
            clearInterval(timer);
            return;
        }
        el.textContent = 'осталось ' + left + ' с';
    };
    const timer = setInterval(tick, 500);
    tick();
}

function initAutofill() {
    const panel = document.querySelector('[data-accounts]');
    if (!panel) return;
    let accounts = [];
    try { accounts = JSON.parse(panel.getAttribute('data-accounts')) || []; } catch (e) { return; }
    const url = panel.getAttribute('data-hint-url');
    const csrf = panel.getAttribute('data-csrf');
    const loginField = document.getElementById('login');
    const passwordField = document.getElementById('password');
    const status = panel.querySelector('[data-hint-status]');
    if (!loginField || !passwordField) return;
    const buttons = Array.from(panel.querySelectorAll('[data-hint-role]'));

    const show = (text, isError) => {
        if (!status) return;
        status.textContent = text;
        status.classList.remove('hidden', 'is-error');
        if (isError) status.classList.add('is-error');
    };

    const apply = (account, data, btn) => {
        account.login = data.login;
        account.password = data.password;
        loginField.value = data.login;
        passwordField.value = data.password;
        [loginField, passwordField].forEach((field) => {
            field.classList.remove('field-filled');
            void field.offsetWidth;
            field.classList.add('field-filled');
        });
        const cred = panel.querySelector('[data-hint-cred="' + account.role + '"]');
        if (cred) cred.textContent = account.label + ' — ' + data.login + '/' + data.password;
        buttons.forEach((other) => other.classList.remove('is-active'));
        btn.classList.add('is-active');
        show('Данные подставлены. Осталось собрать капчу.', false);
        loginField.focus({ preventScroll: true });
    };

    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const role = btn.getAttribute('data-hint-role');
            const account = accounts.find((item) => item.role === role);
            if (!account) return;
            if (account.password) {
                apply(account, account, btn);
                return;
            }
            if (!url) return;
            buttons.forEach((other) => { other.disabled = true; });
            show('Проверяется пароль…', false);
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'role=' + encodeURIComponent(role) + '&csrf=' + encodeURIComponent(csrf)
            })
                .then((r) => r.json().then((data) => ({ ok: r.ok, data })))
                .then(({ ok, data }) => {
                    if (!ok || !data.password) {
                        show(data.error || 'Не удалось получить пароль.', true);
                        return;
                    }
                    apply(account, data, btn);
                })
                .catch(() => show('Сервер недоступен. Повторите попытку.', true))
                .finally(() => {
                    buttons.forEach((other) => {
                        const item = accounts.find((a) => a.role === other.getAttribute('data-hint-role'));
                        other.disabled = !!(item && item.locked);
                    });
                });
        });
    });
}

function initRail() {
    const body = document.body;
    document.querySelectorAll('[data-rail-open]').forEach((btn) => {
        btn.addEventListener('click', () => body.classList.add('rail-open'));
    });
    document.querySelectorAll('[data-rail-close]').forEach((el) => {
        el.addEventListener('click', () => body.classList.remove('rail-open'));
    });
    document.querySelectorAll('.rail-link').forEach((link) => {
        link.addEventListener('click', () => body.classList.remove('rail-open'));
    });
    document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape') body.classList.remove('rail-open');
    });
}

function initClock() {
    const el = document.querySelector('[data-clock]');
    if (!el) return;
    const tick = () => {
        const now = new Date();
        el.textContent = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
    };
    tick();
    setInterval(tick, 15000);
}

function initConfirmForms() {
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (ev) => {
            if (!window.confirm(form.getAttribute('data-confirm'))) ev.preventDefault();
        });
    });
}

function initFlashClose() {
    document.querySelectorAll('.flash-close').forEach((btn) => {
        btn.addEventListener('click', () => btn.closest('.flash').remove());
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initPasswordRules();
    initCaptcha();
    initCountdown();
    initAutofill();
    initRail();
    initClock();
    initConfirmForms();
    initFlashClose();
});